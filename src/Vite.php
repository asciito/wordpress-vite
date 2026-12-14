<?php

declare(strict_types=1);

namespace Asciito\WordPressVite;

/**
 * Loads the Vite assets of a theme or plugin in WordPress.
 *
 *     Vite::make()->register(['assets/css/app.css', 'assets/js/app.js']);
 *
 * - While `vite dev` runs, a hot file exists and the assets come from the dev server.
 * - Otherwise, the assets come from the build, listed in its manifest.
 */
class Vite
{
    /** Build folder, relative to the project. Must match `buildDir` in vite.config. */
    protected string $buildDirectory = 'dist';

    /** Hot file, relative to the project or absolute. Must match `hotFile` in vite.config. */
    protected string $hotFile = 'hot';

    /** Prefix of the asset handles. Null means the project's folder name. */
    protected ?string $handlePrefix = null;

    final public function __construct(protected Project $project) {}

    /**
     * Starts the configuration for a project.
     *
     * @param  string|null  $path  A folder is the project itself. A file gives the theme
     *                             or plugin it belongs to. Null means the file that
     *                             called this method.
     */
    public static function make(?string $path = null): static
    {
        $path ??= debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? null;

        return new static(match (true) {
            $path === null => Project::activeTheme(),
            is_dir($path) => Project::fromDirectory($path),
            default => Project::fromFile($path),
        });
    }

    /**
     * Sets the build folder, relative to the project. Default: "dist".
     */
    public function useBuildDirectory(string $directory): static
    {
        $directory = trim($directory, '/');

        if (! Path::isSafeRelative($directory)) {
            $this->warn(__METHOD__, "The build directory \"$directory\" must be a path inside the project.");

            return $this;
        }

        $this->buildDirectory = $directory;

        return $this;
    }

    /**
     * Sets the hot file, relative to the project or absolute. Default: "hot".
     */
    public function useHotFile(string $path): static
    {
        $this->hotFile = $path;

        return $this;
    }

    /**
     * Sets the prefix of the asset handles. Default: the project's folder name.
     */
    public function useHandlePrefix(string $prefix): static
    {
        $this->handlePrefix = $prefix;

        return $this;
    }

    /**
     * Enqueues one or more entries: stylesheets and JavaScript modules.
     *
     * @param  string|list<string>  $entries  Paths relative to the project, e.g. "assets/js/app.js".
     */
    public function register(string|array $entries): static
    {
        $devServerUrl = $this->devServerUrl();

        foreach ((array) $entries as $entry) {
            if (! is_string($entry) || ! Path::isSafeRelative($entry)) {
                $this->warn(__METHOD__, 'A Vite entry must be a path inside the project, e.g. "assets/js/app.js".');

                continue;
            }

            if ($devServerUrl !== null) {
                $this->registerFromDevServer($entry, $devServerUrl);
            } else {
                $this->registerFromBuild($entry);
            }
        }

        return $this;
    }

    /**
     * Whether the assets are being served by the dev server.
     */
    public function isRunningHot(): bool
    {
        return $this->devServerUrl() !== null;
    }

    /**
     * URL of the running dev server, without a trailing slash. Null when it is
     * not running, or when this site is not allowed to use it.
     */
    public function devServerUrl(): ?string
    {
        $url = $this->allowsHot()
            ? (new HotFile($this->project->path($this->hotFile)))->url()
            : null;

        /**
         * Filters the dev server URL of a project. Return null to use the build.
         *
         * @param  string|null  $url  E.g. "https://blog.localhost:5173", or null.
         * @param  Project  $project  The theme or plugin.
         */
        $url = apply_filters('wordpress_vite/dev_server_url', $url, $this->project);

        return is_string($url) ? HotFile::origin($url) : null;
    }

    /**
     * Public URL of an entry: on the dev server while it runs, in the build otherwise.
     * Null when the entry is not valid or not in the manifest.
     */
    public function assetUrl(string $entry): ?string
    {
        if (! Path::isSafeRelative($entry)) {
            return null;
        }

        $devServerUrl = $this->devServerUrl();

        if ($devServerUrl !== null) {
            return $this->filterAssetUrl("$devServerUrl/$entry", $entry);
        }

        $chunk = $this->manifest()->chunk($entry);

        return $chunk === null ? null : $this->filterAssetUrl($this->buildUrl($chunk['file']), $entry);
    }

    /**
     * WordPress handle of an entry, prefixed so that two projects never collide,
     * e.g. "assets/js/app.js" in the "shop" plugin gives "vite-shop-assets-js-app-js".
     */
    public function handle(string $entry): string
    {
        $handle = 'vite-'.sanitize_title(($this->handlePrefix ?? $this->project->name()).'-'.$entry);

        /**
         * Filters the handle an entry is enqueued with.
         *
         * @param  string  $handle  The default handle.
         * @param  string  $entry  The entry, e.g. "assets/js/app.js" ("client" is the Vite client).
         * @param  Project  $project  The theme or plugin.
         */
        $filtered = apply_filters('wordpress_vite/handle', $handle, $entry, $this->project);

        return is_string($filtered) && $filtered !== '' ? $filtered : $handle;
    }

    /**
     * The theme or plugin these assets belong to.
     */
    public function project(): Project
    {
        return $this->project;
    }

    /**
     * Whether this site may load assets from a dev server.
     *
     * Not on a production site: a hot file left on the server must not make
     * visitors load scripts from another machine.
     */
    protected function allowsHot(): bool
    {
        $allowed = wp_get_environment_type() !== 'production' || wp_get_development_mode() !== '';

        /**
         * Filters whether a project may load its assets from a dev server.
         *
         * @param  bool  $allowed  True outside production, or when WP_DEVELOPMENT_MODE is set.
         * @param  Project  $project  The theme or plugin.
         */
        return (bool) apply_filters('wordpress_vite/allow_hot', $allowed, $this->project);
    }

    /**
     * Enqueues an entry from the dev server, with the Vite client that enables HMR.
     */
    protected function registerFromDevServer(string $entry, string $devServerUrl): void
    {
        // One client per project: each project has its own dev server.
        // WordPress prints a handle only once, no matter how many entries ask for it.
        wp_enqueue_script_module($this->handle('client'), esc_url_raw("$devServerUrl/@vite/client"), [], null);

        $this->enqueue($this->handle($entry), $this->filterAssetUrl("$devServerUrl/$entry", $entry));
    }

    /**
     * Enqueues an entry from the build, plus the CSS files Vite extracted from it.
     */
    protected function registerFromBuild(string $entry): void
    {
        $chunk = $this->manifest()->chunk($entry);

        if ($chunk === null) {
            $this->warn(__METHOD__, "Vite entry \"$entry\" is not in the manifest. Build the assets first.");

            return;
        }

        $handle = $this->handle($entry);

        $this->enqueue($handle, $this->filterAssetUrl($this->buildUrl($chunk['file']), $entry));

        // CSS imported from JavaScript is written to separate files.
        foreach ($chunk['css'] as $index => $file) {
            wp_enqueue_style("$handle-$index", esc_url_raw($this->buildUrl($file)), [], null);
        }
    }

    /**
     * Enqueues a stylesheet or a JavaScript module, depending on the file extension.
     *
     * The version is null because Vite already adds a hash to the built file names.
     */
    protected function enqueue(string $handle, string $url): void
    {
        $url = esc_url_raw($url);

        if ($url === '') {
            return;
        }

        if ($this->isStylesheet($url)) {
            wp_enqueue_style($handle, $url, [], null);
        } else {
            wp_enqueue_script_module($handle, $url, [], null);
        }
    }

    protected function isStylesheet(string $path): bool
    {
        return preg_match('/\.(css|scss|sass|less|styl|stylus|pcss|postcss)$/', (string) parse_url($path, PHP_URL_PATH)) === 1;
    }

    protected function manifest(): Manifest
    {
        return Manifest::inDirectory($this->project->path($this->buildDirectory));
    }

    /**
     * Public URL of a file in the build folder.
     */
    protected function buildUrl(string $file): string
    {
        return $this->project->url.'/'.$this->buildDirectory.'/'.$file;
    }

    protected function filterAssetUrl(string $url, string $entry): string
    {
        /**
         * Filters the URL an entry is loaded from, e.g. to serve the build from a CDN.
         *
         * @param  string  $url  The default URL.
         * @param  string  $entry  The entry, e.g. "assets/js/app.js".
         * @param  Project  $project  The theme or plugin.
         */
        $filtered = apply_filters('wordpress_vite/asset_url', $url, $entry, $this->project);

        return is_string($filtered) ? $filtered : $url;
    }

    /**
     * Reports a developer mistake. WordPress only shows it when WP_DEBUG is on.
     */
    protected function warn(string $method, string $message): void
    {
        /**
         * Fires when an entry or a setting is rejected, e.g. to log it.
         *
         * @param  string  $message  What went wrong.
         * @param  Project  $project  The theme or plugin.
         */
        do_action('wordpress_vite/warning', $message, $this->project);

        wp_trigger_error($method, $message);
    }
}
