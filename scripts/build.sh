#!/usr/bin/env bash
# Builds the installable plugin zip: dist/ohayo-cap-connector-<version>.zip (run with `make build`).
#
# WordPress expects the zip to hold one top-level folder named like the plugin, with the main file inside it, so the
# archive is built from a staging copy of plugin/ohayo-cap-connector/. Only that folder is shipped: no tests, docker
# files, docs or dotfiles. The version comes from the plugin header and must match the OHAYO_CAP_VERSION constant.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
NAME="ohayo-cap-connector"
SRC="$ROOT/plugin/$NAME"
MAIN="$SRC/$NAME.php"
OUT="$ROOT/dist"

fail() { echo "build: $*" >&2; exit 1; }
command -v zip >/dev/null || fail "zip is not installed"
[ -f "$MAIN" ] || fail "main file not found: $MAIN"

HEADER="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$MAIN" | head -1 | tr -d '[:space:]')"
CONSTANT="$(sed -n "s/.*define( 'OHAYO_CAP_VERSION', '\([^']*\)' ).*/\1/p" "$MAIN" | head -1)"
[ -n "$HEADER" ] || fail "no 'Version:' in the plugin header"
[ "$HEADER" = "$CONSTANT" ] || fail "version mismatch: header '$HEADER' vs OHAYO_CAP_VERSION '$CONSTANT'"
VERSION="$HEADER"

# Quick syntax gate with the PHP on this machine. The real check against the minimum PHP is `make verify-build`.
if command -v php >/dev/null; then
	while IFS= read -r -d '' file; do
		php -l "$file" >/dev/null || fail "syntax error in $file"
	done < <(find "$SRC" -name '*.php' -print0)
fi

STAGE="$OUT/.stage"
ZIP="$OUT/$NAME-$VERSION.zip"
rm -rf "$STAGE" "$ZIP"
mkdir -p "$STAGE"
cp -R "$SRC" "$STAGE/$NAME"
find "$STAGE" \( -name '.DS_Store' -o -name '*.log' -o -name '*.orig' -o -name '*.bak' \) -delete

# The same code must give the same zip, on any machine and after any checkout (git sets the files' times to the moment of
# the checkout), or the checksum cannot identify a version. So every file gets the time of the last commit that touched
# the plugin, in UTC (zip stores local time, so the zip step runs in UTC too), and the list is sorted.
EPOCH="$(git -C "$ROOT" log -1 --format=%ct -- "plugin/$NAME" 2>/dev/null || true)"
[ -n "$EPOCH" ] || EPOCH="$(date +%s)"
STAMP="$(TZ=UTC date -r "$EPOCH" +%Y%m%d%H%M.%S 2>/dev/null || TZ=UTC date -d "@$EPOCH" +%Y%m%d%H%M.%S)"
find "$STAGE" -exec env TZ=UTC touch -t "$STAMP" {} +
# -X: no extra file attributes (uid, mac timestamps), so the archive does not carry machine details.
(cd "$STAGE" && find "$NAME" -type f | LC_ALL=C sort | TZ=UTC zip -X -q "$ZIP" -@)
rm -rf "$STAGE"

SUM="$(shasum -a 256 "$ZIP" | cut -d' ' -f1)"
printf '%s  %s\n' "$SUM" "$(basename "$ZIP")" > "$ZIP.sha256"
echo "built   $ZIP"
echo "version $VERSION"
echo "size    $(wc -c < "$ZIP" | tr -d ' ') bytes, $(unzip -Z1 "$ZIP" | grep -vc '/$') files"
echo "sha256  $SUM"
