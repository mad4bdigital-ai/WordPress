# MAD4B Cache Lifecycle — 1.0.6 review candidate

- Recover the original private-context rules from two matching installed sources (SHA-256 32e2c50189b52a66e6a53aafa5026f3e874b8879196d783bdb29e23a459e967a).
- Preserve live additive JetEngine relation dependency discovery, bounded Cron verification, and targeted rate-parent invalidation.
- Single release identity across plugin header, provider manifest, status and HTTP header. Existing configuration migration version 1.1.0 and option keys remain unchanged.
- Refuse to overwrite existing private rules when the bundled policy file is missing or malformed.

No live activation, cache purge, or provider certification is authorized by this candidate.

## 1.0.7 review candidate

Cross-plugin integration identified missing actual Country and Nationality cookie names. Classify those at origin and in the bundled LiteSpeed policy. Align the bundled query rules with origin WCML and travel-date context. Policy migration version 1.1.1; deployment and server-specific cache key verification still required.


## Integration source reconciliation — 2026-11-26

- Reconcile the reviewed 1.0.7 candidate while retaining the bounded, read-only Cron verification and purge_reissued=false behavior. The verifier checks at most three routes, uses a three-second request timeout and a twelve-second wall budget; it never schedules a second purge.
- Keep plugin header, runtime constant, provider manifest, status and response header on one version identity. Private-context policy migration is 1.1.1 and refuses a missing, linked or malformed policy file.
- Cover the actual Country and Traveller Nationality preference cookies at both origin and LiteSpeed, plus WCML and travel-date query context. Analytics query parameters remain public.
- JetEngine relation impact is a positive-only preview over known public relation edges. It reads active relations, aggregates duplicate definitions, caps relation discovery at 200, relation rows at 100 and property traversal at 40. Missing providers, invalid definitions, exceptions and overflow remain unproven; no negative dependency is certified.
- The historical booking-cache fixture calls a superseded Form6 booking_form API not present in the current integration source. It is deliberately not imported. The focused cache-personalization contract tests the current switcher constants and cache policy without downgrading the booking integration.

Qualification is source-only in an isolated PHP 8.5 container. No live activation, .htaccess mutation, cache purge, pricing mutation, booking mutation or provider certification is performed by this reconciliation.

## 1.0.8 route ledger transaction boundary

Enqueue and verification acknowledgement use the same existing option-ledger transaction owner. Both refuse an already active caller transaction, disabled autocommit, unobservable connection state, invalid stored ledger, failed write, failed commit or detected connection replacement. Only the original owned transaction may be rolled back. Object-cache deletion and the original one-time URL purge occur outside a successfully observed commit. Stale acknowledgements do not rotate or purge routes. Cron remains read-only with respect to purge dispatch.

The fault-injection test covers both consumers using the real runtime classes and a database double; it does not certify automatic wpdb reconnect races during a statement, ambiguous commit recovery, actual LiteSpeed delivery, durable retry of a rejected enqueue, or cache availability. A rejected enqueue is not a persisted outbox event. The existing shutdown accumulator is request-local. Durable postcommit delivery and commercial provider admission remain separate. No live setting or cache changed.

## 1.0.9 persistent first-delivery evidence

The existing route ledger now includes delivery_state READY on newly committed
revisions only. A revision-scoped transaction changes READY to ENTERED before
the original LiteSpeed action is invoked. The same token and revision guard
the completion observation. HOOK_RETURNED means the action returned, not a
provider receipt; UNCERTAIN or ENTERED means the outcome needs observation.
Neither is automatically redelivered. Legacy pending rows lack entry evidence
and are not automatically replayed. The existing five-minute hook runs a
bounded first-delivery scan (three routes) before its unchanged HTTP verification
budget; the immediate enqueue path attempts up to twelve first deliveries.
READY rows remain outside verification until entered. Delivery and verification
read the original stored ledger, not a potentially stale options cache.
The enqueue return denotes persisted URLs, not completed provider delivery.
The new states appear in the existing status snapshot (which uses get_option).

Tests cover absent provider, initial delivery recovery, exception, lost completion,
reentrant claim, superseded revision, bounded backlog and legacy rows. This is
not exactly-once provider delivery or an atomic outbox for external commercial
mutations: a crash after ENTERED but before the action is conservatively
ambiguous, as is provider shutdown or response loss. No automatic retry of an
ambiguous native effect is claimed. A source mutation and this route enqueue
are not yet committed atomically. Native provider receipts, outage/concurrent
repopulation tests, real WordPress/MariaDB transaction qualification for this
runtime, and wpdb reconnect races remain open. No live installation, cache purge,
authority change or commercial write performed.

### Real database and persistent-cache acceptance

The original isolated process runner now supports route-delivery mode. Nine
fresh PHP processes passed 43 assertions against the unchanged 1.0.9 runtime
with real WordPress, MariaDB and the existing CI Redis options drop-in. A
missing provider leaves a READY revision persisted. A deliberately stale Redis
ledger does not hide it from recovery. The test callback observes ENTERED
outside the database transaction; completed and uncertain attempts are not
replayed, and a new revision can be delivered independently. Final native
option reads and raw database bytes agree, and an existing caller transaction
remains intact. The fixture's initial installation flag and a phase name
collision with the previous outage test were corrected before the successful
run. No production runtime changes were needed in this batch.

The callback is synthetic, not LiteSpeed or an independent provider receipt.
Redis socket outage, simultaneous processes, ambiguous COMMIT, commercial
atomic enqueue, and actual tenant dependency delivery are not qualified by
this sequential fixture. No live install, cache purge or commercial write.

## 1.0.10 shared route intent construction and atomic fixture

The existing enqueue path now uses build_route_intents() to construct its
route rows without persistence or delivery. It is not an authority, mutation
or generic SQL interface. The existing isolated process runner adds atomic-route
mode: 44 checks across nine PHP processes, using the original ledger and
runtime recovery, with a fixed synthetic serialized metadata row and
fixture-only transaction SQL. Independent connections verify that the typed
data and READY intent commit together or roll back together. Simulated exit
before delivery leaves both persisted; the original runtime recovers the
intent despite a stale Redis view. Inverse exchange creates a distinct
revision and restores the exact bytes. The existing 43-check real route
delivery fixture and 93 source/behavior checks also passed.

The production enqueue still owns its separate transaction. The fixture is
not a production commercial outbox implementation, and no caller-transaction
write interface or new commercial provider was introduced. The existing
Control Plane transaction guard must be integrated with an independently
qualified owner operation, including physical storage topology, exact
scope and transaction ownership, cache effects, and receipt verification.
The callback is synthetic, not LiteSpeed. Ambiguous commit, concurrent
claims and actual tenant dependency coverage remain open. No live data,
authority, cache configuration or installation changed.

### Original transaction ownership acceptance

The atomic-route fixture now uses the actual Control Plane schema, topology
and database transaction guard for begin, observation, commit and rollback.
All 59 real-engine checks passed. The guard retains the original writer
topology and connection fingerprint internally, rejects altered lease
topology/fingerprint, and exposes a non-authorizing observation of the active
owned transaction without returning its token. Existing guard and topology
hermetic suites also passed. The fixture separately checks that the synthetic
WordPress postmeta and options tables are InnoDB; the governance guard's
storage scope remains the existing outbox table, not a new certified
commercial storage scope. The fixture SQL is not a deployed writer.
No operation manifest, authority policy, approval, runtime provider admission
or live data was changed. A production owner operation still needs exact
commercial scope and physical table qualification, atomic intent persistence
through its admitted transaction, independent receipts, and actual provider
delivery. No live release is claimed.

### Native typed storage observation

The original SCP schema now observes the two native WordPress tables needed
for typed metadata and the route ledger. Names derive from the current
wpdb properties and prefix; InnoDB, required column types, single primary
keys, a usable post_id lookup and full unique option_name lookup are
observed, with a same-writer topology check and deterministic digest.
No native table is added to the governance DDL registry. The disposable
schema fixture passed 17 checks, including rejection of MyISAM, missing
post lookup, nonunique option identity and narrow meta_value storage.
The existing atomic-route fixture passed 65 checks, binding its original
guard lease to the observed writer and checking the native storage digest
again before commit. This observation is not an enrolled write capability,
a complete physical schema certification or proof of locked metadata against
all concurrent DDL. The production commercial executor, precise resource
scope, cache effects and independent signed receipt remain pending. No
live database, authority, cache or installation was changed.

## 1.0.19 Page Dependency Cache ownership observation

The existing cache lifecycle status now reports whether the loaded Page Dependency
Cache class belongs to the ordinary plugin, the known MU file, or another source.
It separately reports source byte equality and presence of the legacy file, not
runtime equivalence or a retirement grant. The isolated regression boots the full
ordinary plugin in both native-only and legacy-first modes and compares callback,
priority and accepted-argument registration contracts. It does not prove equal
ordering among unrelated callbacks at the same priority in a real WordPress request,
provider availability, existing scheduled events, stored index compatibility or
frontend invalidation behavior. Keep the existing MU implementation and historical
non-installable snapshots until real site-level migration verification. No implicit
activation, cache purge, policy changes or automatic deletion is introduced.

## 1.0.27 site-neutral origin selection

The local WordPress option `mad4b_cache_origin_provider_v1` accepts `auto` (default), `path_generation` (FastCGI generation coordinator), or `native_litespeed_web` (native LiteSpeed deferred URL delivery). Every installation supports both adapter choices regardless of company or environment. Auto preserves the existing socket-first precedence. Explicit selection of an unavailable adapter holds rather than dispatching a purge to another provider. Status reports supported and observed available adapters separately from selection; neither selection nor durable enqueue verifies a fresh response. No server software installation or live settings change is implied. The separate public CSS renderer still needs its provider-specific release integration qualified.

## 1.0.28 renderer origin CAS

Renderer requests compare the previously observed route revision inside the native ledger transaction before creating a deferred origin intent. Active or unknown delivery states cannot be overwritten by this renderer-only operation. Concurrent stale requests fail without issuing a provider hook; general content invalidation retains its existing semantics. Live provider behavior still requires independent qualification.

## 1.0.29 durable renderer identity

The renderer persists its proposed revision and predecessor before calling the native CAS. Exact retries return the existing authoritative route without replacing its delivery state. A superseded or missing accepted revision holds; a new operation cannot adopt an unrelated active intent. General invalidation semantics are unchanged.

## 1.0.30 native browser policy provider

The original browser HTML policy is available from Cache Lifecycle when no legacy owner is loaded. Its existing site, market, cookie, canonical route and public response eligibility checks remain unchanged. Provider availability alone never authorizes a public cache response.

Published content scoped-cache provider 1.1.2 requires the original query governor before enabling scoped generations. Without that runtime, the provider is discoverable but does not suppress global invalidation. Scope queue entries are not silently dropped; a failed epoch write retains native global fallback.

Pricing Cache Inheritance 1.1.1 reuses the original reviewed definition-only memoization owner, never quote amounts or eligibility. Settings save requires confirmed local storage. Existing MU installations keep their owner. The original host invalidation signal is not proof of delivery on a new host.

## 1.0.31 native public cookie contract

Preserves the byte-exact original Central cookie contract (SHA-256 `adc7c270971c7065b0c4e20c756c8ec9bfe0f93aedc0752d018cfb65c467aad5`). Existing MU ownership is preserved. Site-local policy remains required for nonempty cookies; no policy file is created, copied, or activated. This does not certify shared cache admission, market isolation, or host edge caching. The isolated native and legacy fixtures verify original allow/deny semantics.

## 1.0.32 market canary inspection

Canary is a local staging WP-CLI read-only policy preview, not cache admission. The original public market-header denial is unchanged. The inspection reports candidate eligibility with `cache=false`, `ttl=0`; the ordinary Governor still denies all shared reads/writes in canary. Neither web requests nor fragments receive a canary authorization. No local option changes or live provider certification are implied.

## 1.0.33 LiteSpeed guest negotiation failure handling

A native final-buffer filter at priority 9 recognizes the exact reviewed Guest
Vary script and its native wrapper (the original script SHA-256 is
`64e6b3cd4edac55bde3670cd4f124b27269c3c7201b8f9902853e7d0b24c7b22`).
The single change adds a rejection handler with a fixed console warning.
Original POST, response parsing, cookies, session storage, reload decisions,
and native cache policy are preserved. Unknown or duplicate script markup
is left unchanged. No provider files, network permissions, synthetic live
negotiation responses or cache settings are changed. Existing cached HTML
requires separate targeted invalidation and live acceptance.


## 1.0.34 Native Query Builder mutation observation

Successful update/delete events coalesce into the existing authoritative
registry observer at request shutdown. The existing Governor update owner
also supplies the conservative deletion generation fence if absent. The
periodic observer, selective epoch plan, route CAS and independent readback
remain unchanged. Events never certify coverage or dispatch a second purge.
An unproven registry, first baseline, or context switch remains subject to
the existing cron recovery and fail-closed observation rules.


## 1.0.35 Confirmed JetEngine Query Registry Completeness

The observer reads the native JetEngine Query Builder provider with
`status=query` and `from_cache=false`, verifies its exact scoped count
before and after, and preserves the existing CAS ledger. Only a verified
empty registry can record the deletion of the final query; inconsistent
counts and unavailable providers remain unknown. The existing native REST
DELETE endpoint is observed without changing the JetEngine plugin, callback,
return value, permissions or HTTP response. A successful provider response
queues a read, not proof of a deletion. The existing Governor's safety
generation is bumped only after a verified persisted removal. Cron remains
an independent recovery path. No live deployment is implied.

## 1.0.37 Adaptive HTTP verification

The existing verifier selects all due route revisions in fair order; actual execution is constrained by the observed execution window rather than a fixed route count. Cron reserves capacity for subsequent business hooks, using remaining PHP and Cron lock time. Explicit WP-CLI drain supports `--budget-seconds` and uses observed successful request latency and per-route retry history. Routes that cannot receive an adequate timeout are deferred unchanged. No purge is reissued; the existing revision-bound ledger acknowledgement remains authoritative. This is source behavior, not proof of live cache freshness or site performance.
