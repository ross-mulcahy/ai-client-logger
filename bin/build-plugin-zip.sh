#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="ai-client-logger"
DIST_DIR="$ROOT_DIR/dist"
STAGE_DIR="$DIST_DIR/$SLUG"
ZIP_PATH="$DIST_DIR/$SLUG.zip"

mkdir -p "$DIST_DIR"
rm -rf "$STAGE_DIR" "$ZIP_PATH"
mkdir -p "$STAGE_DIR"

rsync -a \
	--exclude-from="$ROOT_DIR/.distignore" \
	"$ROOT_DIR/" \
	"$STAGE_DIR/"

(
	cd "$DIST_DIR"
	zip -rq "$ZIP_PATH" "$SLUG"
)

printf 'Created %s\n' "$ZIP_PATH"
