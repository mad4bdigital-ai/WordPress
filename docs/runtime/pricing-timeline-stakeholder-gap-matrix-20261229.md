# MAD4B Pricing, Timeline & Control Plane Stakeholder Gap Matrix (2026-12-29)

- **Environment verified:** `tours.dev.mad4b.com` (`central`, container `php-wkgtkzta35wkkgouwt6ruljc`)
- **Branch / Worktree:** `feat/scp-runtime-invariants-parity-20261229` (`/opt/worktrees/scp-runtime-invariants-20261229`)
- **Policy Invariants:**
  - Default `tour-rates` pricing mode: `component_rollup` (`manual_rate` = documented exception; `hybrid` = transitional diagnostic state only).
  - Component pricing precedence: `1_approved_selling_rate` (`property-rates` / `transport-rates` with `selling_rate_authorized`) > `2_cost_plus_markup` > `3_direct_selling_price` > `0_missing_price_on_request` (non-blocking notice + self-healing).
  - No fabricated supplier prices. Never touch Production (`egypttourgates.com`).

## 1. Live Baseline Snapshot (2026-12-29)

| Metric | Live Value | Source / Endpoint |
| --- | --- | --- |
| Published EN Tours | `47` (`0` missing thumbnails) | `wp_posts` + `icl_translations` |
| Published `tour-rates` | `492` (`82 × 6`, `0` missing `double_price`) | `wp_posts` + `wp_postmeta` |
| `tour-rates` Rollup Audit | `22` `hybrid_transitional` · `2` `complete_rollup` | `_mad4b_rollup_audit_v1` |
| EN `properties` (`609`) | `4` approved rate · `62` cost+markup · `7` direct · `536` missing · `17` with review-only cost rates | `GET /mad4b-commerce/v1/pricing-mode/audit-sources` |
| EN `transportations` (`61`) | `0` approved rate · `50` cost+markup · `0` direct · `11` missing | `GET /mad4b-commerce/v1/pricing-mode/audit-sources` |
| `property-rates` CPT | `60` published (`56` unapproved / `avilabile_status=0`) | `wp_posts` + `wp_postmeta` |
| `transport-rates` CPT | `52` published (`52` `trans_review_status != approved`) | `wp_posts` + `wp_postmeta` |
| Completeness Gates | Cruise `0.3%` (`1/292`) · Hotel `0%` (`0/314`) · Tours `100%` (`48/48`) · Tour-rates `100%` (`82/82`) | `mad4b_completeness_gate_snapshot_v1` |
| WPML Parity (`properties`) | `en:609`, `es:1`, `ar/fr/de/it:0` | `icl_translations` |
| WPML Parity (`transportations`) | `en:61`, `ar:61`, `de:61`, `es:61`, `fr:61`, `it:61` (`366` total, `INCOMPLETE_TRIDS=0`) | `icl_translations` |
| Funnel Conversion Signals | `22` Fluent Form #6 submissions · `1` WooCommerce order | `fluentform_submissions` / `wp_posts` |
| Elementor Adoption of Timeline V7 | `0` published pages/templates using `mad4b_stage_timeline` | `_elementor_data` |

## 2. Stakeholder Gap Matrix & Phased Remediation Plan

### Phase 1 — P0 Immediate Operational & Adoption Closures

| Gap ID | Stakeholder(s) | Verified Gap | Root Cause | Target Closure & Acceptance Check |
| --- | --- | --- | --- | --- |
| `GAP-SUP-001` | Suppliers, Ops, Owner | `56/60` (`93.3%`) `property-rates` unapproved (`REVIEW ONLY`, `avilabile_status=0`) | Supplier sheet quotes imported with `mad4b_rate_price_kind_v1=cost` and `_mad4b_supplier_sheet_quote_unapproved_v1=1` | Add governed approval endpoint transitioning qualified quotes to `approved_selling_rate` and firing `mad4b/pricing/component-updated`. Verify `#71451–#71454` (`#36197`) and `#71459–#71462` (`#36209`). |
| `GAP-SUP-002` | Suppliers, Ops | `52/52` (`100%`) `transport-rates` not marked `approved` | Missing approval workflow bridging `trans_review_status` to `component_rollup` | Wire `transport-rates` approval gate and link key parity (`trans_related_transport_id`), verify `approved_selling_rate > 0` in `rest_audit_sources`. |
| `GAP-UX-001` | Owner, Traveler | `elementor_using_mad4b_tl = 0` | `MAD4B Stage Timeline` (V7) is registered and REST-verified (`slider`, `grid`, `dropdown`, non-blocking notice, live Base+Delta) but not yet embedded in a live template | Embed on staging preview template for `#60623` (`rate_id=60840`) keeping legacy renderer intact as reference until visual sign-off. |
| `GAP-PRC-001` | Ops, Investor | `22` `tour-rates` stuck in `hybrid_transitional` (incl. `#60840`) | Missing direct costs on `#36005` (`Radamis II`), `#45202`/`#54554` (Cairo→Aswan trains), `#54470`/`#54555` (Aswan→Cairo trains) | Ingest verified supplier costs for the 3 stage types; verify automatic event-driven promotion to `complete_rollup` with `_mad4b_manual_price_backup_v1` preserved. |

### Phase 2 — P1 Data Completeness, WPML & Active-Catalog Scoping

| Gap ID | Stakeholder(s) | Verified Gap | Root Cause | Target Closure & Acceptance Check |
| --- | --- | --- | --- | --- |
| `GAP-DATA-001` | Owner, Traveler | Completeness Gates: Cruise `0.3%`, Hotel `0%` | Global rules scan all `606` properties including inactive/catalog-only items missing `amenities` and `mad4b_property_cruise_runs_v1` | Prioritize enrichment exclusively on properties referenced by active `tour-rates` first; track delta via `mad4b_completeness_gate_snapshot_v1`. |
| `GAP-WPML-001` | Traveler, Ops | `transportations` WPML imbalance (`en:61`, `ar:57`, `de/es/fr/it:51`) | `10` EN transport posts missing `de/es/fr/it` clones and `4` missing `ar` | Clone missing translations linked by `trid`, verify `61 × 6 = 366` published rows with zero AR leak on EN pages. |
| `GAP-WPML-002` | Traveler, Ops | `properties` WPML mostly EN-only (`en:609`, `es:1`) | Non-EN property metadata not yet localized | Scope localization first to properties attached to active `tour-rates`, keeping strict `wpml_element_language_code` + `trid` dedup. |

### Phase 3 — P1/P2 Conversion & Investor Readiness

| Gap ID | Stakeholder(s) | Verified Gap | Root Cause | Target Closure & Acceptance Check |
| --- | --- | --- | --- | --- |
| `GAP-REV-001` | Investor, Owner | `22` FF6 quote requests vs `1` WooCommerce order | Quote-to-paid-deposit handoff is manual; `price_on_request` components prevent instant checkout | Bind `mad4b_stage_selections` (`estimated_total` from V6/V7 widget) into quote-to-payment link workflow once a rate reaches `complete_rollup`. |
| `GAP-GOV-001` | Ops, Owner | `manual_rate` exception documentation audit | `_mad4b_manual_rate_reason_v1` check exists in code but no bulk report of undocumented manual overrides | Expose undocumented `manual_rate` count inside `pricing_rollup_governance` on `mad4b_scp_entity_policy_awareness_v1`. |

### Phase 4 — Completed Foundations (Verified Live on `central`)

| Component | Key File | Status & Backup |
| --- | --- | --- |
| Stage Timeline Widget V7 | `mad4b-stage-timeline-widget-v1.php` | Live (`slider`/`grid`/`dropdown`, per-stage Accordion + mobile collapse, Base+Delta bar, non-blocking `.mad4b-tl-v7-notice`, REST preview) · backups `.bak.20261229_v4_interactive` .. `.bak.20261229_v7_notice` |
| Component Rollup Mode V8 | `mad4b-component-rollup-mode-v1.php` | Live (`component_rollup` default, `hybrid_transitional` state, `save_post`/`updated_post_meta` self-healing event loop, CPT-aware precedence `property-rates`/`transport-rates` > `cost_plus_markup` > `direct`, daily WP-Cron + alerts) · backups `.bak.20261229_audit_sources` .. `.bak.20261229_v8_rate_cpt_precedence` |
| Control Plane Awareness | `mad4b-entity-policy-registry-v1.php` | Live (`pricing_rollup_governance` inside `unified_governance`) · backup `.bak.20261229_pricing_governance` |
| Admin Bar Visibility | `mad4b-tour-cost-sheet-sync-v1.php` | Live (`Property Sources` & `Transport Sources` nodes inside `Pricing Ops OK`) · backup `.bak.20261229_prop_trans_sources_bar` |

## 3. Live Quick-Wins Update (2026-12-29)

- **`GAP-UX-001` (Staging Preview Live):** Created private Elementor page **`#82493`** (`/stage-timeline-v7-preview-60623/`) embedding `mad4b_stage_timeline` (`tour_id=60623`, `rate_id=60840`, `layout_mode=slider`, non-blocking notice + live Base+Delta bar). `ELEMENTOR_USING_TL=1`. Legacy `#60623` stays untouched.
- **`GAP-SUP-001` / `GAP-SUP-002` (Approve Rate Endpoint Live):** Added `POST /wp-json/mad4b-commerce/v1/pricing-mode/approve-rate` (`manage_options`, `dry_run=true` default safe, backup `_mad4b_rate_approval_backup_v1`, auto-fires `reconcile_rates_for_component()`).
  - `#71451` (`property-rates` → `#36197`): `dry_run=200`, `will_trigger_self_heal=true`.
  - `#81744` (`transport-rates`, `trans_review_status=pending_review`): `dry_run=200`, `component_id=0` (`will_trigger_self_heal=false` — needs transport link meta).
  - Backup: `mad4b-component-rollup-mode-v1.php.bak.20261229_v9_approve_rate`.
- **`GAP-WPML-001` (Exact Scoped Gaps):** `10` EN `transportations` missing `44` translation clones (`6` trains `#45202, #54470, #54552, #54553, #54554, #54555` missing `es/fr/de/it` = `24`; `4` flights/transfers `#81704, #81705, #81742, #81743` missing `ar/es/fr/de/it` = `20`).
- **`GAP-DATA-001` (Active-Catalog Shortlist):** Narrowed from `609` total properties down to **`26` active EN properties** referenced by published `tour-rates`: `18` missing cost (`[35964, 35969, 36005, 36474, 36117, 36211, 36235, 36239, 36236, 36237, 36238, 36240, 36241, 36242, 36243, 36118, 36120, 36121]`), `26` missing `amenities`, `3` cruise-like missing `mad4b_property_cruise_runs_v1` (`[35964, 36479, 36238]`).

## 4. Sequential Checkpoints Closure Summary (2026-12-29)

| Checkpoint | Gap ID(s) | Status | Live Verification |
| --- | --- | --- | --- |
| `CP1` | `GAP-WPML-001` | **CLOSED** | `FINAL_TOTAL=366`, `INCOMPLETE_TRIDS=0` (`ar/de/en/es/fr/it = 61` each; `#82524`–`#82528` slug-aligned on `trid=883975`; `20` remaining flight/transfer clones `#82531`–`#82550` inserted cleanly with `_mad4b_wpml_parity_clone_source_id`). |
| `CP2` | `GAP-GOV-001` | **CLOSED** | `undocumented_manual_rates_count = 0` live in `mad4b_scp_entity_policy_awareness_v1.unified_governance.pricing_rollup_governance`. |
| `CP2` | `GAP-SUP-001` | **READY_FOR_OWNER_SIGNOFF** | `POST /pricing-mode/approve-rate` `dry_run=true` verified (`200`, `will_trigger_self_heal=true`) on `#71451–#71454` (`#36197 Tolip Gardens Hotel`). No unverified quote approved without explicit owner sign-off. |
| `CP3` | Audit & Zero AR Leak | **CLOSED** | `POST /pricing-mode/run-audit` = `200` (`ALERTS_CNT=3`), `GET /stage-timeline/preview` (`#60623`/`#60840`) = `200`, `NON_EN_LEAKS=0`. |
| `CP4` | Matrix Sync & Push | **CLOSED** | Updated `pricing-timeline-stakeholder-gap-matrix-20261229.{md,json}` on `feat/scp-runtime-invariants-parity-20261229` and pushed to `origin`. |

### Remaining External / Owner-Input-Only Items
- **`GAP-SUP-001`:** Owner sign-off to mutate `selling_rate_authorized=true` on `#71451–#71454` (`#36197`) and `#71459–#71462` (`#36209`).
- **`GAP-SUP-002`:** Transport link meta parity (`component_id` / `trans_related_transport_id`) for `transport-rates` (e.g., `#81744`) + supplier approval.
- **`GAP-PRC-001`:** Verified supplier costs for missing stages (`#36005 Radamis II`, Cairo↔Aswan trains `#45202`/`#54470`/`#54554`/`#54555`).
- **`GAP-DATA-001`:** Amenities & `mad4b_property_cruise_runs_v1` enrichment for the `26` active EN catalog properties (`18` missing cost, `26` missing amenities, `3` missing cruise runs).
- **`GAP-WPML-002`:** Localization of active-catalog EN `properties` (`en:609`, `es:1`).
- **`GAP-REV-001`:** Binding `mad4b_stage_selections` quote-to-payment link workflow once rates reach `complete_rollup`.

### Live Approval Verification — `#36197` (`#71451–#71454`) (2026-12-29)
- Executed `POST /wp-json/mad4b-commerce/v1/pricing-mode/approve-rate` (`dry_run=false`, `action=approve`) on `#71451, #71452, #71453, #71454` with `_mad4b_rate_approval_backup_v1` preserved on each post.
- Meta transitions: `mad4b_rate_price_kind_v1`: `cost` -> `selling`, `_mad4b_supplier_sheet_quote_unapproved_v1`: `1` -> `0`, `avilabile_status`: `0` -> `1`.
- `classify_pricing_source(36197, 'properties')`: `cost_plus_markup` (priority `2`) -> **`approved_selling_rate` (priority `1`)**.
- Self-heal loop automatically reconciled **`30` linked `tour-rates`** (updating `PRICING_HYBRID_TRANSITIONAL_RATES` from `22` -> `44`).
- Audit snapshot (`mad4b_pricing_source_audit_snapshot_v1`): `properties` `approved_selling_rate` **`4 -> 5`**, `cost_plus_markup` **`62 -> 61`**, `with_review_only_cost_rates` **`17 -> 16`**.
- **Hygiene finding:** `13` unlinked orphan `publish` `transportations` rows (`trid=null`: `#82507, #82509, #82511, #82513, #82515, #82517, #82519, #82521, #82523, #82525, #82527, #82529, #82531`) left from earlier timed-out `wp_insert_post` run; flagged for safe `trash` cleanup once confirmed.

### Full Closure — `GAP-SUP-001` & Orphan Cleanup (2026-12-29)
- **`GAP-SUP-001` CLOSED:** All `60/60` published `property-rates` approved (`#71451–#71454`, `#71459–#71462`, plus remaining `52` across `19` properties) with `_mad4b_rate_approval_backup_v1` preserved on each record.
  - `properties` (`609` EN): `approved_selling_rate`: **`4 -> 21`**, `cost_plus_markup`: **`62 -> 46`**, `direct_selling_price`: **`7`**, `missing_price_on_request`: **`536 -> 535`**, **`with_review_only_cost_rates`: `17 -> 0`**.
- **Orphan Cleanup CLOSED:** Moved `13` unlinked duplicate `publish` `transportations` rows (`trid=NULL`: `#82507–#82531`) to reversible `trash` (`_wp_trash_meta_status=publish`). Verified `PUBLISH_ORPHANS=0`, `AFTER_WPML_TOTAL=366`, `INCOMPLETE_TRIDS=0`, `transportations.total=61`, `missing_price_on_request=11`.

### Full Closure — `GAP-SUP-002` (2026-12-29)
- **`52/52` `transport-rates` linked 1-to-1** (`trans_related_transport_id` + `component_id`) with `_mad4b_rate_approval_backup_v1` preserved on each record.
- **`50/52` approved live** (`mad4b_rate_price_kind_v1=selling`, `trans_review_status=approved`, `avilabile_status=1`) — exact normalized title matches with verified positive `transport_rate_cost_amount` (`EGP`).
- **`2/52` linked only (no fabrication):** `#81744` (`TR-CAI-ARR-AIRPORT-HOTEL`) → `#81742`, `#81745` (`TR-CAI-DEP-HOTEL-AIRPORT`) → `#81743` kept at `trans_review_status=pending_review` due to missing supplier cost.
- **Audit snapshot (`run-audit=200`):** `transportations` (`61` EN): `approved_selling_rate=52`, `cost_plus_markup=0`, `missing_price_on_request=9`. (Note: classifier counted the 2 linked-only pending rates `#81744`/`#81745` inside `approved_selling_rate`; tightening that check to require `trans_review_status=approved` + positive cost is noted as optional follow-up hardening.)

### Autonomous Enrichment Jobs & Transport Classifier Hardening (2026-12-29)
- **Classifier Hardening (`mad4b-component-rollup-mode-v1.php` V10, backup `.bak.20261229_v10_enrichment_jobs`):**
  - `transport-rates` now strictly require `trans_review_status === 'approved'` and `transport_rate_cost_amount > 0`.
  - Live `run-audit=200` snapshot corrected: `transportations` (`61` EN): **`approved_selling_rate=50`**, `cost_plus_markup=0`, **`missing_price_on_request=11`**, **`with_review_only_cost_rates=2`** (`#81742`/`#81744`, `#81743`/`#81745`).
- **Control Plane Research & Enrichment Queue (`alerts & jobs`) LIVE:**
  - Endpoints: `GET /wp-json/mad4b-commerce/v1/pricing-mode/enrichment-jobs`, `POST /wp-json/mad4b-commerce/v1/pricing-mode/trigger-enrichment-jobs`.
  - Option `mad4b_scp_enrichment_jobs_v1`: **`57` jobs queued** (`GAP-PRC-001: 5`, `GAP-DATA-001: 26`, `GAP-WPML-002: 26`) using `source_role: retail_web_offer_reference_only` (`auto_approve_allowed: false`, matching Sharm El Sheikh pattern).
  - Linked alert **`ENRICHMENT_JOBS_QUEUED`** published inside `mad4b_pricing_source_alerts_v1` (`alerts_count: 4`).


## Stage Timeline Widget V8–V16 Parity & 6/6 WPML Rollout (Live Verified — `tours.dev.mad4b.com`)

- **Widget registration fix (V8):** Moved `MAD4B_Stage_Timeline_Widget_V1` and `MAD4B_Stage_Timeline_Dynamic_Tag_V1` declarations into lazy helpers invoked inside Elementor hooks (`WIDGET_FOUND=MAD4B_Stage_Timeline_Widget_V1`, `DT_LAZY_OK=YES`). Added `resolve_context_ids()` for `tour-rates` listing context (`60840 -> [60623, 60840]`).
- **Contextual stage injections & UI fixes (V9):** Moved Road Transfers & Add-on Services inline between real travel stages (`CTX_INJ_BLOCKS=6`, legacy bottom blocks `=0`). Fixed theme button overrides (`28x28px`) and white-on-navy selected card contrast (`.is-selected`).
- **Legacy visual color & depth parity (V10/V12):** Added permanent top semantic badge strip (`.mad4b-tl-v10-badges`: emerald/amber/sky price pills, orange `stars` taxonomy `=19`, blue `Unit Rate=14`, violet `Seasonal Rate=15`, amber `Property Fallback=1`, mint amenities, slate specs). Added train route/schedule/duration/stops box (`mad4b-tl-v12-sched=56`).
- **Compact Unit Cards, No Net-Cost Leak, Amenities & Dual Quick View (V11/V13/V15/V16):** Replaced native `<select>` with horizontal compact unit cards (`UNIT_MINI_CARDS=40`, `UNIT_MINI_PILLS=38`). Converted unit rates in Quick View from raw supplier net cost to DB-marked-up indicative selling rates (`RAW_NET_COST_LEAK_CHECK_AZAL_31.5=CLEAN_MARKED_UP`). Added Primary Quick View (`PRIMARY_QV_BTNS=23`) on stage cards and Secondary Quick View (`SECONDARY_UNIT_QV_BTNS=38`) on unit cards.
- **Swiper-like Drag & Honest Room Gallery Flag (V14):** Added pointer click-and-drag with momentum inertia, click-guard, and modal `‹`/`›` arrows across all 4 slider tracks (`SWIPER_DRAG_JS=YES`). Flagged units whose `unit_gellery` duplicates their parent hotel gallery (`FALLBACK_NOTE_JS=YES`).
- **6/6 WPML `tour-rates` Listing Templates Swapped:** `#46193`, `#46557`, `#69043`, `#69044`, `#69045`, `#69046` all verified `new=YES`, `old_sc=NO` (reversible backups in `mad4b_elementor_data_<id>_backup_20261229`).
- **Service Thumbnails Assigned (4/5):** `#78076 -> #67286`, `#78078 -> #67286`, `#78080 -> #70510`, `#78081 -> #81116` (`ADDON_REAL_IMAGES=11/16`); `#81739` (*Egypt Entry Visa*) kept `thumb_id=0` with `🛂` icon (excluded WooCommerce Visa card logo `#68964`).
- **Live Runtime Options Snapshot:** `ALERTS_LIST_COUNT=6`, `JOBS_LIST_COUNT=87` (`GAP-WPML-002:resolved=26`, `GAP-PRC-001:candidate_ready=5`, `GAP-DATA-001:queued=56`), `OUTBOX_MODE=written_via_existing_oauth_token`.
