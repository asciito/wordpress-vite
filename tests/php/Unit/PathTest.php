<?php

declare(strict_types=1);

use Asciito\WordPressVite\Path;

it('accepts paths that stay inside the folder', function (string $path) {
    expect(Path::isSafeRelative($path))->toBeTrue();
})->with([
    'assets/js/app.js',
    'app.css',
    'blocks/hero/style.css',
    'assets/app-B1x2.y3z4.css',
    'assets/..hidden/app.js',
]);

it('rejects paths that could leave the folder or point elsewhere', function (string $path) {
    expect(Path::isSafeRelative($path))->toBeFalse();
})->with([
    'empty' => '',
    'parent folder' => '../wp-config.php',
    'parent folder in the middle' => 'assets/../../wp-config.php',
    'absolute' => '/etc/passwd',
    'url' => 'https://evil.example/x.js',
    'protocol relative' => '//evil.example/x.js',
    'javascript scheme' => 'javascript:alert(1)',
    'data scheme' => 'data:text/javascript,alert(1)',
    'windows drive' => 'C:\\Windows\\x.js',
    'backslash' => 'assets\\..\\x.js',
    'null byte' => "assets/app.js\0.css",
]);

it('knows absolute paths', function () {
    expect(Path::isAbsolute('/var/www/hot'))->toBeTrue()
        ->and(Path::isAbsolute('C:/www/hot'))->toBeTrue()
        ->and(Path::isAbsolute('C:\\www\\hot'))->toBeTrue()
        ->and(Path::isAbsolute('storage/hot'))->toBeFalse()
        ->and(Path::isAbsolute('hot'))->toBeFalse();
});

it('normalizes separators and trailing slashes', function () {
    expect(Path::normalize('C:\\www\\theme\\'))->toBe('C:/www/theme')
        ->and(Path::normalize('/var/www/theme/'))->toBe('/var/www/theme')
        ->and(Path::normalize('/'))->toBe('/');
});
