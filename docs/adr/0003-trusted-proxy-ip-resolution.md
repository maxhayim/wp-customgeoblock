# ADR 0003 — Forwarding headers only from trusted peers

**Status:** accepted (0.1.0)

## Context
Many plugins read `X-Forwarded-For` or `CF-IPCountry` unconditionally, letting any visitor choose their IP or country.

## Decision
Only `REMOTE_ADDR` is trusted by default. Cloudflare headers are read only from Cloudflare's published ranges when *Behind Cloudflare* is on; other forwarding headers only from configured proxies, walking the chain right to left.

## Consequences
- Secure by default; spoofing tests are part of the unit and e2e suites.
- Sites behind an unconfigured proxy see the proxy's IP until the administrator configures it; setup shows the incoming headers to make this obvious.
