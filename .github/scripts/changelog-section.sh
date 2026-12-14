#!/usr/bin/env bash
#
# Prints the section of CHANGELOG.md for one version, without its heading.
# Fails when the section is missing or empty, so a release never goes out without notes.
#
# Usage: changelog-section.sh <version> [changelog file]
#        changelog-section.sh 1.2.0

set -euo pipefail

version="${1:?Usage: changelog-section.sh <version> [changelog file]}"
file="${2:-CHANGELOG.md}"

# Print the lines between "## [<version>]" and the next "## [" heading.
# Link definitions at the bottom ("[1.2.0]: https://…") are left out.
section="$(awk -v version="$version" '
  index($0, "## [" version "]") == 1 { found = 1; next }
  found && /^## \[/ { exit }
  found && /^\[[^]]+\]: / { next }
  found { print }
' "$file")"

# Trim blank lines at both ends.
section="$(printf '%s\n' "$section" | sed -e '/./,$!d' | sed -e ':a' -e '/^\n*$/{$d;N;ba' -e '}')"

if [ -z "$section" ]; then
  echo "CHANGELOG.md has no notes for version $version. Add a \"## [$version] - YYYY-MM-DD\" section." >&2
  exit 1
fi

printf '%s\n' "$section"
