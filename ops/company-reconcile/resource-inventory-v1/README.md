# Company resource reconciliation inventory v1 (read-only)

Extends the existing company-start-reconcile completeness policy, not a new
list of company operations. Run `python3 -B live_inventory.py --company
all-royal-egypt` from a reviewed complete source tree on the enrolled host.
Uses existing root-owned SSH inventory, pinned host keys, and the original
Central company/environment registry. Staging only.

Observes registered plugins, post types/taxonomies, Jet definition table
schemas, bounded definition rows and selected option fingerprints, Elementor
registered widgets and template candidate identity, JetEngine/JetSmartFilters/
JetFormBuilder post inventories, WPML languages and translation-policy maps.
No database export or credential values. Raw hashes and counts are discovery,
not semantic reconciliation. Blank/ambiguous keys require provider review.
The original policy's other checks remain NOT_OBSERVED. Fluent Forms is not
JetFormBuilder. No automatic plugin activation, resource write, Job, Grant,
or certificate. The existing CAS provider is not enrolled and its v1 scope
does not admit these resources; qualify separate provider contracts and
original signed remote execution plus independent readback before any apply.

### Staging additive candidate checked on 2026-11-25

The enrolled All Royal Egypt Staging site (49c562d1-8f2f-456f-b454-26816c6ba4cb)
and Tours.dev each returned one JetEngine taxonomy definition for `good-for`.
Tours.dev declared one text field named `excerpt`; Staging declared none.
Both returned zero distinct terms with this meta key in that taxonomy.
The source field descriptor, including its local editor ID, hashed to
`7c1bf65f2d70ff22e0479008140cc3a052635affd236b35a5e18cd648a84f4b9`.
This digest identifies the observed source bytes only. The inventory policy
classifies provider definitions as shareable; no exact tenant inheritance
decision was established by this check. The existing resource CAS manifest
covers tour-rates/rate_title only. No apply or rollback ran.

### Native taxonomy edit request comparison (2026-11-26)

On the enrolled All Royal Egypt staging site, the native JetEngine editor
returned one good-for definition and no meta fields. The Tours.dev editor
returned one excerpt field. An isolated PHP run used the Tours.dev vendor
edit-taxonomy callback twice with the target editor groups and local
taxonomy ID. Appending only the source excerpt descriptor with local field
ID 1 changed only meta_fields. All 38 other request keys matched exactly.
The fixture intercepted set_request and edit_item. It proves request mapping;
database persistence, hooks, target vendor version parity, independent
readback after save and rollback are outside this result.

### Persisted taxonomy field rehearsal (2026-11-26)

A disposable WordPress install and MariaDB 11.8.9 on an internal Docker
network held the single good-for taxonomy row read from All Royal Egypt
staging. Only JetEngine (Tours.dev version 3.8.15.2) was activated. The
native edit endpoint saved the source excerpt descriptor with local editor
ID 1. A fresh WP-CLI process found exactly one field and only meta_fields
differed from the target preimage. A second pass recognized the field and
skipped saving. The native endpoint restored the empty field list; a fresh
read matched every original taxonomy column. The fixture was removed.
This covers database persistence and row restoration in isolation. Site
hooks, target version 3.9.0 and concurrent live writers were not exercised.

### Exact definition and database-schema review

The comparison includes a per-definition additive review bound to source and
target inventory digests, exact definition digests, site identities and policy.
It preserves company-local values and excludes ambiguous matches, missing
parent repeaters and type migrations from additive field candidates.
The database schema review classifies existing provider table observations,
including CCT tables, by table and column identity. It covers column name,
type, nullability and key indicator only. Identical observations do not prove
full schema parity. Defaults, generated expressions, complete indexes,
constraints, engines and ownership still require native provider evidence.
Neither review emits DDL, writes records or authorizes a migration. Table
creation or changes require a qualified provider migration, a protected
backup, exact target preflight and independent post-migration readback.

### Local database structural census

The separate fixed metadata reader discovers all site-prefixed tables and
views via information_schema, using the original local WP-CLI resolver and
profile checks before and after collection. It compares observed column
attributes, hashed defaults, index components, constraints and key usage,
and table engine/collation without reading business rows. Scope conflicts
fail closed; a busy WP-CLI slot defers the entire observation. A deferred or
incomplete result is not a successful snapshot. This is not full DDL parity:
check expressions, generated expressions, triggers, referential actions
and provider ownership still require separate proof. The original pinned
remote resource probe is unchanged. No new remote operation or SQL grant.

The source reference review consumes an existing structural census and exact
Git HEAD. It discovers literal site-prefix table references in tracked plugin
PHP, excludes test/vendor/legacy fixtures, and identifies possible consumers.
References (even unique ones) are not evidence of ownership, activation or
migration authority. Computed table names and untracked third-party plugins
remain unresolved. Target-only tables are preserved.

Native declaration observation complements source references using the existing
local identity reader. Known provider table-name methods are parsed as narrow static PHP declarations,
without executing the accessor or its helper. Whole-file digest drift is
reported independently; a matching declaration is not package or migration
parity. Unsupported syntax remains unresolved. WordPress core table names are also observed.
Plugin activation is recorded for matching loaded declarations, not inferred
from physical presence. These observations do not prove migration readiness,
provider ownership for arbitrary tables, or authorize DDL. The currently
reviewed accessor set is limited; extending it requires source review.

Installed DDL source review is a separate offline filesystem observation. It
scans plugin PHP dynamically, recognizing direct prefix-interpolated CREATE
TABLE literals and uniquely assigned literal table variables. Paths, line
numbers and exact file hashes are retained; arbitrary SQL and PHP are never
executed. Lexical matches may include comments or conditional/historical
branches; they are not ownership, activation, reachability or migration
proof. Computed names, vendor code and excluded/oversized files are not
resolved. No runtime identity is inferred from a supplied filesystem root.

JetEngine storage review uses a fixed local metadata reader and exact reviewed
native source hashes for the CCT and relations naming rules. It reads only
configuration definitions and physical table names, never CCT records or
relation rows. CCT names derive from matching configuration slugs; relation
names derive from local definition IDs or shared default storage. Shared
tables may intentionally serve multiple definitions. Unnamed, legacy or
ambiguous definitions remain unresolved. This observes configuration naming
candidates, not effective runtime storage after arbitrary filters, ownership,
cross-site relation identity or permission to migrate. Custom post meta
storage and additional provider versions require separate qualification.

Unified database resource catalog joins the four existing evidence channels
against the exact structural census digest. It rejects foreign or duplicate
rows and mismatched table sets, distinguishes declaration/configuration
observations from lexical candidates, and flags ambiguous providers or
contradictory physical observations. A missing channel is explicit. Reports
may have different observation times; the join is not a single live snapshot,
ownership verification, migration plan or execution authorization.

Registered JetEngine storage objects provide another observation within the
JetEngine channel. With reviewed source pins, the local reader observes
already registered relation instances and their DB/meta DB objects after
normal runtime filters, without invoking callbacks or instantiating storage.
Local relation IDs are checked against their registry keys. Registered
metadata callback objects are inspected without executing closures. Their
absence in WP-CLI is not proof of absence in every web request. Physical
presence is checked separately; runtime tables outside the earlier census
are reported, not silently added. These observations do not establish
cross-site relation identity, row parity or migration authority.

Company database policy review joins the existing catalog with the original
company preservation policy and a fixed local plugin activation observation.
The live reader checks registered source and target identity; the offline
projection alone does not independently verify the source origin. DDL
component candidates are classified against observed activation; activation
is not proof of ownership or company requirement. Native declaration and
configuration component activation joins are not yet implemented. Unresolved
providers stay unresolved, matching metadata is not complete schema parity,
and no migration, DDL, SQL dispatch or authority is issued.

Structural preimage review compares a census-bound target baseline against
fresh metadata from the existing exact local reader. It distinguishes changed,
appeared, disappeared and unexpected tables from unchanged observations,
including expected absences. A matching observation is not an atomic CAS,
complete DDL or row preimage, and cannot authorize a migration. The metadata
queries do not hold an execution lock or prevent a later concurrent change.
Deferred original readers return an explicit nonauthorizing state.

### Isolated MariaDB recovery lab

The synthetic recovery fixture runs inside a disposable, network-isolated
MariaDB 11.8.9 container with an empty tmpfs data directory and no company
mounts. It checks dump integrity, transactional DML rollback, conditional
revision updates, DDL implicit commit and restore into a separate fixture
schema. Compare ordered fixture rows and selected column metadata hashes.
This does not certify company backups, full schema parity, production
recovery, database-wide atomic CAS or native executor dispatch.

Run from the repository root (requires the local MariaDB image):

```sh
docker run --rm --network none --cpus=1 --memory=768m \
  --tmpfs /var/lib/mysql:rw,size=384m --entrypoint /bin/bash -i \
  mariadb:11.8.9 -s < ops/company-reconcile/resource-inventory-v1/tests/database-recovery-lab.sh
```

Backup evidence consistency review binds a declared backup artifact digest,
company target identity and nonempty table scope to the exact census and
structural preimage review. It rejects absent or changed table preimages,
foreign targets and mismatched artifact digests. The caller must obtain the
artifact digest independently; matching a declared digest is not proof of
backup contents, capture time, database origin, completeness or restore
success. The database identity digest is declared, not independently verified.
No native backup provider, restore authority, dispatch or database CAS is
created by this review. The isolated recovery lab remains separate evidence.

Historical backup review checks a private regular gzip artifact in place,
with bounded stream expansion and stable file descriptor metadata. It binds
its digest and compressed size to the existing historical receipt and exact
company/environment labels. No SQL contents are emitted or imported. This
is an integrity observation, not signed capture provenance, a current target
identity/preimage binding, or independent restore proof. The observed
historical Wayfatours receipt explicitly reports restore_import_success=false.
The existing Redis backup freshness monitor is not a MariaDB backup provider.

Database endpoint consistency review compares a fixed WordPress connection
fingerprint (database name, server hostname, port and version, hashed in SQL)
with the existing Native VPS Operator diagnostic read and independent readback.
The exact query digest, registered site identity, native target container IDs,
and output digest are checked. Matching observations do not prove a unique
server identity, a single connection, signed capture provenance, or restore
success. No raw database names or row contents are returned. A live diagnostic
on Wayfatours Production matched both observations; it did not create a
backup or perform database mutation.

Coolify backup provider observation distinguishes a service database
component from standalone database inventory. It compares the service UUID
with the existing native target observation, requires a unique MariaDB/MySQL
component candidate named db, and checks standalone pagination completeness.
The actual Coolify API observations found MariaDB and Redis components in both
central Staging and Wayfatours Production, with no standalone databases in
the authenticated inventory. This is a cross-snapshot service metadata join,
not an independent container-to-component proof or proof that the standalone
backup API supports a service component. No backup or restore is executed.

The staging schema capture candidate uses the original native host authority,
exact dynamic SQL target and fixed local metadata reader. It accepts one
existing base table from the observed WordPress prefix, captures only its
DDL using mariadb-dump --no-data --skip-triggers, and checks the target,
connection fingerprint and observed table metadata before and after capture.
The result is a private gzip artifact plus a nonauthorizing receipt. No row
backup, trigger coverage, restore test, full schema verification, atomic
CAS or production eligibility is claimed. An incomplete artifact without a
receipt is not a completed capture. This is a source-tree candidate, not an
enrolled MCP operation or deployed native executor upgrade.

The selected-table staging capture was exercised on the central JetEngine
media rights table. The private gzip artifact passed digest verification and
was imported only into an empty, network-isolated, disposable MariaDB
11.8.9 instance. The restored table was empty and its same-options schema
redump had the exact uncompressed digest of the capture. This validates
that specific schema artifact, not the excluded rows, triggers or full
company recovery. The capture receipt and independent lab result remain
separate. Run the restore lab only with the documented disposable tmpfs
container and no company mounts or network.

Staging schema capture v2 accepts 1–32 distinct existing base tables per
bundle, using one fixed schema-only dump and deterministic sorted table
names. The dump's observed CREATE TABLE name set must exactly match the
requested physical scope. Each table's metadata is compared before/after
capture and recorded in the receipt. The restore lab accepts the expected
physical table names and checks the exact restored set and zero rows before
redump. This bound is a per-bundle limit, not a discovery limit. The v2
receipt replaces the singular table field with tables and per-table digests;
historical v1 receipts remain unchanged. Foreign-key dependency closure,
full DDL parity and transactional data backup are not claimed.
Original reader contention returns a nonauthorizing deferred state.

The capture reader now composes the existing endpoint and structural census
probes in a single WP bootstrap per observation while retaining original
exact-container selection, identity validation and before/after profile
proofs. Explicit original-reader contention is retried with adaptive delay
and no fixed attempt count, within the caller-selected reader retry budget
(default 120 seconds; not a hard timeout for an in-flight original read).
Identity and other non-contention errors are not retried. No concurrency
admission, original per-call timeout or scope guard has been removed.
The combined reader captured four central Staging JetEngine tables and an
isolated MariaDB restore yielded an exact schema redump. The new retry
behavior is unit-tested; that live capture preceded the retry addition.

Schema batch planning accounts for every observed table without a total
count ceiling. It packs eligible base tables by a configurable serialized
metadata byte estimate and the existing capture provider's 32-table ceiling.
Oversized or unsupported tables remain explicit pending review resources;
observed cross-batch and external references are reported. The estimate is
not a dump-size measurement, and this plan neither admits workers nor
runs captures. It does not prove dependency closure or capacity admission.
On the live central Staging census a 128 KiB planning budget covered 435
tables in 14 planned bundles. No database mutation or capture was executed.

Batch progress review compares the exact plan batch digest with capture
receipt table digests and the independently checked private gzip artifact.
Partial or changed scope is unassigned; duplicate matching evidence is
explicitly ambiguous. A matching historical observation is not a current
schema recheck, a restore proof, or permission to skip/replay execution.
The existing four-table capture does not match a whole bundle in the
current 435-table plan. All 14 bundles therefore remain pending.
Capacity review records the original global adaptive-concurrency status
without inferring free slots, reserving workers or creating execution
authority. On the live central site effective capacity was one, maximum
two, with elevated load. This is a point-in-time observation, not an
admission decision or a persistent executor.

Table reuse review compares each historical capture receipt's table metadata
digest and physical prefix with a fresh original census. The private artifact
and recorded isolated restore/redump log must agree on the exact uncompressed
schema digest and empty restored tables. Conflicting, changed, missing or
ambiguous evidence is not counted as a reuse candidate. The remaining review
plan is an advisory partition; its snapshot digest refers to the subset,
while the outer report binds the full census. The restore log is unsigned
historical evidence, not an independent new restore or full DDL identity
proof. This does not authorize skipping capture, reserve workers, or
dispatch operations.

Schema review checkpoints are private content-addressed immutable evidence
records. They bind exact plan and progress digests, per-batch state and
evidence digests, and optional prior checkpoint lineage. An unchanged
review records zero changed batches. Checkpoint creation does not claim
leases, verify current schema or authorize replay/skip. The existing private
receipt reader's 64 KiB size limit applies to inputs and checkpoint readback;
larger evidence requires a future chunked format. The original Hub queue's
claim path already includes a global mutex, active lease accounting and
heartbeat; its database backup executor operation is not enrolled in the
reviewed allowlist. No queue or authority is changed.

Chunked review documents retain the original 64 KiB private receipt bound
per file. Canonical JSON for a plan, progress report or review checkpoint
is stored in linked, content-addressed chunks; the root binds document
kind, exact byte length and SHA256. Missing, changed or out-of-order chunks
fail readback. There is no fixed total chunk count, but reconstruction uses
memory proportional to document size. The checkpoint CLI accepts both legacy
private records and chunked roots; --chunked writes a chunked result. The
existing 435-table review was round-tripped and revision 3 had zero changed
batches. The original dynamic registry index was observed unchanged with
six enrolled providers; no database backup provider is enrolled, and no
native operation admission, signing, job or dispatch is created by this work.

Plan-bound capture uses the same batch digest function as schema planning.
The existing staging capture CLI accepts --expected-batch-sha256 and checks
all selected table metadata plus exact registered identity before dump.
A changed preimage rejects the capture before the dump command. The receipt
records both digests and match state. Existing direct capture without a
plan hash remains compatible and does not claim plan binding. This is a
metadata comparison, not atomic CAS, complete DDL parity, queue admission,
or a registered dynamic provider. The existing Original Registry is unchanged.

A direct staging test captured the smallest existing full plan bundle (25
base tables) with an exact planned batch hash, followed by network-isolated
MariaDB restoration and matching same-options schema redump. The progress
review now matches one of 14 original batches; the separate four-table
artifact remains unassigned to a complete bundle. Checkpoint revision 4
records the one changed batch. This is schema-only capture and restore,
not transactional row recovery or automated worker enrollment.

Transactional readiness reviews the current original structural census and
classifies observed base-table engines and declared references without reading
rows. InnoDB candidates are not proof of application dependency closure,
transactional capture authority or live snapshot consistency. The isolated
transaction snapshot lab coordinates two sessions to demonstrate consistent
reads across a concurrent commit, then dumps and restores the committed
fixture in one transaction. It does not simulate DDL during a dump or prove
that a concurrent commit occurred during the dump itself. The live central
review observed 435 InnoDB base-table candidates, no other observed engines.

The isolated dump-concurrency lab waits for a real mariadb-dump metadata
lock on its second fixture table before committing a row update. The restored
dump retains the earlier snapshot. A second run commits an ALTER on a third
fixture table while the dump is still active: an exit code of zero is not
proof of stable structure. Transactional evidence review binds both observed
censuses, declared exact table scope, InnoDB and declared outbound reference
closure, dump status and privately inspected gzip digest. It rejects observed
drift even when dump exit is zero. Equal pre/post metadata cannot prove that
DDL did not occur and revert in between. This is an offline, unsigned review,
not a live data capture provider, an atomic DDL fence or a restore certificate.

Native DDL coordination was exercised in `tests/database-native-ddl-fence-lab.sh`
on disposable MariaDB 11.8.9. A persistent session enters BACKUP STAGE START,
FLUSH and BLOCK_DDL before a separate single-transaction fixture dump. InnoDB
DML commits remain available in this fixture; ALTER TABLE on the selected
schema and a separate schema both time out. A competing BACKUP STAGE START
also times out without releasing the original fence. END and session closure
release it; the protected dump restores the expected data and schema.
The fence is instance-wide, not a company-level lock. No live fence is
acquired by this lab or the existing offline evidence reviewer. Production
qualification must bind instance identity, instance-wide impact and existing
operation authority, keep the same fence session alive across the entire
capture and verification window, fail on session loss or contention, bound
the holding time, and establish cleanup/readback. A successful test does not
prove that the live caller has the required privileges or that other DDL
variants, nontransactional writes or long-running operations are unaffected.

The isolated bounded fence-session controller lab uses a persistent native
MariaDB session with reconnect disabled, a watchdog, bounded dump duration,
pre/post connection-ID checks and explicit release acknowledgment. Separate
fixture cases verify rejection and DDL cleanup after connection loss and
watchdog expiry. The offline fence-session review binds the original observed
DB container identity, a shared instance key, ordered session events and a
hold-time budget. The review neither authorizes nor proves live locking:
caller-declared events remain unsigned, and container identity is an observed
runtime binding, not a durable server identity across replacements. A live
provider still requires original authority, impact assessment, independently
observed session continuity, bounded cleanup and capture/restore provenance.

Transactional backup plan review binds exact selected InnoDB table metadata,
declared outbound dependency closure, observed instance and target identity,
and a proposed hold budget. The descriptor uses the original registry's
non-authorizing resource-candidate interface with operation ID
`database.backup.capture`. Its source digest describes this planning module,
not an installed executor. The existing manifest validator and enrolled
registry remain unchanged. The central 435-table review uses historical
readiness metadata and a fresh native target observation, with a proposed
30-second budget for review only; no actual capture duration is qualified.
Instance-wide impact, live preimage, application dependencies, independently
verified restore and original provider admission are still required. Never
split a single logical data snapshot across independent transactions and
represent those as one consistent backup.

Instance impact review uses a fixed information_schema aggregation through
original native SQL read-only execution, with original scope and endpoint
checks and target identity rechecked after the read. It distinguishes the
selected database, system schemas and other visible schemas without returning
schema names or business rows. Storage estimates are not dump size, duration,
or proof of sufficient space. The central staging observation found 435
InnoDB tables in the target database, no additional target-prefix-external
objects or other visible application schemas, and four system schemas. The
system metadata includes non-InnoDB engines. A live instance-wide backup fence
still requires impact and capacity admission. This review does not alter the
original signed execution contract or enroll an executor.

Backup capacity review binds the exact plan and instance-impact snapshot to
an original adaptive-concurrency observation and a report-filesystem statvfs
observation. It distinguishes effective concurrency from occupied/reserved
worker slots. Optional explicit scenario inputs estimate hold duration from
logical dump bytes, throughput and coordination overhead, and storage from
estimated dump, restore and reserve bytes. The scenario is advisory, not a
measured bound or permission. The actual central observation returned
MEASUREMENT_REQUIRED: no qualified capture-rate, restore-space or duration
measurement is available. Do not derive a live DDL fence time from InnoDB
allocated bytes or assume the report filesystem is the restore destination.
No original capacity setting, worker queue or native registry is changed.

The isolated throughput lab measures single-transaction dump plus gzip,
backup-session window, and restore on two synthetic fixtures (8192 and 32768
rows), with bounded CPU/memory and a tmpfs database. It verifies row digests,
row counts and a secondary index after restore. The benchmark reviewer rejects
incomplete, duplicate or inconsistent measurements and derives conservative
rates for the observed fixtures with clock-resolution allowance. Its explicit
scenario adapter feeds the existing capacity review without treating synthetic
measurements as live throughput or assigning a production hold budget. The
fixture does not represent live table count, IO, contention or data distribution.

The independent restore lab captures only fixed synthetic parent/child
fixtures with a persistent native DDL fence, one transaction and matching
pre/post observations. A separate disposable MariaDB container restores the
exact gzip artifact after source teardown, then compares schema, ordered row
digests, counts and foreign-key metadata. The host review checks distinct
declared container IDs and inspected private artifact bytes against both
logs. It is not a signed production restore certificate or enrolled provider.
The isolated test uses 4096 parent and 8192 child rows; it does not establish
live data capture authority or application-wide dependencies.

Plan-bound transactional evidence review rebuilds the exact proposed plan
from the supplied original target and pre-capture structural observation,
then reuses the capture and fence-session reviewers. The receipt must bind
the plan and instance, all ordered session events must bind that same plan,
and CAPTURE_COMPLETE must bind the exact receipt and artifact. This rejects
cross-plan, cross-instance, changed-scope and changed-artifact evidence.
It is an offline consistency review, not a signature verifier, live capture
provider, independent restore proof or change to original 305/306/312/313
admission. Caller-declared events can still be fabricated consistently;
original independent provenance and native typed execution remain required.

Exact restore scope review binds per-table schema, row count and ordered row
fingerprint declarations to the capture receipt, exact plan, captured artifact
and distinct declared restore instance. It reuses plan-bound capture review,
rejects missing or extra tables and count redistribution, including zero-row
tables, and does not impose a fixed total table count. The optional per-table
mode of the existing independent synthetic fixture lab was exercised on two
fresh disposable containers, restoring 4096 parent and 8192 child rows. Both
per-table schema and row fingerprints matched. This is unsigned consistency
review; it neither verifies source snapshot manifest provenance nor certifies
live restore, original 313 authority or provider enrollment.

Run the end-to-end synthetic acceptance test with
`python3 -B tests/run-database-backup-fixture.py` from this directory.
The runner accepts no arguments, uses the locally resolved MariaDB image ID,
creates separate disposable network-isolated tmpfs instances, passes the same
captured lab source bytes to both phases, and persists private evidence under
/var/tmp. It checks the exact artifact and per-table restore manifests and
cleans up the specific fixture containers. It is a lab runner, not a live
provider, not an Original 306 dispatcher and not a signer. The live registry
currently has no database backup operation; its existing generic claimed-job
admission requires WordPress scope and original signed WP-CLI authority.
A separately qualified native database contract and original provider admission
are required rather than repurposing the WordPress lane.

The isolated multi-table CAS lab extends the earlier single-row revision
fixture and the existing WordPress option CAS pattern without changing either
production implementation. Two database sessions race an exact value and
revision preimage; the contender is observed waiting on an InnoDB row lock
and then rejects the stale preimage after the first transaction commits.
The fixture checks rollback after a later table mismatch and after an actual
child CHECK constraint violation, replay rejection, exact fresh postimage,
and preservation of unselected rows. The stored procedure is a fixed
synthetic fixture, not a generic SQL executor, not a live CAS provider, and
not a substitute for original signed admission or tenant ownership policy.
DDL is not transactional under this pattern; the earlier recovery lab covers
implicit DDL commits separately.

Pricing option namespace review accepts only metadata for one observed native
prefixed separate-storage page. It maps every existing physical option by
its suffix, including keys outside the runtime definition, and does not
materialize missing defaults. It distinguishes raw field names, prepared
array keys and persisted options. A destination registration, destination
key or unexpected source group key requires conflict review. This is a
read-only mapping, not a value snapshot, proof of consumer migration, or
permission to rename or copy options. The existing JetEngine save handlers
and authorization remain unchanged. Other storage modes are intentionally
outside this migration review until separately observed.

The isolated pricing option namespace fixture uses two synthetic InnoDB
 tables to exercise a physical option-name and page-slug transaction. It
 preserves raw bytes (including serialized repeaters, false, zero, empty and
 opaque bytes), option IDs, autoload flags and unregistered legacy keys;
 rejects destination collisions and same-length preimage drift; checks
 rollback after a late SQL exception and a fixed reverse readback. It runs
 only in a disposable empty tmpfs database, with no live connection. It does
 not prove concurrent namespace fencing, JetEngine native save or cache
 lifecycle, consumer compatibility, or authorized live migration.

The vendor slug-migration hermetic contract in
`tests/pricing-vendor-slug-migration-hermetic.php` loads the trusted installed
JetEngine edit-options-page endpoint with synthetic controller and option
stubs only. At unchanged separate-with-prefix storage type, the endpoint
reports a successful definition edit but does not read or migrate old
option values, even when update_and_delete is requested. The endpoint's
original manage_options permission callback remains intact. Run against
both installed vendor files in the isolated PHP build environment. This
qualifies the observed code branch, not actual persistence or native save,
and does not authorize a live slug change.

The native cache lifecycle fixture in `tests/pricing-native-cache-lifecycle-hermetic.php`
loads the installed WordPress option/cache implementation and JetEngine DB
reader against synthetic rows. Following a simulated committed rename,
old autoloaded and individual options, negative destination cache entries,
and JetEngine post_types query cache remain stale. Targeted invalidation of
both option namespaces, alloptions, notoptions and the vendor query cache
restores the expected reads. Registered page factories must additionally
be verified in a fresh request; this fixture does not exercise their
reconstruction, Redis drop-ins, cross-process race fencing, page caches,
actual SQL migration or live authorization. No production cache flush is
performed. The original vendor files remain unchanged.

`tests/pricing-native-factory-rebuild-hermetic.php` exercises the installed
JetEngine factory, meta-field parent and sanitizer in fresh isolated PHP
processes for the legacy and neutral identities and an ambiguous registry.
The component selling-basis registration now uses the shared stored-page
resolver when available, since a factory is not yet registered while its
raw-field filters run. Legacy standalone registration remains compatible.
The fixture checks eight dynamically added fields, native prefix resolution,
zero and repeater readback, partial update keys and updated hooks with
synthetic option stubs. It does not qualify HTTP save authorization, all
runtime providers, physical option migration, persistent cache, or the
remaining legacy selling/booking readers. No vendor code or live data changes.

The isolated concurrency fixture uses the relevant vendor definition columns
(including the absence of a unique slug index) and a unique option-name
index. A persistent repeatable-read transaction locks the old and new option
ranges and scans the synthetic definitions with FOR UPDATE. Independent
sessions observe lock timeouts for source updates and source/destination or
definition inserts. After commit, a stale writer can recreate an old option,
and a duplicate definition slug can be inserted. The demonstrated transaction
fence is not an application request fence. A live migration requires separate
qualification of writer quiescence, fresh request registration, persistent cache
readback, exact scope and the original execution authority. This fixture has
no live database, no arbitrary identifiers and no production write path.

The native maintenance lease contract fixture
`tests/pricing-native-maintenance-lease-hermetic.php` combines the original
SCP lease, original lifecycle projector and installed JetEngine factory.
Competing maintenance acquisition is refused, refresh and release are
verified, but an ordinary vendor option update still succeeds while the
maintenance lease is held. Reuse the existing lease for maintenance-worker
serialization, not as evidence of drained application writers. The original
lifecycle leaves the migration dependent on independently verified writer
quiescence. The fixture is synthetic, not a claim of HTTP, WP-CLI, cron or
host SQL writer coverage. No new lock, lease acquisition on live sites,
permission changes or alternate mutation channel is introduced.

`pricing-writer-inventory.php` is an explicitly invoked read-only WordPress CLI
inventory, not a registered remote write ability. It discovers the existing
pricing definition and registered factory, actual REST mutation route methods,
REST-exposed field names, context-specific admin save registration, cron and
object-cache configuration, and the original maintenance preflight summary.
No setting values or lease tokens are emitted. Absence of REST-exposed fields
or an admin callback in CLI context does not establish writer exclusion.
HTTP requests, CLI, cron, central execution and direct database writers require
independent quiescence proof. The inventory never authorizes or performs a
migration and does not acquire a maintenance lease.

The shared `database_backup_execution.py` component executes capture into an
exclusive private artifact and independently verifies gzip integrity before
restore. The restore adapter consumes the very same opened descriptor, not
an unchecked path; changes during restore are rejected. The fixed synthetic
runner uses the shared component and stores `backup.sql.gz` in its private
report directory. Existing historical reports are not renamed. The private
artifact transfer does not itself validate the original execution authority,
choose a live target, create a job, or certify an Original313 receipt.

`database_backup_target.py` reuses the central company registry, original
native operator, local WordPress runtime and fixed SQL endpoint probe to
resolve a staging backup target without row capture. It discovers the physical
table names from the effective WordPress prefix, rechecks original scope and
container identity, and returns the existing transactional review plan. The
WordPress connection is the endpoint cross-check, not a separate static
configuration file; the original SQL operator currently selects the database
from the resolved MariaDB runtime environment. Endpoint mismatch is rejected.
No credentials are returned. The new execution-plan envelope binds endpoint
and physical table scope digests and must be rebuilt from original readers
before a future dispatch. No live backup, fence, grant or worker enrollment.

The backup resolver now selects the schema from the effective WordPress
connection fingerprint inside the already-qualified database container,
instead of assuming the container's default MARIADB_DATABASE. The fixed
metadata probe returns only the endpoint digest and rejects no-match or
ambiguous selection; it does not export connection credentials. The
synthetic MariaDB test covers default/nondefault schemas and unknown
endpoints. Existing general SQL execution is unchanged.

For external hosting, database_remote_endpoint.py uses the same fixed
WordPress metadata probe via the original pinned SSH/WP-CLI reader. It
does not construct a fake Docker identity or dispatch a backup. Only
currently admitted staging read scopes are accepted; remote database
execution, independent SQL endpoint verification and production reader
qualification remain separate. No remote policy is changed by this code.

### Unified remote database metadata policy

The original router source candidate now exposes the typed
`database.schema.inventory.read` operation for both staging and production.
Transport selection follows the registered capabilities, ordered preferences,
and original authority of the exact company/environment; the environment
name does not select Cross-SSH or pinned WP-CLI. Both use the same embedded,
source-derived WordPress metadata probe and bounded response reader.
The previous direct staging-only database reader is replaced by the typed
router consumer. Neither an existing scalar WordPress read nor a resource
inventory permission is substituted for the database operation. The policy
uses the same operation and probe digest in each admitted target; the
original scope and allowlist remain authoritative. No fallback occurs
after dispatch. The source candidate and reproducible single-file package
do not install or modify any live policy, credentials or grants. Remote
backup execution and independent database verification remain unimplemented.

`database_inventory.py` now selects the original local WP-CLI metadata
reader or the typed remote router based on exact registered host/runtime
capabilities. It exposes the same metadata-only observation contract for
Staging and Production, rechecks the local scope and binding after reading,
and never falls back after a failed read. Local WordPress metadata is not
independent native SQL proof or backup authority. The release readiness
review now includes the existing local native registry rather than treating
local companies as missing remote router registrations. The original
remote router still requires source publication and per-target admission.

### Native WordPress receipt serialization and persistent cache acceptance

The test-only `tests/run-database-wordpress-receipt-fixture.sh` copies
WordPress core without live configuration or wp-content, then starts
disposable network-none MariaDB and Redis instances with Unix sockets.
It reuses the existing CI Redis drop-in in a disposable copy and runs
four separate PHP processes (seed, commit, reconcile, readback).
The fixture uses native WordPress option creation/serialization and
a dedicated non-reconnecting mysqli transaction with exact byte preimages.
It verifies rollback after late failure, commits the job/pending/finish
rows, deliberately leaves persistent cached old values and missing
receipt behind, then reconciles the already-committed exact receipt
without replaying a write and invalidates the targeted options plus
alloptions/notoptions. A fresh process checks database bytes and native
get_option results and preservation of the claim/unrelated option.
Each phase requires an exact completion marker because WordPress can
exit through an HTML error page with status zero. The initial fixture
bootstrap needed siteurl/home and normal non-installing cache behavior;
the final four-phase run passed 24 checks.

This is a fixture, not a production transaction adapter. It does not
test a production cache drop-in, concurrent stale-cache repopulation,
cache outage, revoked live authority or a live Central receipt.

### Concurrent stale cache publication and outage acceptance

The fixture now loads the original Broker class and the source-only
`MAD4B_Original313_Database_Receipt_Readback_V1` candidate. The latter
observes four exact option row byte digests in one SQL statement, without
option caches, unserialization, routes, writes, or authority. The typed
pending/finish namespaces are proposed, not enrolled. Its observation
does not certify a writer topology, live claim, or receipt.

A real WordPress `pre_cache_alloptions` hook pauses a reader after loading
the old autoload snapshot and before cache publication. Another process
commits and invalidates the cache. The paused reader then publishes its
old snapshot, and a fresh request observes stale job state, while the
raw storage reader observes all four exact committed rows. A separate
repair process clears the cache again and a fresh process verifies
native readback. Finally the fixture stops only its isolated Redis
container after another PHP process has booted, and verifies that
get_option fails while the raw reader still succeeds. This does not
prove bootstrap during a cache outage or behavior of a production drop-in.
Cache invalidation is not an authorization or concurrency barrier; the
future finalizer must use writer-verified storage state for its decisions.

### Writer-bound receipt storage readback

The source-only receipt reader now reuses the existing SCP database topology
and transaction guard. It requires a fresh original topology observation and
no caller-owned transaction, includes connection ID, database name, server
hostname/port, read-only flag and autocommit in the exact receipt SELECT,
and checks the same writer and absence of an external transaction afterward.
A left join sentinel keeps session identity observable even when all four
receipt rows are absent. Only digests are returned. The original topology
check is not evidence of separately authorized Central admission or a
globally verified primary in a multi-writer deployment. No new router
certification or authorization is introduced.

The extended isolated WordPress/MariaDB/Redis fixture passed 46 checks in
eight PHP phases: actual read-only server flag, active caller transaction
preservation, non-autocommit denial, empty receipt scope, injected
statement connection-identity mismatch, and existing stale-cache/outage
checks. The mismatch is a test query filter, not an actual replica routing
event. The first run expected only one denial code for non-autocommit;
the final test recognizes the original transaction guard's earlier denial
as well. Production enrollment, live topology acceptance and the typed
Central transaction finalizer remain pending.

### Original native provider coverage and incremental review

Add `--provider-review` to the existing `live_inventory.py` command. It queries
Central's existing Company Repair Capability Discovery for every check in the
original completeness policy and joins the result to the exact inventory scope.
No second provider registry or operation-name inference. The fleet mode shares
one Central discovery observation across its individually bound reports.
A previous report can be used to re-evaluate only affected checks, including
changes in provider capability fingerprints and dependent checks, even when
resource counts are unchanged. An absent or ambiguous declaration is explicit;
no candidate is treated as exact resource resolution, target preflight, grant,
execution or independent certification. This review does not change existing
repair jobs, router admission or provider enrollment.
