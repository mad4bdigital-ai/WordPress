# Dynamic Filter SEO Bridge

The current numeric source candidate `0.4.22` is a governed Dynamic Presentation + SEO publication bridge for JetSmartFilters + JetEngine filtered archives with Elementor, WPML and Rank Math.

It does not create synthetic WordPress Pages for filter combinations and it does not make AJAX filter state an indexing authority. It resolves exact filtered runtime state, exposes governed Elementor Dynamic Tags and Content Slots, composes visible Term-driven content and media, and keeps Rank Math/indexing/sitemap publication behind separate fail-closed evidence gates.

Vendor source is never edited.

## Alpha13 operating model

```text
JetSmartFilters  -> filter/runtime state only
JetEngine        -> query/listing/relations/CCT source authority
WPML             -> language and translation authority
Elementor        -> presentation layer
Rank Math        -> SEO output layer
DFSB Bridge       -> governance, context, composition, diagnostics and publication gates
```

The bridge deliberately separates two concerns:

```text
presentation state != SEO/indexing authority
```

A filter change may update visible Elementor content through the presentation runtime while remaining completely non-authorizing for canonical, robots, hreflang, schema or sitemap publication.

## SEO output ownership

JetSmartFilters remains the filtering provider regardless of its SEO configuration. After native initialization, DFSB uses Rank Math for SEO only when JetSmartFilters is absent or its native SEO switch is confirmed disabled and its SEO frontend hook is not registered. Active, unknown or contradictory native ownership does not permit DFSB fallback. No vendor options, native rules or existing sitemap files are changed automatically. This is feature-level arbitration, not per-route takeover of an enabled native SEO system.

## Automatic SEO publication

Enable `publication.auto_publish` in a configured Profile (SEO Publication → Profile Manager). Existing Global, profile, metadata and sitemap switches remain authoritative. Native public taxonomy candidates within configured routes and allowed taxonomy sets are discovered automatically; no per-combination signature approval is needed. Multi-taxonomy discovery uses terms attached to the same published content object in the requested language, in up to five pages of 120 published objects per language per evaluation. Single-language sites use the native locale. A native WP-Cron single event advances one profile's discovery window every five minutes when the site scheduler runs; it retains every distinct discovered signature without a fixed inventory ceiling and resets the cursor after the observed end. It keeps prior discoveries during a scan and prunes no-longer-observed candidates only on successful completion of a new cycle. Cached discovery is not publication evidence; each candidate remains subject to the current policy and existing publication URL caps. Config revision/cache invalidation resets the inventory. Deactivation clears the scheduled event. Query page sizes remain bounded, but no total candidate, language, shape or per-object signature cap truncates discovery. Very large inventories still consume storage and CPU in proportion to their actual size; the inventory uses a per-site InnoDB table with unique signature keys, transactional cursor advancement, revision isolation, and keyset-paged reads. Existing transient discoveries are imported when available. The table is created by the scheduled discovery worker, not on public page loads. Configuration changes trigger a new revision scan; old revision rows for that profile are removed only on successful completion. Deactivation retains derived data for reactivation. A separate native refresh event rotates through an adaptive number of candidates from the persistent inventory and issue anonymous safe GET requests on the site's exact origin. No redirects, cookies or arbitrary query parameters are allowed. Background eligibility is checked first. Visits reuse the existing MAD4B origin-cache bypass header plus Cache-Control no-cache/no-store, with unchanged public URL and WordPress safe HTTP validation. A short-lived random correlation token is bound to the exact candidate and acknowledged only after the real request has successfully stored provider observation evidence. HTTP 200 without an exact acknowledgement is recorded as missing observation, not success. No cache configuration is changed; external cache layers or restricted origins can still prevent observation. The separate durable visit cursor wraps after the final candidate. The batch is calculated from inventory size, profile count, evidence lifetime, observed candidate latency and a per-run time budget. Origin failures trigger exponential backoff; capacity shortfalls are retained in local refresh feedback. Discovery remains on a five-minute target; independent refresh targets 60–300 seconds, faster under a measured capacity shortfall, slower when demand is satisfied or an origin is failing. Both retain one profile per work slice and separate round-robin cursors. Fresh observations use independent expiring, revision/epoch-bound native transients without the generic 500-key eviction list. A resource-limited site cannot guarantee freshness for every candidate; expired evidence remains invalid. Automatic sitemap decisions recheck exact background query counts and reject mismatched evidence; old positive persistent candidate cache entries are not reused in automatic mode. A candidate still needs exact provider observation, substantive content, translated terms and authoritative result counts above the configured threshold, plus any existing Elementor and parity evidence requirements. For automatic profiles, an anonymous successful live frontend request can record an exact provider observation, validated against a fresh native query count. The observation is local, expires after 30 minutes, and is bound to configuration revision, release version, route, filters and language. A matching observation can replace the manual provider evidence reference for that exact candidate; it cannot replace Elementor or full frontend count-parity evidence by itself. When a real anonymous Elementor request renders the exact current H1 and substantive term copy, a bounded widget-output observer can supply an additional server-render digest for that same archive, language, filters and provider. Explicitly hidden or script-only text does not count. This does not prove CSS/JS visibility, browser results or full frontend parity. No rendered HTML is persisted. Existing explicit combinations remain supported; unrelated taxonomy inventories are never Cartesian-multiplied. Sitemap and hreflang use the existing Rank Math integration and bounded candidate limits. No WordPress pages or taxonomy terms are created.

## Safety model

Release approval and GitHub attestations are verified by the distribution/update pipeline, not by the running plugin. An exact installed package with valid embedded identity and content manifest starts automatically on activation or update, without Control Plane, provider certificates or a host release-binding mount. Safe Boot retains actual faults and explicit same-build holds; a malformed or incomplete installed package still fails closed. Runtime readiness does not certify release provenance or grant SEO publication authority. The existing legacy release-evidence verifier remains available for compatibility and diagnostics only.

The Global bridge defaults **OFF** and the built-in Tours profile defaults **disabled**.

AJAX presentation responses always remain non-authorizing:

```text
authorizing=false
url_authority=false
seo_mutation=false
state_transport=ajax
```

The intended governance flow is:

```text
discover
→ inspect Runtime Inventory
→ reconcile evidence
→ configure exact profile authority
→ resolve exact custom Query ID uniquely
→ prepare Dynamic Tags / Content Slots / archive presentation
→ dark-render presentation when permitted
→ verify server-rendered Elementor content
→ record provider/query observation evidence
→ record frontend/request/background result-count parity evidence
→ approve exact language-bound combinations
→ preview candidates + Evidence Bundle
→ separate explicit Global enable decision
```

It is never:

```text
discover → Cartesian-generate every taxonomy combination → auto-index
```

Global OFF means Rank Math metadata mutation, robots index authority, hreflang publication and the live DFSB sitemap remain off. Read-only diagnostics, presentation resolution, evidence collection and publication preview remain non-authorizing.

## Semantic Live Acceptance Provider

Alpha13 exposes a profile-governed semantic acceptance provider through the existing DFSB domain model instead of introducing a second transport or authority plane.

Canonical provider contract:

```text
etg.dfsb.live-acceptance-provider.v1
```

The provider derives bounded plans from registered Surface Profiles and their exact archive paths, provider/query routes, allowed taxonomies and real WordPress Terms. Public requests select governed profile/suite inputs only; arbitrary URL, query, taxonomy, SQL, callback, HTTP request and browser-JavaScript execution inputs are rejected.

Semantic acceptance evaluates independent dimensions including:

- profile/provider/query binding
- normalized filter state
- Direct/AJAX semantic parity
- authoritative result-count parity
- complete bounded dataset-ID parity when observable
- ordering parity
- AJAX URL/SEO non-authority

Verdicts remain explicit:

```text
PASS
FAIL
BLOCKED
INCOMPLETE_EVIDENCE
```

A semantic `PASS` does not claim that a real browser executed JetSmartFilters, reconciled the DOM, performed an AJAX round trip or preserved browser navigation state. Browser truth is a separate evidence layer.

## Browser Acceptance Provider and freshness

Browser Acceptance is passive, bounded and non-authorizing. It observes the real frontend runtime without driving clicks, arbitrary navigation or generic script execution.

The browser observer is armed only from a profile-derived acceptance case and a fresh bounded challenge. The freshness nonce is echoed in the returned evidence so stale browser snapshots cannot be silently reused as current exact-head proof.

The browser layer observes only governed evidence such as:

- JetSmartFilters update events
- DFSB presentation update/reset events
- bounded AJAX presentation response metadata
- current filtered/reset URL state
- rendered result identity/count evidence
- canonical/robots/hreflang/Rank Math stability

The observer does not become indexing authority and does not mutate Profile state, SEO state, browser history or business data.

Browser acceptance must be re-collected after the exact package/build changes. A prior challenge/receipt or snapshot from another Git SHA is historical evidence only.

## Browser result-count observability

A paginated archive can legitimately have a total result count larger than the number of Listing items currently rendered in the DOM. Therefore `visible_item_ids.length` is not authoritative total-count evidence when a real result-count surface exists.

DFSB live Dynamic Tags for `result_count` and `result_summary` emit the semantic marker:

```html
data-etg-dfsb-result-count=""
```

The marker is intentionally value-less. The browser observer reads the tag's **current live text**, so the same evidence surface stays correct after AJAX updates and reset instead of retaining a stale numeric attribute.

The observer also recognizes the native JetSmartFilters Results Count surface. It deliberately does **not** scrape arbitrary `.jet-listing-dynamic-field` numbers because those fields can represent prices, durations or unrelated content.

For Browser Acceptance, the archive should expose one of:

- DFSB Filter Result Count / DFSB Filter Result Summary with AJAX Live Update enabled; or
- native JetSmartFilters Results Count.

Rendered dataset identity remains independent. Listing items must expose a supported post-ID surface such as `data-post-id` or an explicit governed DFSB result-item marker before dataset parity can be considered browser-observable.

## WordPress Abilities lifecycle

Where DFSB evidence abilities are projected through WordPress 6.9 Abilities, registration follows the WordPress lifecycle rather than ad-hoc early registration.

The lifecycle regression is executed inside the canonical PHP contract CI path. This verifies registration timing and preserves the same read-only/non-authorizing evidence boundary; registering an ability does not grant mutation, approval or publication authority.

## Elementor Dynamic Tags

Elementor Dynamic Tags are the primary authoring path. Shortcodes remain available as fallback helpers and for non-Elementor or special live-media cases.

The Alpha13 runtime includes governed tags for:

- Filter Title
- Filter Intro
- Filter Result Summary
- Filter Keyword
- Filter Archive URL
- Filter Current URL
- Term Field / Term Section
- Term Meta Value
- Filter Image / Image URL
- Filter Gallery / Slideshow
- Content Slot text / URL / image / gallery
- Inventory/runtime values where exposed by the Runtime Inventory catalog

Elementor tag controls are category-aware: text, URL, image and gallery tags are registered only for compatible Elementor Dynamic Tag control categories.

## Dynamic Content Slots

Content Slots are the reusable composition layer. They let developers/admins prepare governed presentation recipes while content editors consume simple named Dynamic Tags inside Elementor.

Recommended operating pattern:

```text
Developer/Admin prepares slots
→ Content editor selects DFSB Content Slot tags
→ Runtime resolves approved sources
→ Elementor renders presentation
```

Typical reusable slot IDs include:

```text
hero_title
hero_intro
hero_image
results_summary
location_section
tour_type_section
style_section
related_links
faq_block
```

Slots are presentation-only. Creating or rendering a slot does not enable a profile and does not grant SEO publication authority.

## JetEngine integration

DFSB does not replace JetEngine's listing/query renderer. JetEngine remains the renderer/query engine while DFSB supplies context, bounded sources and composed presentation values.

Supported source families include the governed surfaces exposed by the current runtime, including:

- Listing context fields/meta
- Query Builder sources
- Repeaters
- Relations and relation meta
- Posts / Terms / Users hydration
- CCT sources
- Media/image/gallery sources
- Runtime Inventory topology values

Source discovery is bounded and guarded against recursion. Runtime Inventory and JetEngine Inspector remain diagnostic/non-authorizing surfaces.

## JetEngine Query identity boundary

Profile and JetSmartFilters route identity is the **custom Query ID**, not the internal numeric Query Builder record ID.

Alpha13 preserves case-sensitive custom Query IDs and resolves them against JetEngine Query Builder inventory. Internal numeric IDs are diagnostic evidence only.

Missing custom IDs fail closed as `query_identity_not_found`, duplicate exact custom IDs fail closed as `query_identity_ambiguous`, and unavailable query inventory fails closed as `query_identity_inventory_unavailable`.

Numeric-looking custom Query IDs are never treated as internal Query Builder IDs.

The same identity contract is shared across runtime provider observation, request-time authoritative result counts, background publication counts and presentation group identity.

## JetSmartFilters AJAX presentation runtime

The presentation-only REST bridge uses the neutral route for new clients:

```text
POST /wp-json/dfsb/v1/ajax-presentation
```

The historical `etg-dfsb/v1/ajax-presentation` route remains a compatibility alias of the same handler and rate limiter. The legacy response contract and the canonical contract remain unchanged.

The endpoint is public because filtered archive visitors need it, but it is bounded and fail-closed for presentation state:

- bounded JSON payload
- bounded requested token count
- bounded requested slot count
- allowlisted runtime tokens
- enabled-slot allowlist
- exact provider/query context checks
- unknown/malformed filter rejection
- missing-Term and translation-fallback rejection
- no browser-history mutation
- `Cache-Control: no-store`
- `X-Robots-Tag: noindex, nofollow, noarchive`
- HTTP `429` when the built-in burst limiter is active and exceeded

### AJAX rate-protection boundary

The built-in cross-request burst limiter requires a persistent WordPress object cache. With a persistent cache it uses a bounded per-IP bucket without writing per-visitor transients/database state.

Without a persistent object cache the runtime reports:

```text
external_waf_required
```

That state is acceptable for staging/presentation validation but **must not be treated as complete Production activation evidence by itself**. Before Production activation, prove one of:

- persistent object-cache rate protection, or
- external WAF / reverse-proxy / server rate limiting for the endpoint.

## Archive Hero preset and Container Dynamic Background

Alpha13 contains a presentation-only archive Hero generalization layer and container-owned dynamic background runtime.

Opt-in marker:

```text
etg-dfsb-archive-hero
```

Wrapper kill switch:

```text
etg-dfsb-background-off
```

The archive Hero preset only normalizes in-memory Elementor render settings. It performs no persistent Elementor write.

For marker-enabled Containers without an explicitly saved DFSB background mode, conservative defaults are applied through the existing governed media engine, including slideshow/balanced collection, Wide Hero suitability, bounded media count and motion-safe defaults.

Explicit `Elementor Default` remains a hard OFF override. The kill-switch class wins over stale historical DFSB background configuration on the marked wrapper.

The runtime remains container-owned and paint-contained; it does not create body/page-level slideshow ownership. `prefers-reduced-motion` remains respected.

## Term Meta Dynamic Tag boundary

`DFSB Term Meta Value` is inventory-driven rather than an arbitrary meta-key text box.

The Runtime Inventory catalog:

- discovers bounded Term meta keys
- keeps keys exact/case-sensitive through the governed field-key contract
- excludes sensitive-looking keys such as credentials/tokens/secrets
- excludes non-renderable/non-scalar values from selector discovery

The Elementor selector only exposes cataloged `termmeta:<role>:<key>` tokens. AJAX requests for Term-meta values must also pass the same catalog allowlist. Runtime value resolution returns scalar values only.

## Surface Profiles

`profiles_json` is the advanced authoritative representation. A profile may define:

- bounded Post Types
- Post Type binding requirements
- exact archive paths
- exact `{provider, query_id}` routes
- taxonomy rules and allowed taxonomy sets
- exact language-bound combinations
- result/content thresholds
- canonical mode
- composition mode
- publication/evidence policy

For normal operation, prefer task-focused Admin UI surfaces over editing Advanced JSON directly.

## Exact combination authority

A publishable dynamic page must come from an exact profile- and language-bound signature, for example:

```text
tours|en|location_jet=cairo|tour-types_jet=day-tours
properties|it|property_city=roma|property_type=hotel
```

No wildcard, traffic-derived approval or Cartesian authority is used. Stored combinations and publication candidate evaluation remain bounded.

## Provider/query observation authority

A structurally valid URL is not enough to grant indexing authority.

Live requests hard-deny unobserved provider state as `provider_query_unobserved`; mismatched observed identity hard-denies as `provider_query_mismatch`. Background publication requires recorded provider-observation evidence.

The exact custom Query Builder identity must resolve uniquely to a Posts query and bounded Post Types. `post_type=any`, missing queries, duplicate custom IDs, non-post queries and Post Types outside profile authority fail closed.

## Result-count authority and parity

The request-time adapter mirrors the authoritative JetSmartFilters filtered request state. The background probe resolves the same exact custom Query ID, preserves Query Builder base args, applies exact taxonomy filters and performs a bounded count.

For language-bound publication, the probe enters the required WPML language context, uses filter-aware queries and restores the previous language in `finally`.

Where parity is required, publication evidence must prove:

```text
frontend rendered count
= request-time authoritative adapter count
= background publication count
```

Browser result-count evidence is a separate observation layer. It must come from an explicit DFSB/native Results Count surface when total-count parity is being asserted; a paginated visible-item count alone cannot substitute for the authoritative total.

## Elementor server-rendered publication evidence

Presentation working in the Elementor editor or after a browser-side AJAX update is not enough to grant indexing authority.

When `require_elementor_content=true`, indexing remains hard-denied until server-rendered HTML is verified with external runtime evidence.

Editor preview is synthetic evidence. Live direct filtered URLs must be inspected separately.

## Rank Math metadata publication

For an eligible structurally resolved dynamic URL, DFSB can integrate with Rank Math for frontend title, description, canonical, robots, OpenGraph, Twitter metadata and CollectionPage JSON-LD.

This output remains behind Global/profile/evidence/indexing gates. AJAX state never mutates Rank Math output directly.

## Dynamic Rank Math sitemap

DFSB registers an `etg-filter-seo` sitemap provider. Expected first sitemap URL:

```text
/etg-filter-seo-sitemap.xml
```

The live provider returns no DFSB URLs while Global is OFF.

A URL enters the live sitemap only when its final indexing decision is `index=true` and every configured profile, route, custom Query identity, taxonomy-set, exact combination, translated Term, content, Elementor, provider-observation, result-count and parity gate passes.

## WPML hreflang

A target language is emitted only when every selected Term resolves to a real translation without fallback, translated slugs form their own approved exact combination, and the target dynamic URL independently passes publication/index policy.

Missing language authority is omitted rather than fabricated.

## Admin product surfaces

The Alpha13 product separates operational responsibilities across task-focused surfaces, including:

- Control Center
- Dynamic Content
- Media Lab
- JetEngine Inspector
- Inventory Control
- SEO Publication
- Usage Guide

Recommended responsibility split:

```text
Content Editor -> Elementor Dynamic Tags + Usage Guide
SEO Manager    -> SEO Publication + Evidence Bundle + approved combinations
Developer      -> JetEngine Inspector + Dynamic Content source/slot design
Admin/Operator -> Control Center + Inventory Control + safety boundary
```

## Runtime Inventory and reconciliation

Runtime Inventory inventories bounded Post Types, taxonomy relations, WPML evidence, translated archive paths, JetEngine Query Builder internal IDs plus custom Query IDs, identity collisions and Elementor/runtime topology evidence.

Reconciliation remains non-mutating and cannot auto-enable profiles or convert discovered routes into authority.

## Canonical URL boundary

Alpha13 intentionally does **not** activate `clean_filtered` canonical routing.

Clean public URLs remain deferred until runtime evidence proves route collisions, rewrite behavior, translated permalink behavior, canonical equivalence, redirects and JetSmartFilters compatibility.

Only the currently governed canonical modes remain available.

## Evidence discipline

Evidence IDs are references; they do not become trustworthy merely because a non-empty string is stored.

Before Production activation, external evidence should be retained with enough provenance to bind it to the exact candidate build and runtime, preferably including artifact identity and cryptographic hash where practical.

The Evidence Bundle remains read-only and cannot substitute for real runtime evidence.

## WP-CLI diagnostics

```bash
wp etg-dfsb inventory > runtime-inventory.json
wp etg-dfsb reconcile --previous=runtime-inventory.previous.json > reconciliation.json
```

## CI and runtime acceptance

Static/exact-head CI verifies code contracts, bounded behavior, vendor capability surfaces, browser transport regressions, WordPress Abilities lifecycle coverage and deterministic release provenance.

The deterministic package is built independently in push and pull-request Operational workflows. Repository certification requires the extracted installable ZIPs to match byte-for-byte; run-specific outer artifact metadata is allowed to differ.

CI green is not equivalent to Staging Browser Acceptance or Production readiness.

Before Ready for Review or Production activation, collect real runtime evidence for at least:

- exact certified package/build identity and Safe Boot state
- Runtime Inventory completeness
- exact custom Query IDs and Post Type bindings
- provider/query observation
- governed semantic acceptance on the exact deployed build
- fresh Browser Acceptance challenge/receipt on the exact deployed build
- direct server-rendered Elementor HTML on filtered URLs
- live AJAX clear/reset/mixed-filter transitions
- explicit browser result-count authority and rendered dataset IDs
- Term Meta selector/value/AJAX path
- Rank Math output in HTML source
- WPML translated slugs and hreflang without fallback
- frontend/request/background result-count parity
- Global-OFF empty live DFSB sitemap
- bounded Global-ON staging sitemap behavior
- AJAX rate protection (persistent object cache or external WAF/server layer)
- REST and sitemap TTFB/query-count/memory baselines

## Current authority boundary

Alpha13 does **not** authorize Ready for Review, merge or Production activation by release alone.

It does not infer Production Query Builder/taxonomy authority from discovery, auto-approve taxonomy permutations, create synthetic WordPress Pages, treat sitemap discovery as indexing authority, or treat Elementor template/editor existence as automatic publication verification.

`ready_for_review_authorized=false`

`merge_authorized=false`

`production_activation_authorized=false`

Exact runtime evidence and a separate explicit activation decision remain operator-controlled.

The existing runtime-diagnostics browser runner can consume a candidate's `automatic_render_oracle` JSON through `MAD4B_DFSB_PUBLICATION_ORACLE_FILE` and `MAD4B_DIAGNOSTIC_TARGET`. It checks the exact URL, visible Elementor H1/copy and document language after CSS/JS, using existing read-only network boundaries. It emits a local `publication_observation` diagnostic report only; this does not certify publication, automatically persist browser evidence, measure occlusion, prove result-count parity, or consume the repair queue. The current diagnostic runner accepts query-free HTTPS paths only.

The local trusted operator can request the next candidate with `wp dfsb publication-browser-plan <profile>` and return the two actual viewport observations using `wp dfsb publication-browser-result --file=<local-json>`. The plan is short-lived, bound to the current epoch, candidate and content, and consumed on import. The durable browser cursor is independent of HTTP refresh and discovery. A current confirmed desktop/mobile visibility failure vetoes automatic indexing for that exact candidate until rechecked or expired; a pass removes the veto but does not grant provider/count/SEO authority. Browser unavailability remains optional; no new public write endpoint or mandatory browser enrollment is introduced. This is a trusted local CLI observation workflow, not a remote attested browser receipt. Use the existing diagnostic runner; no automatic worker schedule is installed by these commands.

`MAD4B_DFSB_PROFILE=tours MAD4B_DFSB_WP_PATH=/path/to/wordpress node tools/browser-acceptance/run-publication-browser-cycle.mjs` performs one local plan → desktop/mobile browser → import cycle through the existing diagnostic runner. The host must have WP-CLI and Playwright installed and access to the same local report file. Set `MAD4B_DFSB_WP_ALLOW_ROOT=1` only when intentionally running as root. No service or recurring job is installed by this command.

Automatic sitemap profiles no longer inherit the legacy manual 100/500 URL publication limits. Only currently eligible candidates are emitted; native Rank Math page size remains bounded. Sitemap count streams candidates without retaining a full result array, while explicit diagnostic `published(limit)` stays bounded. Rank Math XML caching is disabled for the automatic DFSB sitemap and its index because the native cache lifetime may exceed live evidence freshness; unrelated sitemap types retain their cache policy. The current traversal still reevaluates earlier candidates for later pages. A materialized eligibility shortlist remains a separate performance improvement.

Automatic sitemap publication uses a durable expiry-indexed shortlist (`{prefix}dfsb_discovery_pub`) joined to current discovery membership. The refresh worker creates and populates it from actual policy evaluations with fresh provider observations. SQL counts and offsets select the requested automatic page; manual profiles remain bounded and precede automatic profiles. Each selected candidate is re-evaluated before output; the shortlist is not authority. Configuration revision, cache epoch, build identity and observation expiration isolate stale entries; browser imports re-evaluate the affected row. Until the refresh worker populates the index, automatic URLs are omitted rather than doing an unbounded synchronous scan. Index counts can temporarily overestimate actual output when an observation disappears or a candidate fails revalidation; such entries are omitted from that page, leaving holes until refreshed. No fixed total URL limit is introduced.

The discovery worker also initializes the publication index; existing anonymous real-request observations can seed already-discovered candidates after the same background eligibility check, without waiting for a scheduled visit. A recent unchanged observation is reused rather than renewed unnecessarily. On sitemap revalidation failure, the exact selected epoch/expiry row is conditionally removed (a renewed expiry is preserved). The page is rebuilt once to fill holes; the synchronous work is bounded to two page traversals. Counts and pages are live, not a frozen multi-request snapshot: concurrent expiry or changes, including stale entries encountered during the second pass, may still leave temporary holes. Candidate evaluation binds the publication epoch before it is written.

Native query binding can resolve a listing's actual numeric JetEngine locator without a custom query name when a unique published Jet Listing Grid is correlated with a matching JetSmartFilters provider/filter surface in the same document. The topology inventory includes Elementor pages as well as library documents. Bare numeric provider IDs are not accepted as implicit internal IDs. Duplicate, incomplete or conflicting native binding evidence remains unavailable. The automatic count policy accepts an empty custom name only for the verified native topology binding source, and observation matching still checks the exact internal ID.

Inventory reconciliation and profile planning now recognize verified internal-only query bindings from complete, current-format topology snapshots and the query identity inventory. They preserve the actual provider name, report the native internal ID separately, leave the optional custom query ID empty, and do not suggest a bare numeric internal ID as a new custom route. Plans remain read-only and disabled by default; no query definitions are rewritten.

Topology discovery no longer truncates the authoritative catalogue at 500 documents, 10,000 elements, 2,000 query records, 500 bindings, 2,000 query surfaces or fixed reference depth/count. Native document IDs are fetched in batches of 100 and raw Elementor data is loaded per document; referenced documents are visited once, with cycles recorded. The diagnostic drift display remains bounded. Cached topology from older scan semantics is refreshed. Full graph traversal is still synchronous and retains the normalized topology and document ID catalogue; separate inspector and inventory reporting limits are unchanged. This does not establish a cross-request snapshot under concurrent edits.

Filter and Listing configuration inspectors now process all matching documents, elements and route-level drift, including ordinary Elementor pages. The native document catalogue is shared with topology discovery. Query identity inventory retains all identities and collision groups while the ordinary query preview remains limited to 100 records; completeness metadata and reconciliation accept the full census. Diagnostic per-conflict examples and definition-issue display remain bounded. This is synchronous read-only discovery, not a resumable worker.

The native runtime now reads a completed topology snapshot from a non-autoload WordPress option. The independent `dfsb_runtime_topology_scan` cron event processes up to 100 queued documents per invocation, persisting derived records and cursor in a separate checkpoint option. The previous complete snapshot remains readable during periodic replacement while its document generation and build still match and it is less than 30 minutes old. Elementor metadata or relevant post changes invalidate the generation; partial/invalid topology never resolves fallback bindings. Query identity changes restart an in-flight checkpoint. Explicit diagnostics can still request a synchronous full census. Native catalogue ID enumeration and final aggregate construction are not yet resumable, and the checkpoint itself grows with the normalized graph; further scale testing is required.

Topology checkpoints now use a small commit manifest and append-only non-autoload option chunks containing only newly scanned derived records, queue additions and new identity keys. The initial catalogue is stored once per scan; later chunks do not rewrite earlier results. The manifest advances only after the chunk is persisted; missing or corrupted chunks restart the scan without promoting partial evidence. Completed and abandoned chunks are cleaned in bounded groups of 20 under the existing worker lock. This optimizes write amplification; replay and final snapshot aggregation still read the full derived graph in memory. The completed snapshot remains a single option for compatibility.

FilterDefinitionInspector now contributes derived surfaces and definition records to the existing topology worker per decoded Elementor document. Its deltas use the same checkpoint chunks and completed snapshot; no extra cron hook or catalogue scan is needed for ordinary inventory reads. Filter definition metadata and save hooks invalidate the shared generation. Explicit standalone `inspect(true)` remains available for synchronous diagnostics. Native inventory reads report pending rather than treating partial scan data as complete. Listing configuration inspection and final snapshot memory remain separate improvements.
