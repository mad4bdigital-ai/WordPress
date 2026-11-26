# MAD4B Pricing Source Registry

Read-only, additive provider discovery for Tours, Accommodation, Transportation, Market Adjustments, and Strategy Presets.

This plugin does not authorize quotes, change existing source arbitration, create WooCommerce orders, or mutate prices. Providers remain authoritative in their owning plugins. `mad4b/pricing_registry/definitions` permits separately registered providers. The REST GET `/wp-json/mad4b-pricing/v1/sources` requires `manage_woocommerce`.

Before enabling price resolution via registry, validate provider contracts, original Page Options priorities, fallback behavior, source evidence, parity across preview/cart/checkout, and safe failure behavior. Missing providers are reported as unavailable, not silently replaced.


## 0.2.0 source reconciliation

- Booking drop-off fields resolve the published form from the existing Commerce Composition FormRouter for the selected Tour and Rate. No fixed Form ID or company-host allowlist is used. The persisted request remains non-financial and cannot authorize checkout.
- Package Readiness discovers canonical package Tours and package-level terms from the native Package Stage Rate Guard and JetEngine taxonomy. No fixed Tour IDs or tier IDs are embedded in the readiness catalog. WPML translation IDs are normalized to source identities.
- The existing Pricing Admin Context provider remains the owner of admin-page matching. The candidate branch's hard-coded page-slug replacement and removal of that provider were not adopted.
- The historical transport implementation record and 29 WP-CLI-only migration tools are retained for auditability. Tools are not loaded by the plugin, are never run by activation, and require their own site and explicit apply/rollback gates.
- Existing Commerce Composition FormRouter behavior, pricing arbitration, booking approvals, rates, prices, reservations and checkout authority remain unchanged.
