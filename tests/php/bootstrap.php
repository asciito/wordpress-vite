<?php

declare(strict_types=1);

/**
 * Boots a real WordPress inside the test process: no web server and no MySQL.
 *
 * - Core comes from Composer (roots/wordpress-no-content).
 * - The database is a throwaway SQLite file, through the db.php drop-in of the fixtures.
 * - wp-content is tests/php/fixtures/wp-content: one theme, one plugin, one must-use plugin.
 */
$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$database = sys_get_temp_dir().'/wordpress-vite-tests-'.getmypid();

if (! is_dir($database)) {
    mkdir($database, 0700, true);
}

// Throw the database away when the tests end.
register_shutdown_function(static function () use ($database): void {
    foreach (glob($database.'/{,.}[!.]*', GLOB_BRACE) ?: [] as $file) {
        @unlink($file);
    }

    @rmdir($database);
});

define('ABSPATH', $root.'/vendor/roots/wordpress-no-content/');
define('WP_CONTENT_DIR', __DIR__.'/fixtures/wp-content');
define('WP_CONTENT_URL', 'http://example.test/wp-content');
define('WP_HOME', 'http://example.test');
define('WP_SITEURL', 'http://example.test');
define('WP_DEFAULT_THEME', 'acme-theme');

define('DB_DIR', $database);
define('DB_FILE', 'wordpress.sqlite');
define('DB_NAME', 'wordpress');
define('DB_USER', '');
define('DB_PASSWORD', '');
define('DB_HOST', '');
define('DB_CHARSET', 'utf8');
define('DB_COLLATE', '');

// Off while WordPress boots: core and the SQLite drop-in still raise deprecation notices
// on the newest PHP. Our own code runs with every error reported (see the last line).
define('WP_DEBUG', false);
define('DISABLE_WP_CRON', true);
define('WP_INSTALLING', true);

// Lets a test change the environment type and the development mode between calls:
// without it, WordPress reads them once and keeps the first answer.
define('WP_RUN_CORE_TESTS', true);

$table_prefix = 'wp_';

$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['SERVER_NAME'] = 'example.test';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';

/**
 * The installer sends a welcome email. Tests send nothing.
 */
function wp_mail(): bool
{
    return true;
}

require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';

wp_install('WordPress Vite Tests', 'admin', 'admin@example.test', true, '', 'password');

error_reporting(E_ALL);
