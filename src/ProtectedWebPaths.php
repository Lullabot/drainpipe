<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe;

/**
 * Blocks web access to Drupal's installer and update scripts.
 *
 * @see https://www.drupal.org/docs/administering-a-drupal-site/security-in-drupal/securing-the-installer-installphp
 * @see https://github.com/Lullabot/drainpipe/issues/1392
 */
final class ProtectedWebPaths
{
    /**
     * Paths blocked from web access, relative to the Drupal web root.
     */
    public const PATHS = [
        '/core/install.php',
        '/install.php',
        '/update.php',
    ];

    public const HTACCESS_BEGIN = '# BEGIN Drainpipe protected web paths';

    public const HTACCESS_END = '# END Drainpipe protected web paths';

    /**
     * Returns the .htaccess block that denies the protected paths.
     *
     * <Location> is not allowed in .htaccess files, so mod_rewrite is used.
     * The rule also matches path info (e.g. /update.php/selection) so the
     * update.php batch and selection pages are blocked as well.
     */
    public static function htaccessBlock(): string
    {
        return implode("\n", [
            self::HTACCESS_BEGIN,
            '# Managed by lullabot/drainpipe. Deny web access to the Drupal installer',
            '# and update.php. Run database updates with `drush updatedb` instead.',
            '# Opt out with extra.drainpipe.protected-web-paths: false.',
            '<IfModule mod_rewrite.c>',
            '  RewriteEngine on',
            '  RewriteRule ^(core/)?(install|update)\.php(/|$) - [F]',
            '</IfModule>',
            self::HTACCESS_END,
        ]) . "\n";
    }

    /**
     * Adds or refreshes the protected paths block in .htaccess contents.
     *
     * The block is prepended so it runs before Drupal's front controller
     * rewrite, which would otherwise route /install.php to index.php.
     */
    public static function applyToHtaccess(string $contents): string
    {
        $contents = self::removeFromHtaccess($contents);
        return self::htaccessBlock() . "\n" . $contents;
    }

    /**
     * Removes the protected paths block from .htaccess contents, if present.
     */
    public static function removeFromHtaccess(string $contents): string
    {
        $pattern = '/' . preg_quote(self::HTACCESS_BEGIN, '/') . '.*?' . preg_quote(self::HTACCESS_END, '/') . '\n*/s';
        return (string) preg_replace($pattern, '', $contents);
    }

    /**
     * Returns protected paths missing from parsed Pantheon YAML files.
     *
     * Pantheon protects the union of the protected_web_paths in
     * pantheon.upstream.yml and pantheon.yml, unless pantheon.yml sets
     * protected_web_paths_override: true, in which case only the site's own
     * paths apply.
     *
     * @see https://docs.pantheon.io/pantheon-yml#protected-web-paths
     *
     * @param array<mixed> $upstreamYml Parsed pantheon.upstream.yml, or [].
     * @param array<mixed> $siteYml Parsed pantheon.yml, or [].
     *
     * @return string[]
     */
    public static function missingPantheonPaths(array $upstreamYml, array $siteYml): array
    {
        $sources = self::pantheonOverridesUpstream($siteYml) ? [$siteYml] : [$upstreamYml, $siteYml];
        $configured = [];
        foreach ($sources as $pantheonYml) {
            $paths = $pantheonYml['protected_web_paths'] ?? [];
            if (is_array($paths)) {
                $configured = array_merge($configured, $paths);
            }
        }
        return array_values(array_diff(self::PATHS, $configured));
    }

    /**
     * Returns true if pantheon.yml replaces the upstream's protected paths.
     *
     * @param array<mixed> $siteYml Parsed pantheon.yml.
     */
    public static function pantheonOverridesUpstream(array $siteYml): bool
    {
        return ($siteYml['protected_web_paths_override'] ?? false) === true;
    }
}
