<?php

declare(strict_types=1);

namespace Asciito\WordPressVite;

/**
 * The file `vite dev` writes while it runs. It holds the dev server URL.
 */
final class HotFile
{
    /** A dev server URL is short; never read more than this from the file. */
    private const MAX_BYTES = 2048;

    public function __construct(public readonly string $path) {}

    /**
     * URL of the running dev server, without a trailing slash.
     * Null when the file is missing, empty or does not hold a plain http(s) origin.
     */
    public function url(): ?string
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            return null;
        }

        // The dev server deletes the file when it stops; if that happens between
        // the check above and this read, treat it as "not running" instead of warning.
        $contents = @file_get_contents($this->path, false, null, 0, self::MAX_BYTES);

        if ($contents === false) {
            return null;
        }

        return self::origin(trim($contents));
    }

    /**
     * Reduces a URL to "scheme://host[:port]". Null unless it is exactly that:
     * http or https, a host, and no credentials, path, query or fragment.
     */
    public static function origin(string $url): ?string
    {
        if ($url === '' || preg_match('/[\s<>"\'\\\\]/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        if (isset($parts['path']) && $parts['path'] !== '/') {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$parts['host'].$port;
    }
}
