<?php

declare(strict_types=1);

use Asciito\WordPressVite\Manifest;

it('reads the chunks of a build folder', function () {
    $manifest = Manifest::inDirectory($this->content('themes/acme-theme/dist'));

    expect($manifest->chunk('assets/css/app.css'))->toBe([
        'file' => 'assets/app-B1x2y3z4.css',
        'css' => [],
    ])->and($manifest->chunk('assets/js/app.js'))->toBe([
        'file' => 'assets/app-C5d6e7f8.js',
        'css' => ['assets/app-D9g0h1i2.css', 'assets/vendor-E3j4k5l6.css'],
    ]);
});

it('gives null for an entry that is not in the manifest', function () {
    $manifest = Manifest::inDirectory($this->content('themes/acme-theme/dist'));

    expect($manifest->chunk('assets/js/missing.js'))->toBeNull();
});

it('is empty when the file is missing or is not JSON', function () {
    $fixtures = dirname(__DIR__).'/fixtures/manifests';

    expect((new Manifest($fixtures.'/nope.json'))->chunks())->toBe([])
        ->and((new Manifest($fixtures.'/broken.json'))->chunks())->toBe([]);
});

it('leaves out chunks and CSS files with unsafe paths', function () {
    $manifest = new Manifest(dirname(__DIR__).'/fixtures/manifests/unsafe.json');

    expect($manifest->chunks())->toBe([
        'assets/js/ok.js' => [
            'file' => 'assets/ok-1234.js',
            'css' => ['assets/ok-1234.css'],
        ],
    ]);
});

it('reads each manifest once, until flushed', function () {
    $path = $this->write(sys_get_temp_dir().'/wordpress-vite-manifest.json', '{"a.js":{"file":"a-1.js"}}');
    $manifest = new Manifest($path);

    expect($manifest->chunk('a.js')['file'])->toBe('a-1.js');

    file_put_contents($path, '{"a.js":{"file":"a-2.js"}}');

    expect($manifest->chunk('a.js')['file'])->toBe('a-1.js');

    Manifest::flush();

    expect($manifest->chunk('a.js')['file'])->toBe('a-2.js');
});
