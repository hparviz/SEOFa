#!/usr/bin/env bash
# Renders the WordPress.org icon and banners from icon.svg and banner.html with Chrome (macOS fonts).
set -euo pipefail
cd "$(dirname "$0")"
CHROME=${CHROME:-/Applications/Google Chrome.app/Contents/MacOS/Google Chrome}
OUT=$(cd .. && pwd)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
shot() { # address, file, width, height, scale
	"$CHROME" --headless=new --user-data-dir="$TMP/p" --no-first-run --hide-scrollbars --force-color-profile=srgb \
		--force-device-scale-factor="$5" --window-size="$3,$4" --screenshot="$OUT/$2" "$1" 2>/dev/null
}
printf '<!doctype html><style>*{margin:0}img{display:block;width:128px;height:128px}</style><img src="file://%s/icon.svg">' "$PWD" > "$TMP/icon.html"
shot "file://$TMP/icon.html" icon-128x128.png 128 128 1
shot "file://$TMP/icon.html" icon-256x256.png 128 128 2
shot "file://$PWD/banner.html" banner-772x250.png 772 250 1
shot "file://$PWD/banner.html" banner-1544x500.png 772 250 2
shot "file://$PWD/banner.html#fa" banner-772x250-fa_IR.png 772 250 1
shot "file://$PWD/banner.html#fa" banner-1544x500-fa_IR.png 772 250 2
sips -g pixelWidth -g pixelHeight "$OUT"/*.png
