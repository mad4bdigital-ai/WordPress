# Transportation and pricing acceptance tests

## Hermetic checks executed in this reconciliation

- transport-market-display-hermetic.php
- transport-source-audit-hermetic.php
- pricing-workspace-unified-dom.test.js
- transport-form6-observer-noop.js
- group integration booking-cache-contract.php
- group integration package-catalog-dynamic.php

## Site-bound acceptance checks retained, not executed here

The remaining transport runtime tests use WordPress, JetEngine, WPML, live company records or named staging fixtures. They were syntax-checked only. Inspect each test's setup and side effects before execution. Run only against its explicitly approved Staging target, with the required backup and explicit migration flags. Do not treat syntax checks or hermetic tests as proof of a live database migration, supplier approval, published price, booking availability or checkout authority.
