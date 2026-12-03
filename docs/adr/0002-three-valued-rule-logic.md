# ADR 0002 — Three-valued (Kleene) rule logic

**Status:** accepted (0.1.0)

## Context
Detection data is often missing: no database installed, private IPs, provider timeouts. Treating missing as *false* makes `NOT country is CN` match everyone during an outage; treating it as *true* blocks everyone.

## Decision
Conditions return true, false or unknown. Groups use Kleene logic (`unknown AND false = false`, `unknown OR true = true`). A rule whose result is unknown does not match unless the rule says *When a value is unknown: match*.

## Consequences
- Failure of a data source fails open by default, which suits a plugin that mostly shows content variants.
- Strict blocking setups must opt in to *match on unknown*.
- The simulator trace shows unknowns explicitly so administrators can see why a rule did not fire.
