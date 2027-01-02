#!/bin/bash
# Builds the admin interface and packs the installable zip into dist/.
set -euo pipefail
cd "$(dirname "$0")"

SLUG="liberonda-privacy"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

npm run build

mkdir -p dist "$STAGE/$SLUG"
for item in liberonda-privacy.php uninstall.php readme.txt LICENSE includes assets languages; do
	if [ ! -e "$item" ]; then
		echo "Missing: $item" >&2
		exit 1
	fi
	cp -r "$item" "$STAGE/$SLUG/"
done

find "$STAGE" \( -name "*.pot~" -o -name "*.po~" -o -name ".DS_Store" -o -name "*.map" \) -delete
rm -f "dist/$SLUG.zip"
( cd "$STAGE" && zip -qr "$OLDPWD/dist/$SLUG.zip" "$SLUG" )
echo "Created dist/$SLUG.zip"
