#!/usr/bin/env bash
# Regenerates favicon + PWA icons from docs/brand/logos/bukla-app-icon.svg.
# Renders with a local headless Chromium browser (Edge or Chrome); no project dependency.
#
#   bash scripts/generate-app-icons.sh
#
# Rounded icon (as designed): favicon.svg, favicon-32, icon-192, icon-512.
# Full-bleed square (rx=0): icon-maskable-512 and apple-touch-icon (the OS applies its own mask);
# the mark already sits inside the 80% maskable safe zone.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SRC="$ROOT/docs/brand/logos/bukla-app-icon.svg"
OUT="$ROOT/public/icons"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

BROWSER=""
for candidate in \
  "/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe" \
  "/c/Program Files/Microsoft/Edge/Application/msedge.exe" \
  "/c/Program Files/Google/Chrome/Application/chrome.exe" \
  "$(command -v chromium || true)" "$(command -v google-chrome || true)"; do
  if [ -n "$candidate" ] && [ -x "$candidate" ]; then BROWSER="$candidate"; break; fi
done
[ -n "$BROWSER" ] || { echo "No Edge/Chrome/Chromium found" >&2; exit 1; }

mkdir -p "$OUT"
cp "$SRC" "$ROOT/public/favicon.svg"
sed 's/ rx="20"//' "$SRC" > "$WORK/full-bleed.svg"

render() { # svg size outfile
  local html="$WORK/render-$2.html"
  printf '<!doctype html><html><body style="margin:0;background:transparent"><img src="%s" width="%s" height="%s" style="display:block"></body></html>' \
    "file:///$(cygpath -m "$1" 2>/dev/null || echo "$1")" "$2" "$2" > "$html"
  "$BROWSER" --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 \
    --default-background-color=00000000 --window-size="$2,$2" \
    --screenshot="$(cygpath -m "$3" 2>/dev/null || echo "$3")" \
    "file:///$(cygpath -m "$html" 2>/dev/null || echo "$html")" >/dev/null 2>&1
}

render "$SRC" 32 "$OUT/favicon-32.png"
render "$SRC" 192 "$OUT/icon-192.png"
render "$SRC" 512 "$OUT/icon-512.png"
render "$WORK/full-bleed.svg" 512 "$OUT/icon-maskable-512.png"
render "$WORK/full-bleed.svg" 180 "$OUT/apple-touch-icon.png"

ls -l "$OUT"
