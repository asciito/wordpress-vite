# WordPress Vite

[![CI](https://github.com/asciito/wordpress-vite/actions/workflows/ci.yml/badge.svg)](https://github.com/asciito/wordpress-vite/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/asciito/wordpress-vite)](https://packagist.org/packages/asciito/wordpress-vite)
[![License](https://img.shields.io/packagist/l/asciito/wordpress-vite)](LICENSE)

Use [Vite](https://vite.dev) in a WordPress theme or plugin, the same way
`laravel-vite-plugin` works in Laravel.

One Composer package carries both halves:

- a **Vite plugin** (compiled, in `dist/`) that runs when you develop and build, and
- a **PHP class** that tells WordPress which files to load.

## How it works

The two halves never talk to each other. They share two files in your project:

| You run      | Vite writes                             | WordPress loads                                    |
| ------------ | --------------------------------------- | -------------------------------------------------- |
| `vite dev`   | `hot`: one line with the dev server URL | Your entries from the dev server, with HMR         |
| `vite build` | `dist/` and `dist/.vite/manifest.json`  | The hashed files the manifest lists for each entry |

While the `hot` file exists, assets come from the dev server. The dev server deletes it
when it stops, and WordPress goes back to the build.

## Requirements

- PHP 8.2 or newer
- WordPress 6.5 or newer (it uses script modules)
- Vite 6 or newer (tested with Vite 8), on Node 22 or newer

## Installation

```sh
composer require asciito/wordpress-vite
```

Install it as a normal dependency, not with `--dev`: the PHP class runs in production.

Your theme or plugin also needs Vite itself:

```sh
npm install --save-dev vite
```

## Setup

### 1. Vite

`vite.config.js`, in the root of your theme or plugin:

```js
import { defineConfig } from "vite";
import wordpress from "./vendor/asciito/wordpress-vite/dist/index.mjs";

export default defineConfig({
  plugins: [
    wordpress({
      input: ["assets/css/app.css", "assets/js/app.js"],
    }),
  ],
});
```

### 2. WordPress

In a theme's `functions.php`, or in a plugin's main file:

```php
require __DIR__ . '/vendor/autoload.php';

add_action( 'wp_enqueue_scripts', function () {
    vite( [ 'assets/css/app.css', 'assets/js/app.js' ] );
} );
```

That is all. `vite()` works out which theme or plugin called it, so the same code works
in both. Theme templates must call `wp_head()` and `wp_footer()`.

### 3. Run it

```sh
npx vite        # development, with HMR
npx vite build  # production
```

## Usage

### The `vite()` helper

```php
vite( $entries, $build_directory = 'dist', $hot_file = 'hot' );
```

| Argument           | Description                                                          |
| ------------------ | -------------------------------------------------------------------- |
| `$entries`         | One path or a list, relative to the theme or plugin.                 |
| `$build_directory` | Build folder. Must match `buildDir` in `vite.config.js`.             |
| `$hot_file`        | Hot file, relative to the project or absolute. Must match `hotFile`. |

Stylesheets are enqueued with `wp_enqueue_style()`. Everything else is enqueued as a
JavaScript module with `wp_enqueue_script_module()`. CSS that a script imports is
enqueued with it.

### The `Vite` class

`vite()` is a shortcut for the `Vite` class. Use the class when you need more control:

```php
use Asciito\WordPressVite\Vite;

$vite = Vite::make()                  // the theme or plugin of this file
    ->useBuildDirectory( 'build' )    // default: "dist"
    ->useHotFile( 'storage/vite.hot' ) // default: "hot"
    ->useHandlePrefix( 'shop' )       // default: the folder name
    ->register( [ 'assets/css/app.css', 'assets/js/app.js' ] );
```

| Method                       | What it does                                                           |
| ---------------------------- | ---------------------------------------------------------------------- |
| `Vite::make( $path = null )` | Starts the configuration. See "Which project" below.                   |
| `useBuildDirectory( $dir )`  | Sets the build folder, relative to the project.                        |
| `useHotFile( $path )`        | Sets the hot file, relative to the project or absolute.                |
| `useHandlePrefix( $prefix )` | Sets the prefix of the WordPress handles.                              |
| `register( $entries )`       | Enqueues one or more entries.                                          |
| `isRunningHot()`             | Whether assets come from the dev server.                               |
| `devServerUrl()`             | The dev server URL, or `null`.                                         |
| `assetUrl( $entry )`         | The URL of an entry, without enqueueing it. `null` if it is not built. |
| `handle( $entry )`           | The WordPress handle of an entry.                                      |
| `project()`                  | The `Project`: its `directory`, `url` and `name()`.                    |

The class is not `final`. Extend it to change how it works; `Vite::make()` returns your
subclass.

### Which project

A project is the folder that holds `vite.config.js`, the `hot` file and the build.

| Call                            | Project                                                                                                                                    |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| `vite( … )` or `Vite::make()`   | The theme or plugin whose file made the call: the first folder under `wp-content/plugins`, `wp-content/mu-plugins` or `wp-content/themes`. |
| `Vite::make( __FILE__ )`        | The theme or plugin that file belongs to.                                                                                                  |
| `Vite::make( __DIR__ . '/ui' )` | Exactly that folder. Use it when the Vite project is in a subfolder.                                                                       |

A call from anywhere else uses the active theme. A plugin made of a single file in
`wp-content/plugins` has no folder of its own, so it cannot hold a Vite project.

### Handles

Each asset is enqueued as `vite-<folder>-<entry>`, for example
`vite-shop-assets-js-app-js`. The folder name keeps a theme and a plugin with the same
entry path apart. In development, each project also enqueues its own Vite client as
`vite-<folder>-client`.

## Configuration

### Vite plugin options

| Option     | Default                           | Description                                                        |
| ---------- | --------------------------------- | ------------------------------------------------------------------ |
| `input`    | (required)                        | Files to bundle. Glob patterns work: `"blocks/*/style.css"`.       |
| `buildDir` | `"dist"`                          | Where to write the build, relative to the project.                 |
| `hotFile`  | `"hot"`                           | Where to write the hot file: relative to the project, or absolute. |
| `host`     | Host of `APP_URL`, or `localhost` | Host written to the hot file.                                      |

If you change `buildDir` or `hotFile`, pass the same values in PHP.

Glob patterns are expanded when Vite starts. After you add a file that a pattern should
match, restart `vite dev` or build again.

### Environment variables

Read from the environment, or from a `.env` file in the project. The names are the ones
`laravel-vite-plugin` uses.

| Variable               | Description                                                                                 |
| ---------------------- | ------------------------------------------------------------------------------------------- |
| `APP_URL`              | URL of the WordPress site. Its host goes to the hot file, and the site may load the assets. |
| `VITE_PORT`            | Fixed port for the dev server. In Docker, publish the same port.                            |
| `VITE_DEV_SERVER_KEY`  | Certificate key. With the certificate, the dev server uses HTTPS.                           |
| `VITE_DEV_SERVER_CERT` | Certificate file.                                                                           |

With no variable set, the dev server runs on `http://localhost:5173`.

If your site uses HTTPS, the dev server must too: browsers block `http` scripts on an
`https` page.

### Hooks

| Hook                            | Type   | Use it to                                                       |
| ------------------------------- | ------ | --------------------------------------------------------------- |
| `wordpress_vite/allow_hot`      | Filter | Allow or forbid the dev server for a project.                   |
| `wordpress_vite/dev_server_url` | Filter | Change the dev server URL, or return `null` to use the build.   |
| `wordpress_vite/asset_url`      | Filter | Change the URL of an entry, e.g. to serve the build from a CDN. |
| `wordpress_vite/handle`         | Filter | Change the handle of an entry.                                  |
| `wordpress_vite/warning`        | Action | Log a rejected entry or setting.                                |

Every hook also receives the `Project`, so you can target one theme or plugin:

```php
// Serve the build of one plugin from a CDN.
add_filter( 'wordpress_vite/asset_url', function ( $url, $entry, $project ) {
    return 'shop' === $project->name()
        ? str_replace( content_url(), 'https://cdn.example.com', $url )
        : $url;
}, 10, 3 );
```

## Good to know

- Saving a `.php` file reloads the page.
- Opening the dev server URL in the browser shows an info page with a link to the site.
- Inside Docker, the dev server listens on every network interface and checks files for
  changes every 300 ms, because changes made on the host are not always noticed.
- A theme and several plugins can each install this package. Give each project its own
  `VITE_PORT`.

## Deployment

| Folder          | Deploy it? | Why                                |
| --------------- | ---------- | ---------------------------------- |
| `vendor/`       | Yes        | It holds the PHP class.            |
| `dist/`         | Yes        | The built assets and the manifest. |
| `node_modules/` | No         | Only needed to develop and build.  |
| `hot`           | No         | Add it to `.gitignore`.            |

Run `composer install --no-dev` and `vite build` before you deploy.

## Security

- **The hot file is ignored on production sites.** WordPress only uses it when
  `wp_get_environment_type()` is not `production`, or when `WP_DEVELOPMENT_MODE` is set.
  A `hot` file left on a server cannot make visitors load scripts from another machine.
  Set `WP_ENVIRONMENT_TYPE` to `local` or `development` on your machine, or use the
  `wordpress_vite/allow_hot` filter.
- **The dev server URL must be a plain origin**: `http` or `https`, a host and an
  optional port. Anything else is treated as "the dev server is not running".
- **Paths cannot leave the project.** Entries, and the files a manifest names, must be
  relative paths without `..`. Every URL goes through `esc_url_raw()`.
- **The dev server only answers local sites.** Other origins get no CORS headers, unless
  they are your `APP_URL`.

To report a vulnerability, see [SECURITY.md](SECURITY.md).

## Contributing

Contributions are welcome. In short:

1. Fork the repository and create a branch from `main`.
2. `composer install && npm install`.
3. Make your change, with tests.
4. `composer check && npm run check && npm test`.
5. Open a pull request with a [Conventional Commits](https://www.conventionalcommits.org)
   title, like `fix: keep the port in the hot file`. It becomes the changelog line.

[CONTRIBUTING.md](CONTRIBUTING.md) has the details: how the tests run, the code style,
and how releases are made.

## License

[MIT](LICENSE)
