# Sharing Admin isolated acceptance

Use a disposable local WordPress installation and a dedicated empty MariaDB database named `abk_admin_fixture`. Never use a deployed site or copy its configuration or data. Set WP_ENVIRONMENT_TYPE to local, disable external HTTP and mail, and bind the HTTP server only to an isolated numeric loopback origin. Install the exact checkout of Accommodation Booking Core, the fixture guard, and the original data-only financial enum owner from the same checkout:

`wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/financial-field-choices-readonly.php`

Materialize that source file unchanged in the disposable fixture's MU-plugin directory. The missing-provider path correctly returns stay_financial_contract_unavailable; do not stub or bypass it. The JetEngine definitions in guard.php are synthetic and do not certify live vendor compatibility.

Activate Accommodation Booking Core, run seed.php in a fresh WordPress process with the isolated DB, retain the actual JSON seed receipt, and invoke browser.py with the isolated HTTP origin, receipt file and a dedicated screenshot output directory. Use PHP with mysqli and a local Chromium/Playwright installation. Keep the browser's network confined to the fixture. The fixture account is test-only; never reuse it on a real site.

The browser verifies native menu, search, pagination, rate selection, three occupancy scenarios at two viewport sizes, invalid sailing rejection and anonymous access denial. Its DOM assertions wait for the expected state after navigation; receipt and expected values are unchanged. This test is not a live-site or release authorization.
