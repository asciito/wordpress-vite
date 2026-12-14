<?php

declare(strict_types=1);

namespace Asciito\WordPressVite;

/**
 * Path checks shared by the package.
 *
 * @internal
 */
final class Path
{
    /**
     * Whether a path is relative and stays inside the folder it is joined to.
     *
     * Rejects absolute paths, URLs, backslashes, null bytes and ".." segments,
     * so a value read from a file can never point outside the project.
     */
    public static function isSafeRelative(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            return false;
        }

        if (str_starts_with($path, '/') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $path) === 1) {
            return false;
        }

        return ! in_array('..', explode('/', $path), true);
    }

    /**
     * Whether a path is absolute, on Unix ("/var/www") or Windows ("C:/www").
     */
    public static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('#^[a-z]:[\\\\/]#i', $path) === 1;
    }

    /**
     * Forward slashes only, and no trailing slash.
     */
    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        return $path === '/' ? $path : rtrim($path, '/');
    }
}
