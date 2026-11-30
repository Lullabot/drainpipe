<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe\Tests\Unit;

use Lullabot\Drainpipe\ProtectedWebPaths;
use PHPUnit\Framework\TestCase;

class ProtectedWebPathsTest extends TestCase
{
    private const HTACCESS = "#\n# Apache/PHP/Drupal settings:\n#\n\n<IfModule mod_rewrite.c>\n  RewriteEngine on\n</IfModule>\n";

    public function testApplyPrependsBlock(): void
    {
        $result = ProtectedWebPaths::applyToHtaccess(self::HTACCESS);

        $this->assertStringStartsWith(ProtectedWebPaths::HTACCESS_BEGIN, $result);
        $this->assertStringEndsWith(self::HTACCESS, $result);
        $this->assertStringContainsString('RewriteRule ^(core/)?(install|update)\.php(/|$) - [F]', $result);
    }

    public function testApplyIsIdempotent(): void
    {
        $once = ProtectedWebPaths::applyToHtaccess(self::HTACCESS);
        $twice = ProtectedWebPaths::applyToHtaccess($once);

        $this->assertSame($once, $twice);
        $this->assertSame(1, substr_count($twice, ProtectedWebPaths::HTACCESS_BEGIN));
    }

    public function testApplyReplacesOutdatedBlock(): void
    {
        $outdated = ProtectedWebPaths::HTACCESS_BEGIN . "\n# old rules\n" . ProtectedWebPaths::HTACCESS_END . "\n\n" . self::HTACCESS;

        $this->assertSame(
            ProtectedWebPaths::applyToHtaccess(self::HTACCESS),
            ProtectedWebPaths::applyToHtaccess($outdated)
        );
    }

    public function testRemoveRestoresOriginal(): void
    {
        $applied = ProtectedWebPaths::applyToHtaccess(self::HTACCESS);

        $this->assertSame(self::HTACCESS, ProtectedWebPaths::removeFromHtaccess($applied));
        $this->assertSame(self::HTACCESS, ProtectedWebPaths::removeFromHtaccess(self::HTACCESS));
    }

    /**
     * @dataProvider rewritePatternProvider
     */
    public function testRewritePattern(string $path, bool $blocked): void
    {
        // Use the pattern from the generated block. Per-directory RewriteRule
        // patterns match the path without the leading slash.
        $this->assertSame(1, preg_match('/RewriteRule (\S+) - \[F\]/', ProtectedWebPaths::htaccessBlock(), $matches));
        $pattern = '#' . $matches[1] . '#';
        $this->assertSame($blocked, (bool) preg_match($pattern, ltrim($path, '/')));
    }

    public static function rewritePatternProvider(): array
    {
        return [
            ['/core/install.php', true],
            ['/install.php', true],
            ['/update.php', true],
            ['/update.php/selection', true],
            ['/core/install.php/', true],
            ['/index.php', false],
            ['/modules/contrib/foo/update.php', false],
            ['/update.phpx', false],
            ['/node/update.php', false],
        ];
    }

    public function testMissingPantheonPaths(): void
    {
        $this->assertSame(ProtectedWebPaths::PATHS, ProtectedWebPaths::missingPantheonPaths([], []));
        $this->assertSame(['/install.php', '/update.php'], ProtectedWebPaths::missingPantheonPaths([], [
            'protected_web_paths' => ['/core/install.php', '/private'],
        ]));
        $this->assertSame([], ProtectedWebPaths::missingPantheonPaths([], [
            'protected_web_paths' => ProtectedWebPaths::PATHS,
        ]));
        // Paths split across pantheon.upstream.yml and pantheon.yml.
        $this->assertSame([], ProtectedWebPaths::missingPantheonPaths(
            ['protected_web_paths' => ['/core/install.php', '/install.php']],
            ['protected_web_paths' => ['/update.php']],
        ));
        // All paths in pantheon.upstream.yml only.
        $this->assertSame([], ProtectedWebPaths::missingPantheonPaths(
            ['protected_web_paths' => ProtectedWebPaths::PATHS],
            [],
        ));
    }

    public function testMissingPantheonPathsHonorsOverride(): void
    {
        // protected_web_paths_override discards the upstream's paths.
        $this->assertSame(['/core/install.php', '/install.php'], ProtectedWebPaths::missingPantheonPaths(
            ['protected_web_paths' => ['/core/install.php', '/install.php']],
            ['protected_web_paths_override' => true, 'protected_web_paths' => ['/update.php']],
        ));
        $this->assertSame([], ProtectedWebPaths::missingPantheonPaths(
            [],
            ['protected_web_paths_override' => true, 'protected_web_paths' => ProtectedWebPaths::PATHS],
        ));
        // Only a literal true enables the override.
        $this->assertSame([], ProtectedWebPaths::missingPantheonPaths(
            ['protected_web_paths' => ProtectedWebPaths::PATHS],
            ['protected_web_paths_override' => false],
        ));
    }

    public function testPantheonOverridesUpstream(): void
    {
        $this->assertTrue(ProtectedWebPaths::pantheonOverridesUpstream(['protected_web_paths_override' => true]));
        $this->assertFalse(ProtectedWebPaths::pantheonOverridesUpstream(['protected_web_paths_override' => false]));
        $this->assertFalse(ProtectedWebPaths::pantheonOverridesUpstream([]));
    }
}
