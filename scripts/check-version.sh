#!/usr/bin/env bash
# Verify that every place that states the plugin version agrees.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
header=$(sed -n 's/^ \* Version:[[:space:]]*//p' customgeoblock.php | head -1)
const=$(sed -n "s/.*define( 'CUSTOMGEOBLOCK_VERSION', '\([^']*\)'.*/\1/p" customgeoblock.php | head -1)
stable=$(sed -n 's/^Stable tag:[[:space:]]*//p' readme.txt | head -1)
changelog=$(sed -n 's/^## \[\([0-9][^]]*\)\].*/\1/p' CHANGELOG.md | head -1)
pot=$(sed -n 's/^"Project-Id-Version: CustomGeoBlock \([^\\]*\)\\n"$/\1/p' languages/customgeoblock.pot | head -1)
status=0
for pair in "readme.txt Stable tag:$stable" "CUSTOMGEOBLOCK_VERSION:$const" "CHANGELOG.md:$changelog" "languages/customgeoblock.pot:$pot"; do
  name=${pair%:*}; value=${pair##*:}
  if [ "$value" != "$header" ]; then
    echo "Version mismatch: plugin header says '$header' but $name says '$value'" >&2
    status=1
  fi
done
[ $status -eq 0 ] && echo "Version $header is consistent."
exit $status
