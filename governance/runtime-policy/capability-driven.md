# MAD4B Runtime Policy: Capability-Driven Behavior

**Status:** Adopted. **Scope:** MAD4B Central and all managed WordPress sites, in staging and production.

## Normative rules

1. Functional behavior MUST be selected by observed capabilities, registered taxonomies, available APIs, valid data and explicit site configuration, not by a hard-coded environment name or domain.
2. The same functional fix MUST behave consistently in staging and production when its prerequisites match. Environment labels MUST NOT be used as a proxy for feature support.
3. Site-specific settings MUST be resolved at runtime from the current site context. Do not hard-code tenant identifiers, hostnames, database prefixes or environment names in reusable functional logic.
4. Operational safety controls (e.g. suppressing outbound email, blocking real payments, maintenance operations) MAY use explicit, independently configured environment/site policy. They MUST remain separate from functional fixes and MUST NOT be silently enabled on production.
5. A functional change MUST include tests for positive capability detection, absent prerequisites, invalid input and environment parity. Where relevant, cover multilingual and hierarchical taxonomy behavior.
6. Existing environment-gated behavior MUST be inventoried and classified before refactoring. Do not remove safety gates or modify live production without dedicated verification and authorization.

## Example: destination archive query normalization

When the `destinations` taxonomy and requested term exist, normalize the request to an exact term-ID taxonomy query. If prerequisites are missing or the hierarchical path is invalid, leave the request unchanged. Apply the same logic across environments.

## Review checklist

- [ ] Functional decisions depend on capability/data/configuration rather than environment name
- [ ] Site context is resolved dynamically
- [ ] Operational safeguards remain separate and explicit
- [ ] Environment-parity and absent-capability tests pass
- [ ] Staging and production deployment verification is documented
