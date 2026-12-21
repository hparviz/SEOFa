#!/usr/bin/env bash
# Builds the installable plugin from the current commit: dist/seofa.zip (contains the folder seofa/).
# Only the seofa/ folder goes into the zip; docs, tests, the spike and CI stay in the repository.
set -euo pipefail
cd "$(dirname "$0")/.."

rm -rf dist && mkdir -p dist/work
git archive --format=tar HEAD seofa | tar -x -C dist/work
cp LICENSE dist/work/seofa/LICENSE
(cd dist/work && zip -qr ../seofa.zip seofa)
rm -rf dist/work
ls -l dist
