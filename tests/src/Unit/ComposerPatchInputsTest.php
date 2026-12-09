<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe\Tests\Unit;

use Lullabot\Drainpipe\ComposerPatchInputs;
use PHPUnit\Framework\TestCase;

class ComposerPatchInputsTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir().'/drainpipe-patches-'.bin2hex(random_bytes(4));
        mkdir($this->project, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->project);
    }

    /**
     * An empty project hashes the same value twice and has nothing to reapply.
     */
    public function testEmptyProjectFingerprintIsStable(): void
    {
        $this->writeJson('composer.json', ['name' => 'example/site']);
        $inputs = new ComposerPatchInputs($this->project);

        $this->assertSame($inputs->fingerprint(), $inputs->fingerprint());
        $this->assertSame([], $inputs->patchedPackageNames());
        $this->assertSame('none', $inputs->reapplyStrategy());
    }

    /**
     * A change to patches.lock.json, including a patch checksum, changes the fingerprint.
     */
    public function testPatchesLockChangeChangesFingerprint(): void
    {
        $this->writeJson('composer.json', [
            'require' => ['cweagans/composer-patches' => '^2'],
        ]);
        $this->writeJson('patches.lock.json', [
            '_hash' => 'aaa',
            'patches' => [
                'drupal/core' => [
                    [
                        'package' => 'drupal/core',
                        'description' => 'Fix it',
                        'url' => 'patches/core.patch',
                        'sha256' => 'abc',
                    ],
                ],
            ],
        ]);
        $this->writeFile('patches/core.patch', "first\n");
        $inputs = new ComposerPatchInputs($this->project);
        $before = $inputs->fingerprint();

        $this->assertSame(['drupal/core'], $inputs->patchedPackageNames());

        $this->writeJson('patches.lock.json', [
            '_hash' => 'bbb',
            'patches' => [
                'drupal/core' => [
                    [
                        'package' => 'drupal/core',
                        'description' => 'Fix it',
                        'url' => 'patches/core.patch',
                        'sha256' => 'def',
                    ],
                ],
            ],
        ]);

        $this->assertNotSame($before, $inputs->fingerprint());
    }

    /**
     * Editing a local patch file changes the fingerprint even when its definition does not.
     */
    public function testLocalPatchContentsAreFingerprinted(): void
    {
        $this->writeJson('composer.json', [
            'extra' => [
                'patches' => [
                    'drupal/token' => [
                        'Local fix' => 'patches/token.patch',
                    ],
                ],
            ],
        ]);
        $this->writeFile('patches/token.patch', "one\n");
        $inputs = new ComposerPatchInputs($this->project);
        $before = $inputs->fingerprint();

        $this->writeFile('patches/token.patch', "two\n");

        $this->assertNotSame($before, $inputs->fingerprint());
    }

    /**
     * extra.patches-file selects the file that is hashed. An unused patches.json does not.
     */
    public function testV1PatchesFileIsFingerprinted(): void
    {
        $this->writeJson('composer.json', [
            'extra' => [
                'patches-file' => 'composer.patches.json',
            ],
        ]);
        $this->writeJson('composer.patches.json', [
            'patches' => [
                'drupal/core' => [
                    'Core fix' => 'https://example.com/core.patch',
                ],
            ],
        ]);
        $this->writeJson('patches.json', [
            'patches' => [
                'other/package' => [
                    'Ignored' => 'https://example.com/other.patch',
                ],
            ],
        ]);
        $inputs = new ComposerPatchInputs($this->project);

        $this->assertSame(['drupal/core'], $inputs->patchedPackageNames());
        $before = $inputs->fingerprint();

        $this->writeJson('patches.json', [
            'patches' => [
                'other/package' => [
                    'Changed but not configured' => 'https://example.com/other.patch',
                ],
            ],
        ]);
        $this->assertSame($before, $inputs->fingerprint());

        $this->writeJson('composer.patches.json', [
            'patches' => [
                'drupal/core' => [
                    'Core fix' => 'https://example.com/core-2.patch',
                ],
            ],
        ]);
        $this->assertNotSame($before, $inputs->fingerprint());
    }

    /**
     * With the plugin required and no patches-file set, patches.json and its local files are hashed.
     */
    public function testDefaultPatchesJsonWhenPluginIsRequired(): void
    {
        $this->writeJson('composer.json', [
            'require' => ['cweagans/composer-patches' => '^2'],
        ]);
        $this->writeJson('patches.json', [
            'patches' => [
                'drupal/core' => [
                    ['description' => 'Expanded', 'url' => 'patches/core.patch'],
                ],
            ],
        ]);
        $this->writeFile('patches/core.patch', "diff\n");
        $inputs = new ComposerPatchInputs($this->project);

        $this->assertSame(['drupal/core'], $inputs->patchedPackageNames());
        $before = $inputs->fingerprint();
        $this->writeFile('patches/core.patch', "diff changed\n");
        $this->assertNotSame($before, $inputs->fingerprint());
    }

    /**
     * COMPOSER=composer-foo.json reads composer-foo-patches.lock.json, not patches.lock.json.
     */
    public function testComposerEnvSelectsAlternateLockFile(): void
    {
        $this->writeJson('composer-foo.json', [
            'require' => ['cweagans/composer-patches' => '^2'],
        ]);
        $this->writeJson('patches.lock.json', ['_hash' => 'default', 'patches' => []]);
        $this->writeJson('composer-foo-patches.lock.json', [
            '_hash' => 'alt',
            'patches' => [
                'drupal/core' => [
                    ['package' => 'drupal/core', 'description' => 'Alt', 'url' => 'https://example.com/a.patch'],
                ],
            ],
        ]);
        $inputs = new ComposerPatchInputs($this->project, 'composer-foo.json');

        $this->assertSame($this->project.'/composer-foo-patches.lock.json', $inputs->lockPath());
        $this->assertSame(['drupal/core'], $inputs->patchedPackageNames());

        $before = $inputs->fingerprint();
        $this->writeJson('patches.lock.json', ['_hash' => 'changed-default', 'patches' => []]);
        $this->assertSame($before, $inputs->fingerprint());
    }

    /**
     * A patches file or local patch path that leaves the project is ignored.
     */
    public function testPatchDefinitionsCannotEscapeTheProject(): void
    {
        $outside = sys_get_temp_dir().'/drainpipe-outside-'.bin2hex(random_bytes(4));
        mkdir($outside);
        file_put_contents($outside.'/outside.json', '{"patches":{"evil/pkg":{"x":"https://example.com/x.patch"}}}');
        file_put_contents($outside.'/outside.patch', "secret\n");
        $this->writeJson('composer.json', [
            'extra' => [
                'patches-file' => '../'.basename($outside).'/outside.json',
                'patches' => [
                    'drupal/core' => [
                        'Escape' => '../'.basename($outside).'/outside.patch',
                    ],
                ],
            ],
        ]);
        $inputs = new ComposerPatchInputs($this->project);

        $this->assertSame(['drupal/core'], $inputs->patchedPackageNames());
        $before = $inputs->fingerprint();
        file_put_contents($outside.'/outside.patch', "changed\n");
        $this->assertSame($before, $inputs->fingerprint());
        $this->removeTree($outside);
    }

    /**
     * Install paths that escape the project, or that are vendor itself, are not returned.
     */
    public function testInstallPathsStayInsideTheProject(): void
    {
        $this->writeJson('composer.json', [
            'extra' => [
                'patches' => [
                    'drupal/token' => ['Fix' => 'patches/token.patch'],
                    'drupal/core' => ['Core' => 'https://example.com/core.patch'],
                    'not/installed' => ['Missing' => 'https://example.com/missing.patch'],
                ],
            ],
        ]);
        mkdir($this->project.'/web/modules/contrib/token', 0777, true);
        mkdir($this->project.'/vendor/composer', 0777, true);
        $this->writeJson('vendor/composer/installed.json', [
            'packages' => [
                [
                    'name' => 'drupal/token',
                    'install-path' => '../../web/modules/contrib/token',
                ],
                [
                    'name' => 'drupal/core',
                    'install-path' => '..',
                ],
                [
                    'name' => 'not/installed',
                    'install-path' => '../../../../../../tmp',
                ],
            ],
        ]);
        $inputs = new ComposerPatchInputs($this->project);

        $this->assertSame(
            [$this->project.'/web/modules/contrib/token'],
            $inputs->installedPackagePaths()
        );
    }

    /**
     * Composer Patches 2.x is detected by RepatchCommand.php and reapplied with repatch.
     */
    public function testStrategyUsesRepatchWhenTheV2CommandExists(): void
    {
        $this->writeJson('composer.json', [
            'extra' => [
                'patches' => [
                    'drupal/core' => ['Fix' => 'https://example.com/core.patch'],
                ],
            ],
        ]);
        $command = $this->project.'/vendor/cweagans/composer-patches/src/Command';
        mkdir($command, 0777, true);
        file_put_contents($command.'/RepatchCommand.php', "<?php\n");
        $inputs = new ComposerPatchInputs($this->project);

        $this->assertSame('repatch', $inputs->reapplyStrategy());
    }

    /**
     * Without the 2.x command, patched packages are removed so the next install applies them.
     */
    public function testStrategyRemovesPackagesOnV1(): void
    {
        $this->writeJson('composer.json', [
            'extra' => [
                'patches' => [
                    'drupal/core' => ['Fix' => 'https://example.com/core.patch'],
                ],
            ],
        ]);
        $inputs = new ComposerPatchInputs($this->project);

        $this->assertSame('remove', $inputs->reapplyStrategy());
    }

    /**
     * Editing extra.patches changes the fingerprint without a lock file.
     */
    public function testExtraPatchesChangeWithoutTouchingTheLockVersion(): void
    {
        $this->writeJson('composer.json', [
            'extra' => [
                'patches' => [
                    'drupal/core' => ['Fix' => 'https://example.com/one.patch'],
                ],
            ],
        ]);
        $inputs = new ComposerPatchInputs($this->project);
        $before = $inputs->fingerprint();

        $this->writeJson('composer.json', [
            'extra' => [
                'patches' => [
                    'drupal/core' => ['Fix' => 'https://example.com/two.patch'],
                ],
            ],
        ]);

        $this->assertNotSame($before, $inputs->fingerprint());
    }

    /**
     * The install script records the same stamp path this class defines.
     */
    public function testStampPathIsWhatTheInstallScriptRecords(): void
    {
        $script = file_get_contents(dirname(__DIR__, 3).'/tasks/composer-install.sh');

        $this->assertIsString($script);
        $this->assertStringContainsString(ComposerPatchInputs::STAMP_PATH, $script);
    }

    /**
     * composer-install.sh --status fails when the stamp, patch inputs, or dev mode disagree.
     */
    public function testStatusCheckFollowsPatchInputsAndDevMode(): void
    {
        $this->writeJson('composer.json', ['name' => 'example/site']);
        $this->writeJson('patches.lock.json', [
            '_hash' => 'one',
            'patches' => [],
        ]);
        mkdir($this->project.'/vendor/composer', 0777, true);
        file_put_contents(
            $this->project.'/vendor/composer/installed.json',
            '{"packages":[],"dev": true}'
        );
        $inputs = new ComposerPatchInputs($this->project);
        file_put_contents(
            $this->project.'/'.ComposerPatchInputs::STAMP_PATH,
            $inputs->fingerprint()."\n"
        );

        $this->assertSame(0, $this->runStatus(['COMPOSER_NO_DEV' => '0']));
        $this->assertSame(0, $this->runStatus(['COMPOSER_NO_DEV' => '']));
        $this->assertSame(1, $this->runStatus(['COMPOSER_NO_DEV' => '1']));

        $this->writeJson('patches.lock.json', [
            '_hash' => 'two',
            'patches' => [],
        ]);
        $this->assertSame(1, $this->runStatus(['COMPOSER_NO_DEV' => '0']));
    }

    /**
     * @param array<string, string> $env
     */
    private function runStatus(array $env): int
    {
        $script = dirname(__DIR__, 3).'/tasks/composer-install.sh';
        $mode = $env['COMPOSER_NO_DEV'] ?? '';
        $command = 'bash '.escapeshellarg($script).' --status '.escapeshellarg($mode);
        $descriptor = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $environment = array_merge(getenv() ?: [], ['COMPOSER' => ''], $env);
        $process = proc_open($command, $descriptor, $pipes, $this->project, $environment);
        $this->assertIsResource($process);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process);
    }

    /**
     * @param array<mixed> $data
     */
    private function writeJson(string $path, array $data): void
    {
        $this->writeFile($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
    }

    private function writeFile(string $path, string $contents): void
    {
        $full = $this->project.'/'.$path;
        $dir = dirname($full);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($full, $contents);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = scandir($path);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $path.'/'.$item;
            if (is_dir($full) && !is_link($full)) {
                $this->removeTree($full);
            } else {
                unlink($full);
            }
        }
        rmdir($path);
    }
}
