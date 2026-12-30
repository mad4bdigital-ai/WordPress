---
name: tour-orchestrate-lifecycle
description: "Use when creating, orchestrating, deduplicating, or auditing any MAD4B tour across all 5 architecture policy profiles (cruise_tour, package_tour, combined_tour, activity_day_tour, extra_trip) via POST /mad4b-pricing/v1/ops/tour-orchestrate."
---

# MAD4B Tour Orchestration Lifecycle (All Policy Profiles)

Use `POST /mad4b-pricing/v1/ops/tour-orchestrate` together with `mad4b-tour-architecture-policy-v1.php` to create or update tours, properties/vessels, and units/cabins idempotently without duplicates or fabricated pricing.

## 1. Available Tour Architecture Profiles

Always classify the tour into one of the 5 canonical profiles before sending the payload:

| Profile Key | Pattern / Monotonicity | Matching Rule | Rate & Property Rules |
|---|---|---|---|
| `cruise_tour` | `layered_rate_stages` / `room_occupancy` | `tour_mode = cruise_tour` (or cruise `tour-types`: `nile-cruises`, `luxury-nile-cruises`, `dahabiya-nile-cruise`, `deluxe-nile-cruises`, `felucca-nile-cruise`, `lake-nasser-cruises`, `standard-nile-cruises`, `ultra-deluxe-nile-cruises`, `ultra-luxury-nile-cruises`) | Requires `tour-rates`, `related_properties_id`, and `_mad4b_cruise_stage_property_ids_v1`. Link cabins via JetEngine relation `rel_id = 223`. |
| `package_tour` | `layered_rate_stages` / `room_occupancy` | `tour_mode = tour` (`packages`) | Requires `tour-rates` and `related_properties_id`. |
| `combined_tour` | `extends package_tour` (`layered_rate_stages` / `room_occupancy`) | `tour_types_override` via `combined-tours` (overrides `tour_mode = tour`) | Requires `min_distinct_countries = 2`, `require_country_property_coverage = true`, `_mad4b_intl_transfer_status_v1`, and `_mad4b_entry_requirements_checklist_v1`. |
| `activity_day_tour` | `flat_pax_activity` / `pax_tier` | `tour_mode = activity` (`day-tours`, `half-day`) | `requires_tour_rates = false`. Forbids `related_properties_id` and `_mad4b_cruise_stage_property_ids_v1`. |
| `extra_trip` | `flat_pax_activity` / `pax_tier` | `tour_mode = extra_trip` | `requires_tour_rates = false`. Forbids `related_properties_id` and `_mad4b_cruise_stage_property_ids_v1`. |

Discouraged legacy tour meta on all profiles: `related_properties`, `train_transport_services`.

## 2. Sequential Execution Workflow

1. **Gather source facts without inventing prices**: Extract title, description, source URL, currency/pricing mode (`on_request` if quote-only), `price_validity_until`, destination hierarchy terms, package level, and star rating. Never fabricate rates, room prices, or supplier confirmations.
2. **Dry-run first (`"dry_run": true`)**:
   Send `POST /mad4b-pricing/v1/ops/tour-orchestrate` with:
   - `vessel` (optional; for `cruise_tour` / `package_tour` / `combined_tour`): `canonical_key` (`_mad4b_canonical_key`), `title`, `content`, `destination_ids`, `star_term_id`, and `units[]` (`canonical_key`, `title`, `content`, `unit_kind`, `room_type`).
   - `tour` (required): `id` (optional), `title` (required), `status` (`draft` by default), `content`, `tour_mode`, `source_url`, `pricing_mode`, `price_validity_until`, and `taxonomies` (map of taxonomy slug to integer term IDs such as `destinations`, `tour-types`, `package_levels`).
3. **Verify deduplication rules before committing**:
   - Vessel matching checks `_mad4b_canonical_key` first, then `title`.
   - Posts with a non-empty `_mad4b_merged_into_property_id` are filtered out so archived duplicates are skipped.
   - Remaining candidates are ranked `publish` -> `pending` -> `draft`, then lowest numeric ID first (`ASC`).
   - Inspect `actions[]` and `duplicates_detected` in the response before switching to live write.
4. **Apply live write (`"dry_run": false`)**:
   - Creates or reuses the property/vessel, sets `prop_puplic = 1` and `_mad4b_pricing_mode = on_request` on newly created properties, links units via `wp_jet_rel_default` (`rel_id = 223`), and creates or reuses the tour post (default `draft`) with `_mad4b_canonical_vessel_id_v1`.
5. **Post-creation readiness gate check**:
   - Read the automatically returned `evaluation` object (`profile_key`, `ok`, `issues`, `warnings`).
   - Confirm zero `tour_mode_type_mismatch` warnings (never leave `tour_mode = tour` on a cruise tour).
   - For quote-only tours, preserve `_mad4b_pricing_mode = on_request` and set `_mad4b_on_request_acknowledged = 1`; `missing_tour_rates` remains expected until approved supplier cost sheets are loaded.
   - For `combined_tour`, verify every country in `destinations` has covered properties, and populate `_mad4b_intl_transfer_status_v1` and `_mad4b_entry_requirements_checklist_v1`.
   - Keep `commercial_activation = off` and do not publish until gates pass or an operator explicitly approves.

Return: `dry_run`, `tour_id`, `vessel_id`, `unit_ids`, `actions`, `duplicates_detected`, `evaluation` (`profile_key`, `ok`, `issues`, `warnings`).
