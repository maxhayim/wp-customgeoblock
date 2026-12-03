# VPN, proxy, Tor and datacenter detection

## What the results mean

Each category (VPN, proxy, Tor, datacenter) gets one of:

| Status | Meaning |
| --- | --- |
| detected | a source you trust lists this address in the category |
| suspected | a weaker signal (a list marked "suspected", hosting ASN with *Datacenter ⇒ suspected VPN*, proxy-header heuristic) |
| not detected | at least one source that covers the category was checked and did not list it |
| unknown | no source covers the category, or the IP is unknown |

When sources disagree, the strongest evidence wins (detected > suspected > not detected > unknown).

Conditions offer *detected*, *suspected*, *detected or suspected* and *not detected*. *Unknown* follows the rule's unknown setting.

## Sources

| Source | Covers | Notes |
| --- | --- | --- |
| Official Tor exit list (check.torproject.org) | Tor | free, no account; refreshed with database updates; needs ≥100 entries to replace the current list |
| Cloudflare `CF-IPCountry: T1` | Tor | when behind Cloudflare |
| MaxMind GeoIP2 Anonymous IP | VPN, proxy, Tor, datacenter | commercial; used automatically when installed |
| Hosting ASNs | datacenter | needs an ASN database; the bundled list is a starting suggestion |
| Your IP lists | any | plain-text HTTPS feeds you are licensed to use, marked detected or suspected |
| Proxy-header heuristic | proxy (suspected) | `Via` / `X-Forwarded-For` from untrusted peers; off by default |
| Custom HTTP service | configurable | sends IPs externally |

## Limits

- No list is complete. Residential and mobile VPNs, new servers, private proxies and corporate networks are routinely missed.
- Shared addresses (carrier-grade NAT, universities, offices) can be misclassified.
- Many legitimate users use VPNs for privacy or work. Prefer a notice or an information page over blocking, and do not block on *suspected* alone.

## Chinese visitors on VPNs

Visitors from mainland China often use a VPN and appear to come from elsewhere. Match them by **browser language** (`zh-Hans`, `zh`) rather than by VPN status; the VPN condition only adds context, e.g. for a notice.
