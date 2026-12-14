<?php

declare(strict_types=1);

namespace Asciito\WordPressVite\Tests;

use Asciito\WordPressVite\Manifest;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Every hook the package fires. */
    private const FILTERS = [
        'wordpress_vite/allow_hot',
        'wordpress_vite/dev_server_url',
        'wordpress_vite/asset_url',
        'wordpress_vite/handle',
        'wordpress_vite/warning',
    ];

    /** @var list<string> Files and folders a test created, deleted when it ends. */
    private array $temporaryFiles = [];

    /** @var list<string> Warnings the package raised during the test. */
    public array $warnings = [];

    protected function setUp(): void
    {
        parent::setUp();

        // A fresh WordPress queue for every test.
        unset($GLOBALS['wp_styles'], $GLOBALS['wp_script_modules']);

        Manifest::flush();
        $this->useEnvironment('local');

        add_action('wordpress_vite/warning', function (string $message): void {
            $this->warnings[] = $message;
        });
    }

    protected function tearDown(): void
    {
        // Newest first, so a folder is emptied before it is removed.
        foreach (array_reverse($this->temporaryFiles) as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }

        foreach (self::FILTERS as $hook) {
            remove_all_filters($hook);
        }

        unset($GLOBALS['_wp_tests_development_mode']);

        parent::tearDown();
    }

    /**
     * Sets what wp_get_environment_type() answers: local, development, staging or production.
     */
    public function useEnvironment(string $type): void
    {
        putenv("WP_ENVIRONMENT_TYPE=$type");
    }

    /**
     * Sets what wp_get_development_mode() answers: "", "theme", "plugin", "core" or "all".
     */
    public function useDevelopmentMode(string $mode): void
    {
        $GLOBALS['_wp_tests_development_mode'] = $mode;
    }

    /**
     * Absolute path of a file in the fixture wp-content folder.
     */
    public function content(string $path = ''): string
    {
        return rtrim(WP_CONTENT_DIR.'/'.$path, '/');
    }

    /**
     * Writes a file for the length of the test, e.g. a hot file.
     *
     * @param  string  $path  Absolute, or relative to the fixture wp-content folder.
     */
    public function write(string $path, string $contents): string
    {
        $path = str_starts_with($path, '/') ? $path : $this->content($path);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path));
            $this->temporaryFiles[] = dirname($path);
        }

        if (! is_file($path)) {
            $this->temporaryFiles[] = $path;
        }

        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * The closures of a fixture file, which call vite() from inside a theme or plugin.
     */
    public function fixture(string $path): mixed
    {
        return require $this->content($path);
    }

    /**
     * Stylesheets WordPress would print.
     *
     * @return array<string, string> Handle => URL.
     */
    public function styles(): array
    {
        $styles = [];

        foreach (wp_styles()->queue as $handle) {
            $styles[$handle] = (string) wp_styles()->registered[$handle]->src;
        }

        return $styles;
    }

    /**
     * JavaScript modules WordPress would print, read from the real HTML.
     *
     * @return array<string, string> Handle => URL.
     */
    public function modules(): array
    {
        // Read with WordPress' own HTML parser: the attribute order changes between versions.
        $tags = new \WP_HTML_Tag_Processor($this->scriptModulesHtml());
        $modules = [];

        while ($tags->next_tag('script')) {
            if ($tags->get_attribute('type') === 'module' && is_string($tags->get_attribute('src'))) {
                $handle = preg_replace('/-js-module$/', '', (string) $tags->get_attribute('id'));
                $modules[(string) $handle] = $tags->get_attribute('src');
            }
        }

        return $modules;
    }

    /**
     * The HTML WordPress prints for the enqueued JavaScript modules.
     */
    public function scriptModulesHtml(): string
    {
        ob_start();

        // WordPress 6.9 split the output between the head and the footer.
        if (method_exists(wp_script_modules(), 'print_head_enqueued_script_modules')) {
            wp_script_modules()->print_head_enqueued_script_modules();
        }

        wp_script_modules()->print_enqueued_script_modules();

        return (string) ob_get_clean();
    }
}
