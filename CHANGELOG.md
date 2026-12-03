# Changelog

All notable changes to CustomGeoBlock are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-03

First release.

### Added

- Rule engine with AND / OR / NOT, nested groups, exceptions, URL scope, priorities, schedules with time zones and three-valued handling of unknown values.
- Actions: allow, block (403 / 451), same-URL custom page, redirect (302 default; 301 / 307 / 308), welcome page (redirect-and-return, same-URL, interstitial), conditional maintenance (503 + Retry-After), banner and modal notices.
- 30 condition types covering geography, language, network classification, request, user and time.
- Geolocation from Cloudflare headers, MaxMind (pure-PHP MMDB reader), IP2Location (BIN reader) and a configurable HTTPS JSON service.
- VPN / proxy / Tor / datacenter classification with detected / suspected / not detected / unknown states.
- Trusted-proxy IP resolution with Cloudflare range verification.
- Per-page SEO: robots directives, X-Robots-Tag, canonical, per-engine directives, sitemap and hreflang exclusion, SEO plugin integrations, homepage noindex guard.
- Same-URL replacement that keeps the original URL's canonical and indexing.
- Cache isolation for visitor-dependent responses.
- Admin: dashboard, rules with visual builder and example library, custom pages with templates, welcome and maintenance overviews, geographic restrictions, IP access control, VPN / proxy detection, SEO & indexing, detection providers and databases, visitor logs and statistics, rule simulator, import / export with backups, settings, system information, help.
- Database management: upload, automatic download with checksum verification (MaxMind), validation, atomic install and rollback.
- Language / region selector: shortcode, block and widget.
- REST API (`customgeoblock/v1`) and WP-CLI (`wp customgeoblock`).
- Emergency switch, `CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT` constant and lockout checks.
- Multisite: per-site configuration and network defaults.
- Privacy: logging off by default, IP anonymisation, retention limits, suggested policy text.
- Translations of visitor-facing strings for zh_CN, zh_TW, es_ES, de_DE, fr_FR, ja and pt_BR (pending native-speaker review).

[0.1.0]: https://github.com/maxhayim/wp-customgeoblock/releases/tag/v0.1.0
