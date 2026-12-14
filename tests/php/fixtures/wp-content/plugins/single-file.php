<?php

declare(strict_types=1);
/**
 * Plugin Name: Single File
 * Description: Fixture: a plugin with no folder of its own.
 */

use Asciito\WordPressVite\Vite;

return static fn (): Vite => Vite::make();
