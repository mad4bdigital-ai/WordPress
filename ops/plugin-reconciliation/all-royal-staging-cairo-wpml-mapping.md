# Cairo WPML Translation and Canonical Audit — All Royal Staging

Read-only 2026-11-30.

## Translation identity

Cairo English term 2384 is in WPML `tax_destinations` TRID 638565 with six languages:

| Language | Term ID | Raw term_taxonomy.parent | Translated slug |
| --- | ---: | ---: | --- |
| en | 2384 | 2396 | cairo |
| ar | 2823 | 0 | Arabic Cairo localized slug |
| fr | 2680 | 2710 | le-caire-fr-loc |
| de | 2684 | 2711 | kairo-de-loc |
| es | 2626 | 2634 | el-cairo-es-wayfa |
| it | 2745 | 0 | cairo-it-loc |

**Critical distinction:** raw SQL parent values vary, but `get_ancestors($term_id, 'destinations', 'taxonomy')` under WP-CLI returned `2396` (Egypt) for all six term IDs. WPML/WordPress filters or term cache context may explain the discrepancy. Do not update raw parent columns based on either view alone. Inspect raw and language-switched WordPress hierarchy, term cache, and translation parent mappings independently.

## Canonical links

- Default English `/destination/cairo/` -> `/destination/egypt/cairo/`.
- French `/fr/destination/cairo/` -> `/fr/destination/egypte-fr-loc/le-caire-fr-loc/`.
- German `/de/destination/cairo/` -> `/de/destination/agypten-de-loc/kairo-de-loc/`.
- Spanish `/es/destination/cairo/` -> `/es/destination/egipto-es-wayfa/el-cairo-es-wayfa/`.
- Italian `/it/destination/cairo/` -> `/it/destination/cairo-it-loc/`.
- Arabic `/ar/destination/cairo/` -> localized Arabic Cairo slug path.

These are canonical HTML values from the inspected pages; check that each target returns HTTP 200 and self-canonicalizes before acceptance. English is the default language and intentionally omits `/en/`.

## Pending

1. Compare raw parent taxonomy links with `get_term` and `get_ancestors` after explicit WPML language switches; verify actual term parent TRIDs.
2. Validate canonical target responses, hreflang and sitemap consistency.
3. Validate destination visibility filters against translated parent relationships.
4. Do not modify permalink or WPML settings, MU loaders, or Memcached solely on these observations.
