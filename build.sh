#!/usr/bin/env bash
# Builds a clean plugin zip using the rules in .distignore.
set -euo pipefail
cd "$(dirname "$0")"
SLUG=nk-outbound-tracker
TMP=$(mktemp -d)
mkdir -p "$TMP/$SLUG"
tar --exclude-from=.distignore --exclude="./$SLUG.zip" -cf - . | tar -xf - -C "$TMP/$SLUG"
rm -f "$SLUG.zip"
( cd "$TMP" && zip -rq "$OLDPWD/$SLUG.zip" "$SLUG" )
rm -rf "$TMP"
echo "Built $SLUG.zip"
