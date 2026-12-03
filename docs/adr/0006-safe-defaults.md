# ADR 0006 — Nothing restrictive is active by default

**Status:** accepted (0.1.0)

## Decision
Installation creates no enabled rules. Examples, imports and duplicated rules arrive disabled; geographic restrictions start off; imports skip blocklists unless told otherwise. Admin and login paths are never acted on, and lockout checks run before enabling.

## Consequences
Activating the plugin cannot change what any visitor sees. Users need one extra step (enable) after adding an example — an intentional cost.
