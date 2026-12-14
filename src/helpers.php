<?php

declare(strict_types=1);

use Asciito\WordPressVite\Vite;

// A theme and several plugins may each ship this package: the first copy loaded wins.
if (! function_exists('vite')) {
    /**
     * Enqueues Vite entries for the theme or plugin whose file calls this function.
     *
     *     vite(['assets/css/app.css', 'assets/js/app.js']);
     *
     * @param  string|list<string>  $entries  Paths relative to the project, e.g. "assets/js/app.js".
     * @param  string  $buildDirectory  Build folder. Must match `buildDir` in vite.config.
     * @param  string  $hotFile  Hot file, relative to the project or absolute.
     *                           Must match `hotFile` in vite.config.
     */
    function vite(string|array $entries, string $buildDirectory = 'dist', string $hotFile = 'hot'): Vite
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? null;

        return Vite::make($caller)
            ->useBuildDirectory($buildDirectory)
            ->useHotFile($hotFile)
            ->register($entries);
    }
}
