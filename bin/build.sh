#!/usr/bin/env bash
# Builds the installable plugin from the current commit: seofa.zip in the repository root.
# The zip holds only the plugin, in a folder named seofa/ (the WordPress slug); docs, tests, the spike and CI stay out.
set -euo pipefail
cd "$(dirname "$0")/.."

PLUGIN=SEOFa
OUT=seofa.zip
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/seofa"
git archive --format=tar HEAD "$PLUGIN" | tar -x -C "$WORK/seofa" --strip-components=1
cp LICENSE "$WORK/seofa/LICENSE"
rm -f "$OUT"
(cd "$WORK" && zip -qr seofa.zip seofa)
mv "$WORK/seofa.zip" "$OUT"
ls -l "$OUT"
