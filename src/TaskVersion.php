<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe;

/**
 * Reads the Task version a project sets in its composer.json.
 */
class TaskVersion
{
    /**
     * Returns the version set in extra.drainpipe.task.version.
     *
     * The value ends up in shell commands and generated scripts, so only exact
     * versions are accepted.
     *
     * @param array $extra The root package's extra configuration.
     *
     * @return string|null
     *   The version with a "v" prefix, as in Task's release tags, or NULL if it
     *   is not set or not valid.
     */
    public static function fromExtra(array $extra): ?string
    {
        $version = $extra['drainpipe']['task']['version'] ?? null;
        if (!is_string($version) || !preg_match('/^v?(\d+\.\d+\.\d+)$/D', $version, $matches)) {
            return null;
        }

        return 'v' . $matches[1];
    }

    /**
     * Returns true if a version is set but cannot be used.
     *
     * @param array $extra The root package's extra configuration.
     */
    public static function isInvalid(array $extra): bool
    {
        return isset($extra['drainpipe']['task']['version']) && self::fromExtra($extra) === null;
    }
}
