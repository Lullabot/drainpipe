<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe\Tests\Unit;

use Composer\Config;
use Lullabot\Drainpipe\ScaffoldInstallerPlugin;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class ScaffoldInstallerPluginDdevConfigTest extends TestCase
{
    private const DDEV_CONFIG = <<<'EOT'
name: example
# Matches production.
php_version: "8.3"
# renovate: datasource=node-version
nodejs_version: "20"
hooks: {}

EOT;

    private string $tmpDir;

    private string $originalCwd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCwd = getcwd();
        $this->tmpDir = sys_get_temp_dir() . '/drainpipe-ddev-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/vendor/lullabot', 0777, true);
        symlink(dirname(__DIR__, 3), $this->tmpDir . '/vendor/lullabot/drainpipe');
        chdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        chdir($this->originalCwd);
        exec('rm -rf ' . escapeshellarg($this->tmpDir));
        parent::tearDown();
    }

    private function installDdevCommand(): void
    {
        $plugin = new ScaffoldInstallerPlugin();
        $config = new Config(false, $this->tmpDir);
        $property = new \ReflectionProperty(ScaffoldInstallerPlugin::class, 'config');
        $property->setAccessible(true);
        $property->setValue($plugin, $config);
        $method = new \ReflectionMethod(ScaffoldInstallerPlugin::class, 'installDdevCommand');
        $method->setAccessible(true);
        $method->invoke($plugin);
    }

    public function testProjectConfigIsNotModified(): void
    {
        mkdir('.ddev');
        file_put_contents('.ddev/config.yaml', self::DDEV_CONFIG);
        $this->installDdevCommand();
        $this->assertSame(self::DDEV_CONFIG, file_get_contents('.ddev/config.yaml'));
    }

    public function testNodeVersionIsSetInDrainpipeConfig(): void
    {
        mkdir('.ddev');
        file_put_contents('.ddev/config.yaml', self::DDEV_CONFIG);
        file_put_contents('.ddev/config.drainpipe.yaml', "nodejs_version: \"18\"\n");
        $this->installDdevCommand();
        $this->assertSame(['nodejs_version' => 'auto'], Yaml::parseFile('.ddev/config.drainpipe.yaml'));
    }

    public function testNothingIsInstalledWithoutDdev(): void
    {
        $this->installDdevCommand();
        $this->assertDirectoryDoesNotExist('.ddev');
    }
}
