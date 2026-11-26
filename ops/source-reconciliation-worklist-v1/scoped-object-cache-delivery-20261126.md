# Resource-scoped cache delivery fence

Cache Lifecycle 1.0.13 stores the observed route keys with each new
resource invalidation intent. Superseding an outstanding resource intent
unions prior and new route keys, preserving unknown scope for legacy,
invalid or over-budget maps. Route selection and exact ledger claim
both check the current resource dependencies. Unrelated routes can
proceed; an unknown dependency map keeps the previous conservative
site-wide fence. The existing schedule and ledger remain in use.

An absent cache key alone no longer acknowledges an intent when an
external drop-in is present: positive targeted deletion plus observed
absence is required. Core request-local cache without a drop-in is the
separate local case. Failed deletion plus a miss is recorded as
unconfirmed_absence and retains the durable intent. This is not a
provider connectivity proof. In particular, already-absent shared keys
can remain pending after process loss or lost acknowledgement, and a
drop-in's local fallback could report positive deletion. The original
SCP Object Cache Diagnostics distinguishes passive hints from actual
cross-request proof; no staging-only probe is exposed to live requests.
A qualified provider-specific health and absence observation is still
needed to resolve ambiguous cases, plus delayed stale fills and real
WPML dependency coverage. The fence does not establish full route
dependency completeness or serialize a concurrent commit with an
already entered provider call.

38/38 ledger mock checks, 68 existing cache regression checks, and
77 real WordPress/MariaDB/CI Redis atomic-route checks passed. The real
fixture proved independent unrelated route delivery while the affected
route remained READY. Outage-like misses and legacy/malformed scopes
were simulated in mocks, not actual LiteSpeed outage qualification.
The original CAS shared-cache hold and commercial scope are unchanged.
No live deployment, data, authority or cache configuration changed.
