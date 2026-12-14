<?php

declare(strict_types=1);

namespace Asciito\WordPressVite;

/**
 * The theme or plugin that owns a set of Vite assets: its folder holds
 * vite.config, the hot file and the build.
 */
final class Project
{
    public readonly string $directory;

    public readonly string $url;

    /**
     * @param  string  $directory  Absolute path of the project folder.
     * @param  string  $url  Public URL of that folder.
     */
    public function __construct(string $directory, string $url)
    {
        $this->directory = Path::normalize($directory);
        $this->url = rtrim($url, '/');
    }

    /**
     * The project a PHP file belongs to: the first folder under the plugins,
     * must-use plugins or themes folder. Any other file gives the active theme.
     *
     * E.g. "/…/wp-content/plugins/shop/inc/assets.php" gives "/…/wp-content/plugins/shop".
     */
    public static function fromFile(string $file): self
    {
        $file = Path::normalize($file);

        foreach ([WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root()] as $root) {
            $root = Path::normalize($root).'/';

            if (! str_starts_with($file, $root)) {
                continue;
            }

            $folder = strtok(substr($file, strlen($root)), '/');

            // A file directly in the root (plugins/hello.php) has no folder of its own.
            if ($folder !== false && is_dir($root.$folder)) {
                return self::fromDirectory($root.$folder);
            }
        }

        return self::activeTheme();
    }

    /**
     * The project in an exact folder. Its URL is worked out from the WordPress
     * folder that contains it.
     */
    public static function fromDirectory(string $directory): self
    {
        $directory = Path::normalize($directory);

        foreach (self::roots() as $root => $url) {
            $root = Path::normalize($root);

            if ($directory === $root || str_starts_with($directory, $root.'/')) {
                return new self($directory, rtrim($url, '/').substr($directory, strlen($root)));
            }
        }

        // Outside WordPress there is no public URL to give: fall back to the active theme.
        return self::activeTheme();
    }

    /**
     * The active theme (the child theme, when one is in use).
     */
    public static function activeTheme(): self
    {
        return new self(get_stylesheet_directory(), get_stylesheet_directory_uri());
    }

    /**
     * Folder name, e.g. "shop". Used to prefix the asset handles.
     */
    public function name(): string
    {
        return basename($this->directory);
    }

    /**
     * Absolute path of a file inside the project. An absolute path is returned as is.
     */
    public function path(string $path): string
    {
        return Path::isAbsolute($path) ? $path : $this->directory.'/'.$path;
    }

    /**
     * WordPress folders that have a public URL, most specific first.
     *
     * @return array<string, string> Folder path => URL.
     */
    private static function roots(): array
    {
        return [
            get_theme_root() => get_theme_root_uri(),
            WP_PLUGIN_DIR => plugins_url(),
            // plugins_url() answers with the must-use URL for a file in that folder.
            WPMU_PLUGIN_DIR => plugins_url('', WPMU_PLUGIN_DIR.'/index.php'),
            WP_CONTENT_DIR => content_url(),
        ];
    }
}
