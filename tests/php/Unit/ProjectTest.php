<?php

declare(strict_types=1);

use Asciito\WordPressVite\Project;

it('finds the theme a file belongs to', function () {
    $project = Project::fromFile($this->content('themes/acme-theme/inc/enqueue.php'));

    expect($project->directory)->toBe($this->content('themes/acme-theme'))
        ->and($project->url)->toBe('http://example.test/wp-content/themes/acme-theme')
        ->and($project->name())->toBe('acme-theme');
});

it('finds the plugin a file belongs to', function () {
    $project = Project::fromFile($this->content('plugins/acme-shop/inc/enqueue.php'));

    expect($project->directory)->toBe($this->content('plugins/acme-shop'))
        ->and($project->url)->toBe('http://example.test/wp-content/plugins/acme-shop')
        ->and($project->name())->toBe('acme-shop');
});

it('finds the must-use plugin a file belongs to', function () {
    $project = Project::fromFile($this->content('mu-plugins/acme-tools/enqueue.php'));

    expect($project->directory)->toBe($this->content('mu-plugins/acme-tools'))
        ->and($project->url)->toBe('http://example.test/wp-content/mu-plugins/acme-tools');
});

it('falls back to the active theme', function (string $file) {
    expect(Project::fromFile($file)->directory)->toBe($this->content('themes/acme-theme'));
})->with([
    'a file outside WordPress' => '/somewhere/else/file.php',
    'a single-file plugin' => fn () => $this->content('plugins/single-file.php'),
    'a plugin folder that does not exist' => fn () => $this->content('plugins/ghost/ghost.php'),
]);

it('uses an exact folder, even a nested one', function () {
    $project = Project::fromDirectory($this->content('plugins/acme-shop/inc/'));

    expect($project->directory)->toBe($this->content('plugins/acme-shop/inc'))
        ->and($project->url)->toBe('http://example.test/wp-content/plugins/acme-shop/inc');
});

it('gives a URL to any folder under wp-content', function () {
    expect(Project::fromDirectory($this->content('uploads/app'))->url)
        ->toBe('http://example.test/wp-content/uploads/app');
});

it('falls back to the active theme for a folder outside WordPress', function () {
    expect(Project::fromDirectory('/somewhere/else')->directory)->toBe($this->content('themes/acme-theme'));
});

it('joins relative paths and keeps absolute ones', function () {
    $project = Project::activeTheme();

    expect($project->path('hot'))->toBe($this->content('themes/acme-theme/hot'))
        ->and($project->path('/var/run/hot'))->toBe('/var/run/hot');
});
