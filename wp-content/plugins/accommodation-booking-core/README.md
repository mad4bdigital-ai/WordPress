# Accommodation Booking Core — 0.1.2-dev

Brand-neutral WordPress/WooCommerce module. Runtime identifiers and SQL tables use `abk_` (prefix inherited from `$wpdb`); existing domain content fields on Properties/Property Rates use `prop_`, and Units use `unit_`. Existing legacy JetEngine metadata keys are intentionally not renamed. Installation is site-agnostic; deployment requires environment-specific authority configuration, certified payment integration, JetEngine CPT/relationship mapping, schema migration and acceptance tests.

**Safety:** Core plugin activation alone does not migrate tables or authorize commercial writes; `abk_install_schema()` is an explicit operation. The production binding policy rejects commercial writes pending certified authority; QA fixture permission is deliberately opt-in. Expiration worker has no automatic schedule until host configures it. WooCommerce checkout/payment hooks are NOT installed. No existing lab tables or booking records are migrated automatically.

**Current scope:** extracted prototype; not production-ready. Open items include provider-signed payment verification, operator permissions, atomic order state reconciliation, group-token integrity for overlapping stay ranges, deadlock/recovery test certification, full inventory adapters, migrations and site-mapping settings. Old `etg_lab_*` names are preserved ONLY by the separate legacy Lab MU files for regression tests, and are not used by this package.

**Release gates:** Validate PHP syntax, forbidden brand identifiers, staging acceptance, backup/migration strategy, schema version and rollback instructions, and CI before production release.

### 0.1.2-dev — Pricing independent of inventory
A validated, published Property Rate, Unit/Property relation, dates, occupancy, currency, and amount are sufficient for a read-only quote. Inventory-policy and stock-calendar are OPTIONAL for pricing. Explicit on_request, allotment and unmanaged states are reported in inventory_status; missing, depleted, or unverified inventory may not authorize checkout. Sailing schedule dates are still mandatory if applicable, but cabin stock data is separately evaluated. No automatic booking/inventory mutation.

### 0.1.2-dev
Explicit `availability_mode=price_only` bypasses inventory calendar, cabin allotment and sold-count checks while keeping Rate/Unit/Property, date and occupancy validation. Default `checked` preserves the original availability diagnostic contract. Both are read-only and never authorize WooCommerce checkout, payment or reservation.
