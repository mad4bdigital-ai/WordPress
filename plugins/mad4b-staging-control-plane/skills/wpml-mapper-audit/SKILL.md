---
name: wpml-mapper-audit
description: Audit MAD4B WPML Meta ID Mapper read-only behavior, native term ID and taxonomy/TTID resolution, family integrity, and physical mapping drift without mutating live data.
---
# WPML Meta ID Mapper Audit

Verify WPML Meta ID Mapper identity resolution and regression readiness in read-only mode on MAD4B Staging or repository fixtures.

## Safety Boundary

- Run `staging-control` identity checks first when inspecting Staging (`https://staging.egypttourgates.com`, environment `staging`).
- Preserve native policy, missing-only preview, and storage-readback boundaries; this skill grants no write, sync, or deployment authority.

## Audit Checklist

1. **Request-Language Filtering Check**: Verify term lookups across translated languages (e.g., FR/DE/ES/IT/AR) resolve exact native term IDs rather than collapsing to a default-language TTID.
2. **Taxonomy & TTID Validation**: Confirm native WPML TTID mappings agree with raw `WP_Term` instances and reject wrong taxonomy or conflicting mappings fail-closed.
3. **Event Origin & Reference Projection**: Verify exact native identity is preserved across term metadata event origin, relation endpoints, and typed reference projection.
4. **Drift & Fixture Evidence**: Check physical mapping drift detection and confirm PHP 7.4/8.3 WPML Response Contract fixtures (`event-sync-contract.php`, `source-direction-contract.php`) pass before governed review.
