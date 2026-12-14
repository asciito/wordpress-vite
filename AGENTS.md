# Agents

Rules for anyone, human or AI, who changes this package. `CONTRIBUTING.md` has the
commands and the pull request steps; read it first.

## What this is

A Composer package with two halves that share files on disk, never code:

- `vite/` — the Vite plugin (TypeScript). Writes the `hot` file and the manifest.
- `src/` — the PHP side. Reads those files and enqueues the assets in WordPress.

## Way of working

- One change, one branch, one pull request. Keep it small.
- Write the test first when you fix a bug. New behaviour always comes with tests.
- Before you finish, run all of these and make sure they pass:
  `composer check`, `npm run check`, `npm test`.
- If you touched `vite/` or `resources/`, run `npm run build` and include `dist/`.
- Do not edit `CHANGELOG.md`: it is generated from commit messages on release.
  Write commit messages and pull request titles that read well as changelog lines.
- Update `README.md` when the public API or the behaviour changes.
- Commit messages follow Conventional Commits (`feat:`, `fix:`, `perf:`, `feat!:` for a
  breaking change). Do not tag or publish: the maintainer releases.

## Rules

- **Never edit `dist/` by hand.** It is the output of `npm run build`.
- **Do not break the public API** without an issue that agrees to it: `vite()`, the
  public methods of `Vite` and `Project`, the plugin options, the environment
  variables, the `wordpress_vite/*` hooks and the handle format.
- **No new runtime dependencies.** `require` in `composer.json` holds only PHP. The
  Vite plugin imports only Node built-ins and `vite`.
- **Keep it simple.** Short functions, plain names, no abstraction that has a single
  use. A newcomer must be able to read a file top to bottom.
- **English only**, in code, comments, messages and docs.
- **Support the oldest versions**: PHP 8.2 and WordPress 6.5. Do not use newer
  language features or WordPress functions without a fallback.

## Security rules

- Treat the hot file, the manifest, entries and filter results as untrusted input.
- Paths: check them with `Path::isSafeRelative()` before joining them to a folder.
- URLs: reduce a dev server URL with `HotFile::origin()`, and pass every URL through
  `esc_url_raw()` before it reaches WordPress.
- The dev server stays off on production sites (`Vite::allowsHot()`). Do not weaken it.
- Never use `eval`, `unserialize`, `extract`, or read `$_GET`, `$_POST`, `$_COOKIE` or
  `$_SERVER`. PHP never writes files.
- In the Vite plugin, escape every value that goes into the info page, and keep CORS
  limited to local sites and `APP_URL`.
- A security change needs a test that shows the attack failing.

## Where things are

| Need to change…                            | Look at                                                  |
| ------------------------------------------ | -------------------------------------------------------- |
| How assets are enqueued                    | `src/Vite.php`                                           |
| How the theme or plugin is found           | `src/Project.php`                                        |
| What a valid hot file or manifest is       | `src/HotFile.php`, `src/Manifest.php`                    |
| Dev server, hot file, build settings       | `vite/index.ts`                                          |
| Globs, `.env` reading, info page rendering | `vite/support.ts`                                        |
| The test WordPress                         | `tests/php/bootstrap.php`, `tests/php/fixtures/`         |
| CI and releases                            | `.github/workflows/`, `scripts/release.sh`, `cliff.toml` |
