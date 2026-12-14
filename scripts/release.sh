#!/usr/bin/env bash
#
# Prepares a release: writes its CHANGELOG.md section, commits it and tags it.
# Both the commit and the tag are signed. Nothing is pushed.
#
# Usage: npm run release -- [version]
#        npm run release -- 0.3.0
#        npm run release            (the version git-cliff suggests from the commits)
#
# If CHANGELOG.md already has a section for the version, it is used as is,
# so you can write or edit the notes by hand before releasing.

set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

fail() {
  echo "release: $*" >&2
  exit 1
}

[ "$(git branch --show-current)" = "main" ] || fail "switch to main first."
[ -z "$(git status --porcelain)" ] || fail "commit or stash your changes first."

version="${1:-$(git-cliff --bumped-version 2>/dev/null)}"
version="${version#v}"
tag="v$version"

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$ ]] || fail "\"$version\" is not a version like 1.2.0."
git rev-parse -q --verify "refs/tags/$tag" >/dev/null && fail "tag $tag already exists."

if grep -q "^## \[$version\]" CHANGELOG.md; then
  echo "CHANGELOG.md already has notes for $version: using them."
else
  section="$(git-cliff --unreleased --tag "$tag" --strip all)"

  # A heading alone means no feat, fix or perf commit since the last release.
  if [ "$(printf '%s\n' "$section" | grep -c .)" -le 1 ]; then
    fail "no user-facing commits since the last release. Write the notes in CHANGELOG.md by hand, or add a feat/fix commit."
  fi

  # Insert the section above the newest release (the first "## [" heading).
  SECTION="$section" awk '
    !done && /^## \[/ { print ENVIRON["SECTION"]; print ""; done = 1 }
    { print }
    END { if (!done) { print ""; print ENVIRON["SECTION"] } }
  ' CHANGELOG.md > CHANGELOG.md.tmp
  mv CHANGELOG.md.tmp CHANGELOG.md
fi

echo
.github/scripts/changelog-section.sh "$version"
echo

git add CHANGELOG.md
git diff --cached --quiet || git commit -S -m "docs: release $version"
git tag -s "$tag" -m "$tag"

echo "Ready. Check the commit and the tag, then publish with:"
echo
echo "  git push origin main $tag"
