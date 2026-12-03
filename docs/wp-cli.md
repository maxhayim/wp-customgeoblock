# WP-CLI

```text
wp customgeoblock rules [--format=table|json|csv|yaml]
wp customgeoblock enable <id>
wp customgeoblock disable <id> | --all
wp customgeoblock test <id> [--country=CN] [--lang="zh-CN"] [--url=/]
wp customgeoblock simulate [--url=/] [--ip=…] [--country=…] [--lang=…] [--vpn=…] [--tor=…] [--role=…] [--format=json]
wp customgeoblock providers
wp customgeoblock update-databases
wp customgeoblock export [--file=config.json]
wp customgeoblock import <file> [--mode=merge|replace] [--dry-run] [--keep-enabled]
wp customgeoblock emergency-disable
wp customgeoblock emergency-enable
wp customgeoblock reset-access [--yes]
```

- `test` evaluates one rule as if it were enabled and alone.
- `import` imports safely (rules disabled, restrictions off, blocklist skipped) unless `--keep-enabled`.
- `emergency-disable` stops enforcement immediately without changing rules. `emergency-enable` warns if the `wp-config.php` constant still disables enforcement.
- `reset-access` takes a backup, disables every rule, switches off geographic and ASN restrictions and clears the IP blocklist.

On multisite add `--url=<site>` to target a site.
