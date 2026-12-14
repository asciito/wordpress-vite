<?php

declare(strict_types=1);

namespace Asciito\WordPressVite;

/**
 * The manifest `vite build` writes: maps each entry to its generated files.
 */
final class Manifest
{
    /** Where Vite writes the manifest, inside the build folder. */
    public const FILE = '.vite/manifest.json';

    /** A manifest is a flat map of small objects; deeper JSON is not one. */
    private const MAX_DEPTH = 16;

    /**
     * Manifests already read in this request, by path.
     *
     * @var array<string, array<string, array{file: string, css: list<string>}>>
     */
    private static array $cache = [];

    /**
     * @param  string  $path  Absolute path of the manifest file.
     */
    public function __construct(public readonly string $path) {}

    /**
     * The manifest of a build folder.
     */
    public static function inDirectory(string $buildDirectory): self
    {
        return new self(rtrim($buildDirectory, '/').'/'.self::FILE);
    }

    /**
     * The generated files of an entry, relative to the build folder.
     * Null when the entry is not in the manifest.
     *
     * @return array{file: string, css: list<string>}|null
     */
    public function chunk(string $entry): ?array
    {
        return $this->chunks()[$entry] ?? null;
    }

    /**
     * Every usable chunk, by entry. Chunks with unsafe paths are left out.
     *
     * @return array<string, array{file: string, css: list<string>}>
     */
    public function chunks(): array
    {
        return self::$cache[$this->path] ??= $this->read();
    }

    /**
     * Forgets the manifests read so far. Useful in tests and long-running processes.
     */
    public static function flush(): void
    {
        self::$cache = [];
    }

    /**
     * @return array<string, array{file: string, css: list<string>}>
     */
    private function read(): array
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            return [];
        }

        $json = file_get_contents($this->path);
        $data = $json === false ? null : json_decode($json, true, self::MAX_DEPTH);

        if (! is_array($data)) {
            return [];
        }

        $chunks = [];

        foreach ($data as $entry => $chunk) {
            $file = is_array($chunk) ? ($chunk['file'] ?? null) : null;

            if (! is_string($entry) || ! is_string($file) || ! Path::isSafeRelative($file)) {
                continue;
            }

            $css = is_array($chunk['css'] ?? null) ? $chunk['css'] : [];

            $chunks[$entry] = [
                'file' => $file,
                'css' => array_values(array_filter(
                    $css,
                    static fn (mixed $path): bool => is_string($path) && Path::isSafeRelative($path),
                )),
            ];
        }

        return $chunks;
    }
}
