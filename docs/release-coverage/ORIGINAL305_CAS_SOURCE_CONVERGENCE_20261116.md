# Original305 / CAS source-only reconciliation — 2026-11-16

Parent source: `integration/pr814-821-source-converged-20261115`,
base `57746e6270f68308418cf84ba70a8421a430398e`.
Legacy reference: `fix/company-cas-original305-intent-20261112`.

## Scope

Ported only **additive** dynamic CAS provider handler, independent reader,
finalizer, upgrade *planner*, provider schema/manifest and isolated tests.
Kept the **newer** shared `registry.py`, `worker_adapter.py`, and
Original313 PHP verifier, avoiding a downgrade to the old branch.
The canonical preclaim source was already identical to the old branch.

The historical WordPress MU-plugin, pinned broker public key, legacy
plugin-path duplicates, signed provenance reports, provider index edits,
worker activation and live code were **not** imported. Importing a disabled
provider manifest is not enrolling an operation.

## Safety boundary

- Only `tour-rates.rate_title` is admitted in this source candidate;
  commercial pricing remains disabled.
- Source preview still excludes `company.resource.cas.apply`.
- The Original305, Host312 and Original313 signed approval chain remains
  mandatory and independent of passing local tests.
- As independently observed on 2026-11-16, Host Provider V8 was registered
  but signed readiness, owner approval, Host312 proof, and Original313 receipt
  were all absent. The central gate was `P0_BLOCKED`.
- This commit authorizes **no production deploy, signing, key change, or
  automatic provider activation**.

## Further work

Reconcile the legacy WordPress runtime and older provenance tests against
current canonical PHP ownership; re-evaluate fingerprints and obtain genuine
original signed proof before any runtime activation. Do not restore obsolete
autoload paths just to make legacy source tests pass.

## 2026-11-26 typed storage lab extension

The existing disposable MariaDB 11.8.9 multi-table lab now also exercises a fixed
synthetic WordPress-shaped postmeta row containing a PHP serialized scalar
map. It compares raw bytes (not collation-equivalent text), verifies a single
row under an indexed locking read, checks exact postimage using another
connection, and qualifies inverse comparison and restoration in the fixture.
A competing transaction waits for the row lock and rejects the stale preimage.
Duplicate metadata, trailing bytes, late SQL failure, replay and stale rollback
are rejected; unrelated rows remain unchanged. All 34 assertions passed
(15 existing, 19 typed). The fixed test data and procedure are not a runtime
executor and accept no live scope or caller-supplied values. This does not prove
WordPress hooks, caches, actual tenant table/index/engine topology, concurrent
insert behavior across the full commercial scope, original signed execution,
or independent Original313 receipts. No runtime provider, manifest, authority
or live data changed. The typed commercial provider and actual 104-row repair
remain unqualified.

## 2026-11-26 WordPress typed metadata acceptance

Extended the existing Original305 real WordPress/MariaDB fixture with 20
synthetic typed metadata assertions; all 41 total checks passed. It exercises
native serialization, previous-value comparison, cache invalidation, the
typed and legacy serialized hook payloads and their order. Native pre-update
hooks fire even when the stale previous value fails the SQL comparison. A
physical binary comparison changes storage without firing WordPress hooks or
invalidating the warmed metadata cache. A committed physical update stays
stale through the native read until postcommit cache invalidation; rollback
restores the exact original bytes. These observations are deliberately not a
runtime adapter or a recommendation to dispatch artificial hooks. A future
admitted owner operation must qualify its commit boundary, native hook side
effects, cache consistency, dependency refresh, independent readback and
rollback, with the existing authority chain. The fixture uses isolated core,
synthetic records, an in-process WordPress cache and disposable MariaDB. Redis,
cross-request cache races, actual tenant plugins and original signed receipts
remain untested. No live provider, authorization or tenant data changed.

## 2026-11-26 typed metadata persistent-cache fixture

The existing Redis process runner has an additional typed-meta mode using
only canonical WordPress core and the existing CI test drop-in, adapted to
persist post_meta in a disposable Redis instance. Eight fresh PHP processes
passed 31 checks: warm old data, exact physical commit, stale persistent
readback, targeted native cache deletion, independent warm corrected
readback, inverse physical exchange and independent rollback readback.
An unrelated post's cache remains warm across all phases. JetEngine and
LiteSpeed vendor source are absent from this Git checkout, so neither the
native LiteSpeed drop-in nor actual dependency delivery was tested by this
mode. No production drop-in or cache setting changed.

Existing cache transactional outbox and delivery fixtures are experiments,
not enrolled runtime operations. Cache Lifecycle queue_urls currently begins
its own transaction without checking for an existing transaction and does
not check COMMIT success before URL purge. That boundary needs remediation
before calling it from a commercial postcommit owner. Durable delivery,
outage recovery, concurrent repopulation, actual dependency coverage and
Original313 certification remain separate. No provider or live data changed.
