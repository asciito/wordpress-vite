# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Each section is generated from the commit messages with [git-cliff](https://git-cliff.org)
when a version is released. Do not add entries by hand in a pull request.

## [0.1.0] - 2026-12-14

### Added

- Vite plugin (`dist/index.mjs`): writes a `hot` file while `vite dev` runs and a manifest
  on `vite build`, accepts glob patterns in `input`, reloads the page when a `.php` file
  changes, and shows an info page at the dev server's root.
- `Asciito\WordPressVite\Vite`: one fluent interface to enqueue Vite entries in a theme or
  plugin, from the dev server or from the build.
- `vite()` helper for the common case.
- The project (theme, plugin or must-use plugin) is found from the file that calls
  `vite()` or `Vite::make()`.
- Filters `wordpress_vite/allow_hot`, `wordpress_vite/dev_server_url`,
  `wordpress_vite/asset_url` and `wordpress_vite/handle`, and the
  `wordpress_vite/warning` action.

### Security

- The hot file is ignored on production sites unless `WP_DEVELOPMENT_MODE` is set.
- The dev server URL must be a plain `http(s)` origin; entries and manifest paths must
  stay inside the project.
