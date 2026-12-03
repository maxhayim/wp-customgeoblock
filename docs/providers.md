# Detection providers and databases

Providers are tried in the order shown under **Detection Providers**. For each field (country, continent, region, city, ASN, network provider) the first provider that returns a value wins; continent is derived from country when no provider gives it. External providers are skipped when the country is already known locally. Results are cached per IP in the object cache (`customgeoblock` group, default 1 hour), except for requests that arrived through Cloudflare, whose headers are per-request.

| Provider | Data | Visitor data leaves the server? |
| --- | --- | --- |
| Cloudflare headers | country (`CF-IPCountry`), continent / region / city if Cloudflare adds them | no |
| MaxMind database | country, continent, region, city (City editions), ASN and organisation (ASN edition) | no |
| IP2Location database | country, region and city (DB3+) | no |
| Custom HTTP provider | whatever your JSON paths map | **yes** — the IP goes to your service |

Cloudflare's `XX` (unknown) and `T1` (Tor) country codes are not treated as countries; `T1` marks the request as Tor.

## Database storage

Files live in `wp-content/customgeoblock-data/`, protected by `.htaccess`, `web.config` and `index.php`. On Nginx the deny files do nothing: define `CUSTOMGEOBLOCK_DATA_DIR` outside the web root, or add

```nginx
location ^~ /wp-content/customgeoblock-data/ { deny all; }
```

**System Information** warns when it cannot confirm the directory is private.

## Installing a database

- **Upload** `.mmdb`, `.BIN`, or the vendor's `.tar.gz` / `.zip`. The file is validated (MaxMind metadata and a test lookup; IP2Location header) before replacing the current one.
- **Automatic download**:
  - MaxMind: account ID and license key ([free GeoLite2 account](https://www.maxmind.com/en/geolite2/signup)). Editions default to GeoLite2-Country and GeoLite2-ASN. The download's SHA-256 is verified against MaxMind's checksum file.
  - IP2Location: download token ([free LITE account](https://lite.ip2location.com/)); package code, e.g. `DB1LITEBINIPV6` (country) or `DB3LITEBINIPV6` (city).
- Updates run with WP-Cron (daily / weekly / monthly) when *Automatic updates* is on, or with **Update all** / `wp customgeoblock update-databases`.

Every install is atomic: the new file is written next to the old one, validated, then renamed. The previous version is kept for **Roll back**. A failed download never removes the working database.

## Credentials

Stored encrypted (libsodium secretbox, key derived from your site's auth salt) and never shown again, or defined in `wp-config.php`, which wins:

```php
define( 'CUSTOMGEOBLOCK_MAXMIND_LICENSE_KEY', '…' );
define( 'CUSTOMGEOBLOCK_IP2LOCATION_TOKEN', '…' );
define( 'CUSTOMGEOBLOCK_HTTP_PROVIDER_KEY', '…' );
```

Changing the auth salts makes stored credentials unreadable; enter them again.

## Licences and attribution

CustomGeoBlock bundles **no** geolocation data. You download databases under your own account and are responsible for their terms:

- GeoLite2 is licensed by MaxMind under the GeoLite2 End User License Agreement and requires attribution: "This product includes GeoLite2 data created by MaxMind, available from https://www.maxmind.com".
- IP2Location LITE is licensed under CC BY-SA 4.0 and requires attribution: "This site or product includes IP2Location LITE data available from https://lite.ip2location.com".

## Custom HTTP provider

URL template with `{ip}` and optional `{key}`, HTTPS only, requested with `wp_safe_remote_get` and a timeout (default 2 s). Map fields with dot paths (`country_code`, `location.country.iso_code`). Failures are treated as unknown. Disclose the service in your privacy policy.

## Adding a provider in code

Implement `CustomGeoBlock\Providers\GeoProviderInterface` and register it:

```php
add_action( 'customgeoblock_register_geo_providers', function ( $resolver ) {
	$resolver->add( new My_Geo_Provider() );
} );
```

See [developers.md](developers.md).
