<?php

declare(strict_types=1);

beforeEach(function () {
    $this->theme = $this->fixture('themes/acme-theme/inc/enqueue.php');
    $this->plugin = $this->fixture('plugins/acme-shop/inc/enqueue.php');
});

it('loads the entries and the Vite client from the dev server', function () {
    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');

    ($this->theme['helper'])(['assets/css/app.css', 'assets/js/app.js']);

    expect($this->modules())->toBe([
        'vite-acme-theme-client' => 'https://blog.localhost:5173/@vite/client',
        'vite-acme-theme-assets-js-app-js' => 'https://blog.localhost:5173/assets/js/app.js',
    ])->and($this->styles())->toBe([
        'vite-acme-theme-assets-css-app-css' => 'https://blog.localhost:5173/assets/css/app.css',
    ]);
});

it('does not need the entry to be in the manifest', function () {
    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');

    ($this->theme['helper'])('assets/js/new-file.ts');

    expect($this->modules())->toHaveKey('vite-acme-theme-assets-js-new-file-ts')
        ->and($this->warnings)->toBe([]);
});

it('gives each project its own dev server and client', function () {
    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');
    $this->write('plugins/acme-shop/hot', 'https://blog.localhost:5174');

    ($this->theme['helper'])('assets/js/app.js');
    ($this->plugin['helper'])('assets/js/app.js', 'build');

    expect($this->modules())->toBe([
        'vite-acme-theme-client' => 'https://blog.localhost:5173/@vite/client',
        'vite-acme-theme-assets-js-app-js' => 'https://blog.localhost:5173/assets/js/app.js',
        'vite-acme-shop-client' => 'https://blog.localhost:5174/@vite/client',
        'vite-acme-shop-assets-js-app-js' => 'https://blog.localhost:5174/assets/js/app.js',
    ]);
});

it('only affects the project that has the hot file', function () {
    $this->write('plugins/acme-shop/hot', 'https://blog.localhost:5174');

    ($this->theme['helper'])('assets/css/app.css');

    expect($this->styles()['vite-acme-theme-assets-css-app-css'])->toContain('/dist/assets/app-B1x2y3z4.css');
});

it('reads a hot file from another place in the project', function () {
    $this->write('themes/acme-theme/storage/hot', 'https://blog.localhost:5173');

    ($this->theme['helper'])('assets/css/app.css', 'dist', 'storage/hot');

    expect($this->styles()['vite-acme-theme-assets-css-app-css'])->toBe('https://blog.localhost:5173/assets/css/app.css');
});

it('reads a hot file from an absolute path', function () {
    $path = $this->write(sys_get_temp_dir().'/wordpress-vite-hot', 'https://blog.localhost:5173');

    $vite = ($this->theme['make'])()->useHotFile($path);

    expect($vite->isRunningHot())->toBeTrue()
        ->and($vite->devServerUrl())->toBe('https://blog.localhost:5173')
        ->and($vite->assetUrl('assets/js/app.js'))->toBe('https://blog.localhost:5173/assets/js/app.js');
});

it('ignores the hot file on a production site', function () {
    $this->useEnvironment('production');
    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');

    ($this->theme['helper'])('assets/css/app.css');

    expect(($this->theme['make'])()->isRunningHot())->toBeFalse()
        ->and($this->styles()['vite-acme-theme-assets-css-app-css'])->toContain('/dist/assets/app-B1x2y3z4.css')
        ->and($this->modules())->toBe([]);
});

it('uses the hot file in production when WP_DEVELOPMENT_MODE is set', function () {
    $this->useEnvironment('production');
    $this->useDevelopmentMode('theme');
    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');

    expect(($this->theme['make'])()->isRunningHot())->toBeTrue();
});

it('lets a filter allow or forbid the dev server', function () {
    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');

    add_filter('wordpress_vite/allow_hot', '__return_false');
    expect(($this->theme['make'])()->isRunningHot())->toBeFalse();

    remove_all_filters('wordpress_vite/allow_hot');
    $this->useEnvironment('production');
    add_filter('wordpress_vite/allow_hot', '__return_true');
    expect(($this->theme['make'])()->isRunningHot())->toBeTrue();
});

it('falls back to the build when the hot file does not hold a plain origin', function (string $contents) {
    $this->write('themes/acme-theme/hot', $contents);

    ($this->theme['helper'])(['assets/css/app.css', 'assets/js/app.js']);

    expect(($this->theme['make'])()->isRunningHot())->toBeFalse()
        ->and($this->modules())->toBe([
            'vite-acme-theme-assets-js-app-js' => 'http://example.test/wp-content/themes/acme-theme/dist/assets/app-C5d6e7f8.js',
        ]);
})->with([
    'javascript scheme' => 'javascript:alert(1)',
    'markup' => '"><script src="https://evil.example/x.js"></script>',
    'credentials' => 'https://user:pass@evil.example',
    'path' => 'https://evil.example/payload',
    'garbage' => 'not a url',
    'empty' => '',
]);

it('lets a filter set the dev server URL, and validates it too', function () {
    add_filter('wordpress_vite/dev_server_url', fn () => 'https://vite.example.test:9000/');
    expect(($this->theme['make'])()->devServerUrl())->toBe('https://vite.example.test:9000');

    remove_all_filters('wordpress_vite/dev_server_url');
    add_filter('wordpress_vite/dev_server_url', fn () => 'javascript:alert(1)');
    expect(($this->theme['make'])()->devServerUrl())->toBeNull();
});

it('lets a filter turn the dev server off for one project', function () {
    $this->write('themes/acme-theme/hot', 'https://blog.localhost:5173');
    $this->write('plugins/acme-shop/hot', 'https://blog.localhost:5174');

    add_filter('wordpress_vite/dev_server_url', fn (?string $url, $project) => $project->name() === 'acme-shop' ? null : $url, 10, 2);

    expect(($this->theme['make'])()->isRunningHot())->toBeTrue()
        ->and(($this->plugin['make'])()->isRunningHot())->toBeFalse();
});
