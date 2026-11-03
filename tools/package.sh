#!/bin/bash
# Builds dist/nc-printing-billing-php.zip — upload it to domains/<domain>/ and Extract.
set -euo pipefail
cd "$(dirname "$0")/.."
OUT=dist/nc-printing-billing-php.zip
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
mkdir -p dist "$TMP/storage/images" "$TMP/storage/sessions" "$TMP/storage/logs"
cp -r system public_html README.md "$TMP/"
rm -f "$TMP/system/config.php"
cp storage/.htaccess "$TMP/storage/"
for d in images sessions logs; do printf 'Require all denied\n' > "$TMP/storage/$d/.htaccess"; done
rm -f "$OUT"
(cd "$TMP" && zip -qr -X "$OLDPWD/$OUT" system public_html storage README.md)
echo "$OUT ($(du -h "$OUT" | cut -f1))"
