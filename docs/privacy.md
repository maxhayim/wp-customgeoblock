# Privacy

## Defaults

- No visitor log. No IP storage.
- Statistics (if enabled) are daily counters per country, primary language, rule, action and VPN / proxy / Tor status — no IPs, no URLs with query strings.
- Local databases: no visitor data leaves the server.
- Nothing is sent to the plugin author. No telemetry.

## Cookies (first-party, only when needed)

| Cookie | Set when | Content | Lifetime |
| --- | --- | --- | --- |
| `cgb_pref` | visitor uses the selector | chosen language / region / "original" | *Remember visitor choice* (default 180 days) |
| `cgb_v` | an enabled rule uses *first-time / returning* | `1` | *Remember visitor choice* (default 180 days) |
| `cgb_w_…` | a welcome page is shown | `1` | session / once / N days |
| `cgb_n_…` | a notice is dismissed (set by the page's script) | `1` | session or N days |

All are `SameSite=Lax` and `Secure` on HTTPS; those set by PHP are also `HttpOnly`. None identify the visitor.

## Visitor log (opt-in)

Records time, country, region, primary language, VPN / proxy / Tor status, rule, action, path (no query string), destination, HTTP status and provider. IP storage: none / anonymised (/24 for IPv4, /48 for IPv6) / full. Retention (default 30 days) and a row limit are enforced daily. Export as CSV (formula-safe) or JSON; delete everything any time.

## External services

Only those you configure — see `readme.txt` → *External services*. The custom HTTP provider is the only one that receives visitor IPs.

## Privacy policy text

Settings → Privacy → Policy Guide contains suggested text covering IP and language use, the cookies, optional logging and external services. It is the same for every configuration: remove the parts for features you have not enabled.

## Erasure

Logs are not linked to WordPress users, so personal-data export/erasure requests do not find entries. Delete the log (Visitor Logs → Delete all logs) if a request concerns an IP you stored.
