# Exact effect reference deduplication and physical deferred readback

Under the original operation head lock, resource_effect_observed now
checks the complete existing journal chain and refuses identical
references even with a fresh exact-head CAS or reordered reference keys.
New observations of the same job remain distinct. Invalid chains refuse
new references. No new journal storage or retry permission.

Resource Registry adds an internal administrator-only exact action-row
observation for initialized Action Scheduler and the native current-site
actions table. It observes physical status, attempts, claim presence and
a site/blog/table-bound identity digest, without returning raw hook,
arguments or schedule data. It does not call HybridStore fetch, claim,
execute, or mutate. It rejects caller transactions and detects observed
connection changes. A missing physical row does not imply a missing
legacy/hybrid job or completion; identity changes require review.
A scheduler status is not callback-effect proof or retry authority.

55/55 real WordPress/MariaDB schema/journal checks and 132/132 real
JetEngine/JFB/WooCommerce/scheduler fixture checks passed. 67/67
existing hermetic journal and resource catalog checks passed.
Tests include duplicates across intervening observations, corruption,
unprivileged read denial, exact pending/complete/failed identity,
wrong identity, transaction read denial, and enqueue rollback absence.
A separate DB connection verifies a synthetic committed option effect
despite a failed scheduler status. No live job or data touched.

Physical readback remains internal and is not independently signed,
nor automatically correlated to a live operation. It covers the native
actions table only, not all legacy/hybrid stores. No schema/lock
qualification for scheduler writers, immutable restore epoch, full
multi-worker execution, durable effect bodies or external receipts.
Digest equality does not prove provenance, job ownership, causal effect,
or that a callback may safely be retried. Existing fixture warnings
and shared-cache execution hold remain. No live deployment or authority
changes.
