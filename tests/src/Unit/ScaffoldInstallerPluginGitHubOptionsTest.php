<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe\Tests\Unit;

use Composer\Composer;
use Composer\IO\BufferIO;
use Lullabot\Drainpipe\ScaffoldInstallerPlugin;
use PHPUnit\Framework\TestCase;

/**
 * Tests which GitHub workflows extra.drainpipe.github installs.
 *
 * @covers \Lullabot\Drainpipe\ScaffoldInstallerPlugin
 */
final class ScaffoldInstallerPluginGitHubOptionsTest extends TestCase
{
    private string $previousDir;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->previousDir = getcwd();
        $this->projectDir = sys_get_temp_dir() . '/drainpipe-github-' . uniqid();
        mkdir($this->projectDir);
        chdir($this->projectDir);
    }

    protected function tearDown(): void
    {
        chdir($this->previousDir);
        (new \Composer\Util\Filesystem())->removeDirectory($this->projectDir);
    }

    /**
     * Runs the installer and returns what it printed.
     */
    private function install(array $github): string
    {
        $io = new BufferIO();
        $plugin = new ScaffoldInstallerPlugin();
        $set = function (string $name, $value) use ($plugin): void {
            $property = new \ReflectionProperty(ScaffoldInstallerPlugin::class, $name);
            $property->setAccessible(true);
            $property->setValue($plugin, $value);
        };
        $set('io', $io);
        $set('extra', ['drainpipe' => ['github' => $github]]);

        $method = new \ReflectionMethod(ScaffoldInstallerPlugin::class, 'installGitHubActions');
        $method->setAccessible(true);
        $method->invoke($plugin, dirname(__DIR__, 3) . '/scaffold', new Composer());

        return $io->getOutput();
    }

    public function testOptionsSetToTrueInstallTheirWorkflow(): void
    {
        $output = $this->install(['TestStatic' => true, 'TestFunctional' => true, 'Security' => true]);

        $this->assertFileExists('.github/workflows/TestStatic.yml');
        $this->assertFileExists('.github/workflows/TestFunctional.yml');
        $this->assertFileExists('.github/workflows/Security.yml');
        $this->assertSame('', $output);
    }

    public function testPlainListWarnsInsteadOfBeingIgnored(): void
    {
        $output = $this->install(['TestStatic', 'Security']);

        $this->assertFileDoesNotExist('.github/workflows/TestStatic.yml');
        $this->assertFileDoesNotExist('.github/workflows/Security.yml');
        $this->assertStringContainsString('{"TestStatic": true}', $output);
        $this->assertStringContainsString('{"Security": true}', $output);
    }

    public function testListEntryBesideOtherOptionsWarns(): void
    {
        $output = $this->install(['pantheon' => ['Actions'], 0 => 'TestStatic']);

        $this->assertStringContainsString('{"TestStatic": true}', $output);
        $this->assertStringNotContainsString('Actions": true', $output);
    }

    public function testEmptyListIsValid(): void
    {
        $this->assertSame('', $this->install([]));
        $this->assertDirectoryExists('.github/actions/drainpipe');
    }
}
