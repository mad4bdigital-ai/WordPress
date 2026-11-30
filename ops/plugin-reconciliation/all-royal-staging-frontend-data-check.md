# All Royal Staging — Frontend and Taxonomy Read-only Check

Date: 2026-11-30. Read-only inspection, no database or plugin state mutations.

## HTTP checks

- `https://staging.allroyalegypt.com/destination/cairo/`: HTTP 200.
- `https://staging.allroyalegypt.com/tours-and-activities/`: HTTP 200.
- HTTP 200 does not certify rendered content, language parity, or uncached origin responses.

## Destinations term sample

- WP-CLI `get_terms` with `taxonomy=destinations`, `hide_empty=false`, `number=100` returned 100 terms, no WP_Error.
- `destination_type` and `destination_public_status` vary across city, state_governorate, country, place_attraction, zone_area, continent, and empty types.
- In this sample, city public status: empty=8, `0`=1, `1`=10; state_governorate: empty=10, `0`=2, `1`=7. These are sampled, not full-table counts.
- MU `get_terms` filters are loaded; never equate missing public status to enabled without validating site rules.

## FAQ template inventory

- Runtime option `mad4b_taxonomy_faq_template_id=0`; listing option `mad4b_taxonomy_faq_listing_id=0`.
- Published Elementor library includes `Tours Global Faqs Template` (24970) and `Home Global Faqs Template` (43759). These are **candidates**, not validated Taxonomy FAQ runtime templates.
- Before assigning either, inspect `_elementor_data`, listing source, expected markup (`jet-listing-grid__item`), language bindings and actual archive rendering.

## Next acceptance

1. Compare public vs hidden terms with the exact MU filter query signature and WPML language variants.
2. Validate published FAQ template/listing structure and source mapping, without auto-assigning a candidate by title.
3. Verify frontend HTML, canonical and WPML archive variants, not only HTTP status.
4. Keep operational guards and Memcached configuration unchanged.
