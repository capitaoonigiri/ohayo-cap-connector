#!/usr/bin/env bash
# Checks the zip made by `make build`: its layout, the checksum, and, inside the WordPress container (PHP 8.2.36, the
# minimum the plugin supports), a syntax check of every PHP file in the ARCHIVE and the plugin header as WordPress reads it.
# Needs `make up` and `make setup`. It never installs the zip over the mounted plugin folder.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
NAME="ohayo-cap-connector"
MAIN="$ROOT/plugin/$NAME/$NAME.php"
VERSION="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$MAIN" | head -1 | tr -d '[:space:]')"
ZIP="$ROOT/dist/$NAME-$VERSION.zip"
fail=0
check() { if eval "$2"; then echo "PASS $1"; else echo "FAIL $1"; fail=$((fail + 1)); fi; }

[ -f "$ZIP" ] || { echo "verify-build: $ZIP not found, run 'make build' first" >&2; exit 1; }

LIST="$(unzip -Z1 "$ZIP")"
check "one top-level folder: $NAME/" "[ \"\$(printf '%s\n' \"\$LIST\" | cut -d/ -f1 | sort -u)\" = '$NAME' ]"
check "the main file is at $NAME/$NAME.php" "printf '%s\n' \"\$LIST\" | grep -qx '$NAME/$NAME.php'"
check "uninstall.php is shipped" "printf '%s\n' \"\$LIST\" | grep -qx '$NAME/uninstall.php'"
check "the plugin icons and logos are shipped" "printf '%s\n' \"\$LIST\" | grep -q '$NAME/assets/icon.svg' && printf '%s\n' \"\$LIST\" | grep -q '$NAME/assets/icon-256x256.png' && printf '%s\n' \"\$LIST\" | grep -q '$NAME/assets/logo-wordmark.svg'"
check "no dev files (tests, docker, docs, dotfiles, .DS_Store)" "! printf '%s\n' \"\$LIST\" | grep -qE '(^|/)(tests|docker|docs|scripts|\.git|\.env|\.DS_Store)(/|$)|docker-compose|Makefile|Dockerfile'"
check "checksum file matches the zip" "(cd '$ROOT/dist' && shasum -a 256 -c '$NAME-$VERSION.zip.sha256' >/dev/null 2>&1)"
check "the zip is the same code as the working tree" "diff -rq <(cd '$ROOT/plugin/$NAME' && find . -type f ! -name .DS_Store | sort | xargs shasum -a 256) <(TMP=\$(mktemp -d) && unzip -q '$ZIP' -d \$TMP && cd \$TMP/$NAME && find . -type f | sort | xargs shasum -a 256) >/dev/null"

# The checksum must identify a version: same code, new file times (a fresh checkout) and another time zone, same zip.
BEFORE="$(shasum -a 256 "$ZIP" | cut -d' ' -f1)"
find "$ROOT/plugin/$NAME" -type f -exec touch {} +
TZ=America/Sao_Paulo "$ROOT/scripts/build.sh" >/dev/null
check "reproducible: new file times and another time zone give the same checksum" "[ \"\$(shasum -a 256 '$ZIP' | cut -d' ' -f1)\" = '$BEFORE' ]"

# In the container: unpack the ARCHIVE, lint every file with PHP 8.2 and read the header with WordPress itself.
CID="$(cd "$ROOT" && docker compose ps -q wordpress)"
[ -n "$CID" ] || { echo "verify-build: the wordpress container is not running (make up)" >&2; exit 1; }
REMOTE="/tmp/ohayo-build-check"
docker exec "$CID" rm -rf "$REMOTE" && docker exec "$CID" mkdir -p "$REMOTE"
docker cp "$ZIP" "$CID:$REMOTE/plugin.zip"
docker exec "$CID" bash -c "cd $REMOTE && php -r '\$z=new ZipArchive; \$z->open(\"plugin.zip\"); \$z->extractTo(\".\");'"
check "PHP $(docker exec "$CID" php -r 'echo PHP_VERSION;'): every PHP file in the archive lints" "docker exec $CID bash -c \"cd $REMOTE/$NAME && find . -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null\""
HEADER="$(docker exec "$CID" wp --allow-root eval "\$d = get_plugin_data( '$REMOTE/$NAME/$NAME.php', false, false ); echo \$d['Name'], '|', \$d['Version'], '|', \$d['RequiresPHP'], '|', \$d['RequiresWP'], '|', \$d['RequiresPlugins'];" 2>/dev/null | tail -1)"
echo "     header as WordPress reads it: $HEADER"
check "WordPress reads name and version $VERSION from the archive" "[ \"\$HEADER\" = 'Ohayo CAP Connector|$VERSION|8.2|6.8|woocommerce' ]"
docker exec "$CID" rm -rf "$REMOTE"

echo
if [ "$fail" -gt 0 ]; then echo "$fail failed"; exit 1; fi
echo "all passed"
