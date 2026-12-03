# Import and export

## Format

```json
{
  "format": "customgeoblock-config",
  "format_version": 1,
  "plugin_version": "0.1.0",
  "exported_at": "2026-12-02T10:00:00+00:00",
  "site": "https://example.com/",
  "page_refs": { "42": { "id": 42, "slug": "zh-cn", "path": "/zh-cn/", "title": "中文" } },
  "rules": [ … ],
  "settings": { … },
  "ip_lists": [ { "list_key": "allow", "spec": "198.51.100.10", "note": "office", "expires_at": null } ],
  "pages": [ { "page": 42, "meta": { … }, "seo": { … } } ]
}
```

Never exported: credentials, Cloudflare ranges, setup state. Each part (rules, settings, IP lists, pages) can be exported on its own.

## Import

1. **Preview** — validates the format and version, maps pages by path then slug, counts rules, conflicts and entries, and runs the lockout check against your current IP.
2. **Apply** — a backup of the current configuration is taken first. By default (*safe import*):
   - every imported rule is disabled;
   - geographic restrictions are switched off;
   - IP blocklist entries are skipped;
   - rules whose page was not found are disabled.

   Untick safe import to keep enabled flags and import blocklists.

Modes: **merge** (rules with the same id are overwritten, others added) or **replace**.

A file from a newer format version is refused.

## Backups

The last five backups (before each import, restore and `wp customgeoblock reset-access`) are listed under Import / Export and can be restored.

## WP-CLI

```sh
wp customgeoblock export --file=config.json
wp customgeoblock import config.json --dry-run
wp customgeoblock import config.json --mode=merge
```
