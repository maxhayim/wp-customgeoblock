# Caching

A full-page cache that stores one visitor's response and serves it to everyone would show the Chinese redirect, or a block page, to the wrong people. CustomGeoBlock prevents that for caches that run **inside** WordPress and gives you the signals to configure caches that run **in front of** it.

## What the plugin sends

When a response depends on the visitor (a rule matched, or a rule had to look at visitor attributes to decide):

- `Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0`
- `Vary: Accept-Language, Cookie`
- `DONOTCACHEPAGE` and `DONOTCDN` constants (WP Rocket, W3 Total Cache, WP Super Cache, many hosts)
- `litespeed_control_set_nocache` (LiteSpeed Cache)
- `cf-edge-cache: no-cache` (Cloudflare APO; setting *Cloudflare APO bypass header*)
- `X-Accel-Expires: 0` (Nginx proxy caches that honour it)

Modes (Settings → Caching):

| Mode | Behaviour |
| --- | --- |
| Automatic (default) | only visitor-dependent responses are marked |
| Strict | every front-end response is marked while any rule is active |
| Off | nothing is marked; you configure variation yourself |

Pages that no rule could affect stay cacheable.

## Caches in front of WordPress

These answer **before PHP runs**, so the plugin cannot influence a cached hit:

| Layer | What to do |
| --- | --- |
| Cloudflare *Cache Everything* / Cache Rules | bypass cache for the URLs your rules cover, or vary by `CF-IPCountry` with a Cache Rule / Worker |
| Cloudflare APO | honours `cf-edge-cache: no-cache` on the response that would be cached |
| Varnish | pass requests for rule-covered URLs, or `hash_data(req.http.CF-IPCountry)` / Accept-Language |
| Nginx FastCGI / proxy cache | `fastcgi_cache_bypass` for rule-covered URLs, or add `$http_cf_ipcountry` to the cache key |
| Host caches (Kinsta, WP Engine, SiteGround…) | ask the host to exclude the URLs, or to vary on the country header |

Language-based rules need `Accept-Language` in the cache key or a bypass; varying on the raw header fragments the cache, so bypass is usually better.

## Checking

```sh
curl -sI -H 'Accept-Language: zh-CN' https://example.com/ | grep -iE 'cache-control|location|x-cache|cf-cache-status'
```

The dashboard lists cache plugins it detects. Detection is name-based and does not prove the cache is configured correctly.
