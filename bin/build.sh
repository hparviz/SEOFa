#!/usr/bin/env bash
# Builds the two editions of the plugin from the current commit, in the repository root:
#   seofa.zip                   GitHub edition: updates itself from GitHub releases.
#   seofa-wordpress-org.zip     WordPress.org edition: no self-updater (WordPress.org does not
#                               allow updates from elsewhere), so WordPress.org updates it.
# Each zip holds only the plugin, in a folder named seofa/ (the WordPress slug); docs, tests,
# the spike and CI stay out.
set -euo pipefail
cd "$(dirname "$0")/.."

PLUGIN=SEOFa
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/seofa"
git archive --format=tar HEAD "$PLUGIN" | tar -x -C "$WORK/seofa" --strip-components=1
cp LICENSE "$WORK/seofa/LICENSE"
rm -f seofa.zip seofa-wordpress-org.zip

# GitHub edition: the plugin as it is in the repository.
(cd "$WORK" && zip -qr seofa.zip seofa)

# WordPress.org edition: without the updater and its Update URI header.
rm "$WORK/seofa/includes/class-updater.php"
sed -i.bak '/^ \* Update URI:/d' "$WORK/seofa/seofa.php" && rm "$WORK/seofa/seofa.php.bak"
if grep -q 'Update URI' "$WORK/seofa/seofa.php"; then
	echo 'Update URI header still in the WordPress.org edition' >&2
	exit 1
fi
(cd "$WORK" && zip -qr seofa-wordpress-org.zip seofa)

mv "$WORK/seofa.zip" "$WORK/seofa-wordpress-org.zip" .
ls -l seofa.zip seofa-wordpress-org.zip
