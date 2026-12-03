# SEO and indexing

CustomGeoBlock's SEO behaviour follows three rules:

1. **Page-level only.** Robots directives are output only on pages you configure. Nothing site-wide changes.
2. **The original URL is never collateral damage.** Redirects are temporary by default; same-URL replacement keeps the original URL's canonical and drops the replacement page's noindex; maintenance is 503 without noindex.
3. **Caches never mix visitors.** Visitor-dependent responses are `private, no-store`.

## Per-page settings

In the page editor, **CustomGeoBlock: page SEO & purpose → Override robots settings**:

| Setting | Output |
| --- | --- |
| index / noindex, follow / nofollow | `<meta name="robots">` via `wp_robots`, and `X-Robots-Tag` when restrictive |
| nosnippet, noimageindex, noarchive | as above |
| max-snippet, max-image-preview, max-video-preview | as above |
| Canonical URL | `<link rel="canonical">` (core and SEO plugins) |
| Per engine (googlebot, bingbot, baiduspider, yandex) | `<meta name="googlebot" …>` etc. Baidu does not document `X-Robots-Tag`, so only the meta tag is relied on there. |
| Sitemap: automatic / include / exclude | automatic = excluded when noindex |
| hreflang: automatic / exclude | removed from WPML / Polylang alternates |

Unticked: WordPress and your SEO plugin decide, as before.

**Homepage guard.** noindex on the page set as homepage or posts page is refused unless you tick the confirmation.

## SEO plugin integration

| Plugin | Robots | Canonical | Sitemap exclusion |
| --- | --- | --- | --- |
| WordPress core | `wp_robots` (priority 9999) | `get_canonical_url` | `wp_sitemaps_posts_query_args` |
| Yoast SEO | `wpseo_robots` | `wpseo_canonical` | `wpseo_exclude_from_sitemap_by_post_ids` |
| Rank Math | `rank_math/frontend/robots` | `rank_math/frontend/canonical` | `rank_math/sitemap/entry` |
| All in One SEO | `aioseo_robots_meta` | `aioseo_canonical_url` | `aioseo_sitemap_exclude_posts` |
| SEOPress | `seopress_titles_robots` | not integrated (set the canonical in SEOPress) | `seopress_sitemaps_single_query` |
| WPML / Polylang | `wpml_hreflangs`, `pll_rel_hreflang_attributes` | — | — |

Where CustomGeoBlock manages a page, its directives win. **SEO & Indexing** lists every managed page and flags disagreements with the SEO plugin's own per-page setting. Integration status: see [compatibility.md](compatibility.md).

## Rules and crawlers

Crawlers are visitors. A rule matching "country US" matches Googlebot crawling from the US. Language-only rules rarely match crawlers because they usually omit `Accept-Language`. Do not create rules that treat crawlers differently from users with the same attributes (cloaking).

| Action | What a crawler sees on the original URL |
| --- | --- |
| Redirect 302/307 | the redirect; the original URL stays the indexed one |
| Redirect 301/308 | the redirect; engines may replace the original URL — warned in the builder |
| Custom page (same URL) | the replacement content with the original canonical; no noindex |
| Block | 403 / 451 — repeated blocks can drop the URL |
| Maintenance | 503 + Retry-After — engines retry; keep windows short |

## Verifying

The simulator shows robots for the requested URL and the destination, `X-Robots-Tag`, canonical and sitemap status. From a terminal:

```sh
curl -sI https://example.com/zh-cn/ | grep -i x-robots-tag
curl -s https://example.com/wp-sitemap-posts-page-1.xml | grep zh-cn
```
