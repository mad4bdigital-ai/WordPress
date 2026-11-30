# Accommodation Booking Core — 0.1.13

Brand-neutral WordPress/WooCommerce module. Runtime identifiers and SQL tables use `abk_` (prefix inherited from `$wpdb`); existing domain content fields on Properties/Property Rates use `prop_`, and Units use `unit_`. Existing legacy JetEngine metadata keys are intentionally not renamed. Installation is site-agnostic; deployment requires environment-specific authority configuration, certified payment integration, JetEngine CPT/relationship mapping, schema migration and acceptance tests.

**Safety:** Core plugin activation alone does not migrate tables or authorize commercial writes; `abk_install_schema()` is an explicit operation. The production binding policy rejects commercial writes pending certified authority; QA fixture permission is deliberately opt-in. Expiration worker has no automatic schedule until host configures it. WooCommerce checkout/payment hooks are NOT installed. No existing lab tables or booking records are migrated automatically.

**Current scope:** extracted prototype; not production-ready. Open items include provider-signed payment verification, operator permissions, atomic order state reconciliation, group-token integrity for overlapping stay ranges, deadlock/recovery test certification, full inventory adapters, migrations and site-mapping settings. Old `etg_lab_*` names are preserved ONLY by the separate legacy Lab MU files for regression tests, and are not used by this package.

**Release gates:** Validate PHP syntax, forbidden brand identifiers, staging acceptance, backup/migration strategy, schema version and rollback instructions, and CI before production release.

### 0.1.2-dev — Pricing independent of inventory
A validated, published Property Rate, Unit/Property relation, dates, occupancy, currency, and amount are sufficient for a read-only quote. Inventory-policy and stock-calendar are OPTIONAL for pricing. Explicit on_request, allotment and unmanaged states are reported in inventory_status; missing, depleted, or unverified inventory may not authorize checkout. Sailing schedule dates are still mandatory if applicable, but cabin stock data is separately evaluated. No automatic booking/inventory mutation.

### 0.1.2-dev
Explicit `availability_mode=price_only` bypasses inventory calendar, cabin allotment and sold-count checks while keeping Rate/Unit/Property, date and occupancy validation. Default `checked` preserves the original availability diagnostic contract. Both are read-only and never authorize WooCommerce checkout, payment or reservation.

### 0.1.4 review candidate
Strict quote input IDs and quantities, reject non-finite prices and missing requested add-on provider. Existing inventory and booking authority are unchanged.

### 0.1.5 review candidate
Use the existing entity map for overnight and sailing inventory, validate rooms before sailing lookup, reject protected sources, normalize complete calendar rows and reject duplicate dates. Price and inventory remain read-only; no new booking authority.

### 0.1.6 review candidate
Explicit opt-in shared-place preview for any native accommodation unit, using exact Rate-owned per-person or per-person-night fare, declared target occupancy and native capacity. Policy inheritance: company -> property -> unit -> rate; each supplied record must be complete. No default sharing permission. Shared offers cannot enter the ordinary whole-unit quote. Matching preferences and unmatched policy are recorded in a diagnostic response, not executed; no shared-bed inventory, identity/age verification, matching, consent persistence, automatic single supplement, reservation or checkout. Private sole use uses its own native Rate and existing whole-unit quote. No migration or live settings writes.

### 0.1.7 review candidate
Read-only anonymized sharing compatibility evaluator. Checks exact departure/stage, unit/rate, dates, intended occupancy, declared consent, matching rule reviews and remaining places. No traveler lookup, actual consent/age verification, matching authority, endpoint, stock mutation or booking. Admin settings and public listing separation remain open.

### 0.1.8 review candidate
Shared-unit group planning reuses the native preview and pair compatibility validator. Re-read native offer and policy for every active candidate, sum all declared occupants, require pair-specific bilateral review, and exclude withdrawn candidates. A declared closed matching window yields a policy action candidate only. No actual request persistence, cancellation, timer, matching, inventory or financial action; original Request Registry remains the intended lifecycle source.

### 0.1.9 review candidate
Shared group stock preview reads one whole native room/cabin allotment for a compatible candidate group, never one unit per traveler or booking. Revalidates group and policy, keeps pending places distinct from physical stock, and reports on-request, unavailable and unknown separately. Native overnight calendar and sailing allotment receipts are observational only; no hold, real matching, specific physical unit continuity or allocation authority.

### 0.1.10 review candidate
Internal shared allocation repository extends the existing one-unit hold with request/night membership uniqueness, revision checks and transactional replacement. It is deliberately not included in runtime bootstrap or any migration/REST/cron hook. No new stock holds, full-group release, confirmed allocation or consent authority; those require native lifecycle integration before loading. Only existing active overnight holds are supported by this candidate.

### 0.1.11 review candidate
Internal atomic close of existing shared overnight holds and member-night claims. Release/expiry changes held counters only, retains terminal native rows and a revision/digest tombstone, supports idempotent retries and cleanup of already terminal native holds. No confirmed stock release, no scheduling, live migration or runtime registration. Caller must verify cancellation/expiry authority; existing independent native lifecycle paths are not yet routed through this repository.

### 0.1.12 review candidate
Native multi-night expiry dispatch recognizes existing shared allocation rows under the original group lock; the shared close revalidates revision and native identity. Private confirmation, direct release and one-order binding refuse shared groups. Direct nightly transition refuses group-night tokens. No automatic schema migration, creation of shared memberships, cancellation authority, or scheduling. Ordinary pre-sharing inventory remains usable when both shared tables are absent. Shared allocation repository is loaded on demand for expiry only; no live activation.

### 0.1.13 review candidate
Member-level shared selling reference composition uses the existing group plan and fresh native offer. Independent requests retain their own price; vacant-place reference is potential sales, never verified supplier cost or loss. Supplier-cost marked Rates are rejected by shared selling preview. No payment, margin, package rate generation or automatic supplement authorization.

### 0.1.14 review candidate
Tools > Accommodation Sharing Simulator. Published shared Rate search and explicit stay dates load a native one-place price-only quote; independent hypothetical traveler count updates the unit, price, vacancies and potential selling reference immediately in the browser. Native capacity, policy, currency and permissions govern the snapshot. No writes, stock checks, consent verification or payment; refresh revalidates source. Uses the WordPress admin visual system.

### 0.1.15 review candidate
Sharing Simulator adds a bounded original Request Review inbox projection for the selected accommodation Rate and exact dates, original Tour/Tour Rate links, declared traveler count, exact Fluent post-feed Tour Orders, native Woo advance references and recorded membership evidence. No inferred passenger identity, confirmed matching, payment authority or writes. Missing providers and unmatched page results are not availability.

### 0.1.16 review candidate
Native recorded allocation groups are independently listed by exact unit/stay, with revision, membership digest and nightly hold evidence checks, recorded occupied/remaining places and original request links where readable. Historical terminal or inconsistent groups never imply availability. No passenger name source or per-member Woo binding yet.

### 0.1.17 review candidate
Per-request traveler slot cards reuse the native normalized optional traveler details provider and original request identity, count and dates. Complete opted-in details can indicate declared adult age status, not verified identity. Partial rows are not mapped to slots. No raw sensitive fields, names, purchaser substitution, payment or matching authority.

### 0.1.18 review candidate
Render declared names only when complete original roster matches the source-sealed keyed fingerprint. Historical unsigned names remain unavailable. Slot references are not durable verified individual identities or allocation grants.

### 0.1.19 review candidate
Display persistent request member references from original v2 sealed roster. Historical v1 and unsigned rows retain slot references. Names and member IDs remain subject to original source validation; no individual allocation writes or payment binding.

### 0.1.20 review candidate
Interactive transfer scenario for complete named adult-declared request rosters within eligible recorded groups on the current page; browser-only capacity preview, reset, no split request, empty source group, persisted membership or actual compatibility approval.

### 0.1.21 review candidate
Internal atomic whole-request transfer between two active native holds of the same unit, dates and capacity. Both group revisions, nightly holds, exact membership digests and capacity must match; no stock movement, empty-source transfer, individual split, public route or commercial authority. Terminal close retries fail on unreadable claim count.

### 0.1.22 review candidate
Explicit internal empty-source transfer mode atomically moves the complete last request, releases only the source nightly holds, decrements held units once per night and records the existing released tombstone. Default transfer behavior remains unchanged. No public activation or implied cancellation/consent authority.

### 0.1.23 review candidate
Optional property-owned physical unit catalog at _abk_physical_unit_catalog_v1: schema 1, units list with physical_id (32 lower-case hex), unit_id (native unit CPT ID), number (property-unique display label), state in_service/out_of_service. Read-only admin projection checks current native relation and permissions; rejects duplicates, malformed definitions and ambiguous meta. No configured numbers are fabricated; no number-level stock, assignment, editing, migration or live activation.

### 0.1.24 review candidate
Explicit internal physical unit claim repository for existing shared holds. Unique property/physical-ID/night and group/night keys, exact full-stay assignment, current catalog and group revision checks; shared close and empty-source transfer remove physical claims in the same transaction. No automatic migration, private allocation, admin write or global availability claim. Catalog edits still require coordinated authority before activation.

### 0.1.25 review candidate
Read-only property occupancy calendar with selected/all accessible unit types, 25 rooms per page and first 31 nights of selected stay. Recorded shared claims and native nightly evidence, service/review states, no-claim cells explicitly not availability, selected-type unnumbered held shared unit-night count. No private booking coverage or writes.

### 0.1.26 review candidate
Calendar date navigation in 31-night windows, current-page group drilldown using revalidated original allocation and physical claim, per-request native Rate scope and original tour/traveler/order sources. No raw group tokens in links; private bookings remain outside numbered claims. No write activation.

### 0.1.27 review candidate
Selected unit-type native reservations alongside physical calendar, exact full-stay nightly evidence, private order-bound/shared/unclassified classification, native held/confirmed/terminal/review states and original Woo status when permitted. 25 groups per page; no inferred numbered allocation or supplier confirmation. Requires unique property parent and native schema, no writes.

### 0.1.28 review candidate
Explicit offline multi-unit claim schema upgrade preserves physical/date uniqueness. Internal order-bound private assignment uses the same physical ledger as shared holds, exactly native quantity for every night; held or confirmed stock required. Private hold release/expiry deletes claims atomically, confirmation retains claims. No cancellation of confirmed inventory, automatic migration, admin write, payment authority or private calendar cells yet.

### 0.1.29 review candidate
Unified calendar shows private held and native confirmed stock only after complete full-stay numbered claim, quantity, current catalog, binding and inventory validation. Multi-room drilldown uses exact original order and its edit permission. At most 50 private groups validated per calendar page; others remain review. No private passenger inference or commercial confirmation.

### 0.1.30 review candidate
Internal reassignment uses existing private/shared assignment validation plus full old physical/night matrix comparison. Explicit audit schema records actor, original group/order, dates and old/new physical IDs in same transaction. No changes to stock, payment or traveler membership. Shared revision and private expected-room-set CAS; no public write route or live schema migration.

### 0.1.31 review candidate
Private reassignment requires expected last committed audit sequence in addition to exact old rooms. Sequence zero is baseline; existing audit IDs advance across room-set ABA changes. Current calendar details include sequence and permission-scoped latest 20 reassignment events. No immutable external audit guarantee, automatic migration, public writer or live activation.

### 0.1.32 review candidate
Read-only candidate selection from the original property/unit catalog and full-stay numbered claims, current shared revision or private audit sequence, exact unit quantity, no supplier availability inference. GET preview only, no write route. Every other recorded claim blocks a candidate even if stale or inconsistent.

### 0.1.33 review candidate
Authenticated admin POST for preview-bound physical reassignment. WordPress nonce binds proposal digest, current actor/session, selection, scope, native state and revision. Rebuild calendar and candidate context; existing transaction rechecks claims, state and stay. Explicit separate Apply action; no public route, schema migration, charge, or booking confirmation. Result page links to refreshed calendar.

### 0.1.34 review candidate
Read-only individual member allocation projection for numbered shared whole-request holds. Requires complete sealed persistent IDs, source choice integrity, matching declared counts and adult declarations. Missing roster stays unresolved, duplicate IDs rejected, preserves original tour/Rate/form/submission linkage. Re-read sources and native allocation; no member-night persistence, independent split, verified identity, consent or private individual binding.

### 0.1.35 review candidate
Explicit internal member-night storage: unique persistent member ID/date, original request/tour/rate/form/submission links, whole-request aggregate retained. Bind complete roster only to exact existing native group under its revision/transaction; legacy reconcile/transfer guarded while member rows exist; close/expiry cleans them in the same transaction. No split yet, no source-authority activation or automatic migration.

### 0.1.36 review candidate
Explicit offline aggregate key expansion for member-aware split/merge transfers. Transactional membership mutex preserves legacy request uniqueness. Internal single-member full-stay move between two completely bound groups conserves counts and native stock; explicit last-member release supported. No public split route, verified source/consent authority or transfer audit yet.

### 0.1.37 review candidate
Split-aware group-local member projection: verify complete original sealed roster, then select only persisted member IDs for this numbered group and compare exact source links. Original party count is distinct from group occupancy. Changed or missing roster requires review; no global completeness, consent or individual admin write claim.

### 0.1.38 review candidate
Read-only request-wide exact-stay reconciliation of complete sealed original roster, aggregate memberships, persisted member-night identities and native active groups. Complete/partial/no recorded distribution distinguished; orphan identities, foreign request references, partial nights, expired groups and ambiguous parent rejected. Group numbers are optional recorded evidence; no matching or transfer authority.

### 0.1.39 review candidate
Read-only individual matching candidates from existing active numbered groups with complete persisted member matrices and request-wide source reconciliation. Exact current offer scope, departure/stage/rate/currency/basis/policy required. Rank by remaining places after move, not personal attributes. All results require explicit consent and bilateral rule review; no transfer authority or automatic move. Bounded 50 target groups.

### 0.1.40 review candidate
Individual transfers require a transactional audit schema, authenticated administrative actor and edit permission for affected original tour/rate records. Audit stores member/source references, resource/stay, before/after group counts, original revisions and release decision atomically; no passenger consent inferred, no public execution or live migration.

### 0.1.41 review candidate
Read-only individual transfer history on request workspace and calendar detail. Original sealed roster, source fields, exact stay, unique property parent and edit permissions required. Latest 20 events, hashed group references (not historical room numbers), no consent or execution claim.

### 0.1.42 review candidate
Non-authorizing proposal fingerprint binds exact member sources, both group revisions, physical IDs, dates, counts, offer terms and explicit last-member release. Derives individual consent requirements for affected group members and directional review requirements for each proposed new roommate and configured policy rule. Approval provider unavailable; no consent capture or Apply route.

### 0.1.43 review candidate
Register callable accommodation read/preview capabilities in the existing WordPress Abilities API for native REST and Control Plane discovery. Shared simulator source moved outside admin-only bootstrap. Strict inputs, original permissions, no internal group token index or raw request IDs in aggregate list. No new catalog, mutation grants, or automatic deployment.

### 0.1.44 review candidate
Project owned, registered read abilities into existing Control Plane remote operation discovery using the original filter. Informational until exact original add-on execution binding exists; no core impersonation, production admission or mutation grant.
