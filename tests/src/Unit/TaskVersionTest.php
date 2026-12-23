<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe\Tests\Unit;

use Composer\Config;
use Composer\IO\NullIO;
use Lullabot\Drainpipe\ScaffoldInstallerPlugin;
use Lullabot\Drainpipe\TaskVersion;
use PHPUnit\Framework\TestCase;

class TaskVersionTest extends TestCase
{
    /**
     * @dataProvider versionProvider
     */
    public function testFromExtra(array $extra, ?string $expected, bool $invalid): void
    {
        $this->assertSame($expected, TaskVersion::fromExtra($extra));
        $this->assertSame($invalid, TaskVersion::isInvalid($extra));
    }

    public static function versionProvider(): array
    {
        $version = fn ($value) => ['drainpipe' => ['task' => ['version' => $value]]];
        return [
            'not set' => [[], null, false],
            'other drainpipe settings' => [['drainpipe' => ['tugboat' => []]], null, false],
            'without prefix' => [$version('3.48.0'), 'v3.48.0', false],
            'with prefix' => [$version('v3.48.0'), 'v3.48.0', false],
            'constraint' => [$version('^3.48'), null, true],
            'latest' => [$version('latest'), null, true],
            'empty' => [$version(''), null, true],
            'number' => [$version(3.48), null, true],
            'trailing newline' => [$version("3.48.0\n"), null, true],
            'shell syntax' => [$version('3.48.0; id'), null, true],
        ];
    }

    /**
     * @dataProvider ddevProvider
     */
    public function testDdevTaskfile(array $extra, ?string $expected): void
    {
        $root = dirname(__DIR__, 3);
        $originalCwd = getcwd();
        $tmpDir = sys_get_temp_dir() . '/drainpipe-task-version-' . bin2hex(random_bytes(4));
        mkdir("$tmpDir/.ddev/web-build", 0777, true);
        mkdir("$tmpDir/vendor/lullabot", 0777, true);
        symlink($root, "$tmpDir/vendor/lullabot/drainpipe");
        file_put_contents("$tmpDir/.ddev/config.yaml", "name: test\n");
        // A file from a previous install is replaced.
        file_put_contents("$tmpDir/.ddev/web-build/taskfile", "v1.0.0\n");

        $config = new Config(false, $tmpDir);
        $plugin = new ScaffoldInstallerPlugin();
        foreach (['io' => new NullIO(), 'config' => $config, 'extra' => $extra] as $name => $value) {
            $property = new \ReflectionProperty(ScaffoldInstallerPlugin::class, $name);
            $property->setAccessible(true);
            $property->setValue($plugin, $value);
        }

        try {
            chdir($tmpDir);
            $method = new \ReflectionMethod(ScaffoldInstallerPlugin::class, 'installDdevCommand');
            $method->setAccessible(true);
            $method->invoke($plugin);
            $this->assertSame(
                $expected ?? file_get_contents("$root/.taskfile"),
                file_get_contents("$tmpDir/.ddev/web-build/taskfile")
            );
        } finally {
            chdir($originalCwd);
            exec('rm -rf ' . escapeshellarg($tmpDir));
        }
    }

    public static function ddevProvider(): array
    {
        return [
            'default' => [[], null],
            'project version' => [['drainpipe' => ['task' => ['version' => '3.40.1']]], "v3.40.1\n"],
            'invalid version' => [['drainpipe' => ['task' => ['version' => 'latest']]], null],
        ];
    }
}
