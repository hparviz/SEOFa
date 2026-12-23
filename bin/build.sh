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

# WordPress.org edition: without the updater and the bundled translations (WordPress.org delivers both),
# the lines marked «// github-edition.» and the headers that belong to them.
rm -r "$WORK/seofa/includes/class-updater.php" "$WORK/seofa/includes/class-translation.php" "$WORK/seofa/languages"
sed -i.bak -E '/^ \* (Update URI|Domain Path):/d' "$WORK/seofa/seofa.php" && rm "$WORK/seofa/seofa.php.bak"
sed -i.bak '/\/\/ github-edition\.$/d' "$WORK/seofa/seofa.php" "$WORK/seofa/uninstall.php" && rm "$WORK"/seofa/*.bak
sed -i.bak '/^\* New (GitHub download only)/d' "$WORK/seofa/readme.txt" && rm "$WORK/seofa/readme.txt.bak"
if grep -rqE 'Update URI|github-edition|Updater|gh_release|check_updates|Translation|load_textdomain' "$WORK/seofa" --include='*.php'; then
	echo 'Updater code still in the WordPress.org edition' >&2
	exit 1
fi
(cd "$WORK" && zip -qr seofa-wordpress-org.zip seofa)

mv "$WORK/seofa.zip" "$WORK/seofa-wordpress-org.zip" .
ls -l seofa.zip seofa-wordpress-org.zip
