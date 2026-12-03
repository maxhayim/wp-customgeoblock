# Multisite

- Network activation installs the tables and options on every site, and on sites created later.
- Each site has its own rules, settings, IP lists, logs and pages.
- **Network Admin → Settings → CustomGeoBlock defaults** sets defaults (for example trusted proxies or Cloudflare) that a site uses until it changes the setting itself.
- Detection databases are shared by all sites (one data directory).
- The capability `manage_customgeoblock` maps to `manage_options`, so site administrators manage their own site. Filter `customgeoblock_required_capability` to require e.g. `manage_network_options`.
- Uninstall removes data from every site only when *Delete all data on uninstall* is on for that site; the shared data directory is removed only when every site opted in.
