# Changelog

## 0.4.25 — Native WPML archive scope matching

- Discover active WPML archive language prefixes lazily through the existing language resolver, preserving external providers and exact route constraints.
- Add regression coverage for active, unknown, removed and nested language prefixes.
- Resolve translated terms inside the target WPML context, verify term and taxonomy identity, and restore the caller language.
- Preserve comma-separated native JSF direct-route term sets and AND/IN operators for presentation; reject malformed lists. Multi-term direct routes do not inherit legacy single-term count, combination or indexing authority.
- Exercise live-source multilingual term identity and direct-route parsing, with isolated regression coverage for SSR/AJAX presentation and publication separation.
- Qualify direct multi-term counts only from the observed native provider request, with exact term identities, AND/IN and child-term semantics, rejecting synthetic, stale, incomplete and extra-filter states. Keep multi-term count evidence separate from SEO authorization.
- Align native AJAX AND child-term behavior and reject duplicate operator markers; count parity checked against real Central Query Builder data in six languages for single- and dual-taxonomy combinations.
- Separate mixed native route segments from taxonomy terms; keep unqualified date, meta, sort and pagination count states non-authorizing.
- Preserve public canonical commerce Date Intent query parameters and legacy travel_date across WPML locale transitions, without copying unrelated parameters or stale pagination; provider-side validation remains unchanged.
- Use the native Commerce date eligibility projection for qualified canonical date counts; intersect exact localized eligible tour IDs with the existing Query Builder. Reject stale, unsupported and synthetic state; keep date counts presentation-only.
- Extend the same native projection to exact legacy date windows and date-only archive states, validating the observed provider and exact synthetic meta pair. Count-only presentation leaves taxonomy-derived titles and media unchanged; conflicting or additional unqualified state remains unavailable.

## 0.4.24 — Archive presentation latency and Elementor ownership

- Render explicitly marked archive headings from validated native context; no hardcoded query or template identity.
- Preserve identical-state content on transient refresh failure, not on rejected or changed filter states.
- Avoid inventory catalog construction for native token types, retain custom catalog validation.
- Leave migrated Elementor container layout and typography under native theme/template ownership; retain legacy visual fallback until the saved template opts into native layout. Use valid block wrappers for HTML dynamic slots.

## 0.4.23 — Post metadata publication invalidation lifecycle

- Coalesce metadata-driven publication invalidations by affected post type at WordPress request shutdown, preserving conservative global fallback and the existing Rank Math route/cache keys.
- Keep metadata save stacks free of synchronous DFSB publication-cache invalidation; other invalidation hooks retain their existing behavior.

## 0.4.22 — Exact background count isolation

- Synthetic publication candidates no longer consume ambient JetSmartFilters request arguments. Native exact-count validation, live request and explicit AJAX counts remain independent.

## 0.4.21 — Native guarded runtime lifecycle

- Reuse the existing MAD4B origin bypass header for automatic evidence visits and require a per-visit exact observation acknowledgement; cached HTTP 200 responses no longer count as verified refreshes.

- Separate native discovery and evidence refresh scheduling, with adaptive refresh cadence and independent profile rotation.

- Adapt evidence visit batch size to discovered inventory and measured latency, back off after origin failures, and separate expiring observation storage from the fixed-size candidate cache.

- Rotate real anonymous same-origin observation visits using the durable inventory cursor; retain independent provider/render evidence checks and normal WordPress safe HTTP validation.

- Persist automatic discovery in a native per-site InnoDB inventory, with transactional progress, unique signatures, legacy-cache import and paged reads rather than a single transient.

- Remove fixed discovery inventory and per-window candidate ceilings; retain all distinct configured combinations across languages, shapes and scheduled windows, and prune stale candidates on completed scans.

- Resolve native SEO feature ownership after JetSmartFilters initializes; allow Rank Math fallback when native SEO is confirmed disabled, retain priority for active or unknown native SEO.

- Add profile-level automatic SEO publication for eligible native single-term and observed multi-taxonomy routes, without per-term manual approval; preserve global/profile policy, existing explicit combinations, provider and content validation, and bounded sitemap discovery.

- Separate release distribution approval from local runtime integrity; no Control Plane, provider certificate or host binding dependency for boot.
- Automatically attempt a guarded first boot on activation or upgrade. Preserve real faults and explicit holds for the same build; retain administrator capability and nonce checks for retry.
- Keep installed package integrity, release signing, deployment verification and existing SEO publication policy independent.

## 0.4.0-alpha.13 — Deep runtime audit hardening

- Added profile-governed semantic live acceptance through `etg.dfsb.live-acceptance-provider.v1`, deriving bounded cases from registered Surface Profiles, exact archive/provider/query authority, allowed taxonomies and real WordPress Terms while rejecting arbitrary URL/query/taxonomy/SQL/callback/browser-script inputs.
- Added a separate passive Browser Acceptance evidence layer with profile-derived plans and freshness challenges. Browser evidence observes governed JetSmartFilters events, ETG AJAX presentation responses, DOM/result identity, reset/URL state and SEO stability without creating browser-history, Profile, SEO, business-state or authority mutations.
- Browser freshness evidence now binds each observation to a bounded nonce/challenge so stale snapshots from a prior package/build cannot silently satisfy current exact-head acceptance.
- Wired WordPress 6.9 evidence-ability registration lifecycle regression into the canonical PHP contract CI path, preserving read-only/non-authorizing semantics while proving registration at the supported lifecycle boundary.
- Added explicit browser result-count observability for ETG `result_count` / `result_summary` live Dynamic Tags through the semantic marker `data-etg-dfsb-result-count=""`. The observer reads the tag's current live text so AJAX updates/reset cannot leave a stale numeric attribute.
- Result-count observation deliberately avoids generic `.jet-listing-dynamic-field` number scraping, preventing unrelated prices/durations/content from being mistaken for total-result authority. Paginated visible item count remains only a bounded fallback when no explicit count surface exists.
- Added `alpha13-result-count-observability-smoke.php` and executes it through `build-identity-smoke.php` on the governed PHP 7.4/8.3 Operational matrices.
- Exact-head release governance independently builds push and pull-request Operational artifacts and requires the extracted installable ZIP to reproduce byte-for-byte; run-specific outer provenance archives may differ while the installable package must not.
- Added bounded, versioned `etg.dfsb.evidence-provider.v1` projection over the canonical Runtime Inventory and Inventory Reconciliation so central diagnostic transports can retrieve targeted evidence without duplicating ETG domain semantics or returning one oversized inventory response.
- The ETG evidence provider is read-only/non-authorizing (`authorizing=false`, `profile_mutation=false`) and exposes only provider discovery/query callbacks through `mad4b_mcp_evidence_providers`; authentication, transport, cursors, export and materialization remain owned by the central MAD4B MCP / Control Plane.
- Added bounded evidence sections for summary, unresolved JetSmartFilters surfaces, selected filter IDs, profile-scoped reconciliation, and targeted provider-group drift, with request-local snapshot reuse and preserved inventory fingerprint/timestamp provenance.
- Added native JetSmartFilters browser `currentQuery` parsing for keys such as `_tax_query_<taxonomy>`, closing a live-runtime gap where real active taxonomy filters could previously be reported as inactive even though synthetic WordPress-style `tax_query` tests passed.
- Native taxonomy values now normalize Term IDs/slugs into governed slug clauses; only `IN` and `AND` operators are accepted. Native meta/date/search/alphabet states remain unsupported presentation states and fail closed.
- Query depth, node, string and term-count limits no longer silently truncate state while reporting `filtered_query_complete=true`; each overflow now produces an explicit malformed reason and blocks presentation/count authority.
- Unknown future JetSmartFilters query properties fail closed instead of being silently ignored. Sort/pagination/hierarchy transport controls remain non-semantic for presentation-group selection.
- AJAX response value types are now driven by the Runtime Inventory token catalog, fixing `short_description` / `short_descriptions` HTML values being returned as plain text.
- Browser live bindings now remember their previous provider/query group, restore stale Auto-group content when group ownership changes, and restore/remove original `href`/`src` attributes on reset or empty URL values.
- Auto-group activity now depends on semantic filter state rather than any non-empty query object, preventing sorting/pagination-only state from incorrectly claiming an Auto binding.
- Empty live Term Sections preserve Elementor fallback, start hidden when they have no content, and become visible only when resolved content arrives.
- Dynamic Tag catalog discovery is memoized per request and presentation catalog topology uses the existing topology cache instead of forcing a full Elementor template rescan for every catalog access. Operator Runtime Inventory remains independently refreshable.
- Added `alpha13-deep-audit-smoke.php` and exact-head CI guards for native JetSmartFilters transport, fail-closed limits, stale binding resets, catalog-driven types and cached topology discovery.
- AJAX remains presentation-only: `authorizing=false`, `url_authority=false`, `seo_mutation=false`. Global stays OFF by default, Tours stays disabled, and this release does not authorize Ready for Review, merge or Production activation.

## 0.4.0-alpha.10

- Unified JetEngine Query Builder identity resolution around JetSmartFilters **custom Query ID** (`query_id`) rather than passing that route identity to JetEngine's internal-ID lookup API.
- Added `JetEngine\QueryIdentityResolver`, which resolves exact custom Query IDs only from `Manager::get_queries()` and returns the internal numeric Query Builder ID as evidence, never as fallback authority.
- Missing custom IDs now fail closed as `query_identity_not_found`; duplicate custom IDs fail closed as `query_identity_ambiguous`; unavailable inventory fails closed as `query_identity_inventory_unavailable`.
- Numeric-looking custom Query IDs are kept in the custom-ID namespace and cannot accidentally resolve through the internal Query Builder ID namespace.
- Injected one shared resolver into Post Type observation, request-time authoritative result-count resolution, and background publication result-count probing so all three surfaces use identical identity semantics.
- Post Type and result-count evidence now exposes both `custom_query_id` and `internal_query_id` without changing profile/provider authority, which remains bound to the custom route Query ID.
- Added PHP smoke coverage for unique, missing, duplicate, numeric-looking and invalid-inventory identity cases plus static guards preventing the three route-identity consumers from reintroducing `get_query_by_id()`.
- Global bridge remains OFF by default, the built-in Tours profile remains disabled, and this release does not authorize merge or Production activation.

## 0.4.0-alpha.9

- Converted Alpha8 publication review objections into executable fail-closed governance without authorizing merge or Production indexing.
- Built-in Tours profile now defaults `enabled=false`; Global bridge still defaults OFF. Disabled-profile evidence resolution is non-authorizing and cannot be reused as live request authority.
- Added provider/query observation gates. Live requests hard-deny unobserved provider state as `provider_query_unobserved` and mismatched observed identity as `provider_query_mismatch`; background publication requires recorded provider-observation evidence.
- Added result-count parity governance. When required, sitemap publication needs evidence that frontend rendered count, request-time authoritative adapter count and publication background probe count are equal.
- Made the background Query Builder count probe WPML-language aware: required language switching uses `SitePress::switch_lang()`, `suppress_filters=false`, restores the previous language in `finally`, and fails closed when language context/switching is unavailable.
- Preserves Query Builder base `tax_query` constraints and combines ETG exact taxonomy filters under an explicit outer `AND`.
- Hardened content readiness with default minimum content floors of 250/400/500 characters by depth and optional minimum unique Term-content segments; insufficient unique content fails as `insufficient_unique_sections`.
- Reduced publication authority bounds: maximum stored exact combinations per profile is 500; live publication candidates hard-cap at 500; default global and per-profile rollout ceiling is 100; Admin preview defaults to 50 and hard-caps at 100.
- Added bounded persistent publication-candidate transient caching keyed by cache epoch, configuration revision, profile/signature and preview/publication mode. Relevant content/config changes bump the epoch; cache remains non-authorizing.
- Added Publication Candidate v2 separation between `metadata_candidate`, `metadata_emitted_if_global_on`, `schema_candidate`, `schema_emitted` and `sitemap_included`.
- Added Structured Profile Manager under Settings → ETG SEO Publication for safe daily editing of profile state, exact single route, taxonomy sets, approved combinations, provider evidence, Elementor evidence, parity evidence, sitemap enablement and rollout bounds.
- Structured Profile Manager writes require `manage_options`, nonce validation and Global OFF. Verified flags require non-empty evidence IDs. Multiple-route profiles remain Advanced JSON to avoid destructive flattening.
- Added read-only `etg.dfsb.publication-evidence-bundle.v1` with readiness, Runtime Inventory, publication preview, cache/performance metrics, profile evidence references, activation blockers and required external runtime evidence.
- Added `Profile Manager` and `Evidence Bundle` tabs to the publication Admin surface.
- Kept `clean_filtered` canonical routing deliberately deferred until rewrite/collision/WPML/canonical/redirect/JetSmartFilters runtime evidence exists; only `filtered` and `archive` remain available.
- Updated release documentation to Alpha9 boundaries and explicitly retained `merge_authorized=false` and `production_activation_authorized=false`.
- Static CI remains insufficient for runtime acceptance; real WordPress evidence is still required for inventory completeness, provider observation, Elementor server-side content, Rank Math output, WPML behavior, count parity, sitemap behavior and performance.

## 0.4.0-alpha.8

- Added governed SEO Publication layer for approved dynamic JetSmartFilters URLs without creating WordPress Page/Post records.
- Added a Rank Math `etg-filter-seo` sitemap provider with native sitemap-index pagination and optional gallery images.
- Live ETG sitemap publication is empty while Global is OFF and only includes URLs whose final `IndexingPolicy` decision is `index=true`.
- Publication URL generation now requires profile-bound, language-bound exact combination signatures; legacy language-only signatures cannot become sitemap authority.
- Added a request-independent JetEngine Query Builder publication result-count probe that preserves the exact query base arguments, adds exact taxonomy filters and fails closed on unbounded/non-post/missing query state.
- Added sitemap freshness invalidation for posts, object-term relations, Term create/edit/delete, Term-meta add/update/delete and ETG configuration changes.
- Expanded Rank Math publication metadata to OpenGraph URL/type/title/description/image, Twitter title/description/image/card type and `CollectionPage` JSON-LD while retaining title, description, canonical and robots integration.
- Added WPML dynamic hreflang publication: translated alternate URLs are emitted only when all Terms translate without fallback and the target language has its own exact approved profile-bound combination; approved default language may provide `x-default`.
- Added a separate Settings → ETG SEO Publication admin with Overview, Candidates, Elementor Content and Sitemap & Discovery tabs.
- Added read-only Publication Candidate Preview with per-URL metadata, result-count evidence, content readiness, Elementor verification, sitemap state and explicit exclusion reasons.
- Added Elementor Theme Builder Term-content shortcodes: `etg_filter_term` and `etg_filter_term_section`, alongside the existing combined H1/intro/sections/gallery/breadcrumb shortcodes.
- Added explicit Elementor publication gating: when `require_elementor_content=true`, `elementor_content_verified=false` hard-denies indexing with `elementor_content_not_verified`.
- Added optional `elementor_render_when_global_off=true` dark-presentation mode so Term content can be visibly validated in Elementor on real filter URLs while Rank Math/index/sitemap authority remains OFF.
- Added non-authorizing evidence context resolution used only for dark validation/publication planning; it cannot bypass live provider/query/Post Type failures after Global is enabled.
- Added publication capability readiness for Rank Math Sitemap Provider/Router/Cache and WPML active-language/permalink sources; Elementor Pro is required when enabled profiles require Theme Builder content.
- Added Alpha8 governance contracts for SEO publication and Elementor content publication plus dedicated publication smoke coverage on PHP 7.4/current.
- Corrected the fallback parser taxonomy to the Production-observed `tour-styles_jet` everywhere; the stale singular `tour-style_jet` is no longer fallback parser authority.
- No Production activation, route inference or automatic combination approval is authorized by this release.

## 0.4.0-alpha.7

- Reworked the WordPress admin surface into task-focused tabs: Overview, Configuration, Discovery, Runtime Inventory, Reconciliation, URL Inspector and Scenario Lab.
- Added persistent Global bridge/readiness/config-revision/profile-count status cards so the master safety state remains visible on every tab.
- Added visible `?` explainers to every configuration selector and operational action button, including the impact of Production-affecting settings and the read-only/non-authorizing boundary of evidence tools.
- Added explicit READ-ONLY and SYNTHETIC badges to evidence and simulation surfaces.
- Lazy-loads discovery, runtime inventory, reconciliation, URL inspection and simulation only on their relevant tabs instead of performing all page work on every admin request.
- Added a compact Runtime Inventory evidence summary for contract, completeness and availability errors before the full JSON payload.
- Corrected the migrated Tours default taxonomy from `tour-style_jet` to the Production-observed `tour-styles_jet` in parser compatibility, structural taxonomy sets and the style taxonomy rule.
- Did not widen authority to other discovered Production taxonomies and did not infer Query Builder/Post Type authority from discovery alone.

## 0.4.0-alpha.6

- Added explicit runtime-source availability evidence for Post Types, taxonomies, WPML languages, Query Builder and translated archive paths.
- Added fail-closed `etg.dfsb.runtime-inventory-unavailable.v1` for incomplete mandatory runtime evidence.
- Prevented unavailable Query Builder/WPML sources from being misrepresented as trustworthy empty inventories.
- Kept Runtime Inventory/Reconciliation read-only and non-authorizing.

## 0.4.0-alpha.5

- Removed legacy Cartesian route-authority synthesis from global inheritance.
- Made profile overflow and normalization errors fail visibly and fail closed.
- Kept exact taxonomy-set authority explicit and Query Builder collision ordering deterministic.

## 0.4.0-alpha.4

- Added Runtime Inventory v2 completeness/truncation evidence and Query Builder identity-collision detection.
- Added Reconciliation v2 and suppressed candidate generation for incomplete/ambiguous inventory.

## 0.4.0-alpha.3

- Added bounded read-only inventory reconciliation, drift evidence and disabled growth candidates.
- Added WP-CLI inventory/reconciliation commands.

## 0.4.0-alpha.2

- Added capability-gated runtime inventory for public Post Types, taxonomies, WPML and Query Builder identities.

## 0.4.0-alpha.1 — Generic Surface Profile Engine

- Replaced travel-only authority assumptions with bounded generic Surface Profiles.
- Added exact archive/routes/Post Type/taxonomy-set/combination authority and configurable Term field maps.
- Added disabled profile blueprints, Scenario Lab and presentation identity guards.

## 0.3.0-alpha.1 — Operational hardening

- Default activation changed to disabled and hard fail-closed indexing gates were separated from soft policy overrides.
- Added exact language-aware combinations, content readiness, authoritative result counts and provider/query identity checks.

## 0.2.0-alpha.1 — Operational foundation

- Added configuration authority, readiness, preview, decision logging, canonical modes and result-count contract.

## 0.1.0 — MVP

- Initial JetSmartFilters URL parsing, WPML Term resolution, Term metadata composition, Elementor shortcodes and Rank Math metadata integration.
