# All Royal Staging — WPML and FAQ Template Validation

Read-only inspection on 2026-11-30.

## WPML routes

- `icl_sitepress_settings.default_language=en`, `language_negotiation_type=1` (directory language routing).
- `/destination/cairo/` HTTP 200.
- `/es/destination/cairo/`, `/fr/destination/cairo/`, `/ar/destination/cairo/`, `/de/destination/cairo/`, `/it/destination/cairo/`: HTTP 200.
- `/en/destination/cairo/`: HTTP 404. The English default-language root route works; confirm whether WPML intentionally omits the default prefix before treating `/en/` as a defect.
- `/en/` redirected to a published attraction URL during this check; requires independent redirect-rule audit before any permalink changes.
- HTTP success alone does not verify localized term identity, translated content, or SEO canonicals.

## Elementor FAQ candidates

- Published template 24970 (`Tours Global Faqs Template`) has Elementor metadata (~6.9 KB), contains FAQ references, and does not contain the literal `jet-listing-grid` marker.
- Published template 43759 (`Home Global Faqs Template`) has Elementor metadata (~22.1 KB), contains FAQ references, and does not contain the literal `jet-listing-grid` marker.
- Runtime options `mad4b_taxonomy_faq_template_id` and `mad4b_taxonomy_faq_listing_id` are both 0.
- These existing templates must **not** be assigned automatically to Taxonomy FAQ: the runtime checks rendered HTML for `jet-listing-grid__item` and expects a listing-backed output.

## Next checks

1. Determine default-language prefix and redirect policies, including the unexpected `/en/` redirect.
2. Inspect real WPML translation mappings for Cairo term and canonical URLs.
3. Locate or create an appropriate taxonomy FAQ listing/template only after verifying intended source and archive conditions.
4. Verify frontend rendered markup and data on each language, not just HTTP codes.

No live configuration or content was changed.
