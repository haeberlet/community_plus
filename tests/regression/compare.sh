#!/usr/bin/env bash
#
# Compares the screenshots of two runs of browser.py: number of differing
# pixels per screenshot (3 % tolerance), largest differences first.
#
#   tests/regression/compare.sh shots-before shots-after [docker-image]
#
# Uses ImageMagick (magick) if installed, otherwise the given Docker image,
# e.g. the Piwigo image with Imagick of the test gallery.
set -euo pipefail

before="${1:?directory of the first run}"
after="${2:?directory of the second run}"
image="${3:-}"

script='for f in "$0"/*.png; do n=$(basename "$f"); if [ -f "$1/$n" ]; then d=$(magick compare -metric AE -fuzz 3% "$f" "$1/$n" null: 2>&1 || true); echo "${d%% *} $n"; else echo "missing $n"; fi; done'

if command -v magick >/dev/null 2>&1; then
  sh -c "$script" "$before" "$after" | sort -rn
elif [ -n "$image" ]; then
  root="$(cd "$(dirname "$before")" && pwd)"
  docker run --rm -v "$root":/w -w /w --entrypoint sh "$image" -c "$script" "$(basename "$before")" "$(basename "$after")" | sort -rn
else
  echo "ImageMagick not found: install it or name a Docker image with magick" >&2
  exit 1
fi
