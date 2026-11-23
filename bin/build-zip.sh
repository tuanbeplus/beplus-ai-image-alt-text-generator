#!/usr/bin/env bash
# Build a distribution zip from .distignore.
#
# Usage: ./bin/build-zip.sh [output-dir]
#
# Produces <slug>-<version>.zip containing a single <slug>/ folder, which is what
# WordPress expects for upload. Developer-only files (bin/, docs/, sources,
# configs, vendor/) are excluded via .distignore.

set -euo pipefail

SLUG="beplus-ai-image-alt-text-generator"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT_DIR="${1:-$HOME/Desktop}"
VERSION="$(grep -m1 "^ \* Version:" "$ROOT/$SLUG.php" | sed 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')"

if [[ -z "$VERSION" ]]; then
	echo "Could not read the plugin version from $SLUG.php" >&2
	exit 1
fi

ZIP="$OUT_DIR/${SLUG}-${VERSION}.zip"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

mkdir -p "$STAGE/$SLUG"

# Copy everything except the .distignore rules.
EXCLUDES=()
while IFS= read -r line; do
	[[ -z "$line" || "$line" == \#* ]] && continue
	EXCLUDES+=(--exclude="$line")
done < "$ROOT/.distignore"

rsync -a "${EXCLUDES[@]}" --exclude=".git/" "$ROOT/" "$STAGE/$SLUG/"

mkdir -p "$OUT_DIR"
rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" "$SLUG")

echo "Built: $ZIP"
echo "Size:  $(du -h "$ZIP" | cut -f1)"
echo
echo "Contents (top level):"
unzip -Z1 "$ZIP" | awk -F/ '{print $2}' | sort -u | grep -v '^$'
echo
echo "Files: $(unzip -Z1 "$ZIP" | grep -vc '/$')"
