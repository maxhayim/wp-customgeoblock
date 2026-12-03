# REST API

Namespace `customgeoblock/v1`. Every route requires the `manage_customgeoblock` capability (mapped to `manage_options`). Authenticate as for any WordPress REST call: cookie + `X-WP-Nonce` in the admin, or Application Passwords.

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/rules` | all rules |
| POST | `/rules` | create; body = rule JSON |
| GET | `/rules/{id}` | one rule |
| PUT / PATCH | `/rules/{id}` | replace a rule |
| DELETE | `/rules/{id}` | delete |
| POST | `/rules/{id}/enable` · `/disable` · `/duplicate` | change state / copy (copies are disabled) |
| POST | `/rules/reorder` | `{"ids": ["r_…", …]}` → priorities 10, 20, … |
| POST | `/rules/validate` | sanitise and validate without saving → `{rule, errors, warnings}` |
| GET | `/examples` | example library |
| POST | `/examples` | `{"key": "zh_hans_landing"}` → added disabled |
| POST | `/simulate` | simulator; optional `rules` array to test unsaved rules |
| GET | `/providers` | provider health and update status |
| GET | `/pages?search=` | pages and posts for pickers |

Save responses are `{rule, errors, warnings}`. A rule with errors is stored **disabled**. Enabling returns lockout warnings.

## Rule JSON

```json
{
  "id": "r_3f2a9c1b7d4e",
  "name": "Chinese Visitor Landing Page",
  "enabled": false,
  "priority": 20,
  "conditions": {
    "type": "group", "match": "any", "negate": false,
    "items": [
      { "type": "condition", "field": "country", "operator": "in", "value": ["CN"], "negate": false },
      { "type": "condition", "field": "language", "operator": "matches", "value": ["zh-Hans", "zh"],
        "options": { "scope": "any", "min_q": 0, "mode": "smart" } }
    ]
  },
  "exceptions": { "type": "group", "match": "any", "items": [] },
  "scope": { "type": "group", "match": "all", "items": [] },
  "action": { "type": "redirect", "target": "url", "url": "/zh-cn/", "status": 302, "preserve_query": false },
  "schedule": { "start": "", "end": "", "timezone": "" },
  "unknown": "no_match",
  "respect_preferences": true
}
```

## Simulate

```sh
curl -u admin:APP_PASSWORD -H 'Content-Type: application/json' \
  -d '{"url":"/","country":"US","accept_language":"zh-CN,zh;q=0.9"}' \
  https://example.com/wp-json/customgeoblock/v1/simulate
```

Inputs: `url, ip, country, region, city, asn, accept_language, vpn, proxy, tor, datacenter` (`detected|suspected|not_detected|unknown`), `role, returning, welcome_seen, pref_language, pref_region, date, time`. The response contains `decision` (type, rule, reason, trace), `response` (status, location, retry_after, robots, canonical, cache, sitemap, destination) and the detected `visitor` attributes.
