# ADR 0004 — Page-level SEO isolation and temporary redirects

**Status:** accepted (0.1.0)

## Context
Regional landing pages are often meant to stay out of search results, but a mistake in a geo plugin can noindex or replace the whole site in search engines.

## Decision
- Robots directives are emitted only for pages that opt in (`_cgb_seo.managed`), through core `wp_robots` and SEO-plugin filters.
- Same-URL replacement keeps the original URL's canonical and never carries the replacement page's noindex.
- Redirects default to 302; permanent redirects warn.
- Maintenance is 503 + `Retry-After`, never noindex.
- noindex on the homepage / posts page needs explicit confirmation.

## Consequences
- The original site's indexing cannot be changed as a side effect of a rule.
- Some duplication of logic across SEO-plugin integrations; each is a thin adapter.
