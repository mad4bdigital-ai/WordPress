# All Royal Staging — Runtime Reconciliation Findings

Scope: live read-only WP-CLI inspection on 2026-11-30. No plugin activation/deactivation, database mutation, or cache purge.

## Loaded code vs installed code

- `destinations-compatibility`, `etg-destinations-compat`, `mad4b-wpml-taxonomy-parity`, and `mad4b-country-switcher` are installed but inactive. Their PHP source-level hook matches are **not** active callback collisions.
- `mad4b-site-control-plane`, `bulk-taxonomy-editor`, `header-footer-elementor`, `insert-headers-and-footers`, and `review-widgets-for-tripadvisor` are active.
- `get_terms` has active MU callbacks from `mad4b-home-destination-activation.php` (priority 20) and `mad4b-home-attractions-filter.php` (priority 25). The `destinations-compatibility` callback at priority 1200 is absent while its plugin is inactive.
- `rest_api_init`, `wp_head`, `elementor/widgets/register`, and `admin_menu` have multiple distinct registered callbacks. Hook sharing alone is not a duplicate implementation.

## FAQ configuration gap

- `MAD4B_Taxonomy_FAQ_Runtime`, `MAD4B_Taxonomy_FAQ_Source`, and `MAD4B_Destination_Contents_Loader` are loaded.
- `mad4b_taxonomy_faq_template_id` and `mad4b_taxonomy_faq_listing_id` both resolve to `0` in this environment. Rendering cannot be declared complete without identifying and linking valid published templates and confirming their JetEngine data source.
- The `destinations` taxonomy exists and a ten-term sample query succeeds.

## Reconciliation decisions

1. Retain MU early-load shims until their dependency order and required initialization phase are tested against regular-plugin loading.
2. Do not delete files based on common hook names, inactive plugin source, or apparent semantic overlap.
3. Test active MU filters with representative public and hidden destination terms, including WPML language contexts, without changing term visibility settings.
4. Check FAQ template and listing linkage independently from class loading and REST route registration.
5. Address WordPress Abilities category registration notices and PHP 8.5 deprecations as separately owned compatibility work.
6. Before any production rollout, compare effective callback registration and page output on staging and production; preserve site-specific operational safety policy.

## Evidence limitations

WP-CLI bootstrap inspection does not execute every frontend lifecycle stage or prove frontend rendering. Current results are a runtime registration and configuration audit, not acceptance of all site pages.
