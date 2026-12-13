# Native Cruise Property owner — MAD4B Commerce 0.1.27

Original class: `MAD4B_Tour_Cruise_Property_Field_V1`. Source imported byte-for-byte in commit 1a58335a7ce16d91f905d2c53fd788a77f115c5b; original SHA-256 `cde075191c086095feae4dc35a1abcd66d6c1876237c624ab16cf65bcbf065f2`.

- Shared loader supports Commerce and Presentation using the existing capability contract, without tenant-specific profiles. An existing MU class retains ownership.
- Discovery uses one native published-Property query for exact cruise taxonomy terms with no fixed limit. Explicit selection still uses native validation.
- REST schema is integer, with edit-posts and per-object edit authorization.
- Existing WPML and Amenities, Content Job preflight, rate context and CLI behavior are retained.
- Invalid historical values are diagnosed through `mad4b_tour_cruise_property_invalid_selection_v1` instead of automatically deleting stored meta on unrelated saves. Explicit invalid input still sanitizes to zero, as in the original.
- The fixture covers 2,501 synthetic IDs and 18 contract assertions. It does not substitute for actual WordPress query, HTTP or deployment acceptance.

## Rollout
After merge and package qualification, install the master package on Central, ARE and ETG Staging. Keep the old MU owner until independent equivalent source/hook and data acceptance is available; then retire it only on verified sites and recheck native class origin and hook counts. Verify REST integer type, actual vessel IDs and order, authenticated edit and public read, and unchanged stored selections. Do not auto-assign the 11 published Central tours without source-backed vessel/program evidence. Production and performance/load acceptance remain separate.
