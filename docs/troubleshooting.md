# Troubleshooting

## I'm locked out of the site's front end

The dashboard is never blocked: log in at `/wp-login.php` and disable the rule. Otherwise:

1. `define( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT', true );` in `wp-config.php`.
2. `wp customgeoblock emergency-disable`.
3. Rename `wp-content/plugins/customgeoblock` via SFTP.

## Country is always "unknown"

- No provider is configured or available: **Detection Providers**.
- Behind Cloudflare but *Behind Cloudflare* is off, or a proxy between Cloudflare and WordPress is not trusted (System Information → IP detection shows `REMOTE_ADDR`).
- Local / private IPs (development) have no country. Use the simulator.

## Everyone gets the same country (often your server's or CDN's)

Your proxy's address is being used as the visitor's. Add the proxy to **trusted proxies** or enable *Behind Cloudflare*.

## Redirect happens for the wrong people / old behaviour persists

A page cache in front of WordPress is serving stored responses. See [caching.md](caching.md). Test with `curl -sI` and look at `cache-control` and the cache's hit header.

## Redirect loop

CustomGeoBlock does not redirect to the URL being requested. Loops come from two rules sending visitors to each other's destinations, or a server / CDN redirect (trailing slash, language plugin). Use the simulator on the destination URL, and check for other redirect plugins.

## The Chinese page is not excluded from the sitemap

Open the page's **CustomGeoBlock** box: *Override robots* must be ticked and *Sitemap* set to *exclude* (or *automatic* with noindex). Sitemaps may be cached by your SEO plugin — regenerate them.

## Uploads of databases fail

Raise `upload_max_filesize` / `post_max_size`, or copy the file to `wp-content/customgeoblock-data/` with SFTP using the canonical name (`GeoLite2-Country.mmdb`, `GeoLite2-City.mmdb`, `GeoLite2-ASN.mmdb`, `IP2LOCATION.BIN`).

## Scheduled updates do not run

WP-Cron needs traffic or a system cron hitting `wp-cron.php`. Run `wp customgeoblock update-databases` from a system cron instead.

## Getting help

System Information → **Download report** (IPs anonymised, credentials removed) and open an issue with the report and the rule (exported).
