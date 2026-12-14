<!--
The title becomes the commit on main and the line in CHANGELOG.md, so write it for
users and follow Conventional Commits: "feat: add preload tags", "fix: keep the port
in the hot file". Use "feat!:" for a breaking change.
-->

## What and why

<!-- What does this change, and what problem does it solve? Link the issue if there is one. -->

## Checklist

- [ ] `composer check` passes (code style, static analysis, PHP tests).
- [ ] `npm run check` and `npm test` pass.
- [ ] New behaviour has tests.
- [ ] If `vite/` changed: I ran `npm run build` and committed `dist/`.
- [ ] The title follows Conventional Commits and reads well as a changelog line.
- [ ] If the public API changed, the README says so.
