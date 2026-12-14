# Security policy

## Supported versions

Security fixes go into the latest release.

## Reporting a vulnerability

Please do not open a public issue.

Report it in private through GitHub: open the
[Security tab](https://github.com/asciito/wordpress-vite/security/advisories/new) of the
repository and choose **Report a vulnerability**.

Include what you found, how to reproduce it, and the versions of the package, WordPress
and PHP. You should get an answer within a week. Once a fix is released, the advisory is
published and you are credited, unless you prefer not to be.

## What the package protects against

- A hot file left on a production server: it is ignored unless the site is not in
  production or `WP_DEVELOPMENT_MODE` is set.
- A hot file or filter that holds anything but a plain `http(s)` origin.
- Entries and manifest paths that are absolute, are URLs, or contain `..`.
- Other websites reading assets from your dev server: only local sites and `APP_URL`
  get CORS headers.

The hot file and the manifest are files in your own project. Anyone who can write to
them can already change your theme or plugin.
