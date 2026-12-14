<?php

declare(strict_types=1);

use Asciito\WordPressVite\HotFile;

it('reads the dev server URL', function () {
    $path = $this->write('themes/acme-theme/hot', "https://blog.localhost:5173\n");

    expect((new HotFile($path))->url())->toBe('https://blog.localhost:5173');
});

it('drops a trailing slash', function () {
    $path = $this->write('themes/acme-theme/hot', 'http://localhost:5173/');

    expect((new HotFile($path))->url())->toBe('http://localhost:5173');
});

it('gives null when the file is missing, empty or a folder', function () {
    expect((new HotFile($this->content('themes/acme-theme/hot')))->url())->toBeNull()
        ->and((new HotFile($this->write('themes/acme-theme/hot', "  \n")))->url())->toBeNull()
        ->and((new HotFile($this->content('themes/acme-theme')))->url())->toBeNull();
});

it('accepts plain http and https origins', function (string $url, string $origin) {
    expect(HotFile::origin($url))->toBe($origin);
})->with([
    ['http://localhost:5173', 'http://localhost:5173'],
    ['https://blog.localhost:15176', 'https://blog.localhost:15176'],
    ['HTTPS://Blog.Test', 'https://Blog.Test'],
    ['http://127.0.0.1:3000/', 'http://127.0.0.1:3000'],
    ['http://[::1]:5173', 'http://[::1]:5173'],
]);

it('rejects anything that is not a plain origin', function (string $url) {
    expect(HotFile::origin($url))->toBeNull();
})->with([
    'empty' => '',
    'no scheme' => 'localhost:5173',
    'protocol relative' => '//localhost:5173',
    'javascript scheme' => 'javascript:alert(1)',
    'data scheme' => 'data:text/html,<script>alert(1)</script>',
    'file scheme' => 'file:///etc/passwd',
    'ftp scheme' => 'ftp://localhost',
    'credentials' => 'https://user:pass@localhost:5173',
    'path' => 'https://localhost:5173/evil',
    'query' => 'https://localhost:5173?x=1',
    'fragment' => 'https://localhost:5173#x',
    'quote' => 'https://localhost:5173"><script>',
    'space' => 'https://local host:5173',
    'two lines' => "https://localhost:5173\nhttps://evil.example",
]);

it('never reads more than a short URL from the file', function () {
    $path = $this->write('themes/acme-theme/hot', 'https://localhost:5173/'.str_repeat('a', 5000));

    expect((new HotFile($path))->url())->toBeNull();
});
