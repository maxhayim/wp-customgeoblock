# Languages and Chinese visitors

## How browser languages are read

The `Accept-Language` header is parsed into tags with quality values, e.g.
`zh-CN,zh;q=0.9,en-US;q=0.8` → `zh-CN (1.0)`, `zh (0.9)`, `en-US (0.8)`.
Tags with `q=0` are ignored. At most 24 tags and 1024 bytes are read.

Conditions:

- **Browser language** — matches if *any* listed language matches (scope *any*), or only the first (*primary*), with an optional minimum quality.
- **Primary preferred language** — only the first tag.

### Smart matching (default)

A pattern matches a tag when every subtag *present in the pattern* matches. Scripts are inferred where the region implies one:

| Tag | Treated as |
| --- | --- |
| zh-CN, zh-SG, zh-MY | zh-Hans-… |
| zh-TW, zh-HK, zh-MO | zh-Hant-… |
| sr-RS / sr-ME | sr-Cyrl / sr-Latn |
| pa-IN / pa-PK | pa-Guru / pa-Arab |

So pattern `zh` matches every Chinese tag, `zh-Hans` matches `zh-CN` and `zh-Hans`, and `zh-Hant` matches `zh-TW`, `zh-HK`, `zh-Hant`. **Exact** mode compares whole tags.

## Chinese-visitor recipes

All are in the example library and are added **disabled**.

**Simplified Chinese landing page**
`Country is CN` **OR** `Browser language matches zh-Hans, zh` → redirect 302 to `/zh-cn/`.
The language condition also catches visitors from China using a VPN whose exit is elsewhere.

**Traditional Chinese** (place above the Simplified rule)
`Primary language matches zh-Hant` → `/zh-tw/`.

**Regions**: `Country is HK, MO, TW, SG` → a regional page.

**VPN notice**: `Browser language matches zh` **AND** `VPN is detected or suspected` → a Chinese banner linking to the Chinese page.

### Make the Chinese page non-indexed but crawlable

On `/zh-cn/` open the **CustomGeoBlock** box: *Override robots* → `noindex`, `follow`; *Sitemap: exclude*; *hreflang: exclude*. The homepage is untouched. Use the simulator preset *US, Chinese browser* to confirm: 302 → `/zh-cn/`, homepage robots *unchanged*, destination `noindex, follow`, sitemap *excluded*.

If you **want** the Chinese page indexed (for Chinese search), leave it indexable and consider hreflang between it and the original instead of redirecting crawlers.

## Letting visitors choose

`[customgeoblock_selector type="language" languages="en,zh-CN,zh-TW" show_original="1"]` renders links (or `style="dropdown"`) in each language's own name. "Original website" turns off content rules for that visitor.

## Notes

- Crawlers usually send no `Accept-Language`, so language-only rules do not redirect them.
- `zh` without a script is ambiguous; smart matching treats it as matching both `zh-Hans` and `zh-Hant` patterns only when the pattern is plain `zh`.
