<?php

declare(strict_types=1);

use Asciito\WordPressVite\Vite;

it('returns the Vite instance, so it can be queried', function () {
    $vite = ($this->fixture('themes/acme-theme/inc/enqueue.php')['helper'])('assets/css/app.css');

    expect($vite)->toBeInstanceOf(Vite::class)
        ->and($vite->isRunningHot())->toBeFalse();
});

it('falls back to the active theme when called from outside a theme or plugin', function () {
    // This test file is not under wp-content, so the project is the active theme.
    vite('assets/css/app.css');

    expect($this->styles())->toHaveKey('vite-acme-theme-assets-css-app-css');
});

it('falls back to the active theme for a plugin with no folder of its own', function () {
    $vite = ($this->fixture('plugins/single-file.php'))();

    expect($vite->project()->name())->toBe('acme-theme');
});

it('can be extended', function () {
    $custom = new class(Vite::make()->project()) extends Vite
    {
        protected string $buildDirectory = 'dist';

        protected function allowsHot(): bool
        {
            return false;
        }
    };

    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');

    expect($custom->isRunningHot())->toBeFalse()
        ->and($custom::make())->toBeInstanceOf($custom::class);
});
