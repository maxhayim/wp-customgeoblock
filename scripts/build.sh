#!/usr/bin/env bash
# Build the installable ZIP (top-level folder customgeoblock/), a versioned
# copy and SHA256SUMS.txt in dist/. Uses only files tracked for distribution
# (see .distignore). Does not publish anything.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
bash scripts/check-version.sh
VERSION=$(sed -n 's/^ \* Version:[[:space:]]*//p' customgeoblock.php | head -1)
DIST="$ROOT/dist"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/customgeoblock" "$DIST"
EXCLUDES=()
while IFS= read -r line; do
  [[ -z "$line" || "$line" == \#* ]] && continue
  EXCLUDES+=("--exclude=$line")
done < .distignore
rsync -a "${EXCLUDES[@]}" ./ "$STAGE/customgeoblock/"
# Never ship detection databases, logs or fixtures.
find "$STAGE/customgeoblock" \( -name '*.mmdb' -o -name '*.BIN' -o -name '*.bin' -o -name '.DS_Store' -o -name '*.log' \) -delete
rm -f "$DIST/customgeoblock.zip" "$DIST/customgeoblock-$VERSION.zip" "$DIST/SHA256SUMS.txt"
# Deterministic timestamps and order for reproducible archives.
find "$STAGE/customgeoblock" -exec touch -h -t 202601010000 {} +
(cd "$STAGE" && find customgeoblock -print | LC_ALL=C sort | zip -X -q "$DIST/customgeoblock.zip" -@)
cp "$DIST/customgeoblock.zip" "$DIST/customgeoblock-$VERSION.zip"
if command -v sha256sum >/dev/null; then SUM="sha256sum"; else SUM="shasum -a 256"; fi
(cd "$DIST" && $SUM customgeoblock.zip "customgeoblock-$VERSION.zip" > SHA256SUMS.txt)
echo "Built:"
ls -l "$DIST"
cat "$DIST/SHA256SUMS.txt"
