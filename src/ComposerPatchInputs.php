<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe;

/**
 * Patch inputs that can change an installed package without a version bump.
 *
 * Composer decides a package is already installed by comparing composer.lock
 * with vendor/composer/installed.json. A new or edited patch for that same
 * version does not show up there. Both majors of cweagans/composer-patches
 * apply a patch only while the package is being installed, so drupal:composer
 * fingerprints these inputs and, when they change, installs the patched
 * packages again.
 *
 * Composer Patches 2.x records the resolved set, including each patch's
 * sha256, in patches.lock.json. Until that file exists, and for all of 1.x,
 * the inputs are extra.patches, the external patches file, and local patch
 * files those definitions point at. Remote patch URLs are hashed as text.
 * 1.x does not checksum the downloaded file, so a change at the same URL is
 * not visible from the repository.
 *
 * @see https://github.com/Lullabot/drainpipe/issues/1416
 * @see https://docs.cweagans.net/composer-patches/usage/defining-patches/
 */
final class ComposerPatchInputs
{
    /**
     * Fingerprint written after a successful install, relative to the project root.
     *
     * tasks/composer-install.sh compares this with fingerprint() on the next
     * run. It lives under vendor/composer, which Composer does not delete
     * during install, so an inherited vendor directory (a pulled checkout, a
     * CI cache, a preview cloned from a base build) still remembers which
     * patches were applied.
     */
    public const STAMP_PATH = 'vendor/composer/.drainpipe-patch-fingerprint';

    private string $projectRoot;

    /**
     * Composer file name or path, relative to the project root or absolute.
     *
     * fromProject() sets this from the COMPOSER environment variable, which
     * also changes the patches lock filename. See lockPath().
     */
    private string $composerFile;

    public function __construct(string $projectRoot, string $composerFile = 'composer.json')
    {
        $this->projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $this->composerFile = str_replace('\\', '/', $composerFile);
    }

    /**
     * Build inputs for $projectRoot, using COMPOSER when it selects another file.
     *
     * An empty COMPOSER is the same as leaving it unset: Composer itself
     * falls back to composer.json, and so does this.
     */
    public static function fromProject(string $projectRoot): self
    {
        $composerFile = getenv('COMPOSER');
        if (!is_string($composerFile) || $composerFile === '') {
            $composerFile = 'composer.json';
        }

        return new self($projectRoot, $composerFile);
    }

    /**
     * Stable hash of every patch input that can change an install.
     *
     * composer.json is already a Task source, but most edits to it are not
     * patch edits. Only extra.patches is included here, so a dependency
     * change reinstalls through composer install without also reapplying
     * every patched package. The external patches file and the lock file
     * are hashed in full because they have no other role.
     *
     * Local patch files are hashed separately from the definition that points
     * at them. The path in the JSON can stay the same while the file bytes
     * change. A missing file is left out, so creating it later changes the
     * hash. Remote URLs are covered by the definition text that contains them.
     *
     * Parts are sorted and length-prefixed so key order in the JSON and
     * concatenation boundaries cannot produce the same hash for different
     * inputs. Labels are project-relative, so the hash does not change when
     * the checkout moves to another directory.
     */
    public function fingerprint(): string
    {
        $parts = [];

        // 2.x applies whatever is in this file once it exists, including the
        // sha256 of each patch. Hashing the whole file covers a relock.
        $lockPath = $this->lockPath();
        if ($lockPath !== null && is_file($lockPath)) {
            $parts[$this->label($lockPath)] = $this->read($lockPath);
        }

        // Present even when the value is an empty object, so removing the
        // last patch still changes the hash.
        $composer = $this->composerDocument();
        $extra = is_array($composer['extra'] ?? null) ? $composer['extra'] : [];
        if (array_key_exists('patches', $extra)) {
            $parts['composer:extra.patches'] = $this->encode($extra['patches']);
        }

        foreach ($this->definitionPaths() as $path) {
            if (is_file($path)) {
                $parts[$this->label($path)] = $this->read($path);
            }
        }

        foreach ($this->localPatchFiles() as $path) {
            if (is_file($path)) {
                $parts[$this->label($path)] = $this->read($path);
            }
        }

        ksort($parts);
        $blob = '';
        foreach ($parts as $label => $contents) {
            $blob .= $label."\n".strlen($contents)."\n".$contents."\n";
        }

        return hash('sha256', $blob);
    }

    /**
     * How to install patched packages again after the fingerprint changes.
     *
     * Returns "repatch", "remove", or "none". The caller runs composer
     * install either way. This only says what has to happen first so that
     * packages already present at the locked version get their new patches.
     *
     * 2.x is detected from the patches-repatch command class rather than
     * from the version string. That command deletes each patched package
     * through Composer's installer and installs it again from the lock.
     * 1.x has no equivalent, so the caller deletes the install paths from
     * installedPackagePaths() and runs composer install again.
     *
     * "none" means nothing in the project declares a patched package, so a
     * fingerprint change (a stamp appearing, an empty patches file) must
     * not delete or reinstall anything.
     */
    public function reapplyStrategy(): string
    {
        if ($this->patchedPackageNames() === []) {
            return 'none';
        }

        // Shipped by cweagans/composer-patches 2.x only.
        $repatch = $this->projectRoot.'/vendor/cweagans/composer-patches/src/Command/RepatchCommand.php';
        if (is_file($repatch)) {
            return 'repatch';
        }

        return 'remove';
    }

    /**
     * Installed directories of packages that have patches, as absolute paths.
     *
     * installed.json records install-path relative to vendor/composer, and
     * Drupal installers place packages outside vendor (web/core,
     * web/modules/contrib, and so on). The ".." segments in those paths are
     * resolved lexically, without realpath(), so a symlink is removed as the
     * link inside the project. Following it would delete the target of a
     * path repository.
     *
     * Paths that escape the project, or that are vendor itself, are dropped.
     * A bad or unusual install-path must not clear the Composer metadata
     * this class reads.
     *
     * @return list<string>
     */
    public function installedPackagePaths(): array
    {
        $wanted = array_fill_keys($this->patchedPackageNames(), true);
        $installed = $this->readJsonFile($this->projectRoot.'/vendor/composer/installed.json');
        if ($installed === null || $wanted === []) {
            return [];
        }

        $packages = $installed['packages'] ?? [];
        if (!is_array($packages)) {
            return [];
        }

        // Composer stores install-path relative to this directory.
        $composerDir = $this->projectRoot.'/vendor/composer';
        $paths = [];
        foreach ($packages as $package) {
            if (!is_array($package)) {
                continue;
            }
            $name = $package['name'] ?? null;
            $installPath = $package['install-path'] ?? null;
            if (!is_string($name) || !isset($wanted[$name]) || !is_string($installPath) || $installPath === '') {
                continue;
            }
            $full = $this->lexical($composerDir.'/'.$installPath);
            if (!$this->isSafeInstallPath($full) || (!is_dir($full) && !is_link($full))) {
                continue;
            }
            $paths[] = $full;
        }

        $paths = array_values(array_unique($paths));
        sort($paths);

        return $paths;
    }

    /**
     * Package names that have at least one patch definition.
     *
     * Names come from extra.patches, each external patches file, and the
     * lock file. The same package is often listed in more than one of those.
     *
     * @return list<string>
     */
    public function patchedPackageNames(): array
    {
        $packages = [];
        $urls = [];
        $this->collectPatchReferences($packages, $urls);
        $packages = array_values(array_unique($packages));
        sort($packages);

        return $packages;
    }

    /**
     * Absolute path of the patches lock file, whether or not it exists.
     *
     * Matches cweagans\Composer\Plugin\Patches::getPatchesLockFilePath():
     * patches.lock.json beside composer.json, and
     * {basename}-patches.lock.json when COMPOSER selects another file.
     * COMPOSER=composer-foo.json therefore uses composer-foo-patches.lock.json,
     * not composer-patches.lock.json. 1.x never writes this file.
     */
    public function lockPath(): ?string
    {
        $composerPath = $this->composerPath();
        if ($composerPath === null) {
            return null;
        }

        $base = pathinfo($composerPath, PATHINFO_FILENAME);
        // "composer" is the special case. Any other basename is prefixed.
        $name = $base === 'composer' ? 'patches.lock.json' : $base.'-patches.lock.json';

        return dirname($composerPath).'/'.$name;
    }

    /**
     * Local patch files referenced by any definition or by the lock.
     *
     * The returned paths may not exist yet. Callers that hash contents skip
     * missing files; the reference itself still lives in the definition, so
     * adding the file changes the fingerprint once it is readable.
     *
     * @return list<string>
     */
    private function localPatchFiles(): array
    {
        $packages = [];
        $urls = [];
        $this->collectPatchReferences($packages, $urls);

        $files = [];
        foreach ($urls as $url) {
            $path = $this->localPatchFile($url);
            if ($path !== null) {
                $files[] = $path;
            }
        }

        $files = array_values(array_unique($files));
        sort($files);

        return $files;
    }

    /**
     * Gather package names and patch URLs from every place a patch is declared.
     *
     * All three sources are read, not just the one the installed plugin would
     * apply. A 2.x project can have both a lock file and the definition that
     * produced it, and a 1.x project can split patches between extra.patches
     * and an external file.
     *
     * @param list<string> $packages
     * @param list<string> $urls
     */
    private function collectPatchReferences(array &$packages, array &$urls): void
    {
        $composer = $this->composerDocument();
        $extra = is_array($composer['extra'] ?? null) ? $composer['extra'] : [];
        if (isset($extra['patches'])) {
            $this->collectPatches($extra['patches'], null, $packages, $urls);
        }

        foreach ($this->definitionPaths() as $path) {
            $document = $this->readJsonFile($path);
            if ($document !== null) {
                $this->collectPatches($this->patchMap($document), null, $packages, $urls);
            }
        }

        $lockPath = $this->lockPath();
        if ($lockPath !== null) {
            $lock = $this->readJsonFile($lockPath);
            if ($lock !== null) {
                $this->collectPatches($this->patchMap($lock), null, $packages, $urls);
            }
        }
    }

    /**
     * Walk one patch map in either shape Composer Patches accepts.
     *
     * Compact, keyed by package name, then by description:
     *   {"drupal/core": {"Description": "patches/core.patch"}}
     *
     * Expanded, still keyed by package name, with a list of objects:
     *   {"drupal/core": [{"description": "...", "url": "patches/core.patch"}]}
     *
     * The lock file uses the expanded shape and also stores "package" on
     * each object. $package is the name inherited from the parent key when
     * the object itself does not repeat it. A string value is a compact URL.
     * A list item (integer key) keeps the package name from above. Any other
     * object is a nested package map, and its key is the package name.
     *
     * @param list<string> $packages
     * @param list<string> $urls
     */
    private function collectPatches(mixed $node, ?string $package, array &$packages, array &$urls): void
    {
        if (!is_array($node)) {
            return;
        }

        // Expanded patch object. Stop here so "description" and "extra" are
        // not treated as further package names.
        if (isset($node['url']) && is_string($node['url'])) {
            $urls[] = $node['url'];
            $name = $node['package'] ?? $package;
            if (is_string($name) && $name !== '') {
                $packages[] = $name;
            }

            return;
        }

        foreach ($node as $key => $value) {
            if (is_int($key)) {
                $this->collectPatches($value, $package, $packages, $urls);
                continue;
            }
            if (!is_string($key)) {
                continue;
            }
            if (is_string($value)) {
                // Compact entry: the key is the description, not the package.
                $urls[] = $value;
                if ($package !== null && $package !== '') {
                    $packages[] = $package;
                }
                continue;
            }
            $this->collectPatches($value, $package ?? $key, $packages, $urls);
        }
    }

    /**
     * Return the package-name map inside a patches file or lock file.
     *
     * Both wrap the map: {"patches": {"drupal/core": ...}, "_hash": "..."}.
     * Passing the whole document to collectPatches() would treat "_hash" and
     * the "patches" key itself as package names. A document that is already
     * the map is returned as-is.
     *
     * @param array<mixed> $document
     *
     * @return array<mixed>
     */
    private function patchMap(array $document): array
    {
        if (isset($document['patches']) && is_array($document['patches'])) {
            return $document['patches'];
        }

        return $document;
    }

    /**
     * External patch-definition files, not the lock and not extra.patches.
     *
     * 1.x reads extra.patches-file (often composer.patches.json). There is
     * no default path. 2.x reads extra.composer-patches.patches-file and
     * defaults to patches.json. When a project sets either key, only those
     * files are used, so an unused patches.json sitting next to a configured
     * file does not force a reinstall.
     *
     * The default patches.json is included only when the project actually
     * uses Composer Patches. See projectUsesPatches().
     *
     * @return list<string>
     */
    private function definitionPaths(): array
    {
        $paths = [];
        $composer = $this->composerDocument();
        $extra = is_array($composer['extra'] ?? null) ? $composer['extra'] : [];

        // 1.x configuration key, at extra.patches-file.
        if (is_string($extra['patches-file'] ?? null) && $extra['patches-file'] !== '') {
            $resolved = $this->resolveProjectPath($extra['patches-file']);
            if ($resolved !== null) {
                $paths[] = $resolved;
            }
        }

        // 2.x configuration key, nested under extra.composer-patches.
        $plugin = $extra['composer-patches'] ?? null;
        if (is_array($plugin) && is_string($plugin['patches-file'] ?? null) && $plugin['patches-file'] !== '') {
            $resolved = $this->resolveProjectPath($plugin['patches-file']);
            if ($resolved !== null) {
                $paths[] = $resolved;
            }
        }

        // 2.x reads patches.json when no other patches file is configured.
        if ($paths === [] && $this->projectUsesPatches()) {
            $default = $this->projectRoot.'/patches.json';
            if (is_file($default)) {
                $paths[] = $default;
            }
        }

        $paths = array_values(array_unique($paths));
        sort($paths);

        return $paths;
    }

    /**
     * Whether this project is using Composer Patches at all.
     *
     * Gates the default patches.json file. A project that happens to have a
     * patches.json for some other tool, and that does not require the
     * plugin, have a lock file, or define extra.patches, is left alone.
     */
    private function projectUsesPatches(): bool
    {
        $lockPath = $this->lockPath();
        if ($lockPath !== null && is_file($lockPath)) {
            return true;
        }

        $composer = $this->composerDocument();
        foreach (['require', 'require-dev'] as $section) {
            $requires = $composer[$section] ?? null;
            if (is_array($requires) && array_key_exists('cweagans/composer-patches', $requires)) {
                return true;
            }
        }

        $extra = is_array($composer['extra'] ?? null) ? $composer['extra'] : [];

        return isset($extra['patches']) && $extra['patches'] !== [];
    }

    /**
     * Resolve a patch URL to a file inside the project, or null.
     *
     * Anything with a scheme (https, http, and other URI schemes) is remote.
     * Its contents are not downloaded. A relative path is resolved from the
     * project root, which is how Composer Patches resolves it, and is
     * rejected when it would leave the project.
     */
    private function localPatchFile(string $url): ?string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) === 1) {
            return null;
        }

        return $this->resolveProjectPath($url);
    }

    private function composerPath(): ?string
    {
        return $this->resolveProjectPath($this->composerFile);
    }

    /**
     * @return array<mixed>
     */
    private function composerDocument(): array
    {
        $path = $this->composerPath();
        if ($path === null) {
            return [];
        }

        return $this->readJsonFile($path) ?? [];
    }

    /**
     * Normalize a path and reject anything outside the project.
     *
     * Patch definitions are project-controlled, but an entry such as
     * "../secrets" would otherwise be read into the fingerprint or, for an
     * install path, deleted. The project root itself is also rejected so a
     * path of ".." cannot match the whole checkout.
     */
    private function resolveProjectPath(string $path): ?string
    {
        $path = str_replace('\\', '/', $path);
        if (str_starts_with($path, '/')) {
            $resolved = $this->lexical($path);
        } else {
            $resolved = $this->lexical($this->projectRoot.'/'.$path);
        }

        if ($resolved === $this->projectRoot || !$this->isInside($resolved, $this->projectRoot)) {
            return null;
        }

        return $resolved;
    }

    /**
     * Whether $path is a package directory this class may ask the caller to delete.
     *
     * vendor, vendor/bin, and vendor/composer hold installed.json and the
     * patch fingerprint. Deleting those would remove the record of what is
     * installed. A package path such as vendor/drupal/token is still allowed.
     */
    private function isSafeInstallPath(string $path): bool
    {
        if (!$this->isInside($path, $this->projectRoot)) {
            return false;
        }

        $forbidden = [
            $this->projectRoot.'/vendor',
            $this->projectRoot.'/vendor/bin',
            $this->projectRoot.'/vendor/composer',
        ];

        return !in_array($path, $forbidden, true);
    }

    private function isInside(string $path, string $root): bool
    {
        return str_starts_with($path, rtrim($root, '/').'/');
    }

    /**
     * Resolve "." and ".." without touching the filesystem.
     *
     * realpath() would follow symlinks. Install paths and patch paths are
     * resolved here so later deletes and reads use the path inside the
     * project, not the directory a symlink points at.
     */
    private function lexical(string $path): string
    {
        $absolute = str_starts_with($path, '/');
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        $resolved = '/'.implode('/', $parts);
        if (!$absolute && $resolved === '/') {
            return '.';
        }

        return $resolved;
    }

    /**
     * Project-relative label for a fingerprint part.
     *
     * An absolute path would change the hash when the project is checked out
     * in another directory, and would make the stamp from one machine useless
     * on another.
     */
    private function label(string $path): string
    {
        $root = $this->projectRoot.'/';
        if (str_starts_with($path, $root)) {
            return substr($path, strlen($root));
        }

        return $path;
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException(sprintf('Unable to read %s', $path));
        }

        return $contents;
    }

    /**
     * @return array<mixed>|null
     */
    private function readJsonFile(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        try {
            $data = json_decode($this->read($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(sprintf('Invalid JSON in %s', $path), 0, $e);
        }

        if (!is_array($data)) {
            throw new \RuntimeException(sprintf('Expected a JSON object in %s', $path));
        }

        return $data;
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
