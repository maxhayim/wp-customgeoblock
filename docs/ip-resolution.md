# Visitor IP resolution

Country and IP rules are only as trustworthy as the IP address they use. Headers such as `X-Forwarded-For` can be sent by anyone, so CustomGeoBlock only reads them from **trusted peers**.

## Algorithm

1. Start with `REMOTE_ADDR` (the TCP peer).
2. If the peer is a **Cloudflare address** and *Behind Cloudflare* is on, use `CF-Connecting-IP`.
3. Else, if the peer is a **trusted proxy**, read the configured header (`X-Forwarded-For`, `X-Real-IP` or `Forwarded`) and walk the chain **right to left**, skipping trusted proxies; the first untrusted address is the visitor.
4. Invalid entries end the walk; the last trusted hop is used.
5. Otherwise `REMOTE_ADDR` is the visitor. Forwarding headers from untrusted peers are ignored (and noted in diagnostics).

IPv4-mapped IPv6 (`::ffff:203.0.113.5`) is normalised to IPv4. Ports and brackets are removed.

Cloudflare ranges: bundled list, refreshed from cloudflare.com when *Behind Cloudflare* is on and updates run.

## Common setups

| Setup | Configure |
| --- | --- |
| Direct (no proxy) | nothing |
| Cloudflare | *Behind Cloudflare* |
| Cloudflare + your own Nginx / load balancer | *Behind Cloudflare* + the balancer's address under trusted proxies |
| AWS ALB / Google LB / Docker / Kubernetes ingress | the balancer's private range, e.g. `10.0.0.0/8`, under trusted proxies |
| Sucuri / other WAF | the WAF's published ranges under trusted proxies |

## Checking

**System Information → IP detection** shows the resolved IP, which header it came from, `REMOTE_ADDR`, whether the request came through Cloudflare and why forwarded headers were ignored. If every visitor appears as your proxy's address, add that proxy to the trusted list.
