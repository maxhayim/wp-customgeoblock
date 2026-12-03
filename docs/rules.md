# Rules, conditions and actions

## Evaluation order

1. Protected requests are never touched: wp-admin, AJAX, cron, REST, XML-RPC, WP-CLI, `wp-login.php`, sitemaps, `robots.txt`, `/.well-known/`, favicon, static files, WooCommerce callbacks and (by default) cart / checkout / account, your **additional protected paths**, and loopback requests from WordPress itself.
2. Enforcement disabled (emergency switch or `CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT`) → nothing happens.
3. **IP / ASN allowlist** → allowed, nothing else runs.
4. **IP / ASN blocklist** → 403.
5. **Geographic restrictions** → configured status.
6. **Rules**, by priority (lower first), then list order:
   - disabled, out-of-schedule and out-of-scope rules are skipped;
   - a matching **notice** is collected and evaluation continues;
   - the first other matching rule decides (allow, block, page, redirect, welcome, maintenance).

**Bypass roles** (administrator by default) skip block and maintenance actions only, so administrators can still preview redirects and pages. Use the simulator with a "Logged out" user to see what visitors get.

## Conditions

| Group | Fields |
| --- | --- |
| Visitor | country, continent, region (ISO 3166-2), city, browser language, primary language |
| Network | IP / CIDR / range, VPN, proxy, Tor, datacenter, ASN, network provider |
| Request | homepage, page, post, post type, category, URL path (equals / starts with / wildcard / regex), full URL, WooCommerce page |
| User | logged in, role, first-time / returning, visitor-selected language, visitor-selected region, cookie |
| Time | date range, time of day (overnight windows allowed), weekday — in the site time zone |

Every condition and group can be negated (**NOT**). Groups nest up to four levels.

### Unknown values

A condition that cannot be decided (no database, private IP, provider error) is *unknown*. Logic is three-valued: `unknown AND false = false`, `unknown OR true = true`, otherwise unknown. A rule whose result is unknown does **not** match unless you set *When a value is unknown* to *Match*. This keeps an outage of a data source from silently blocking everyone.

### Regular expressions

Regex conditions are validated on save, run with a backtracking limit, and a pattern that fails at run time does not match.

## Actions

| Action | Status | Notes |
| --- | --- | --- |
| Allow | — | Stops evaluation. |
| Block | 403 or 451 | Your page, or a built-in page with message and contact link. |
| Custom page | 200 | Same URL; replacement page content. The original URL keeps its canonical and indexing. |
| Redirect | 302 (default), 307, 301, 308 | To a page or an allowed URL. Query string optional. Not applied to POST unless enabled. Skipped when the destination is the current URL. |
| Welcome | 302 / 200 | Redirect-and-return, same-URL or interstitial; per session, once, every N days, every visit. |
| Maintenance | 503 | `Retry-After` from the setting or the expected end time; never noindex. |
| Notice | — | Banner or modal; non-blocking; dismissal remembered in a cookie. |

## Validation and warnings

Saving a rule reports **errors** (the rule is kept disabled) and **warnings**:

- no destination page, unpublished page, disallowed external host, end before start;
- permanent redirect selected;
- same-URL replacement with a page that has noindex (allowed — the original URL is unaffected — but worth knowing);
- homepage as a destination;
- a rule that can never be reached because an earlier one always matches first;
- lockout risk for your own visits.

## Schedules

Start and end are local times in the rule's time zone (or the site's). Outside the window the rule is skipped.

## Visitor choices

When **Visitor choices override detection** is on, the selector (`[customgeoblock_selector]`, block or widget) stores the visitor's chosen language / region or "original site" in the `cgb_pref` cookie. Content rules with *Respect the visitor's choice* (default) then use the chosen language instead of the browser's, and "original site" switches them off. Block and maintenance actions ignore choices.
