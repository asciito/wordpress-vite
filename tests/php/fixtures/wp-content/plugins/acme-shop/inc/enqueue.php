<?php

declare(strict_types=1);

// Fixture: calls vite() and Vite::make() from a plugin file, the way a real plugin does.

use Asciito\WordPressVite\Vite;

return [
    'helper' => static fn (string|array $entries, mixed ...$arguments): Vite => vite($entries, ...$arguments),
    'make' => static fn (): Vite => Vite::make(),
];
