#!/usr/bin/env bash
# Builds the installable plugin from the current commit: seofa/SEOFa/seofa.zip, next to the plugin files.
# The zip holds only the plugin, in a folder named seofa/ (the WordPress slug); docs, tests, the spike and CI stay out.
set -euo pipefail
cd "$(dirname "$0")/.."

PLUGIN=seofa/SEOFa
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/seofa"
git archive --format=tar HEAD "$PLUGIN" | tar -x -C "$WORK/seofa" --strip-components=2
cp LICENSE "$WORK/seofa/LICENSE"
rm -f "$PLUGIN/seofa.zip"
(cd "$WORK" && zip -qr seofa.zip seofa)
mv "$WORK/seofa.zip" "$PLUGIN/seofa.zip"
ls -l "$PLUGIN/seofa.zip"
