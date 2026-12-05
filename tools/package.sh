#!/usr/bin/env bash
# Build the app-store tarball: build/artifacts/famstock.tar.gz
# Only runtime files are shipped (no tests, dev tools, vendor or CI files).
set -euo pipefail
cd "$(dirname "$0")/.."
APP=famstock
OUT=build/artifacts
rm -rf build && mkdir -p "$OUT/$APP"
cp -r appinfo css img js l10n lib templates LICENSE README.md CHANGELOG.md "$OUT/$APP/"
tar -czf "$OUT/$APP.tar.gz" -C "$OUT" "$APP"
rm -rf "${OUT:?}/$APP"
echo "$OUT/$APP.tar.gz"
