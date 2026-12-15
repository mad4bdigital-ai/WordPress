# MAD4B Shared Product Core — canonical source candidate

**Version:** `0.1.1-dev.20261113` · **Lifecycle:** source-only / Draft PR · **Origin:** ETG WooCommerce Local Lab on VPS. This is the first version-controlled home for 135 tracked candidate source files (the original 134-file snapshot remains archived under docs/snapshots/0.1.0-dev.20261028). The `*.before-*` recovery files and any WordPress database, customers, orders, media, vendor plugins, runtime secrets, `.env`, and vault contents are **not** included.

## Layout

- `mu-plugins/shared-product-core/`: pricing, scheduling, admin, presentation adapters, field contracts and regression tests.
- `mu-plugins/shared-product-core-loader.php`: the current Lab loader. **It fails closed unless `wp_get_environment_type() === 'local'` and `SHARED_PRODUCT_LAB_ONLY === true`.** Copying the files to a customer alone does not enable any engine.
- `mu-plugins/local-tour-rate-filter-provider-router.php`, `local-tour-rate-jsf-identity-v1.php`, `shared-extra-display-mode.php`: three current Lab-specific presentation consumers retained for exact source provenance. These are **not tenant-neutral deployment entrypoints**.
- `tests/offline-contract-smoke.php`: executable PHP 8.3/8.5 no-WordPress contract checks.
- `tests/verify-snapshot.py` and `source-files.sha256`: byte-exact frozen-source provenance.
- `release-manifest.json`: lifecycle and readiness flags.

## Quality gates

```sh
python3 tests/verify-snapshot.py
php tests/offline-contract-smoke.php
find mu-plugins -type f -name '*.php' -print0 | xargs -0 -n1 php -l
```

The WordPress-dependent tests within `mu-plugins/shared-product-core/tests/` additionally require a **real isolated tenant database** and the actual WooCommerce/JetEngine/WPML/Elementor plugin versions. They do not run in this offline CI job:

```sh
php wp-content/mu-plugins/shared-product-core/tests/field-contract-release-gate.php
php wp-content/mu-plugins/shared-product-core/tests/primary-tour-query-context-regression-cli.php
```

## Release / activation policy

**Not production-deployable as-is.** This version captures the truth of the Local Lab; it is not a multi-company rollout artifact. Before promoting it, the release owner must: (1) separate exact ETG-specific template/query IDs and Lab-only callbacks from tenant-neutral modules; (2) replace the Lab activation constant with a governed per-company Service Activation and explicit capabilities; (3) test staging with matching PHP extensions, WordPress Core and plugin versions; (4) execute an authorized browser Elementor editor save/readback and nested Repeater render; (5) run full data-shape certification with a backup and migration plan per tenant; (6) attach an exact deployment SHA, approval receipt, rollback instructions and postdeploy readback for each tenant. Source import CI is **not** an authorization to publish to Staging or Production.

The ETG Local Lab fixes for 49 composite Dynamic Tag bindings in 25 Elementor documents are **database migrations**, not plugin source code. Their evidence, backups and rollback plans remain on the VPS, and must never be automatically replayed on another company's database. Company Rates, Orders, PII and WordPress site configuration remain isolated.

## Compatibility evidence at source import

- 134/134 active source files matched frozen snapshot Git blob SHA; no historical `.before-*` source copied.
- 126 PHP files pass PHP 8.3.36 and PHP 8.5.12 syntax checks.
- `offline-contract-smoke.php` passes 12/12 on both versions.
- ETG Local Lab (WordPress 7.1.3, PHP 8.5.12): live Field Shape Gate passes; nested Repeater real-content fix verified separately.
- Existing ETG Coolify-derived Staging/PHP instances observed running PHP 8.3.36 with a different MU tree; **runtime parity not proven** and **no deployment was made**.

## Maintainership

All subsequent code changes must flow through GitHub PR review and CI and be released as a versioned build; do not treat live VPS file changes as an implicit product update. The first promoted release should establish an immutable manifest, provenance and per-tenant rollout controls in MAD4B Control Plane.

## 2026-10-28 recovery checkpoint

The original `adapters/tour-program-source-contract-v1.php` was recovered verbatim from the ETG WooCommerce Local Lab. Its SHA-256 is `2f3b25944115d01a27db9d59ee6ba0f7e0dab965ccfb6c881cf6b2dd816874ce` (182 lines). A complete static loader assembly is **not** a signed or tenant-authorized deployment; the package remains source-only.

## Post-import booking cart bugfix

The first live WordPress test exposed a normalized-cart-to-raw-quote mismatch: `shared_product_booking_v2_cart_draft()` succeeded but `shared_product_booking_v2_cart_quote_preview()` returned `booking_v2_unexpected_keys` for a valid configuration. The cart preview now passes the original already-validated request to the server-side quote validator while retaining normalized identity in the draft. `tests/booking-cart-regression.php` proves the separation. This is a reviewed patch to the imported original and is recorded with its new SHA-256 in `release-manifest.json`. No Woo Cart, Order, Payment, or inventory writes are enabled by this source change.

**2026-11-13 source-only refresh:** Adds the shared Company Term Eligibility adapter and the latest native consumer/filter policies. The previous 134-file source manifest is preserved byte-for-byte; neither source snapshot authorizes runtime deployment, grant issuance or production mutation.


**2026-11-28 integration candidate (`0.1.3-dev.20261128`):** Captures the exact six changed source files in the integration parent without changing runtime code. The `0.1.2-dev.20261117` source manifest and release metadata are archived byte-for-byte. This is a source-only candidate pending exact-head CI and semantic/runtime review, not a live parity assertion or deployment authorization.

**2026-12-02 source-only successor (0.1.4):** Records the three changed Form 6 source files against the immutable 0.1.3-dev.20261128 manifest. The native Commerce quote JavaScript differs; this snapshot verifies source integrity only and does not establish native or live runtime parity.

**2026-12-02 source-only successor (0.1.5):** Converges the Form 6 quote asset with the native Commerce copy and preserves fallback controls unless eligible Rate/tier controls are visible and complete. Exact byte parity and isolated tests do not establish live browser or release certification.

**Frozen 0.1.5 ownership:** the native parity digest records the reviewed source at snapshot creation, not ongoing equality with native Commerce. Later runtime fixes belong to the native owner; the frozen source and manifest remain unchanged. The Form 6 behavioral fixture exercises both source surfaces independently.

**0.1.7 source-only successor:** records the revised WooCommerce booking configuration age-receipt continuity. The complete 0.1.6 manifest and source hashes remain immutable under `docs/snapshots/0.1.6/`. This is not deployment or live certification.
