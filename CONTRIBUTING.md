# Contributing

Thank you for helping. This guide explains how to set up the project, what a pull request
needs, and how releases are made.

## Set up

You need PHP 8.3 or newer with the `pdo_sqlite` extension, Composer, and Node 22 or newer.
(The package itself runs on PHP 8.2; the code style tool needs 8.3.)

```sh
git clone https://github.com/<your-user>/wordpress-vite.git
cd wordpress-vite
composer install
npm install
```

## Layout

| Path         | What it is                                                            |
| ------------ | --------------------------------------------------------------------- |
| `src/`       | The PHP side: `Vite`, `Project`, `Manifest`, `HotFile`, and `vite()`. |
| `vite/`      | The Vite plugin, in TypeScript.                                       |
| `dist/`      | The compiled Vite plugin. Generated; never edit it by hand.           |
| `resources/` | The dev server's info page.                                           |
| `tests/php/` | Pest tests, with a fixture `wp-content` folder.                       |
| `tests/js/`  | Vitest tests.                                                         |
| `.github/`   | CI, the release workflow and its script.                              |

## Commands

| Command            | What it does                                                        |
| ------------------ | ------------------------------------------------------------------- |
| `composer test`    | PHP tests (Pest).                                                   |
| `composer lint`    | Checks the PHP code style (Pint). `composer format` fixes it.       |
| `composer analyse` | Static analysis (PHPStan, level max).                               |
| `composer check`   | The three above.                                                    |
| `npm test`         | Vite plugin tests (Vitest).                                         |
| `npm run check`    | Format, lint and type check. `npm run check:fix` fixes what it can. |
| `npm run build`    | Compiles `vite/` into `dist/`.                                      |

## How the tests work

**PHP.** The tests boot a real WordPress inside the test process. There is no web server
and no MySQL: WordPress core comes from Composer, and the database is a throwaway SQLite
file. `tests/php/bootstrap.php` sets this up. The fixture site in
`tests/php/fixtures/wp-content` has one theme, one plugin and one must-use plugin, each
with a manifest. Tests enqueue assets and then read what WordPress would print.

**JavaScript.** Unit tests cover the pure helpers. Integration tests run a real Vite build
and a real dev server on throwaway projects under `tests/js/.tmp`.

## Pull requests

1. Create a branch from `main`: `fix/hot-file-port`, `feat/preload-tags`.
2. Keep the change small and about one thing.
3. Add or update tests. A bug fix starts with a test that fails without the fix.
4. If you changed `vite/`, run `npm run build` and commit `dist/`. CI fails when `dist/`
   does not match the source.
5. Run `composer check`, `npm run check` and `npm test`.
6. Open the pull request against `main` and fill in the template. Do not edit
   `CHANGELOG.md`.

### Titles and the changelog

Pull requests are merged with **Squash and merge**: each one becomes a single commit on
`main`, named after the pull request title. When a version is released,
[git-cliff](https://git-cliff.org) turns those commits into the `CHANGELOG.md` section.

So the title must follow [Conventional Commits](https://www.conventionalcommits.org) and
read well to a user. CI checks the format.

| Title starts with                                                  | Changelog group              | Version bump (before 1.0) |
| ------------------------------------------------------------------ | ---------------------------- | ------------------------- |
| `feat:`                                                            | Added                        | minor                     |
| `fix:`                                                             | Fixed                        | patch                     |
| `perf:`                                                            | Changed                      | patch                     |
| `feat(security):`, `fix(security):`                                | Security                     | as `feat` / `fix`         |
| `feat!:`, `fix!:` (breaking)                                       | Changed, marked **Breaking** | minor                     |
| `docs:`, `test:`, `ci:`, `chore:`, `refactor:`, `style:`, `build:` | not listed                   | none                      |

Good: `fix: keep the port in the hot file`. Not good: `fix: stuff`, `Update Vite.php`.

To see what the next release will say: `npm run changelog`.

### Code style

- PHP follows the Laravel style, enforced by Pint. Every file declares strict types.
- TypeScript is formatted and linted by `vp check`. Exported functions have explicit
  return types.
- Comments say why, in plain English. Keep functions short.

### The public API

These are covered by semantic versioning. Changing them in a way that breaks existing
code needs a major version, so talk about it in an issue first:

- the `vite()` helper and the public methods of `Vite` and `Project`,
- the options of the Vite plugin and the environment variables it reads,
- the hooks (`wordpress_vite/*`),
- the format of the handles.

`Path`, `HotFile` and `Manifest` are internal.

## Security

Do not open a public issue for a vulnerability. See [SECURITY.md](SECURITY.md).

Code that reads the hot file, the manifest or an entry treats the value as untrusted.
Keep it that way: validate paths with `Path::isSafeRelative()`, and pass every URL
through `esc_url_raw()` before it reaches WordPress.

## Releasing (maintainer)

Versions follow [Semantic Versioning](https://semver.org). Composer reads the version
from the git tag; `composer.json` has no `version` field.

1. On an up-to-date `main`, preview the notes and the suggested version:

   ```sh
   npm run changelog
   npx git-cliff --bumped-version
   ```

2. Prepare the release:

   ```sh
   npm run release -- x.y.z   # or just `npm run release` for the suggested version
   ```

   It writes the section into `CHANGELOG.md` with git-cliff, commits it as
   `docs: release x.y.z` and creates the tag `vx.y.z`, both signed. It pushes nothing.
   To reword the notes, write the `## [x.y.z] - YYYY-MM-DD` section by hand and commit it
   first: the script then uses it as is.

3. Push: `git push origin main vx.y.z`.
4. The `Release` workflow runs every check, reads the notes for that version from
   `CHANGELOG.md` and publishes the GitHub release. It fails if the changelog has no
   section for the tag.
5. Packagist picks the tag up through its GitHub hook.

A tag with a suffix, like `v1.2.0-beta.1`, is published as a pre-release.

### Packagist (once)

Sign in to [packagist.org](https://packagist.org) with GitHub, choose **Submit**, and
enter the repository URL. Check that the GitHub hook is active on the package page.
