<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe\Tests\Unit;

use Composer\Composer;
use Composer\IO\BufferIO;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Lullabot\Drainpipe\ProtectedWebPaths;
use Lullabot\Drainpipe\ScaffoldInstallerPlugin;
use PHPUnit\Framework\TestCase;

class ScaffoldInstallerPluginProtectWebPathsTest extends TestCase
{
    private const HTACCESS = "<IfModule mod_rewrite.c>\n  RewriteEngine on\n</IfModule>\n";

    private string $tmpDir;

    private string $originalCwd;

    private BufferIO $io;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCwd = getcwd();
        $this->tmpDir = sys_get_temp_dir() . '/drainpipe-protect-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir);
        chdir($this->tmpDir);
        $this->io = new BufferIO();
    }

    protected function tearDown(): void
    {
        chdir($this->originalCwd);
        exec('rm -rf ' . escapeshellarg($this->tmpDir));
        parent::tearDown();
    }

    private function writeHtaccess(string $webRoot, string $contents = self::HTACCESS): string
    {
        mkdir($webRoot, 0777, true);
        file_put_contents("$webRoot/.htaccess", $contents);
        return "$webRoot/.htaccess";
    }

    private function plugin(array $extra): ScaffoldInstallerPlugin
    {
        $plugin = new ScaffoldInstallerPlugin();
        foreach (['io' => $this->io, 'extra' => $extra] as $name => $value) {
            $property = new \ReflectionProperty(ScaffoldInstallerPlugin::class, $name);
            $property->setAccessible(true);
            $property->setValue($plugin, $value);
        }
        return $plugin;
    }

    private function protect(array $extra): void
    {
        $this->plugin($extra)->protectWebPaths(new Event(ScriptEvents::POST_INSTALL_CMD, new Composer(), $this->io));
    }

    private function warnPantheon(array $extra): string
    {
        $method = new \ReflectionMethod(ScaffoldInstallerPlugin::class, 'warnMissingPantheonProtectedPaths');
        $method->setAccessible(true);
        $method->invoke($this->plugin($extra));
        return $this->io->getOutput();
    }

    public function testRunsAfterCoreScaffold(): void
    {
        $events = ScaffoldInstallerPlugin::getSubscribedEvents();
        foreach ([ScriptEvents::POST_INSTALL_CMD, ScriptEvents::POST_UPDATE_CMD] as $event) {
            $this->assertContains(['protectWebPaths', -100], $events[$event]);
        }
    }

    public function testNotAcquiaLeavesHtaccessAlone(): void
    {
        $path = $this->writeHtaccess('web');
        $this->protect(['drainpipe' => ['github' => ['pantheon' => ['Actions']]]]);
        $this->assertSame(self::HTACCESS, file_get_contents($path));
    }

    /**
     * @dataProvider acquiaConfigProvider
     */
    public function testAcquiaConfigAddsBlock(array $drainpipe): void
    {
        $path = $this->writeHtaccess('web');
        $this->protect(['drainpipe' => $drainpipe]);
        $this->assertStringStartsWith(ProtectedWebPaths::HTACCESS_BEGIN, file_get_contents($path));
    }

    public static function acquiaConfigProvider(): array
    {
        return [
            'acquia key' => [['acquia' => ['settings' => true]]],
            'github actions' => [['github' => ['acquia' => ['Deploy']]]],
            'bitbucket pipeline' => [['bitbucket' => ['AcquiaDeploy']]],
        ];
    }

    public function testUsesScaffoldWebRoot(): void
    {
        $path = $this->writeHtaccess('docroot');
        $this->protect([
            'drupal-scaffold' => ['locations' => ['web-root' => 'docroot/']],
            'drainpipe' => ['acquia' => []],
        ]);
        $this->assertStringStartsWith(ProtectedWebPaths::HTACCESS_BEGIN, file_get_contents($path));
    }

    /**
     * @dataProvider optOutProvider
     */
    public function testOptOutRemovesBlock(array $drainpipe): void
    {
        $path = $this->writeHtaccess('web', ProtectedWebPaths::applyToHtaccess(self::HTACCESS));
        $this->protect(['drainpipe' => $drainpipe + ['protected-web-paths' => false]]);
        $this->assertSame(self::HTACCESS, file_get_contents($path));
    }

    public static function optOutProvider(): array
    {
        return [
            'acquia key' => [['acquia' => []]],
            'github actions' => [['github' => ['acquia' => ['Deploy']]]],
            'bitbucket pipeline' => [['bitbucket' => ['AcquiaDeploy']]],
        ];
    }

    public function testOptOutUnderAcquiaKeyIsIgnored(): void
    {
        // The opt-out is top-level; extra.drainpipe.acquia.protected-web-paths
        // is not supported.
        $path = $this->writeHtaccess('web');
        $this->protect(['drainpipe' => ['acquia' => ['protected-web-paths' => false]]]);
        $this->assertStringStartsWith(ProtectedWebPaths::HTACCESS_BEGIN, file_get_contents($path));
    }

    public function testPantheonWarnsAboutMissingPaths(): void
    {
        file_put_contents('pantheon.yml', "api_version: 1\nprotected_web_paths:\n  - /core/install.php\n");
        $output = $this->warnPantheon(['drainpipe' => ['github' => ['pantheon' => ['Actions']]]]);
        $this->assertStringContainsString('/install.php, /update.php.', $output);
        $this->assertStringContainsString('extra.drainpipe.protected-web-paths', $output);
        $this->assertStringNotContainsString('protected_web_paths_override', $output);
    }

    public function testPantheonCountsUpstreamPaths(): void
    {
        file_put_contents('pantheon.upstream.yml', "api_version: 1\nprotected_web_paths:\n  - /install.php\n  - /update.php\n");
        file_put_contents('pantheon.yml', "api_version: 1\nprotected_web_paths:\n  - /core/install.php\n");
        $this->assertSame('', $this->warnPantheon([]));
    }

    public function testPantheonOverrideIgnoresUpstreamPaths(): void
    {
        file_put_contents('pantheon.upstream.yml', "api_version: 1\nprotected_web_paths:\n  - /install.php\n  - /update.php\n");
        file_put_contents('pantheon.yml', "api_version: 1\nprotected_web_paths_override: true\nprotected_web_paths:\n  - /core/install.php\n");
        $output = $this->warnPantheon([]);
        $this->assertStringContainsString('/install.php, /update.php.', $output);
        $this->assertStringContainsString('protected_web_paths_override: true', $output);
    }

    public function testPantheonWarningOptOut(): void
    {
        file_put_contents('pantheon.yml', "api_version: 1\n");
        $this->assertSame('', $this->warnPantheon(['drainpipe' => ['protected-web-paths' => false]]));
    }

    public function testPantheonInvalidYamlIsIgnored(): void
    {
        file_put_contents('pantheon.yml', "api_version: [\n");
        $this->assertSame('', $this->warnPantheon([]));
    }

    public function testMissingHtaccessWarns(): void
    {
        $this->protect(['drainpipe' => ['acquia' => []]]);
        $this->assertStringContainsString('not found', $this->io->getOutput());
    }
}
