# Company Manager native lifecycle read-only readiness candidate

Additive candidate for the existing Original Lifecycle Router in Company Manager.
Preserves all existing routing, claim, receipt and permission logic. Uses the
existing Company Manager admin permission and original V3 owner-console read
permission; no role is added, and no operation is permitted by this projection.

The REST route is GET-only and private/no-store. The registered WordPress ability
is private and read-only; separate existing Control Plane classification and MCP
projection approval are still necessary. No changes to any MCP allowlist, grant,
trust root, owner review or execution provider.

Readback evidence for central and target is deliberately distinct. The V3 reader
only verifies its own pinned origin, so an external target is reported unavailable,
not granted or revoked. This candidate does not verify standing delegation.

Live central check: Company Manager, Lifecycle Router, Original318 V3 reader and
Owner Console all loaded; central scope true. The current central V3 readback
returns MISSING_OR_INVALID with both verification flags false; the Wayfatours
plugin.install route returns NO_AUTHORIZED_ROUTE / OPERATION_AUTHORITY_NOT_READY.
The actual environment registry returns exact company_id, environment and UUID
for Wayfatours production and All Royal Egypt staging. PHP lint and 10 isolated
fixture checks passed. The candidate is not installed; no new authority granted.
