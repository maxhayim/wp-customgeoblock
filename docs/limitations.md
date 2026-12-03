# Known limitations

## Detection

- IP geolocation is approximate. Free databases are less accurate than commercial ones, particularly for regions and cities.
- VPN, proxy and datacenter detection is incomplete by nature; residential and mobile VPNs are mostly undetectable. Without a commercial Anonymous IP database or your own feeds, only Tor (official exit list) and hosting ASNs are classified.
- Browser language is a preference, not a nationality. Shared and corporate computers, and users who set English for convenience, will be classified by their setting.
- Visitors who block or alter `Accept-Language` are not matched by language conditions.

## Caching

- Caches in front of PHP (CDN "cache everything", Varnish, host caches) can serve a stored response before the plugin runs. The plugin cannot prevent that; see [caching.md](caching.md).
- Marking responses `no-store` lowers cache hit rates for URLs covered by visitor-dependent rules.

## SEO

- Search engines decide how they treat directives. Baidu's support for `X-Robots-Tag` is undocumented.
- SEOPress canonical integration is not implemented.
- Blocking or maintenance responses served to crawlers for long periods can drop URLs from indexes.

## Product

- No per-language URL structure, translation management or content duplication: destination pages are ordinary pages you create.
- Rule groups nest at most four levels in data, three in the visual editor.
- The admin UI has not had a formal accessibility audit.
- Translations other than English are machine-assisted drafts for 15 visitor-facing strings and need native-speaker review.
- Multisite, PHP versions other than 7.4 and 8.3 inside WordPress, and third-party SEO / cache / multilingual integrations have not been tested yet — see [testing/test-results.md](testing/test-results.md).

## Legal

Geo-blocking can be required, permitted or restricted depending on jurisdiction (for example EU rules on unjustified geo-blocking for consumer sales). You are responsible for how you use it.
