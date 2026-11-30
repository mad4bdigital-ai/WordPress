# Generation ownership preimage

Cache Lifecycle 1.0.16 and original scalar CAS 1.0.5 require a locked
resource generation preimage before the source update. The internal
preimage binds resource ID, observed connection and lease digest.
The existing cache participant compares the actual physical head with
that preimage before advancing; an unexpected intervening owner is
refused rather than rotated twice. Missing preimage is refused.
The order in the executor is resource locks, head lock, source update,
head advance and route ledger. Failure requires the original caller
to roll back all changes; no new transaction owner or authority.

The disposable WordPress/MariaDB/CI Redis atomic fixture passed 126
checks, including an independent connection timing out on the head
row lock, malformed preimage and same-transaction competing generation
owner rollback. Both reviewed native LiteSpeed fixture variants passed
123 checks each, including actual temporary trigger conflict rejection
and exact rollback. The original executor mock suite passed 34 checks
and cache regression suites passed 106 checks. A tool transport error
repeated additions to two test files; duplicate blocks were removed
and clean fixtures rerun. Only clean-run counts are reported.

Explicit Cache Lifecycle ownership is retained for the existing scalar
CAS candidate. This is collision detection, not enrollment of ordinary
WordPress writers. The storage-trigger comparison remains fixture-only.
A preimage is not a signed grant and does not certify all possible
side effects or database triggers. Bulk performance, lock-order closure
across all writers, native generation binding and stale fills, JetEngine
coverage, mixed-version release and native WPML remain open. No live
provider or database configuration, scope, authority or deployment
changed; the shared-cache execution hold remains.
