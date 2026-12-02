# Native filter E2E fixture

This is an isolated-provider test, not a production network authorization.
Use a fresh WordPress database, an internal-only network and the local
HTTPS origin `https://fixture.example.test` with a test certificate.
No vendor plugin archive, credentials, database dump or user data belongs
in this fixture directory.

1. Activate Elementor, Elementor Pro, JetEngine and JetSmartFilters in
   the fresh WordPress installation. Set WP_ENVIRONMENT_TYPE to local and
   both WordPress URLs to the fixture origin.
2. Copy observer.php into wp-content/mu-plugins. Copy the current
   native-presentation-adapters, trait-mad4b-scp-native-responsive-observation,
   trait-mad4b-scp-native-wp-policy-observation,
   trait-mad4b-scp-native-visibility-observation, native-query-consumers,
   locale-experience-alerts and presentation-browser-evidence PHP classes
   from Site Control Plane into the fixture's observer directory.
3. From the WordPress root run
   `MAD4B_ISOLATED_NATIVE_FIXTURE=1 php /path/to/seed.php > seed-ids.json`.
4. Run tools/browser-acceptance/test-native-filter-e2e.mjs with
   MAD4B_ISOLATED_NATIVE_FIXTURE=1, MAD4B_FIXTURE_SEED_MANIFEST pointing to
   that manifest, and optionally MAD4B_FIXTURE_PLAYWRIGHT_PACKAGE pointing
   to the installed Playwright package.json. The browser must be on the
   isolated network. MAD4B_FIXTURE_EVIDENCE_FILE optionally saves the
   bounded filter/listing observation packet.
5. Pass the saved packet to
   `MAD4B_ISOLATED_NATIVE_FIXTURE=1 php /path/to/readback.php /path/to/packet.json`
   from the fixture's WordPress root.

The test checks native initial render, actual search POST, two append POSTs,
the shorter final page, result IDs and order, transport generation,
cumulative coverage and invalidation after later DOM removal. Server
readback validates the actual captured packet and rejects contradictory
coverage. This evidence does not certify full component inventory, a
database snapshot, production compatibility or commercial semantics.

Verified vendor versions for the initial run: WordPress 7.2-alpha-63448,
PHP 8.5.12, MariaDB 11.8.9, Elementor 4.1.4, Elementor Pro 4.1.2,
JetEngine 3.8.15, JetSmartFilters 3.8.5. Self-signed TLS is accepted only
by this dedicated test; the production diagnostic network policy remains
unchanged.

The same browser test also performs a zero-result search, reset and complete
re-traversal. Set MAD4B_FIXTURE_EMPTY_EVIDENCE_FILE to capture the empty
packet and pass the second argument `empty` to readback.php (default
`covered`). Run test-native-filter-cancellation-e2e.mjs in the same
isolated network with MAD4B_ISOLATED_NATIVE_FIXTURE=1 to verify native
supersession: the old server response is held back, the actual browser
request is cancelled, and the newer native response is correlated. The
test does not simulate a successful stale response overwriting the DOM.

## Composite taxonomy, numeric range and multiple providers

After the base fixture is seeded, run the following once against the
same isolated database (the second fixture assigns synthetic categories
and numeric metadata to the five fixture posts):

```sh
MAD4B_ISOLATED_NATIVE_FIXTURE=1 php /path/to/seed-composite.php seed-ids.json > composite-ids.json
```

Run `tools/browser-acceptance/test-native-filter-composite-e2e.mjs` with
`MAD4B_ISOLATED_NATIVE_FIXTURE=1` and
`MAD4B_FIXTURE_COMPOSITE_MANIFEST` pointing to that manifest.
The test exercises visible native controls, validates exact public IDs
and ordering, verifies parent term inheritance and taxonomy/range
intersection, checks both listing providers independently, and holds
a real secondary response while the primary request completes. Only
the two fixture provider keys and the native filter AJAX action are
allowed by this dedicated browser test.

Coverage refers to observed provider scopes, not every possible filter
combination or all providers on an arbitrary page. Neither production
network authorization nor WPML/WooCommerce behavior is certified.

## Native relations

Run `seed-relations.php seed-ids.json define > relation-definition.json`
with MAD4B_ISOLATED_NATIVE_FIXTURE=1 in the WordPress root, then in a
separate CLI process run
`seed-relations.php seed-ids.json relation-definition.json > relation-ids.json`.
Install relation-observer.php as a fixture-only MU plugin (it reads the
manifest in the WordPress root and emits only native state/count headers
on the two synthetic relation pages). Run
test-native-relations-e2e.mjs with MAD4B_FIXTURE_RELATION_MANIFEST pointing
at relation-ids.json and the same isolated browser settings. The native
relation query is the same in both pages; the current object determines
whether two related posts or an empty relation are rendered.

## Native commerce language and currency context

Use the isolated fixture with WPML Core configured for EN (default) and ES,
WooCommerce, WPML String Translation and a compatible official WCML
release. The tested combination was WPML 4.9.6, WooCommerce 11.2.2,
String Translation 3.5.3 and WCML 5.5.7 (WCML 5.6.3 declares WPML Core
5.0.0 as its minimum). Respect native dependency admission; do not
override it. Configure native multi-currency before seeding, and ensure
provider installation migrations have completed.

Run seed-commerce.php from the WordPress root with
MAD4B_ISOLATED_NATIVE_FIXTURE=1 and save its stdout as commerce-ids.json.
Install commerce-observer.php only in the isolated fixture's MU directory,
and mount the current presentation-runtime-behavior class under observer/.
Run test-native-commerce-e2e.mjs with MAD4B_FIXTURE_COMMERCE_MANIFEST
pointing to the seed manifest. An optional MAD4B_FIXTURE_LANGUAGE=en
or es selects a single language. The test sends native currency-switch
POSTs, checks the following frontend request's native product, WPML
translation mapping, WCML currency, numeric displayed price and context
digest. The seed uses artificial fixed rates, not market rates.
The fixture explicitly disables WooCommerce Coming Soon mode only in
the isolated store.

The native commerce test is not a certification of production POST
authorization, cache partitioning, checkout, taxes, translation
installation migrations or every language/currency combination.

## Combined commerce query and persistent cache denial

Complete the native WCML setup wizard (including product translation mode)
before seeding the commerce query. Verify that the installed String
Translation schema exists; a pending WCML wizard can remove products from
the translatable document types.

Run seed-commerce-query.php with commerce-ids.json and write its output
to commerce-query-ids.json. Install commerce-query-observer.php in the
fixture MU directory, then run test-native-commerce-query-e2e.mjs with
MAD4B_FIXTURE_COMMERCE_QUERY_MANIFEST pointing to that manifest.
MAD4B_FIXTURE_LANGUAGE and MAD4B_FIXTURE_CURRENCY optionally limit the
matrix. Both providers' native AJAX actions are exercised and the
response's product identity, price, language and currency are verified.

For the persistent-cache regression use a fresh isolated Redis instance
and the original LiteSpeed object-cache drop-in. LiteSpeed 7.8.1 reads
plain JSON from .litespeed_conf.dat (older versions use the .php form).
Verify an independent WordPress PHP process can read a marker written by
a previous process; the external-cache flag alone is not sufficient.
Copy the current shared Render Query Governor, its adaptive profile
include and the Experience site scope class into the fixture MU directory.
Run commerce-cache-readback.php with MAD4B_ISOLATED_NATIVE_FIXTURE=1:

```sh
php commerce-cache-readback.php commerce-query-ids.json en USD seed
for language in en es; do
  for currency in USD EUR EGP GBP; do
    php commerce-cache-readback.php commerce-query-ids.json "$language" "$currency"
  done
done
```

The seed intentionally writes a wrong translated object into the synthetic
legacy JetEngine cache key. Each independent process verifies the entry
still exists, executes a denied query with and without explicit setup,
asserts the correct native result and no query-cache hit, and checks that
the old entry is unchanged. This tests denied/shared-cache isolation,
not admission of public queries across markets. It does not authorize
enabling production market cache partitioning.

## Explicit native query selector observation

The existing native presentation adapter observes the actual WP_Query
produced by JetEngine, including initialization during listing binding
before before-get-items. Its first selector slice covers post_type,
post__in / post__not_in (native precedence), and post_parent. Only
bounded, typed public results of the observed noncached execution are
checked. Empty, ambiguous, unobserved, and sticky-expanded queries are
not certified. Selector values remain request-local; the container
receipt carries state and counts only.

Run test-native-selector-e2e.mjs with the existing commerce-query
manifest and install selector-fault-observer.php **only** in the isolated
fixture. The negative test substitutes one synthetic public page for
the selected product before the native result observer. Count and
identity parity still pass; the new selector receipt must report one
mismatch. The commerce-query browser matrix also checks the receipt on
initial and native AJAX replacement renders.

A receipt is diagnostic evidence of the selected predicates, not an
authorization to repair a query or proof of the whole result universe.
Taxonomy, numeric/meta predicates, relations, ordering, missing results,
provider-specific extensions, cumulative append evidence, and independent
browser packet normalization remain separate semantic checks.

### Compound native predicates

The selector observer uses the native WP_Tax_Query transformation on a
private copy of each bounded taxonomy clause. It uses native cached term
relationships and raw post-meta cache values to evaluate returned public
posts. Nested AND/OR trees, hierarchy expansion, IN/NOT IN/AND/EXISTS,
NOT EXISTS and canonical signed/unsigned integer and exact bounded
DECIMAL comparisons are supported. Missing cache, noncanonical numeric
values, unsupported operators, ambiguous meta key matching and unsupported
trees remain unknown for the affected predicate family. This is not an
independent database snapshot or proof of omitted results.

The composite browser test checks taxonomy and meta predicate families
after real native AJAX replacements. Copy predicate-fault-observer.php
and the composite manifest into the isolated fixture (MU directory and
WordPress root respectively), and run test-native-predicate-e2e.mjs.
It injects one wrong-category post and one below-range post in separate
requests, while preserving ordinary result count, type and inclusion.
Both must report a predicate mismatch. Family receipts expose only
supported predicate names and counts, never field names, term IDs or
values. The cumulative and stored evidence integration is not covered
by this increment.

### Native relation and service predicate checks

Install relation-fault-observer.php only in the isolated fixture. The
relation browser test now substitutes one unrelated post of the same
type in a two-item result. The observer compares membership against
the native relation for the exact current object captured at setup.
It does not rerun the result query, and it makes no claim about omitted
members, cached executions, non-post endpoints or arbitrary dynamic
object sources. Empty relation readback is independent of a nonempty
membership receipt.

For service eligibility, copy the original
mad4b-platform/modules/services/097-service-channel-policy.php into the
fixture observer directory and install service-policy-fixture.php in
the fixture MU directory. This uses the native owner lookup and actual
page context policy, not a second service policy. Run seed-service.php
and save its output to service-ids.json in the fixture WordPress root.
This synthetic fixture intentionally does not install the existing
result-removal guard: it tests detection of a leaked ineligible item.
Use set-service-mode.php to select each of standalone_and_tour,
tour_only and disabled, with MAD4B_ISOLATED_NATIVE_FIXTURE=1.
Run test-native-service-eligibility-e2e.mjs with the corresponding
MAD4B_FIXTURE_SERVICE_MODE and MAD4B_FIXTURE_SERVICE_MANIFEST.
The actual standalone listing must match in the first mode and report
one ineligible result in the other two. The test does not simulate
authenticated preview, verified tour component or destination discovery
contexts. Missing owner/provider decisions are not certified.

### Native page delta

The posts-query observer snapshots the typed public post sequence from
the already-executed native WP_Query before JetEngine's query/items
filters run. It compares this sequence to the filtered provider page
using the existing multiset and ordering comparison. A one-use exact
query execution and listing receipt are required; cached, ambiguous,
protected or unobserved results remain unresolved. Only state, missing
count and extra count are projected, not a second copy of the IDs.

Install native-page-fault-observer.php in the isolated fixture MU
directory and run test-native-page-delta-e2e.mjs with the base
MAD4B_FIXTURE_SEED_MANIFEST. The fixture removes, substitutes and
reorders items while preserving final provider-to-listing count and
identity parity. All changes are detected independently. This is a
page-local delta, not proof of the full eligible result universe or a
verdict on intentional provider transformations. Browser packet
normalization and multi-page cumulative proof remain separate work.

### Single-page semantic evidence ingestion

The browser collects bounded selector and page-delta receipts. The
server recomputes their status from the receipt and exact native
query-to-loop binding, checks arithmetic and diagnostic consistency,
and strips unsupported fields. Unbound, mixed-page or unsettled
observations remain unknown. A detected page transformation is not
automatically a defect; it remains an unresolved diagnostic until
qualified by the native policy owner. Observed semantic failures and
unresolved deltas cannot acknowledge a pending presentation recheck.

The native page delta test now includes a later listing loop reversal.
The provider receipt remains exact, but the browser must not certify
it against the modified loop. To persist the baseline real browser
packet set MAD4B_FIXTURE_SEMANTIC_EVIDENCE_FILE, copy that packet into
the fixture WordPress root, and run semantic-readback.php with the
packet filename and MAD4B_ISOLATED_NATIVE_FIXTURE=1. This verifies
normalization, idempotent storage and invalidation of unbound success.
The native filter test also includes the new diagnostic checks in its
existing multi-page and empty evidence packets. Cumulative semantic
binding for individual appended batches remains unimplemented.

### Cumulative semantic coverage of JetSmartFilters pages

The transport observer retains each verified response's bounded semantic
receipt before native append discards its container. It compares every
appended item's identity and semantic-binding marker to the actual
response, and invalidates a scope after subsequent DOM changes. A fresh
verified page-one replacement starts a new scope. For a nonempty
covered scope, all pages must have exact native-to-loop binding,
matching predicate families, no selector mismatches and exact native
page delta. Missing evidence or intentional/unclassified deltas remain
unknown. A proven mismatch fails even when the page traversal is
structurally complete. An observed empty scope is not_applicable, not
proof of query semantics.

The server independently checks bounded per-page receipts, page order,
binding and count arithmetic, family consistency and diagnostic verdicts.
No response body, token, filter value, post ID or meta value is exported
in semantic coverage. The existing browser and database readback
fixtures exercise three pages (2+2+1), an empty scope, and a reset.
The predicate fault fixture also injects a wrong-category result in the
second page of a two-page scope; structural coverage passes but semantic
coverage fails, and a fresh verified traversal restores success.

This increment covers the verified JetSmartFilters replace/append
transport. Direct JetEngine load-more fragments still have local
structural correlation only; no complete database result universe,
arbitrary predicates or production POST authorization is certified.

### Direct JetEngine load-more fragment semantics

Run seed-direct-load-more.php with the base seed-ids.json in the isolated
WordPress root and save its output to direct-ids.json. Install
direct-load-more-fault.php only in the isolated MU directory. Run
test-native-direct-load-more-e2e.mjs with MAD4B_ISOLATED_NATIVE_FIXTURE=1
and MAD4B_FIXTURE_DIRECT_MANIFEST pointing to that manifest.
The native provider sends a POST to the fixture page itself, with
jet_engine_ajax and listing_load_more, and a native document/query
reference. The test narrowly permits only this fixture route and
checks actual response HTML against the added DOM markers. No
production POST permission is changed.

The direct handler bypasses the usual renderer listing_query_id
assignment. Only in the native load-more consumer path, an absent
renderer ID may be resolved from the native validated custom query
settings, and must equal the bound query and native request ID.
The observed page still must match the renderer page, exact execution,
count and public result sequence. Semantic receipts travel on result
items and are checked for completeness and consistency per fragment.
The test verifies two successive pages, a second-page substitution,
and late marker drift. The browser packet normalizer independently
recomputes the local fragment verdict. This is not a proof of direct
transport generation or cumulative query scope in production; the
runtime observer still needs a native direct transport correlation
contract. No complete result universe or production authorization
is certified.

### Direct transport generation and coverage

The direct load-more test now installs a passive jQuery observer before
the page loads. The observer matches the serialized native navigation
query/widget settings, binds the exact grid and native response object
from after-load-more to jqXHR.responseJSON, and compares the added DOM
markers against that response. Only page progression and bounded native
CSS bookkeeping may vary within a tracked request scope. A changed
scope, overlap, missing event or later DOM drift is unresolved. A
repeated fragment token or earlier response page is stale. No signed
settings, IDs, request values or response bodies are exported.

The test runs normal, predicate-fault and stale-replay scenarios.
The latter deliberately returns the genuine page-two response to the
page-three request in the isolated browser, with HTTP 200. This is
controlled fault injection, not a claim that the vendor naturally
replays a stale response. Set MAD4B_FIXTURE_DIRECT_EVIDENCE_FILE to
save the normal real browser packet. Copy it into the isolated
WordPress root and run direct-transport-readback.php with the filename
and MAD4B_ISOLATED_NATIVE_FIXTURE=1. Server normalization independently
checks lifecycle count conservation, scope coverage, observed fragment
inventory, and diagnostic verdicts before persistence.

This observes an uninterrupted direct traversal of a uniquely bound
listing. Concurrent/replaced scopes remain unresolved, and the
production GET/HEAD-only diagnostic boundary is unchanged. Coverage is
not a database snapshot, query-semantic certificate or permission to
issue POST requests.

### Opt-in diagnostic POST admission

The runtime diagnostic runner still defaults to GET/HEAD. A separate,
short-lived host-supplied mad4b.diagnostic-read-post.v1 grant can enable
specific native read requests for a single target scan. The grant binds
the exact page, exact HTTPS request URL, SHA-256 of the original ASCII
form-encoded body, reviewed operation kind, review evidence digest,
expiry (milliseconds since epoch, at most one hour ahead), and use
budget. The host operator is responsible for authenticating the review
and the grant file, including the deployed provider code and extension
hooks. The browser does not authenticate the review digest itself;
a page, native signature or action name cannot issue its own grant.

The CLI accepts a trusted local grant file through
MAD4B_DIAGNOSTIC_READ_POST_GRANT_FILE. It is never passed into the page,
source scan, generic signed-document browser or recheck queue. The
supported reviewed operations are jetengine_listing_load_more and
jetsmartfilters_render (JetEngine provider). Exact native URLs may
include ?nocache=1 for JetEngine, never arbitrary query strings. Only
main-frame same-origin XHR form POSTs qualify. Unknown bodies, methods,
provider operations, authenticated WordPress requests, method overrides,
expired grants and redirects are denied; no redirect or retry forwarding
is performed. This is request admission, not a guarantee that arbitrary
provider hooks cannot have side effects. No live provider grant is
generated automatically by this change.

Run test-diagnostic-post-policy.mjs for the independent denial tests.
Run test-native-diagnostic-post-e2e.mjs in the existing isolated fixture
with MAD4B_ISOLATED_NATIVE_FIXTURE=1 and MAD4B_FIXTURE_DIRECT_MANIFEST.
The synthetic reference run records only exact body digests for the two
native read requests; a separate context uses these reviewed fixture
grants and verifies the actual native transport succeeds and an
unreviewed write-shaped request is blocked. The reference process is
fixture-only, not a production grant issuance workflow. Newly changing
payloads require a matching independently reviewed grant.

### Source/runtime operation discovery and review qualification

Architecture graph exposes lexical AJAX registration candidates dynamically,
excluding test paths; registration conditions remain unresolved. The
existing runtime-owner observer also inventories actual wp_ajax_* and
wp_ajax_nopriv_* registrations without calling them. It records ordered
callback identities, relative source locations, disk file SHA-256 and
a callback-list digest. Unresolved closures and unsupported callbacks
are not qualified. Neither lexical nor runtime inventory confers authority
or proves the active bytecode or transitive effects.

A host-supplied trusted review can be compared with a fresh matching
site inventory using qualifyDiagnosticOperations. It matches the exact
anonymous callback inventory digest to the reviewed operation, URL and
payload digest. Changed or absent callbacks reject the entire grant.
The host must authenticate both inputs and review transitive callbacks,
conditions and deployed code; the function does not authenticate a
review or infer read-only effects from reflection. Only the two existing
native request adapters can be admitted. Unknown providers are discoverable
but not executable merely because they registered an action.

Optional single-scan CLI inputs:
MAD4B_DIAGNOSTIC_AJAX_INVENTORY_FILE and
MAD4B_DIAGNOSTIC_OPERATION_REVIEW_FILE (both required, mutually exclusive
with a direct grant file). The inventory must be at most five minutes old;
the review expiry and budget still apply. No queue or page-supplied grants.

The native E2E test accepts MAD4B_FIXTURE_AJAX_INVENTORY. In the isolated
fixture it checks a real JetSmartFilters callback list against the
synthetic reference review and exercises the generated grant. JetEngine
registers conditionally; its absence in the ordinary PHP bootstrap
is unresolved, not proof of absence. The existing separately reviewed
fixture grant still tests direct loading. This is not production
automatic review issuance. The isolated PHP CLI bootstrap loads
WordPress before enabling the WP_CLI observer guard; it is not a real
wp-cli executable or an actual AJAX-context inventory.

### Conditional native dispatch evidence

The runtime observer's AJAX inventory function can be reused by an
explicitly installed trusted local observer without printing the WP-CLI
owner report. The isolated conditional-ajax-observer.php captures the
actual anonymous JetEngine registration at its native pre-dispatch hook,
without invoking or adding a target callback. It writes a fixture-only
receipt to /tmp inside the WordPress container, not to the page response.
Use the existing reviewed fixture request to collect this receipt, then
copy it to a trusted host file. The exact request URL and form-body
SHA-256 bind conditional evidence to the reviewed operation.

The optional host CLI input MAD4B_DIAGNOSTIC_DISPATCH_OBSERVATIONS_FILE
contains a JSON array of these receipts, accompanies the existing
inventory/review pair, and requires the same external authentication
and freshness checks. A matching conditional registration may qualify
an otherwise unobserved operation; callback conflicts or changed
request scope remain denied. This is prior dispatch observation, not
proof that a subsequent request has identical runtime state. No live
capture hook or automatic grant issuer is installed.

The fixture browser test accepts MAD4B_FIXTURE_DISPATCH_RECEIPT for
the single isolated JetEngine receipt. Both JetEngine and JetSmartFilters
must match the independently supplied fixture review before execution.

Architecture Intelligence's focused review of exact AJAX hook symbols
also returns a bounded source-file effect review. It follows existing
lexical call/load edges and observed hook subscribers to locate possible
write, removal and scheduling operations. Source-file reachability can
include unrelated methods and omit dynamic calls, extensions, raw SQL
and external effects; even an empty candidate list is not read-only
certification. The effect review does not issue grants.

### Callable-level candidate effect review

The existing lexical extractor now emits a separate callable-site
inventory. It records named function/method scope, literal registration
callbacks, direct global/FQN function calls, candidate this/self/FQN
method calls, hook emissions, and known write/cache/scheduling/external/
filesystem API candidates. Direct wpdb insert/update/delete/replace
calls are SQL write candidates; wpdb query remains SQL-effect unresolved.
The ownership graph keeps these observations separate from ownership
edges. The existing tokenizer fingerprint invalidates old extraction
cache entries.

The AJAX effect review traverses uniquely defined callable candidates
and literal hook subscribers, reporting ambiguous definitions, unknown
receivers, dynamic calls, constructor/closure/arrow scope and missing
subscribers as gaps. It excludes unrelated methods from the callable
effect list while retaining the coarser file review independently.
No absence of a candidate effect is a read-only certificate. Inheritance,
imports, dynamic dispatch, includes, control flow, and transitive effects
outside the inventory remain incomplete.

The synthetic regression exercises same-file unrelated writes, a chain
of method/function calls, a hook subscriber with SQL, and ambiguous
definitions. A separate local snapshot of the actual JetEngine AJAX
handler and JetSmartFilters render file was also tokenized without
executing either file: eight and seven candidate callables respectively,
with unresolved call sites in each. The source snapshot excludes the
rest of the vendor tree and does not establish read-only operation.

### Namespace, inherited callable and selected target review

Callable-site discovery resolves simple namespace imports (class/function),
explicit class constant registration arrays, named static calls, candidate
parent inheritance and literal call_user_func targets. Grouped imports,
late static binding, arbitrary receiver types and request-selected callbacks
remain unresolved rather than guessed. Inherited definitions are candidates
only: the full runtime receiver/trait/override graph is not established.
Literal wpdb SQL arguments are classified by leading verb, without exporting
SQL. A read verb is not proof of read-only SQL; composed, commented, CTE
and dynamic statements remain unresolved.

The existing isolated conditional AJAX observer additionally observes
JetEngine's native before-call-handler event after native validation. It
records the selected method's declaring class, source path/blob and body
digest outside the HTTP response, without calling the method itself.
The callable effect review accepts trusted observed_targets receipts as
additional candidate roots only if the exact immutable source blob and
definition match. It does not infer that the method completed or issue a
grant; receipt authenticity, request binding and freshness are the caller's
responsibility. There is no live observer deployment or automatic receipt
acquisition in this change.

In the same two-file native vendor snapshot, lexical review still visits
eight JetEngine and seven JetSmartFilters callables. The additional
unresolved dynamic callback is explicitly recorded. Feeding the real
selected listing_load_more receipt extends the JetEngine review to twelve
callables, with 113 unresolved sites in that expanded scope. These are
review gaps, not 113 defects. The complete vendor dependency tree and
WordPress runtime effects have not been certified.

### Namespace, inherited callable and selected target review

Callable-site discovery resolves simple namespace imports (class/function),
explicit class constant registration arrays, named static calls, candidate
parent inheritance and literal call_user_func targets. Grouped imports,
late static binding, arbitrary receiver types and request-selected callbacks
remain unresolved rather than guessed. Inherited definitions are candidates
only: the full runtime receiver/trait/override graph is not established.
Literal wpdb SQL arguments are classified by leading verb, without exporting
SQL. A read verb is not proof of read-only SQL; composed, commented, CTE
and dynamic statements remain unresolved.

The existing isolated conditional AJAX observer additionally observes
JetEngine's native before-call-handler event after native validation. It
records the selected method's declaring class, source path/blob and body
digest outside the HTTP response, without calling the method itself.
The callable effect review accepts trusted observed_targets receipts as
additional candidate roots only if the exact immutable source blob and
definition match. It does not infer that the method completed or issue a
grant; receipt authenticity, request binding and freshness are the caller's
responsibility. There is no live observer deployment or automatic receipt
acquisition in this change.

In the same two-file native vendor snapshot, lexical review still visits
eight JetEngine and seven JetSmartFilters callables. The additional
unresolved dynamic callback is explicitly recorded. Feeding the real
selected listing_load_more receipt extends the JetEngine review to twelve
callables, with 113 unresolved sites in that expanded scope. These are
review gaps, not 113 defects. The complete vendor dependency tree and
WordPress runtime effects have not been certified.

### Namespace, inherited callable and selected target review

Callable-site discovery resolves simple namespace imports (class/function),
explicit class constant registration arrays, named static calls, candidate
parent inheritance and literal call_user_func targets. Grouped imports,
late static binding, arbitrary receiver types and request-selected callbacks
remain unresolved rather than guessed. Inherited definitions are candidates
only: the full runtime receiver/trait/override graph is not established.
Literal wpdb SQL arguments are classified by leading verb, without exporting
SQL. A read verb is not proof of read-only SQL; composed, commented, CTE
and dynamic statements remain unresolved.

The existing isolated conditional AJAX observer additionally observes
JetEngine's native before-call-handler event after native validation. It
records the selected method's declaring class, source path/blob and body
digest outside the HTTP response, without calling the method itself.
The callable effect review accepts trusted observed_targets receipts as
additional candidate roots only if the exact immutable source blob and
definition match. It does not infer that the method completed or issue a
grant; receipt authenticity, request binding and freshness are the caller's
responsibility. There is no live observer deployment or automatic receipt
acquisition in this change.

In the same two-file native vendor snapshot, lexical review still visits
eight JetEngine and seven JetSmartFilters callables. The additional
unresolved dynamic callback is explicitly recorded. Feeding the real
selected listing_load_more receipt extends the JetEngine review to twelve
callables, with 113 unresolved sites in that expanded scope. These are
review gaps, not 113 defects. The complete vendor dependency tree and
WordPress runtime effects have not been certified.

### Namespace, inherited callable and selected target review

Callable-site discovery resolves simple namespace imports (class/function),
explicit class constant registration arrays, named static calls, candidate
parent inheritance and literal call_user_func targets. Grouped imports,
late static binding, arbitrary receiver types and request-selected callbacks
remain unresolved rather than guessed. Inherited definitions are candidates
only: the full runtime receiver/trait/override graph is not established.
Literal wpdb SQL arguments are classified by leading verb, without exporting
SQL. A read verb is not proof of read-only SQL; composed, commented, CTE
and dynamic statements remain unresolved.

The existing isolated conditional AJAX observer additionally observes
JetEngine's native before-call-handler event after native validation. It
records the selected method's declaring class, source path/blob and body
digest outside the HTTP response, without calling the method itself.
The callable effect review accepts trusted observed_targets receipts as
additional candidate roots only if the exact immutable source blob and
definition match. It does not infer that the method completed or issue a
grant; receipt authenticity, request binding and freshness are the caller's
responsibility. There is no live observer deployment or automatic receipt
acquisition in this change.

In the same two-file native vendor snapshot, lexical review still visits
eight JetEngine and seven JetSmartFilters callables. The additional
unresolved dynamic callback is explicitly recorded. Feeding the real
selected listing_load_more receipt extends the JetEngine review to twelve
callables, with 113 unresolved sites in that expanded scope. These are
review gaps, not 113 defects. The complete vendor dependency tree and
WordPress runtime effects have not been certified.

### Incremental cross-provider dependency expansion

Focused AJAX review now expands its immutable source scope using unresolved
callable names, parent definitions and emitted literal hooks. Candidate files
are located by batched Git search and parsed with the existing inventory
worker/cache. Only the new paths are extracted each round; graph and effect
review are recomputed from the accumulated evidence. Search results are
hints, not proof of a callable definition. Configurable dependency rounds
and file budgets bound the search, and the result records pending search
patterns, added candidates and truncation. Multiline declarations, dynamic
receivers, untracked files and unknown runtime registrations may remain
unresolved. It never certifies complete repository coverage.

The focused CLI accepts --dependency-rounds, --dependency-files and
--observed-callables (trusted local JSON array of selected-callable receipts).
Receipt paths seed the immutable scope, including conditionally registered
callbacks not found by lexical hook search. The exact definition and blob
must match. Review authority, receipt authenticity and runtime context
remain externally established; no execution grant is issued.

The cross-provider regression discovers a four-file chain through a helper,
hook subscriber and write callable while excluding an unrelated file; a
second case verifies budget truncation and a third tests a runtime seed
outside the original lexical scope. The isolated vendor PHP snapshot has
1,647 tracked PHP files. Starting with two files and the previous native
selected-callable receipt, the search added 105, 91 and 32 candidates, then
none on round four. The resulting 230 extracted files had zero extraction
gaps. JetEngine callable reachability grew from 12 to 60 (three unsubscribe
candidates), JetSmartFilters from 7 to 85 (five unresolved SQL effects).
Unresolved call sites also grew as scope expanded. The isolated vendor
source snapshot is not part of the published repository. No vendor code
was executed during this source review, and no production grant or deploy
is implied.

### Receiver type candidates and trait/interface dependencies

Callable discovery also records simple declared parameter class types and
local new-expression assignment candidates. The analyzer follows known
implementations of literal interfaces and simple trait compositions.
Class-local methods retain precedence; unresolved trait adaptations and
multiple candidates remain review gaps. It never treats a lexical type
as an exact runtime receiver. Assignment order, reassignment, factories,
property chains, union/intersection types, interface inheritance and
arbitrary trait adaptations require additional evidence. A declared
interface method is not an implementation proof.

Focused expansion uses the type and composition evidence to search for
additional definition files and literal implementers. Regression tests
cover a typed receiver with multiple implementations, simple trait
effects, unresolved adaptations, and cross-file discovery. In the same
1,647-file isolated vendor snapshot and four-round budget, 245 files
were extracted with no extraction failures, and the graph contained
141 type hints and 19 trait links. No interface links were observed
in this focused sample. JetEngine callable reachability grew from 60
to 62; JetSmartFilters remained at 85. This incremental gain is not
a complete receiver graph; the analysis still needs real runtime
receiver/factory evidence. No new live observation or grant is issued.

### Native runtime stack and receiver evidence

The isolated runtime-stack-observer.php uses the reusable bounded
architecture_runtime_stack.php collector at native listing and filter
hooks. It samples debug_backtrace without arguments, associates the
actual receiver class and request-local object ordinal, and records
only public initialized object-valued property names and their classes
using raw object storage (no getters or property hooks). Adjacent
vendor frames are linked only when no intervening frame was excluded.
No full trace, raw parameter values, scalar property data, SQL, or
absolute source path is exported. No target factory or method is
invoked by the collector. The observer stores fixture-only packets
outside the document root, in the container /tmp directory.

Copy architecture_runtime_stack.php into the isolated WordPress root
as architecture-runtime-stack.php and install runtime-stack-observer.php
only in the isolated MU directory. The existing native diagnostic POST
E2E produces mad4b-runtime-stack-direct.json and
mad4b-runtime-stack-filter.json in the container /tmp. Copy to the
trusted host and provide their JSON array to focused review with
--runtime-stacks. Runtime frame roots are verified against exact
immutable source blobs and definitions. The normalized review includes
sampled adjacent edges, class bindings and property-type relationships;
it keeps these separate from lexical reachability. The host remains
responsible for authenticating receipt origin and request context.
These are samples, not evidence of all factory returns, all invocations
or method completion.

In the isolated native test, five samples per provider established
six JetEngine and ten JetSmartFilters observed callable roots, with
three and eight distinct adjacent edges respectively. Source expansion
from those roots extracted 321 files without extraction gaps and
produced 162 and 305 lexical candidate callables, respectively.
There were 26 candidate effects in the expanded scope; their execution
is not proved by source reachability. Neither PHP Xdebug nor complete
runtime call tracing was available. No production observer, permission
change or automatic read-only certificate is included.

### Native runtime effect observation

The isolated runtime-effect-observer.php starts at the native dispatcher
or selected-provider event. It enables native WordPress SAVEQUERIES in
that fixture request and observes log_query_custom_data after the
driver attempt. Only bounded verb categories, driver-result type and
nearest provider callable/source identity are exported. Raw SQL is
temporarily retained in WordPress's native in-memory query log, not
exported by this collector. A leading read verb is not a read-only
certificate; driver success does not prove a durable commit, and
queries before the observer starts or outside wpdb are not covered.
The hook inventory compares callback registration keys and accepted
argument counts at two points; it reports net additions, removals
and changes, not the entire intervening history.

Copy architecture_runtime_effects.php to the isolated WordPress root
as architecture-runtime-effects.php, alongside the existing runtime
stack helper, and install runtime-effect-observer.php in the isolated
MU directory. The native diagnostic POST E2E yields effect packets
in the container /tmp directory. Pass their trusted JSON array via
--runtime-effects to focused review. The normalizer validates bounded
counts and delta arithmetic and seeds exact source-blob-bound roots.
It correlates nearest observed provider callables with lexical effect
candidates without claiming exact callsite attribution or complete
runtime coverage. Separate request samples are not joined solely by
equal payload digests. The host must authenticate the evidence.

In the isolated request samples, direct loading recorded four read
verbs with result objects, 12 added callback registrations and none
removed; filter rendering recorded seven read verbs with result
objects, 32 added registrations and one removed. Four distinct
operation-scoped provider callable roots were bound across two source
files. No mutation verb was observed in those windows. A separate
runtime-effect-db-readback.php CLI fixture created a temporary table,
inserted, updated, selected, deleted and dropped it, verifying the
updated value and observing two schema verbs, three mutation verbs
and one read verb. No persistent fixture rows were changed by that
test. Redis command attribution, filesystem and external HTTP effect
observation remain open. No production instrumentation or permission
change is included.

### Object-cache counters, Redis service window and HTTP outcomes

Copy architecture_runtime_channels.php to the isolated WordPress root as
architecture-runtime-channels.php alongside the existing stack/effect
helpers. The updated effect fixture observes the actual LiteSpeed object
cache instance's raw numeric counters before and after the native request
window. No getter is invoked, no cache key/value or connection credentials
are exported. Same-instance and source-file fingerprint checks plus
counter conservation reject unsupported/drifting observations. Counter
interpretation is based on the tested LiteSpeed implementation, not a
generic cache contract; other implementations are unresolved. Backend
set attempts are not confirmed writes; delete and flush history are not
available from these counters.

The existing native diagnostic POST test observed 236 and 836 reads,
215 and 808 local hits, 20 and 27 backend hits, one backend miss each,
zero backend set attempts, and one WordPress HTTP GET blocked in each
window. The HTTP monitor counts pre-request events and HTTP API outcome
events separately, not paired network requests; it never records URLs,
headers or bodies. An API error need not indicate network transmission.
The existing focused effect normalization retains bounded validated
channel aggregates without authorizing any operation.

For independent Redis telemetry, collect INFO server commandstats before
and after an isolated test and run architecture_redis_window.py --before
PATH --after PATH. The parser compares run identity and monotonic
counters and aggregates read/write/delete/invalidation/other commands,
including failed/rejected counts. It never resets counters or exports
server identity. Global service counters include other clients, bootstrap,
monitoring and cleanup; they do not certify request attribution or
mutation success. A reset followed by sufficient counter growth may
not be detected. The four-process synthetic cache lifecycle produced
422 read, 89 write and one delete command in the measured service window;
these totals include WordPress bootstrap and are not the counts of the
four target operations.

The runtime-channel-readback.php CLI fixture requires the isolated guard,
a random effect-fixture-<24 hex> key, and seed/verify/delete/absent phases.
These independently verify persistence and cleanup, without global
flush. For its http phase, copy only the fixture TLS public certificate
to /tmp/mad4b-fixture-ca.crt in the isolated container. The fixture
performs a verified TLS read of a local static asset, a short-circuit
response and an external URL blocked by the existing WordPress policy.
No production permission, instrumentation, cache flush or outbound
request is authorized. Full filesystem observation and request-level
Redis command attribution remain open.

### Bounded filesystem snapshots and unified effect review

Copy architecture_filesystem_observation.php to the isolated WordPress
root as architecture-filesystem-observation.php. The existing runtime
effect fixture snapshots the configured uploads and cache roots before
and after the native observation window. The collector compares regular
file content SHA-256, mode and ownership metadata privately; only file
counts and net additions/removals/changes are exported. Missing roots
under readable traversable ancestors are empty; symlinks, unreadable
entries, nonregular files, inconsistent observations and exceeded
budgets produce unresolved scopes, not false clean reports. Limits are
2,000 entries, 2 MiB per file and 32 MiB hashed per scope per endpoint.
This is an isolated trusted-tree snapshot, not a race-proof filesystem
sandbox or complete syscall history. It cannot identify the writer,
observe transient changes reverted between snapshots, or certify absence
of changes outside the configured roots. It does not change files.

The native browser samples had 24 uploads files unchanged at both
endpoints and no files in the configured cache root. The separate
PHP regression creates, modifies (including equal byte length), and
deletes synthetic files in its own random temporary directory, tests
symlink and size-limit handling, and removes its own test artifacts.

The runtime effect normalizer validates scope/count conservation and
adds a unified effect_summary for database, hooks, object cache, HTTP
and filesystem. Evidence is not permission. REVIEW_EFFECTS means
observed candidate effects or net changes merit review;
INSUFFICIENT_EFFECT_COVERAGE means available observations do not
establish all effects. Neither state permits automatic execution,
certifies read-only behavior, or merges service-wide Redis telemetry
into a request. Both native samples report REVIEW_EFFECTS because of
net hook changes. Existing older packets without filesystem evidence
remain accepted with that channel unresolved. No production observer,
live deployment or automatic reconciliation executor is enabled.

### Native owner policy transformation qualification

The existing Platform service-visibility result filter emits an optional
in-process observation of its actual input, output and per-item decisions.
The observer does not rerun the service policy, replay the query, or alter
results. The existing Site Control Plane native-query adapter matches a
single receipt against the exact noncached native WP_Query page and the
final provider sequence. Ordered public post identities remain request
local. Duplicate receipts, unsupported identity types, unbound lifecycle,
or input/output drift cannot qualify the transformation. An internally
inconsistent projection is OWNER_POLICY_MISMATCH; matching projection is
OWNER_POLICY_MATCH. This is a trusted in-process owner contract for the
service-channel policy, not cryptographic attestation of arbitrary hooks.
Other policies and transformation chains remain unsupported.

A normal SSR listing with an exact consumer receipt can emit aggregate
policy state, kind and counts. The existing selector, native page delta,
browser normalization and closure checks are unchanged; a policy receipt
cannot waive a selector violation or certify pagination, final DOM parity,
or the entire result universe. Direct fragments and cumulative AJAX policy
qualification are not yet integrated.

The isolated service-policy-transform-fixture.php loads the actual 098
service-visibility module only for the synthetic service listing and
three explicit fixture modes. It restores the original post-type selector
only for the exact synthetic ID list after pre_get_posts, deliberately
isolating the owner's post-query filtering stage from its normal earlier
query restriction. No live query is changed. Copy 098 into observer/ and
the fixture into the isolated MU directory. Run
test-native-policy-transformation-e2e.mjs with the existing isolated
service manifest and transport tour_only mode.

The clean case renders the eligible property, removes the standalone
ineligible transport, and emits OWNER_POLICY_MATCH with input 2, output 1,
removed 1. The before fault reverses input before the policy; the final
property remains correct but no matching receipt is emitted. The after
fault reinjects the ineligible transport, removes the policy qualification,
and fails selector integrity. These are controlled fixture perturbations,
not observed production defects.

### Ordered owner policies and destination ranking

The native adapter keeps a bounded ordered chain of distinct supported
policy receipts for each execution. Post filters validate boolean
projections against the native WP_Query page. Intermediate and final
sequence drift prevent qualification. The isolated service-policy-chain-
readback.php uses real WordPress query rows and actual service and audience
callbacks with a synthetic provider definition/context.

Destination demand ranking now supplies the scores from the original
sort operation. The observer verifies a stable descending permutation
using destination term taxonomy IDs. The baseline is the earliest
observed provider filter entry, not a raw WP_Term_Query census.
The isolated destination-ranking-policy-readback.php creates three test
terms and two linked tours, verifies stable ties and unchanged membership
with service policy loaded, and removes its own records. This is CLI
integration with a synthetic provider lifecycle. Term policy browser
qualification and pagination certification remain unsupported.

### Destination pre-query include scope evidence

The related-destination and nested-tour ancestor owners emit their actual
allowed IDs, existing include constraint and applied intersection. The
native adapter consumes the receipt once for the same provider object
and next uncached execution. It checks the exact expected intersection
(including the existing empty sentinel), final_query include at execution
start and finish, and returned typed destination term membership.
Duplicate, stale, unknown and changed receipts cannot qualify. The
observation exports only counts, policy and scope state. It does not
certify actual SQL, all result membership, completeness or pagination.
It does not replay owner queries or change their selection rules.
The home pre_get_terms policy remains a separate unqualified path.

The expanded destination-eligibility-chain-readback.php runs actual
JetEngine Terms_Query instances in the isolated environment. Native
ancestor membership and related archive scope pass. A disjoint include
returns zero terms; an injected outside term is detected; an include
change before execution leaves the observation unresolved. The fixture
cleans up only its synthetic records and local test image.

### Native WordPress scope endpoints

The existing home destination pre_get_terms owner emits its actual
include intersection, and the service pre_get_posts owner emits its
actual retained type subsequence. The SCP native WP policy observer
tracks the exact WP_Term_Query or WP_Query instance in a WeakMap and
validates owner projection and membership at get_terms or the_posts.
It discards private decisions at the observed endpoint. Duplicate,
unfinished/reused objects and drift fail qualification. These endpoints
do not prove that no later filter changed the results or that SQL was
executed. Count-only, fields-only, suppressed-filter and direct term
query paths without an observed endpoint are not certified. The native
receipt is independently accessible by exact object; it is not yet
bound to provider, listing, browser, or cumulative AJAX receipts.

The expanded destination fixture exercises the actual home policy
through get_terms; native-wp-post-policy-readback.php exercises the
actual service policy through WP_Query on existing synthetic service
posts. Both cover normal inclusion, legitimate empty results, an
out-of-scope insertion and mutation after the owner decision. The
observer exports counts only. No policy configuration or live data
is changed.

### Native WordPress post scope to listing binding

The native post scope receipt now retains the private endpoint identity
sequence in its request-local WeakMap until the exact native WP_Query
object is consumed by JetEngine's existing posts-query/wp-query hook.
The sequence must match the returned WP_Query posts, and the receipt
can be consumed only once. Existing preflight and execution sequence
checks apply. A later provider transformation leaves provider_binding
unresolved unless the exact sequence is preserved. The listing
consumer requires exact identity parity, not just count equality.
Aggregate SSR scope markers are emitted for the bound service post-type
scope only. The markers do not certify final DOM or change closure.
Native term-query provider binding and browser normalization of scope
markers remain open; no new AJAX or pagination verdict is issued.

The existing native policy browser fixture now includes native-scope
and native-scope-fault. The first preserves the actual pre_get_posts
restriction and renders the eligible property, with a bound scope
receipt. The second replaces the sole eligible result with an
ineligible transport after the provider policy; the marker is absent
and independent selector integrity fails despite the unchanged count.
The other three existing browser scenarios continue to pass.

### Native destination term scope to provider and loop

JetEngine Terms_Query does not expose a native term-query object hook.
At the observed get_terms endpoint, a bounded argument-free stack
sample binds the exact active provider only when global get_terms is
called directly from Terms_Query::_get_items. Count helpers, indirect
calls, unrelated providers, ambiguous and cached executions are not
qualified. The observer never invokes the provider or a second query.
Its typed public destination identities include both term taxonomy ID
and term ID. The provider output and listing consumption must preserve
the exact ordered endpoint sequence to carry the native scope receipt.
The container scope marker is separate from per-item loop binding;
the latter requires the exact loop sequence and public rendered item
identity. Neither marker certifies browser or cumulative AJAX parity.
Direct fragments and transformed term scopes remain unqualified.

The extended isolated destination eligibility readback exercises real
Terms_Query and WP_Term_Query instances, plus actual consumer methods
with a synthetic renderer. Plain, paginated, and legitimate empty
queries bind; the paginated case binds the one returned term rather
than the two-term internal count helper. Reordering after the native
endpoint, after provider entry, at listing consumption, or in the loop
invalidates the corresponding binding. The loop fault preserves the
earlier container receipt but emits zero bound-item markers. No
browser DOM verdict, full SQL verification or pagination certification
is issued. The existing fixture removes its synthetic records and image.

### Local browser policy normalization

The existing browser listing collector now reads the supported post scope,
destination term scope and post-filter transformation markers. Each
receipt requires settled single-page count and identity parity and
complete typed per-item binding. Counts and supported kinds are
validated, and empty, mixed-page, unbound and malformed observations
remain unknown. The independent PHP normalizer repeats the arithmetic
and requires matching diagnostic checks, strips extraneous fields,
and does not certify owner policy correctness or the result universe.
No existing selector, delta or closure requirement is relaxed.

The native policy Chromium test exercises the new verdicts in all five
existing scenarios. For the native-scope evidence packet it uses the
canonical fixture page without query parameters; the isolated fixture
selects this synthetic mode using a test-only header. The normalizer
continues to reject URL query strings. The policy-evidence-readback.php
fixture validates, stores twice, and rejects a deliberately unbound
success claim. Term-scope browser parsing is tested with synthetic DOM
rows; native term rendering in Chromium and cumulative policy evidence
remain open. No live deployment or permission changes are included.

### Cumulative filter policy evidence

The existing JetSmartFilters generation/coverage observer retains bounded
policy receipts from the exact native response before its wrapper is
discarded by append. The response signature and per-item term binding
are included in the existing region comparisons. The policy status is
independent of selector and native-page-delta coverage. Each nonempty
tracked group must cover the pages, preserve a consistent policy set and
have complete typed bindings. Partial, missing, changed or invalid
evidence is unknown; a bound owner mismatch is failed. A previously
observed policy is not silently treated as absent after coverage loss.
Empty coverage is not applicable. The conservative global observation
flag can leave mixed policy/no-policy groups unresolved. Older packets
with no policy observations remain accepted without policy credit.

PHP independently validates each batch and diagnostic status. Recheck
acknowledgement is held on failed/unknown cumulative policy coverage;
the existing conditions remain unchanged. This is not proof of owner
policy correctness, query completeness or a database snapshot.

For the isolated native filter browser test, copy filter-policy-fixture.php
into its MU directory and set MAD4B_FIXTURE_FILTER_POLICY=1. This enables
the existing native service visibility owner only on the synthetic
fixture route and matching filter POST. The regular posts in this test
are not service objects; the owner preserves them. Three response batches
(2,2,1) qualify and the seven-request replace/append/empty/reset sequence
passes. Removing a bound marker invalidates coverage. The existing
readback.php accepts an optional third argument 'policy' to validate
and persist the covered/empty packets and reject missing and mismatched
middle-batch evidence. Real term rendering and direct load-more policy
coverage are not established by this test.

### Direct load-more policy coverage

The direct fragment consumer emits bounded post-policy and post-scope
receipts only with the existing exact semantic loop binding. The direct
transport observer retains initial and subsequent page receipts, compares
fragment attributes with the actual response and DOM, and requires a
consistent policy set across the covered traversal. PHP independently
validates receipt arithmetic and compares per-page result count sequences
against observed listing batches. Missing policy, partial traversal or
unbound evidence is unknown; stale response or qualified owner mismatch
fails. Recheck closure retains all previous requirements and holds on an
observed direct policy failure or unresolved verdict. No new request
permission or certification of owner correctness is introduced.

Use MAD4B_FIXTURE_FILTER_POLICY=1 with the native direct-load-more test
and the isolated filter-policy fixture. Actual ordinary posts exercise
the existing service owner with no removal. Two requests complete a
2+2+1 traversal; a native predicate fault removes the middle policy
receipt without changing transport coverage; replay of the page-two
response on page three fails generation. Post-render marker mutation
invalidates the observation. The optional 'policy' argument to
direct-transport-readback.php tests persistence and rejection of missing,
mismatched and count-divergent receipts. Direct term policy rendering
and service-removal pagination remain unqualified.

### Native term policy browser integration

On the isolated fixture only, install term-policy-browser-fixture.php in
the MU directory and copy seed-term-policy.php into the fixture WordPress
root. With MAD4B_ISOLATED_NATIVE_FIXTURE=1 run the seed once; it creates
eight synthetic destination terms, a local image, a persisted Terms_Query
using the existing home states/cities policy name, a native Elementor
term listing and a page. It writes term-policy-ids.json. Mount that
manifest as MAD4B_FIXTURE_TERM_MANIFEST for the Chromium
test-native-term-policy-e2e.mjs runner. The route admits same-origin
GET/HEAD only. Four isolated contexts test normal (two eligible cities),
outside (one disabled city replaces an eligible city before the native
endpoint), provider (reorder before provider receipt), and loop (reorder
after the receipt). Count and identity parity alone remain insufficient:
the policy verdicts are passed, failed, not_observed and unknown
respectively. The normal browser packet is independently normalized
and persisted twice by term-policy-evidence-readback.php; altered
binding or a contradictory successful verdict is rejected.
The seed remains available for repeat browser tests in the disposable
fixture; it does not modify live data or owner policy configuration.
This qualifies the initial native term listing, not term AJAX traversal,
policy correctness in every site or all destination policy contracts.

### Native policy qualification descriptors

The native adapters share MAD4B_SCP_Native_Policy_Contracts, with the eight
existing versioned contracts mapped to their existing typed projections.
Trusted plugin code can register bounded declarative extensions before
observe_queries freezes the request-local descriptor inventory.
Supported projections are ordered_keep, stable_descending_score,
include_intersection and type_subsequence, with explicit lane and
identity compatibility. Core contracts cannot be overridden, duplicate
registration is refused, and no arbitrary callable or external settings
are interpreted as a verifier. Discovery alone does not register contracts.
The existing exact sequence, lifecycle, privacy and result limits remain.

Newly registered contracts can qualify inside the PHP adapter. Browser
wire v1 remains explicitly limited to its existing identifiers; extensions
do not silently receive browser or cumulative acceptance credit. The
standalone descriptor hermetic test checks registration and wire isolation;
the existing native adapter test additionally qualifies a new versioned
filter with the existing projection engine. The existing service and
destination Chromium fixtures verify unchanged built-in behavior.
Source/runtime discovery-to-descriptor reconciliation and a versioned
extensible browser schema remain separate work.
