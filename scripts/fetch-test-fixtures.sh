#!/usr/bin/env bash
# Downloads MaxMind's public *test* databases (not real geolocation data) used
# to check the MMDB reader against files produced by MaxMind's own writer.
# They are fetched at test time and never committed or packaged.
set -euo pipefail
dir="$(cd "$(dirname "$0")/.." && pwd)/tests/fixtures"
mkdir -p "$dir"
base="https://raw.githubusercontent.com/maxmind/MaxMind-DB/main/test-data"
for f in GeoIP2-City-Test.mmdb GeoIP2-Country-Test.mmdb GeoLite2-ASN-Test.mmdb GeoIP2-Anonymous-IP-Test.mmdb; do
  curl -fsSL --retry 3 -o "$dir/$f" "$base/$f"
  echo "fetched $f"
done
