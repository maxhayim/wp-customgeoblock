# ADR 0005 — Mark visitor-dependent responses uncacheable

**Status:** accepted (0.1.0)

## Context
Page caches keyed only by URL would serve one visitor's redirect or block page to others.

## Decision
When the response depends on visitor attributes (a rule matched, or one had to evaluate visitor data), send `private, no-store`, `Vary: Accept-Language, Cookie`, and the common cache-plugin signals. Responses no rule could affect remain cacheable. Strict and off modes exist.

## Consequences
- Correct with in-WordPress caches without configuration.
- Lower hit rates for covered URLs.
- Edge caches that answer before PHP still need configuration (documented in caching.md).
