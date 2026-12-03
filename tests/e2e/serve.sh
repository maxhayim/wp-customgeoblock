#!/usr/bin/env bash
# Start WordPress Playground with a staged copy of the plugin and the test helper.
# Usage: tests/e2e/serve.sh [php-version] [port] [stage-dir]
set -euo pipefail
PHP="${1:-8.3}"
PORT="${2:-9400}"
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
STAGE="${3:-${TMPDIR:-/tmp}/cgb-e2e-stage}"
rm -rf "$STAGE"
mkdir -p "$STAGE/customgeoblock"
rsync -a --exclude vendor --exclude tests --exclude node_modules --exclude .git --exclude .github \
  --exclude composer.json --exclude composer.lock --exclude phpunit.xml.dist --exclude 'phpcs.xml*' \
  --exclude 'phpstan*' --exclude docs --exclude dist --exclude scripts --exclude .wordpress-org \
  "$ROOT/" "$STAGE/customgeoblock/"
cd "$HERE"
exec npx wp-playground-cli server --php="$PHP" --wp=latest --port="$PORT" \
  --mount="$STAGE/customgeoblock:/wordpress/wp-content/plugins/customgeoblock" \
  --mount="$HERE/mu:/wordpress/wp-content/mu-plugins" \
  --blueprint=blueprint.json \
  --define-bool WP_DEBUG true --define-bool WP_DEBUG_LOG true --define-bool WP_DEBUG_DISPLAY false
