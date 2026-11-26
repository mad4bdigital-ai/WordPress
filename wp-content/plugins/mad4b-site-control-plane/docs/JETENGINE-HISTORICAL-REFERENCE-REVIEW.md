# Historical reference recovery review — 2026-11-26

Scope: central staging, read-only. Historical observations are diagnostic, not repair authorization.

Two source database dumps were inspected without restoring them:
- `qa/REV115-SOURCE-DATABASE.sql.gz`: 305 native definition rows, 34 taxonomy rows, 25,776 post rows.
- `qa/rev134-company-migration-decisions-20261029/before/db.sql.gz`: 307 native definition rows, 34 taxonomy rows, 25,785 post rows.

Both observations agree:
- Internal ID 322 is a glossary, not a query (six query references still require recovery).
- IDs 93, 170, 171, 220 and 53 were not found in the selected native definition table.
- `activity-types`, `location-tax`, and `guides-language` are historical built-in taxonomy definitions. This is not evidence that their current replacement identities are known.
- Post 15099 was absent. Post 66390 existed as an Elementor library document.

Current native provider inspection identifies document 66390 as `Jet_Listing_Item_Document`, with template type `jet-listing-items` and exact main ID. Listing Grid's native path obtains the Elementor document by ID; a storage post-type mismatch is not, by itself, a missing listing. The dependency observer now resolves this exact document contract as an alternate family node, preserving the source reference unchanged. Four edges are resolved by this rule. Full rendering is not certified.

Current graph: 1,470 nodes; 2,432 observations; 2,296 local resolutions; 108 unresolved; 28 registered WordPress objects outside inventory. The 108 unresolved observations comprise 30 unregistered post type references, 4 unregistered taxonomy references, 68 native definitions outside the expected family inventory, and 6 missing post references. Of these, 28 visibility conditions are explicitly enabled; 80 have unknown activity.

No name-only or reused-numeric-ID replacement, restoration, data modification, or automatic repair is authorized. A different historical source or verified migration manifest is needed to establish missing identity continuity. The historical observer accepts the selected line-oriented dump format and emits narrow identity evidence and definition hashes, not SQL or post content.

## Cross-company historical evidence — phase 33

Six verified migration exports dated October 22 were selected by exact siteurl:
Tourism Almallah Group, Wo Vacation, All Royal Egypt production and staging,
Egypt Tour Gates production and staging. These are historical observations,
not live remote reads or independent attestations. The Wayfa native MCP
inventory reported zero of 13 native bridge operations available because
the provider transport was not registered.

Across 15 distinct unresolved target references (108 graph observations):
- 9 targets / 67 observations have one historical definition variant.
- 4 targets / 34 observations have conflicting historical definitions.
- 2 targets / 7 observations have no matching historical evidence.

Five exports agree exactly on historical query 93 (Single tour Country List),
170 (Country included Tours), 171 (City included Tours), 220 (property related
units, custom-content-type), and relation 53 (City To Blogs, posts::cities to
posts::post). None has an exact args+fields hash match or exact name match
in the current central native family inventory. Recreating these old
definitions unchanged would reintroduce obsolete dependencies.

Query 322 exists as a terms query named Query of Current Tour PACKAGE Level
Terms in the two All Royal Egypt exports, with different argument hashes.
The same ID identifies a glossary in three other exports. Central query 351
has the same name but no exact args+fields hash match; it remains a candidate
only. Countries, cities and attractions also have two historical field
definition variants. Continents and the three old built-in taxonomies have
one historical variant. Cars and listing 15099 remain absent.

The new historical consensus helper groups exact typed definition fingerprints
without majority voting, and explicitly distinguishes absence, wrong type,
type conflict and definition conflict. Duplicate source scope is rejected.
It does not attest historical source identity, grant authorization, or
rewrite references. Six unit checks passed; the previous six observer checks
also passed. The live graph remains unchanged at 108 unresolved references.

## Query migration review — phase 34

Native definitions establish that the old destination model used post
types and relation macros, not taxonomy term queries. Relations 46 and
47 still point to unregistered cities/countries post types. Current
destination taxonomy exists. Do not reactivate the obsolete post types
merely to satisfy dependency diagnostics.

Historical 170 and current 94 have equal posts controls and dynamic
expressions; differences are query_id, api_access_role, api_schema and
cache_expires. Historical 171 and current 64 differ only in query_id.
Both retain obsolete relation dependencies. Native destination queries
273 and 330 are candidates for a different term-context model, not
equivalent replacements. Query 278 adds a separate metadata restriction.
Historical 93 returns country posts; current 334 returns destination
terms attached to the current object. Country-only semantics and output
type require review. Historical 220 returns CCT units via relation 219;
225 returns units posts via relation 223, with availability and filter
conditions. Neither output nor constraints are equivalent.

For historical ARE 322 and current 351, query args differ only in
preview_page_title; both historical ARE variants agree on the executable
controls and dynamic expressions. The six consumers are Tour Rates
Single Listing translations (EN, AR, FR, DE, ES, IT), whose native
listing source is tour-rates posts. Query 350 is a rate-specific
candidate using current_meta related_package_term_id; 351 additionally
binds object_ids to current_id. Native CPT definitions expose
related_package_term_id on tour-rates, not tours-and-activities.
The expected consumer scope follows these observed definitions and query
names; neither candidate has behavioral equivalence certification.
Do not select 351 merely because the historical configuration matches.

The query migration review helper compares native settings, dynamic
expressions, full argument differences, and explicit consumer/dependency
evidence without rewriting expressions or ignoring non-preview controls.
Seven unit tests passed. Eleven candidate comparisons performed against
five selected historical queries and current source definitions.
No live mutations, no repair authorization, no merge or deployment.

## Native behavioral equivalence observations — phase 35

Two read-only CLI tests exercised the native query factory and visibility
checker with the source site's 219 existing tour-rate posts (196 published,
23 drafts) in all six registered languages. The expected package term is
the translated taxonomy term referenced by related_package_term_id. The
weekday comparison baseline is direct taxonomy assignments on the published
related tour in the same language. Both direct and nested (global post =
parent tour, listing object = rate) contexts were exercised. Queries with
enabled caching or API endpoints were excluded. A temporary SQL read guard
and HTTP rejection filter were installed inside each test invocation; no
non-read SQL or outbound HTTP attempts were observed in the guarded interval.
Stored query definitions remained unchanged.

Package level:
- Query 350 returned the expected term on all 209 rates with valid package
  references (196 published and 13 drafts); on all 10 empty drafts it
  returned unrelated package levels instead of an empty result.
- Query 351 returned no items in all 219 cases; correct only on the ten
  empty drafts. Configuration equivalence is not behavioral equivalence.
- Native visibility condition checker, AND(show) of exists
  related_package_term_id with current_listing context and query-has-items
  350, matched expected visibility on 219/219 direct and 219/219 nested
  contexts. This guards visibility, not the query result itself. Invalid
  non-empty references and browser rendering are not certified.

Consumer reinspection:
- The six translated rate listings' element b1505d7 is actually a
  weekday listing grid, using custom Query 323 and language-specific
  weekday term listings. Its stored old query-has-items 322 condition
  has no explicit jedv_enabled toggle. No activation or replacement
  should be inferred from its presence.
- Query 323 uses Query 320 to obtain the rate's published parent tour and
  fetches schudle-days-of-weak terms. The actual result matched the direct
  same-language published-parent term baseline in 118/219 cases, in both
  contexts. Native query-has-items 323 matched the expected boolean in
  182/219 cases, in both contexts. English published rates passed 38/38;
  translated results and draft-parent empty results require diagnosis.
  Some draft parents returned all seven weekday terms. No assertion that
  taxonomy assignments are the complete business scheduling policy is made.
- Therefore 350 is the stronger observed package-level candidate but not
  a justified replacement for this weekday widget's condition. Repair
  must be consumer-specific, including native empty-result and WPML
  behavior, rather than a global numeric ID substitution.

The two scripts are observations with explicit mismatch reporting, not
all-green regression tests. No actual repairs, publication, merge, or
deployment. Destination query behavioral validation remains pending.

## Native query context correction candidate — phase 36

Root cause evidence: Query 320 returned the exact translated related tour
in the sampled failing ES, FR, and AR contexts. The standard get_terms
object_ids argument returned no terms despite wp_get_object_terms
returning the expected assignments. Using those relationship term IDs
as include returned the expected translated terms in all three samples.
An empty Query 320 result resolved to an empty object_ids selector in 323,
which native get_terms treats as unrestricted. Query 350 similarly
treated empty include as unrestricted.

Corrected the weekday comparison baseline to deduplicate the expected
term IDs, matching the set-based actual result. This corrects the phase
35 baseline from 118/219 to 182/219 (64 false mismatches caused by
duplicate expected IDs). The visibility baseline remains 182/219.

A definition-bound candidate transforms only explicitly enrolled,
cache-disabled native Terms_Query instances. Dynamic positive include
selectors that are empty or malformed use JetEngine's own not-found
sentinel. The selected object_ids strategy reads native object-term
relationships and uses their unique IDs as include, or the same sentinel
if empty. Existing include constraints are not overwritten. Unselected
or changed definitions are untouched. No global hook is installed by
the class itself; the test harness temporarily attaches the native
after-query-setup hook, removing it after observation.

Observed on all 219 source rates in six languages:
- Query 350 exact term results 209/219 before, 219/219 with candidate,
  both direct and nested contexts; all ten empty drafts return nothing.
- Query 323 exact weekday sets 182/219 before, 219/219 with candidate,
  both direct and nested contexts; visibility 219/219 in both.
- 17 focused runtime assertions passed; 444 package and 627 weekday
  candidate applications observed, zero non-read SQL or HTTP attempts
  during guarded observation, stored definitions unchanged.
- Query 351 was not changed; still matches only the ten empty drafts.

This is a candidate implementation, not a deployed fix. Its selected
strategies require explicit semantic enrollment; no broad policy is
inferred for arbitrary includes, exclusions, or queries. Persistent
policy admission, actual browser behavior, cache-enabled queries,
invalid positive reference edge cases and destination query coverage
remain unqualified. The six stored visibility references to 322 remain
unchanged. No automatic activation or rebind has been performed.

## Dynamic query context discovery — phase 37

A read-only query-context qualification operation enumerates registered
native query definitions and their runtime instances, with the native macro
registry. It classifies dynamic positive and negative selectors, verifies
the exact stored and runtime configuration, and lists candidate strategies
without installing or activating a correction. Candidate selection is not
based on company-specific query IDs.

Source census: 204 queries, 100 with 112 observed selector occurrences.
Positive: 91 (40 posts post__in, 36 terms object_ids, 15 terms include).
Negative: 21 (9 posts post__not_in, 12 terms exclude). 39 positive selectors
are cache-enabled. There are 33 structural strategy candidates: 22 native
object-term include projections and 11 positive include empty guards.
All retain consumer-intent and behavioral-evidence requirements. The
combined include/object_ids case requires intersection semantics review;
existing includes are not overwritten. Optional filter semantics, API
consumers, cache-enabled queries, unknown macro contracts and unresolved
taxonomy scopes require separate qualification.

Operation declaration: jetengine/query-context-qualification. Snapshot
pagination is bound to the native configuration and macro registry.
14/14 CLI assertions passed, including automatic discovery of 350 and
323, refusal of stale runtime configuration, cache-enabled strategies,
unknown macros, and combined object_ids/include replacement. The
definition preimage was unchanged. No macro evaluation or new persistent
runtime hook. No live MCP admission, merge or deployment.

## Consumer context and destination observations — phase 38

Existing read-only rooted graph inspection was used for four queries.
No change to graph code or qualification code was made.

- 323: six listing grid references in tour-rates listings and one CPT
  field option source, tour-rates.related_day_of_week_term_id.
  206 transitive dependent nodes.
- 324: one CPT field option source,
  tour-rates.related_origin_destination_term_id. 206 transitive nodes.
- 334: one CPT field option source,
  tours-and-activities.cruise_runs/origin. 207 transitive nodes.
- 350: one listing grid and two dynamic expression observations in an
  Elementor template. One transitive dependent node; template execution
  context was not established by this observation.

The same graph snapshot was observed for all four roots.
The destinations taxonomy is hierarchical and attached to 16 registered
post types, including tours-and-activities but not tour-rates.
Of 265 published/draft tours, 256 have destination assignments and 9
drafts have none. All 219 tour-rates lack direct destination assignments.

Native Query 334 was evaluated without the correction candidate in
221 published tour listing-object contexts, with WPML language switched
per object, SQL restricted to read statements and outbound HTTP rejected.
Expected results were unique native destination assignment IDs.
Exact sets: EN 45/45, AR 21/24, FR 26/30, DE 26/30, ES 42/46,
IT 45/46. Total 205/221; no empty actual result. This is a CLI
listing-object baseline, not verification of the administrative field
editor, repeater row, or business meaning of cruise origin selection.
No query, field, or template settings were changed. Administrative field
option consumers need separate behavioral evidence before activation.
No new executable change, repair, integration merge or deployment.

## Native field options context observations — phase 39

Source inspection of JetEngine 3.8.15.2 establishes:
- Meta_Fields_Options_Source::parse_options returns a lazy callback that
  resolves the configured query and projects value/label fields.
- The native hook jet-engine/meta-fields/field-options supplies this
  callback. The source itself does not bind the owner object or repeater
  row explicitly.
- The search-query-field-options GET endpoint and its condition-dialog
  client pass q, query_id, value_field, label_field and values. This is a
  condition-editor option lookup, not evidence of all admin field paths.
  No owner or repeater-row argument is passed in that particular request.
- Smart Filters query options use a different native provider.

The new CLI observation script discovers 48 query-backed CPT field paths
using 32 distinct queries, recursively including repeaters. It tests the
native lazy field-options hook and callback for three exact field paths
using stored field definitions (value=term_id, label=name).
All 613 explicit published-object cases were compared to unique native
taxonomy assignments on the tour or related published tour.

Field path / exact sets:
- tour-rates/related_day_of_week_term_id: 176/196
- tour-rates/related_origin_destination_term_id: 152/196
- tours-and-activities/cruise_runs/origin: 205/221
Total 533/613. Twenty weekday cases returned empty despite expected
assignments; the 60 destination mismatches had nonempty sets.

With no explicit object in the fresh CLI context, the same providers
returned 7 weekday options, 10 origin options, and 133 cruise origin
options. These are context-free observations, not proof of intended
business behavior for a new post or actual admin request. Existing
selectors can intentionally return broad options, so no global empty
result rule is inferred from these observations.

SQL and HTTP guards recorded no rejected attempts in the observed
interval; native CPT and query definition hashes stayed identical.
The script reports mismatch counts, not all-green certification.
No actual admin browser or repeater-row execution, no REST invocation,
no correction activation, no data mutation, no merge or deployment.

## Field option contract census — phase 40

Read-only CLI census traversed 117 native definitions in six families:
21 CPT, 31 taxonomy, 7 meta box, 11 options page, 45 relation, 2 CCT.
It records exact owner/field paths and definition/field/query fingerprints.
The installed shared field template exposes query options for checkbox,
select and radio fields; the top-level condition additionally requires
object_type=field. The projection implements these observed conditions,
not arbitrary filtered Vue conditions or extension-specific rendering.

53 stored query option sources: 48 CPT and 5 CCT, including 16 nested
fields. Of these, 37 meet the observed editor conditions and have a
matching query definition (27 distinct queries, 12 nested, 13 cache-enabled).
12 do not meet the shared editor conditions. Four meet those conditions
but have missing/empty query IDs. Eight stored sources total lack a
matching query, including four outside the observed editor conditions.
33 distinct stored selector values includes the empty string.
No duplicate sibling name was observed.

Four unresolved editor candidates:
- CPT 173: trans_pickup_destinations_allowed (empty query ID).
- CPT 173: trans_dropoff_destinations_allowed (empty query ID).
- CPT 122: tour_booking_property/type (query 220 missing).
- CPT 122: tour_bookinxg_extras_addons/type (empty query ID).

Empty selectors were not previously emitted as dependency edges.
They are incomplete configurations, not necessarily runtime faults.
The 12 editor-ineligible observations are retained, not deleted or
automatically classified as inactive for every extension.
Seven census assertions passed and the native definition preimage was
unchanged. The census did not execute any query or render any field.
No runtime resolver activation, MCP registration, merge or deployment.

## Native cache contract observation — phase 42

Independent cache review; the blocked cohort patch from phase 41 was
not retried. All 204 definitions were enumerated. 102 configure
cache_query=true; 101 runtime instances have cache enabled. Query 5
has stored cache=true and runtime cache=false, with avoid_duplicates
stored false. Cause of that runtime override remains unverified.
99 of the 101 runtime cached instances have cache_expires=0, one 1800
and one 3600. External object cache is enabled. Zero is the configured
TTL, not proof of indefinite retention by the external backend.

All 101 use the native Base_Query hash implementation and hash-args
method. The key uses final_query JSON plus __cache_expires and an
optional result-kind prefix. It does not explicitly include definition
ID, language, user, or owner identity. Those dimensions may be
represented indirectly by resolved arguments or isolated by the cache
backend. Merged_Query instead hashes the child query keys; the current
merged definition is not cache enabled.

18/18 assertions passed, including synthetic resolved-argument key
comparisons on four native query classes (terms, posts, repeater,
users), result-kind and TTL separation, and definition integrity.
Changing the query identity alone does not change the key; changing
resolved arguments does. The script invokes native hash calculation
on cloned objects with synthetic final arguments and no parsed macros.
It does not execute query items or read/write cache results. This is
not evidence of actual cross-language or cross-user data leakage.
The next cache qualification step requires isolated cache-backed
context switching and expected-result comparison, including nested
dependencies and invalidation. No live policy, merge or deployment.

## Isolated native cache behavior — phase 43

The independent fixture uses the existing isolated runner pattern:
copied WordPress core and JetEngine only, disposable resource_fixture
database over a Unix socket, network disabled, no production config,
data, persistent object cache, or credentials. The first two runs
failed because the empty native query inventory had not loaded the
factory. The final run uses the native Manager::include_factory and
Query_Factory to initialize the query classes.

A synthetic get_terms_args filter represents a context-sensitive
downstream restriction absent from the native query arguments. Native
Terms_Query with identical arguments returns term A in context A.
The same key returns the cached term A in context B, while a cache-off
native query returns term B. This reproduces a contextual cache
collision in a synthetic, request-local WordPress cache, not in live
WPML or Redis.

Explicit fixture-only cache_group separation yields correct cold and
warm results for A and B, including A after B, with native hit
observations. Explicit distinct object_ids already yield different
native keys and correct results, so blindly adding every context
dimension to every key is not justified.

Final isolated run: 15/15 checks passed. No actual language plugin,
persistent cross-request cache, nested query invalidation, or
production policy admission was tested. No live data or cache changed.
No merge or deployment. The next qualification must establish actual
context dimensions per provider, safe scoped invalidation and
persistent-cache compatibility before activation.

## Selective taxonomy cache lifecycle — phase 44

Source runtime inspection: native query-builder full-flush-on-save
filter is false; no save_post wp_cache_flush callback observed;
external object cache enabled but flush_group capability not advertised.
Native relation manager has update/delete/update-all-meta flush hooks
commented out; native relation events exist, but their execution and
invalidation were not tested in this phase.

Extended the existing disposable cache fixture using actual WP
taxonomy assignments and term edits. With native cache, changing an
object from one assigned term to two leaves both result items and the
count stale. A fixture-local dependency generation advances the
affected taxonomy namespace upon set_object_terms or edited_term.
Fresh native query instances use that generation, refreshing both
items and count. The unrelated taxonomy retains its namespace and
warm cache hit; an independent cache marker also survives. Term name
edits refresh labels without affecting the unrelated cache.

Final isolated run: 27/27 assertions, including the previous 15 and
12 new lifecycle checks. Generation values are request-local fixture
state, not a persistent production policy. This tests taxonomy scope,
not minimum per-object invalidation, deletion/creation events, metadata,
relation writes, nested dependency propagation, concurrent transactions,
or Redis across requests. Old namespaces expire under the fixture's
60-second TTL; zero-TTL garbage collection is not qualified.
No cache flush, production mutation, merge, or deployment.

## Post meta and repeater cache lifecycle — phase 45

Extended the disposable cache fixture with native Posts_Query meta
predicates and native Repeater_Query custom-field reads. A first run
passed the seven post meta assertions but stopped because the empty
fixture had not initialized the native relation legacy reader needed
by listing metadata. Initializing the native relation manager resolved
the fixture bootstrap issue; no relation data mutations were performed.

Native cached items and count were stale after changing a predicate
field on a previously excluded post. The candidate generation is
predicate-wide, not based only on the old result set, so newly eligible
posts enter the refreshed results. Added, updated and deleted post meta
events were exercised; unrelated keys preserved a warm cache hit.

Native cached repeater items and count were stale after modifying the
underlying array. An owner-and-field generation refreshed the changed
owner's rows and count, preserving the other owner's warm cache.
Deletion correctly returned zero rows; reinsertion restored results.

Final isolated run: 42/42 checks, including 15 new meta and repeater
checks and 27 prior checks. Generations remain local fixture state.
Only explicit synthetic predicates and custom repeater sources were
tested; no dynamic dependency extraction, persistent generation
storage, concurrency, native relation writes, nested query
propagation, or Redis/WPML across requests. No live change or cache
flush, integration merge or deployment.

## Query cache dependency discovery — phase 46

Read-only dependency projector reuses the existing dynamic expression
registry and scanner. Native posts and terms controls identify post
types, taxonomies, and meta predicates (including nested groups).
Repeater source selectors retain owner-context requirements.
Merged query members and literal expression references to queries
and relations feed a reverse traversal with cycle termination.
An uncached intermediate still propagates the observed dependency.
The resulting cache selection is based on stored configuration, not
an authorization or a complete proof of runtime impact.

Live source census: 204 queries, 102 configured cached, 101 runtime
cached. 428 dependency observations: 167 taxonomy, 95 post type,
42 post meta, 31 term meta, 38 repeater source candidates, 22 query,
33 relation. These include repeated occurrences, not unique edges.
Observed destinations impact: 54 query definitions, 22 configured
cached, including transitive query references. No cache invalidated.
180 queries have nonempty dynamic settings, 121 have opaque expression
observations, 28 have unresolved selectors. Three provider-specific
query definitions require further discovery. Counts overlap.
The projector deliberately marks coverage incomplete: dynamic selector
overrides, unresolved references, contextual callbacks, additional
provider controls, and backend invalidation remain unqualified.

11/11 assertions passed against synthetic and native source definitions,
including nested clauses, transitive propagation across an uncached
member and cycle, no authorization, duplicate identity rejection,
and exact definition integrity. No query execution, cache mutation,
runtime hook, MCP admission, integration merge or deployment.

## Native cache source definition resolution — phase 47

Added a read-only resolver for exact native relation IDs and repeater
owner/field selectors. It indexes native CPT/taxonomy definitions and
relation definitions, rejects ambiguous owners/fields, and checks the
field type. A matched definition produces an event candidate, not a
runtime activation grant. Three-part repeater selectors (including
users) require separate owner resolution.

Live census of 71 reference occurrences from 204 query definitions:
32 relation occurrences matched (25 distinct relation IDs, 28 cached
occurrences); one missing relation 53 (cached). 18 repeater references
matched (12 distinct sources, seven cached occurrences); 20 references
to five missing direct CPT fields (seven cached occurrences).
47 query definitions have at least one matched event candidate.
One repeater query had no resolved source in the previous census and
is outside these 71 occurrences.

Missing direct fields on tours-and-activities: tours_package_1_prices,
tours_package_2, tours_package_3, extra_items, itinerary_item_2.
A separate recursive read of native CPT, taxonomy, meta box, options
page and relation field definitions found none of those names.
This is not evidence that stored metadata or extension-provided
fields are absent. No replacement or deletion inferred. Relation 53
remains a historical migration review item. Endpoint existence and
actual relation event dispatch are not established by matching a row.

10/10 checks passed, including exact match, missing and ambiguous
identities, wrong field type, user selector review and unchanged
native definitions. No query execution, live cache invalidation,
MCP admission, integration merge or deployment.

## Missing repeater storage evidence and lifecycle reuse — phase 48

The new read-only evidence script derives missing repeater sources
from the dependency projector/resolver, rather than a fixed field
list. It checks runtime JetEngine CPT/metabox registration and
WordPress registered post metadata, and counts exact metadata keys
joined to existing posts across types/statuses without returning
stored values. The first live observation was deferred because
WP-CLI was busy; a later normal invocation completed.

Five sources, twenty distinct dependent query definitions (seven
configured cached): tours_package_1_prices 7/3, tours_package_2 6/2,
tours_package_3 5/1, extra_items 1/0, itinerary_item_2 1/1.
All five lack matching runtime JetEngine fields and subtype-specific
WordPress registered meta, and have zero joined postmeta rows.
Observed query-to-query propagation does not increase these counts.
Native definition hashes were unchanged. This does not establish
absence in custom tables, other storage providers, historical dumps,
or the behavior of every browser/template consumer. No automatic
replacement or deletion.

Existing Git source mad4b-cache-lifecycle/includes/runtime.php
(MAD4B_Cache_Lifecycle_V1) already receives post, post-meta, taxonomy,
relation update/delete, and selected CCT update/delete events for
public URL invalidation. It is intentionally not an object-cache
flusher. Reuse this existing event lifecycle as an integration
candidate instead of creating a competing event bus; keep page cache
and query cache policies separate. Its public-content filters and
shutdown batching are not sufficient for query-cache correctness
on private/admin consumers or same-request reads. Relation metadata,
CCT creation and transaction-aware persistence require independent
qualification. No change to the existing lifecycle, no live mutation,
cache invalidation, integration merge or deployment.

## Unified cache event observation contract — phase 49

Added a candidate normalized event contract and impact preview for
the existing MAD4B Cache Lifecycle, not another running event bus.
Recognizes native post/term meta add/update/delete, taxonomy assignment
and term create/edit/delete, relation update/delete/meta update, and
CCT create/update/delete event signatures. Events retain resource
identities only, not record values. Exact owner scope and relation ID
must be supplied by a trusted future native adapter; no REST/MCP
request adapter is installed. Unsupported and malformed events fail
closed. Impact preview combines predicate-wide field dependencies,
exact resolved repeater owner/field matches, and transitive query
references, including uncached intermediates.

Native source review shows CCT updated-item fires before final DB error
checking, and created-item plus updated-item both fire on insertion.
Relation after-hooks can occur before native cache reset. These hooks
are observations, not committed transaction receipts. Creation
duplicates are flagged, not deduplicated. No successful commit or
complete dependency coverage is inferred. CCT event matching is
recognized but CCT query dependency discovery remains unqualified.

13/13 synthetic assertions passed under source WordPress CLI, including
identity-only payload, missing scope rejection, CCT create ID argument,
possible duplicate, before-write event exclusion, exact repeater scope,
transitive impact, and non-authorization. No live hooks, persistence,
event dispatch, cache changes, integration merge or deployment.

## Explicit transaction event batch review — phase 50

Added a pure cache-event batch reviewer, coalescing normalized
resource identities inside one caller-defined transaction boundary.
It compares before/after SHA-256 evidence and classifies unknown
outcomes, missing readback, rollback, rollback mismatch, unchanged
and changed candidates. It returns neither commit verification nor
authorization; caller-provided outcome and hashes are observations,
not independently attested receipts.

Extended the disposable MariaDB/WordPress fixture with actual
START TRANSACTION, native update_post_meta calls, direct aggregate
row fingerprints and explicit COMMIT/ROLLBACK. The event fires while
the transaction is still pending. Unknown outcomes yield no candidate;
rollback restores the initial fingerprint; two updates within a
committed transaction coalesce to one changed candidate. A committed
net-no-op produces none. Missing readback is classified as blocked.
A synthetic CCT created-item and updated-item pair for the same ID
coalesces to one identity; no CCT write was performed.

Final isolated run: 57/57 assertions, including 15 new batch/transaction
checks and 42 previous checks. No production hooks, persistent
generations, cross-request replay/deduplication, concurrent transaction
coordination, independently verified commit receipt, or runtime
cache invalidation from the new batch reviewer. No live mutation,
merge or deployment.

## Persistent generation storage experiment — phase 51

Existing catalog table backend demonstrates scope-head materialization,
InnoDB transactions and fencing; the request-generation class is
request-local, not a persistent cache generation ledger. Reuse the
established transaction/schema conventions for a future production
provider without repurposing the catalog tables.

Added a disposable fixture experiment with independent generation
and receipt tables. A transaction records an event identity and its
canonical sorted unique scope digest, then atomically increments
each affected generation. Exact replay is a no-op; same identity
with different scope payload is rejected. Receipt and generation
writes roll back together on an injected failure. An independent
database connection observes committed generations; successive
increments do not depend on a stale client-side value. Tenant and
language scopes remain separate.

Final isolated run: 70/70 assertions, including 13 new storage
checks and 57 previous checks. The fixture uses synthetic event
identities, explicitly scoped test tables, and sequential operations
with two connections, not concurrent competing writers. Receipt
row-count assumptions, deadlock retries, retention, generation reset
protection, persistent Redis integration and real attested event
admission need further qualification. No production schema,
live cache mutation, runtime integration, merge or deployment.

## Overlapping generation transactions — phase 52

Extended the disposable persistence fixture with two independent
mysqli writer connections and the existing independent WP database
reader. Native asynchronous mysqli queries overlap transactions
without external processes or network. A bounded poll demonstrates
the second writer waiting on the same generation head or receipt;
the first transaction then commits or rolls back and the second
completes. All connections are closed on exit.

Distinct overlapping events increment the same head twice with
uncommitted state invisible to the independent reader. Concurrent
duplicate receipt insertion waits and becomes a no-op after the
first commits, advancing the head exactly once. If the first rolls
back, the waiting retry acquires the receipt and advances once.
Four committed distinct receipts match generation four.

Final isolated run: 82/82 checks (12 new concurrency assertions,
70 prior checks). This exercises actual overlapping single-scope
InnoDB transactions with native async mysqli, not concurrent
production WordPress requests. It does not qualify multi-scope
deadlocks, retry backoff, connection loss at commit, receipt
retention, generation reset protection, Redis, or attested event
admission. The concurrency test exercises the same SQL pattern
directly, not a production provider. No production schema or cache
mutation, runtime activation, merge or deployment.

## Native query cache binding to persistent generations — phase 53

The disposable fixture now reads generation heads through an
independent database connection and binds fresh native Terms_Query
instances to a cache group derived from scope, definition fingerprint,
and committed generation. Missing or invalid generation readback
disables caching for the fixture instance instead of reusing a
default generation. No global cache flush is performed.

After changing taxonomy membership and advancing the affected
generation, native items and count refresh from two terms to one.
An unrelated scope retains its warm result. A simulated late write
by an already-bound old-generation instance cannot overwrite the
new group's items or count. Event replay retains the generation and
namespace; changing the definition fingerprint selects a new
namespace.

Final isolated run: 96/96 assertions (14 new binding checks and
82 prior checks). The fixture uses request-local WordPress object
cache, explicit generation reads, manually issued fixture events and
a synthetic definition fingerprint. It does not qualify independent
PHP requests, Redis persistence, existing shared native instance
reset, automatic commit-to-generation delivery, missed-event recovery,
or stale in-flight response prevention. Late writes are namespace
isolated, not prevented. Data mutation and ledger advancement are
separate in this fixture; production atomicity across that boundary
remains unqualified. No live change, integration merge or deployment.

## Cross-process Redis query cache qualification — phase 54

Reused the existing CI Redis object-cache fixture by deriving a
disposable socket-only adapter persisting only fixture-ledger groups.
Redis 7 and PHP Redis 6.3 were available locally. The live WordPress
object-cache drop-in is LiteSpeed; no live configuration or cache
data was copied. MariaDB and Redis run with network disabled in
disposable containers and are removed by the runner cleanup.
Four independent PHP processes share only disposable storage.

Seed writes cold native Terms_Query items and counts to Redis.
Warm verifies cache hits in a new process. Change reads the old
generation, modifies synthetic taxonomy membership, advances one
persistent head, and observes a cold current result and warm
unrelated result. Verify reads both current and unaffected warm
results from another fresh process and verifies the old count
remains isolated in the old namespace.

All four phases passed, 35 assertions in this separate suite.
The existing 96-assertion request-local suite was not rerun in
this phase. TTL is 120 seconds; expiration, cleanup, provider
outages and generation reset protection were not tested. The
adapter is not the actual LiteSpeed drop-in; no claim of production
provider compatibility. Data change and generation advance remain
separate explicit fixture operations. No automatic event delivery,
runtime hooks, live Redis access, production mutation, integration
merge or deployment.

## Native LiteSpeed cross-process provider qualification — phase 55

The live source LiteSpeed plugin reports version 7.9.2; its installed
object-cache.php and bundled lib/object-cache.php have identical
SHA-256 ae67b4ee2887aed97f9e9008dd7b5d729325fd1fc0593f97236be88e43ae3967.
The existing isolated Redis runner now accepts ci or litespeed.
The latter copies original plugin code and bundled drop-in, generates
a new guarded runtime configuration with a disposable UNIX socket,
and verifies the actual native LiteSpeed class and configured backend.
No live cache configuration, credentials or data are copied.

All four independent processes passed with native LiteSpeed:
39/39 assertions (35 shared checks plus four backend configuration
checks). The seed/warm/change/verify sequence proves native items
and count persist in Redis, affected generation refresh, unaffected
warm result preservation, and separation of the prior cached count.
The existing CI adapter regression also passed 35/35.

This is provider-level fixture evidence, not production activation.
The test uses an isolated database, Redis 7, synthetic content,
explicit generation advancement and fixture-only configuration.
It does not qualify live settings, backend interruption/recovery,
TTL expiry, generation cleanup, automatic durable event delivery,
or shared query instance refresh. No live data/cache mutation,
integration merge or deployment.

## Native Redis outage and recovery — phase 56

Extended the native LiteSpeed fixture by temporarily renaming only
the disposable Redis UNIX socket, leaving the backend and old
entries alive. During the outage, a fresh PHP process reads native
data without persistent hits, changes a synthetic term relationship
and advances the affected MariaDB generation. Redis remains
unavailable to the native provider during that process.

Two baseline runs exposed a lower-level cache failure on recovery:
the new JetEngine generation missed, but WordPress term query
cache returned the old membership (term 1) while a direct database
read confirmed term 2. Generation isolation alone is insufficient
when native dependency cache invalidation fails during an outage.

The fixture now explicitly reproduces this stale WP result without
populating the new JetEngine namespace, then passes the supported
WP_Term_Query cache_results=false argument to the affected native
Terms_Query. Items and count are correct, unrelated Redis hits
survive, and another independent PHP process reads the recovered
JetEngine generation warm. This is a scoped fixture candidate, not
a global disable of WordPress caching or a production recovery policy.
All seven native phases passed (78 assertions); the four-phase CI
regression passed. Data/generation changes and bypass selection
remain explicit fixture actions. No automatic outage tracking,
durable invalidation replay, term object/meta cache reconciliation,
post-query coverage, Redis server restart, TTL cleanup or live
activation was performed. No live Redis access or production changes,
merge or deployment.

## Post query and metadata recovery — phase 57

Extended the native LiteSpeed outage suite with a synthetic post
meta predicate and independently scoped post query generation.
Two posts initially have yes/no metadata. Cold and warm native
Posts_Query results contain only the first post. During Redis
socket unavailability, native update_post_meta changes the second
post to yes and the fixture advances the affected generation.
Native database results correctly contain both posts.

On recovery, direct SQL confirms both posts match while native
WP_Query returns only the first, and get_post_meta returns the
old no value for the second. Passing cache_results=false to a
fresh affected Posts_Query corrects membership and count but does
not repair the owner metadata cache. Exact wp_cache_delete(owner,
'post_meta') followed by native readback corrects that cache while
preserving an unrelated sentinel. A fresh PHP process then reads
the corrected post query warm and the updated metadata.

21 new checks pass together with the 78 existing native LiteSpeed
checks (99/99) across seven independent phases. The repair targets
one fixture owner and one post query; it is not a permanent native
event replay or automatic outage policy. WordPress metadata cache
is owner-wide, not per field. Other post object, term object, user,
relation and CCT cache layers remain unqualified. Data writes,
generation advance and recovery actions are explicit fixture
operations, not a unified atomic production mechanism. No live
data/cache changes, integration merge or deployment.

## Durable native invalidation replay — phase 58

Disposable MariaDB journal stores three explicit invalidation
intents during Redis outage: terms:last_changed, posts:last_changed
and one exact post_meta owner. Pending duplicate insertion coalesces,
and an unavailable backend leaves the intent pending. On recovery
the fixture replays native WordPress last_changed stamps and exact
owner deletion, records applied_unverified, then confirms in a fresh
PHP process by readback of stamps and updated metadata.

Normal native Terms_Query and Posts_Query now return current
membership and counts without cache_results=false. The unaffected
JetEngine namespace retains a warm hit. Confirmed replay is a no-op.
No global flush; native posts/terms stamp rotation is domain-wide
within those WordPress query cache groups, not per-query invalidation.

126/126 native LiteSpeed checks across eight PHP processes (27
additional checks including bootstrap); CI four-phase regression
passed. The fixture journal uses explicit targets and one outage
cycle, not general repeated-event identities, concurrent workers,
or automatic outage detection. Content change, generation advance
and journal enqueue remain separate operations; no transactional
outbox or crash-gap recovery has been established. Confirmation is
fixture-specific, not a production attestation. No live cache
mutation, schema install, runtime activation, merge or deployment.

## Atomic content mutation and transactional outbox — phase 59

Reviewed the existing MAD4B database transaction guard, which owns
transactions, checks transactional storage and rejects nested
caller transactions. Added a disposable fixture experiment rather
than a second live transaction manager. It verifies all three
tables use InnoDB, locks the existing generation head and exact
metadata row, checks the expected preimage, uses native
update_post_meta, advances the generation and inserts a unique
pending outbox receipt in one transaction.

Three fault points (after content, generation and outbox insertion)
roll back all three layers. An independent database connection
observes the committed state only; retry of the same event and
payload does not repeat the mutation or generation increment.
Conflicting payload and stale preimage are rejected. A simulated
response loss after successful COMMIT leaves the event durable;
retry recognizes the committed identity, and the independent
connection recovers both pending generations in order. Caller-owned
transactions are not implicitly committed.

115/115 checks in the request-local fixture (19 new, 96 regression).
This experiment uses synthetic metadata, explicit fixture-issued
event identities, one scope and request-local object cache. The
postcommit fault is a simulated response loss, not a killed worker
or database connection failure during COMMIT. Outbox dispatch,
atomic handoff to Redis, persistent cache side effects before commit,
concurrent mutation/outbox consumers, retention and real provider
admission remain unqualified. No production schema, runtime hooks,
live changes, merge or deployment.

## Outbox delivery leasing and fencing — phase 60

Reviewed the existing MAD4B remote work queue claim/complete
contract. It quarantines uncertain expired provider work for
reconciliation, rather than blindly retrying it. Preserve that
policy. The disposable cache outbox coordination experiment tests
only synthetic delivery leases, not general provider mutation.

Added lease owner, monotonic fence, expiry, attempt count and
next-attempt fields to the disposable outbox. Two actual independent
mysqli connections contend on the same committed event via an
asynchronous SQL claim. The second waits for the first transaction,
then loses the claim; an independent reader cannot see uncommitted
ownership. Different events can be independently claimed.
Using a deterministic fixture clock, expired ownership cannot
acknowledge, a replacement claim increments the fence, old owner
and old fence fail, retry delay is enforced, and a confirmed event
cannot be reclaimed. The other event's lease remains unchanged.

138/138 request-local fixture assertions (23 new, 115 prior).
The acknowledgment is synthetic; no Redis invalidation is executed
by these workers and no provider verification receipt is asserted.
Expiry is simulated, not elapsed wall time. A DB fence prevents
stale acknowledgment, not external side effects by an expired
worker. Production delivery requires idempotent provider operations,
readback and reconciliation before uncertain retries, authenticated
worker identity, multi-event ordering policy and durable recovery.
No production schema, hooks, scheduler, live mutations, integration
merge or deployment.

## Native outbox delivery and uncertain-result reconciliation — phase 61

The isolated native LiteSpeed suite now includes a second socket
outage. Native metadata update, affected generation advance and
pending outbox insertion commit together in MariaDB during the
outage. Upon restoration a fresh PHP process records worker A
entry and the previous native posts stamp, invalidates the exact
post_meta owner and rotates the posts stamp using WordPress APIs.
Completion is deliberately omitted to simulate response loss.

A separate PHP process recovers the entered event and transitions
its expired lease to reconciliation with worker B and fence two.
Database and native metadata readback agree, the stamp differs
from the recorded preimage, and a normal native Posts_Query returns
the expected membership and count without bypass. A stale worker
acknowledgment fails. Reconciliation confirms the observed effect
without repeating the stamp rotation. Another fresh process reads
the confirmed event and warm current JetEngine result.

179/179 checks across 12 independent PHP phases (53 additional
assertions including process bootstrap); CI regression passed.
The worker identity and clock are fixture values, provider response
loss is simulated, and workers run sequentially across processes
in this suite. The earlier contention suite exercises actual SQL
overlap separately. Readback verifies the fixture postcondition,
not causality in a concurrent production workload. This is not
a generic automatic dispatcher: the target, event and transition
are explicit; persistent cache side effects during healthy-backend
transactions, multi-event ordering, provider-level fencing, real
crash recovery, automatic discovery and live integration remain
unqualified. No live mutation, integration merge or deployment.
