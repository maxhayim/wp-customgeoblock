#!/usr/bin/env bash
# Regenerate languages/customgeoblock.pot with GNU gettext (WordPress keywords).
# `wp i18n make-pot . languages/customgeoblock.pot` produces an equivalent file.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
VERSION=$(sed -n 's/^ \* Version:[[:space:]]*//p' customgeoblock.php | head -1)
KW=(--keyword=__ --keyword=_e --keyword=esc_html__ --keyword=esc_html_e --keyword=esc_attr__ --keyword=esc_attr_e
    --keyword=_x:1,2c --keyword=_ex:1,2c --keyword=esc_html_x:1,2c --keyword=esc_attr_x:1,2c
    --keyword=_n:1,2 --keyword=_nx:1,2,4c --keyword=_n_noop:1,2 --keyword=_nx_noop:1,2,3c)
TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
find customgeoblock.php uninstall.php includes templates -name '*.php' | LC_ALL=C sort > "$TMP/php.txt"
xgettext --from-code=UTF-8 --language=PHP "${KW[@]}" --add-comments=translators: --sort-by-file \
  --package-name=CustomGeoBlock --package-version="$VERSION" --msgid-bugs-address="https://github.com/maxhayim/wp-customgeoblock/issues" \
  -f "$TMP/php.txt" -o "$TMP/php.pot"
find assets/js -name '*.js' | LC_ALL=C sort > "$TMP/js.txt"
xgettext --from-code=UTF-8 --language=JavaScript "${KW[@]}" --add-comments=translators: --sort-by-file \
  -f "$TMP/js.txt" -o "$TMP/js.pot" 2>/dev/null || true
if [ -s "$TMP/js.pot" ]; then
  msgcat --use-first "$TMP/php.pot" "$TMP/js.pot" -o "$TMP/all.pot"
else
  cp "$TMP/php.pot" "$TMP/all.pot"
fi
# Header fields WordPress tooling expects.
sed -e 's/^"Project-Id-Version: .*\\n"$/"Project-Id-Version: CustomGeoBlock '"$VERSION"'\\n"/' \
    -e 's/^"Content-Type: text\/plain; charset=CHARSET\\n"$/"Content-Type: text\/plain; charset=UTF-8\\n"/' \
    -e '/^"Language: \\n"$/a\
"X-Domain: customgeoblock\\n"' \
    -e 's/^# SOME DESCRIPTIVE TITLE\.$/# CustomGeoBlock translations template./' \
    -e 's/^# Copyright (C) YEAR THE PACKAGE.S COPYRIGHT HOLDER$/# Copyright (C) 2026 Max Hayim/' \
    -e 's/^# This file is distributed under the same license as the CustomGeoBlock package\.$/# This file is distributed under the GPL-3.0-or-later license./' \
    -e '/^#, fuzzy$/d' \
    "$TMP/all.pot" > languages/customgeoblock.pot
echo "Strings: $(grep -c '^msgid "' languages/customgeoblock.pot)"
