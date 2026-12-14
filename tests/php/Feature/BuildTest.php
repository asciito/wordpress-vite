<?php

declare(strict_types=1);

use Asciito\WordPressVite\Vite;

beforeEach(function () {
    $this->theme = $this->fixture('themes/acme-theme/inc/enqueue.php');
    $this->plugin = $this->fixture('plugins/acme-shop/inc/enqueue.php');
    $this->muPlugin = $this->fixture('mu-plugins/acme-tools/enqueue.php');
});

it('enqueues a stylesheet of the theme from the build', function () {
    ($this->theme['helper'])('assets/css/app.css');

    expect($this->styles())->toBe([
        'vite-acme-theme-assets-css-app-css' => 'http://example.test/wp-content/themes/acme-theme/dist/assets/app-B1x2y3z4.css',
    ])->and($this->modules())->toBe([]);
});

it('enqueues a script as a module, with the CSS Vite extracted from it', function () {
    ($this->theme['helper'])('assets/js/app.js');

    expect($this->modules())->toBe([
        'vite-acme-theme-assets-js-app-js' => 'http://example.test/wp-content/themes/acme-theme/dist/assets/app-C5d6e7f8.js',
    ])->and($this->styles())->toBe([
        'vite-acme-theme-assets-js-app-js-0' => 'http://example.test/wp-content/themes/acme-theme/dist/assets/app-D9g0h1i2.css',
        'vite-acme-theme-assets-js-app-js-1' => 'http://example.test/wp-content/themes/acme-theme/dist/assets/vendor-E3j4k5l6.css',
    ]);
});

it('enqueues several entries at once', function () {
    ($this->theme['helper'])(['assets/css/app.css', 'assets/js/app.js']);

    expect($this->styles())->toHaveCount(3)
        ->and($this->modules())->toHaveCount(1);
});

it('uses the plugin that calls it, with its own build folder', function () {
    ($this->plugin['helper'])('assets/js/app.js', 'build');

    expect($this->modules())->toBe([
        'vite-acme-shop-assets-js-app-js' => 'http://example.test/wp-content/plugins/acme-shop/build/assets/app-F7m8n9o0.js',
    ]);
});

it('uses the must-use plugin that calls it', function () {
    ($this->muPlugin['helper'])('assets/js/app.js');

    expect($this->modules())->toBe([
        'vite-acme-tools-assets-js-app-js' => 'http://example.test/wp-content/mu-plugins/acme-tools/dist/assets/app-G1p2q3r4.js',
    ]);
});

it('keeps a theme and a plugin with the same entry apart', function () {
    ($this->theme['helper'])('assets/js/app.js');
    ($this->plugin['helper'])('assets/js/app.js', 'build');

    expect(array_keys($this->modules()))->toBe([
        'vite-acme-theme-assets-js-app-js',
        'vite-acme-shop-assets-js-app-js',
    ]);
});

it('finds the project from the file that calls Vite::make()', function () {
    expect(($this->plugin['make'])()->project()->name())->toBe('acme-shop')
        ->and(($this->theme['make'])()->project()->name())->toBe('acme-theme');
});

it('accepts an explicit project folder', function () {
    Vite::make($this->content('plugins/acme-shop'))
        ->useBuildDirectory('build')
        ->register('assets/js/app.js');

    expect($this->modules())->toHaveKey('vite-acme-shop-assets-js-app-js');
});

it('lets the handle prefix be changed', function () {
    ($this->theme['make'])()->useHandlePrefix('Front End')->register('assets/css/app.css');

    expect($this->styles())->toHaveKey('vite-front-end-assets-css-app-css');
});

it('warns and enqueues nothing for an entry that is not in the manifest', function () {
    ($this->theme['helper'])('assets/js/missing.js');

    expect($this->modules())->toBe([])
        ->and($this->styles())->toBe([])
        ->and($this->warnings)->toHaveCount(1)
        ->and($this->warnings[0])->toContain('assets/js/missing.js');
});

it('rejects entries that are not paths inside the project', function (mixed $entry) {
    ($this->theme['helper'])([$entry, 'assets/css/app.css']);

    expect($this->styles())->toHaveCount(1)
        ->and($this->modules())->toBe([])
        ->and($this->warnings)->toHaveCount(1);
})->with([
    'parent folder' => '../../../wp-config.php',
    'absolute path' => '/etc/passwd',
    'url' => 'https://evil.example/x.js',
    'javascript scheme' => 'javascript:alert(1)',
    'empty' => '',
    'not a string' => 42,
]);

it('rejects a build directory outside the project', function () {
    ($this->theme['make'])()->useBuildDirectory('../../plugins/acme-shop/build')->register('assets/css/app.css');

    // The default "dist" is kept, so the theme's own manifest is used.
    expect($this->styles())->toBe([
        'vite-acme-theme-assets-css-app-css' => 'http://example.test/wp-content/themes/acme-theme/dist/assets/app-B1x2y3z4.css',
    ])->and($this->warnings)->toHaveCount(1);
});

it('gives the URL of an entry without enqueueing it', function () {
    $vite = ($this->theme['make'])();

    expect($vite->assetUrl('assets/css/app.css'))->toBe('http://example.test/wp-content/themes/acme-theme/dist/assets/app-B1x2y3z4.css')
        ->and($vite->assetUrl('assets/js/missing.js'))->toBeNull()
        ->and($vite->assetUrl('../wp-config.php'))->toBeNull()
        ->and($this->styles())->toBe([]);
});

it('lets a filter change where an entry is loaded from', function () {
    add_filter('wordpress_vite/asset_url', fn (string $url, string $entry, $project) => str_replace(
        'http://example.test/wp-content',
        'https://cdn.example.test/'.$project->name(),
        $url,
    ), 10, 3);

    ($this->theme['helper'])('assets/css/app.css');

    expect($this->styles())->toBe([
        'vite-acme-theme-assets-css-app-css' => 'https://cdn.example.test/acme-theme/themes/acme-theme/dist/assets/app-B1x2y3z4.css',
    ]);
});

it('drops an asset whose filtered URL is not safe', function () {
    add_filter('wordpress_vite/asset_url', fn () => 'javascript:alert(1)');

    ($this->theme['helper'])(['assets/css/app.css', 'assets/js/app.js']);

    expect($this->styles())->toHaveCount(2) // Only the CSS extracted from app.js, which has its own URLs.
        ->and($this->modules())->toBe([]);
});

it('lets a filter change the handle', function () {
    add_filter('wordpress_vite/handle', fn (string $handle, string $entry) => 'acme-'.basename($entry, '.css'), 10, 2);

    ($this->theme['helper'])('assets/css/app.css');

    expect($this->styles())->toHaveKey('acme-app');
});

it('prints the tags WordPress would send to the browser', function () {
    ($this->theme['helper'])(['assets/css/app.css', 'assets/js/app.js']);

    ob_start();
    wp_print_styles();
    $html = ob_get_clean().$this->scriptModulesHtml();

    expect($html)
        ->toContain("href='http://example.test/wp-content/themes/acme-theme/dist/assets/app-B1x2y3z4.css'")
        ->toContain('src="http://example.test/wp-content/themes/acme-theme/dist/assets/app-C5d6e7f8.js"')
        ->toContain('type="module"')
        ->not->toContain('?ver='); // Vite already hashes the file names.
});
