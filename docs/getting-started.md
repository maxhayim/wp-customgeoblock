# Getting started

CustomGeoBlock does nothing to visitors until you enable a rule, a restriction or an IP list.

## 1. Install and run setup

1. Install `customgeoblock.zip` (Plugins → Add New → Upload Plugin) and activate it.
2. Open **CustomGeoBlock**. The setup screen shows the IP address and headers your request arrived with:
   - **Behind Cloudflare** — tick it if Cloudflare proxies the site (orange cloud). Cloudflare headers are then trusted, but only from Cloudflare's IP ranges.
   - **Other trusted proxies** — your own load balancer or reverse proxy addresses. Leave empty if visitors connect directly.
   - **Statistics / log / cache isolation** — statistics are anonymous counters; the visitor log is off by default.
3. Save. No rules exist yet.

## 2. Give it a way to know the country

Country, region, city and ASN conditions need a source. Without one they are *unknown* and do not match.

| Source | Cost | Gives | Setup |
| --- | --- | --- | --- |
| Cloudflare `CF-IPCountry` | free with Cloudflare | country | tick "Behind Cloudflare" |
| MaxMind GeoLite2 | free, registration | country, city, region, ASN | account ID + license key, or upload `.mmdb` |
| IP2Location LITE | free, registration | country (DB1), city (DB3…) | download token, or upload `.BIN` |
| MaxMind GeoIP2 / IP2Location commercial | paid | higher accuracy, Anonymous IP | as above |
| Your HTTPS JSON service | varies | configurable | Detection Providers → Custom HTTP provider (sends visitor IPs to that service) |

Browser-language conditions need no database.

## 3. Create the destination page

**Custom Pages → Create from a template** makes a draft page. Edit it like any page, publish it. Templates for welcome, access-denied, VPN-information and maintenance pages are set to `noindex, follow` and left out of sitemaps; regional and language pages are left indexable unless you change it in the page's **CustomGeoBlock** box.

## 4. Add a rule

**Rules → Add rule…**, or **Example library → Add as disabled rule**. A rule is:

- **When** — conditions (AND / OR / NOT, nested groups).
- **Except when** — exceptions.
- **Where** — URL scope (empty = every front-end URL).
- **Then** — the action.

Save it disabled, then test.

## 5. Test with the simulator

**Rule Simulator** evaluates a hypothetical visitor without side effects. It shows the decision, the HTTP status and `Location`, the robots directives for the requested URL and for the destination page, whether each is in the sitemap, and a trace of every rule.

## 6. Enable

Enable the rule from the list. If it would block your own front-end visits you get a warning; the dashboard is never blocked.

## If something goes wrong

See [troubleshooting.md](troubleshooting.md). Quick stop: `define( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT', true );` in `wp-config.php`.
