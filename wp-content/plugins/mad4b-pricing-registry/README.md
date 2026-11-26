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

## 0.2.1 native read abilities

The WordPress Abilities API is the sole registration source. The pricing add-on declares ten reviewed read callbacks, each using the original source provider and original capability check. Registration checks callable dependencies; package operations require the native stage guard. The remote-operation projection verifies the registered object identity, schema and read annotations, preserves existing rows, and consults the existing add-on registry for certification. Uncertified rows are informational only. No production grant, mutation, price approval or checkout authorization is created.

The existing REST routes and admin interfaces remain unchanged. No migration script is registered or executed. Native ability registration does not establish live MCP tools/list or tools/call admission; the original Control Plane and its authority policy remain responsible for that.

Run tests/native-read-abilities.php against the integration tree with PHP 8.5. The isolated test uses the actual pricing providers, package stage guard and central remote-operation catalog with mocked WordPress services.

## 0.2.2 read coverage and source consistency

Four additional native read operations expose the original PDF review, self-provider catalog, reference preview and seasonal tour list. Source enums and quantity bounds are enforced; unknown city, vehicle, write-shaped requests and absent capabilities are rejected. No new pricing engine or mutation is introduced. The source candidate snapshot now reports comparison against the existing localized transcription of the same PDF, including missing-value distinctions. The current two transcriptions disagree in 26 cells across 13 Cairo rows (Luxury 7 Seats and Hiace); neither transcription is automatically chosen or changed. The original PDF needs independent column verification. Reference preview still returns the original localized calculation with no public-price or checkout approval.

No historical migration tool is promoted to a write ability. Original remote certification and live release remain separate.
