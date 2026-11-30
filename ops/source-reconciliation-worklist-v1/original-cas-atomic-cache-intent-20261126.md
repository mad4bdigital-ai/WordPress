# Original scalar CAS and atomic route intent

Cache Lifecycle 1.0.11 adds a bounded rate-title dependency preview reusing
the normal post/dependencies graph, restoring its request accumulator and
language. It requires a published rate linked to a published tour. The
original guarded transaction participates via persist_owned_route_intents:
only the existing route option and validated READY rows; exact raw ledger
compare, readback and same-owner checks. No provider dispatch or commit
inside this participant. The existing ledger must already exist.

Original scalar CAS 1.0.3 invokes that participant before its existing
commit. Failure aborts the source mutation and replay reservation together.
Success reports persisted intent, not completed cache delivery; the
existing scheduled recovery consumes it. The original signed scope and
shared-cache hold remain unchanged. No commercial capability is enabled.

34/34 original scalar CAS mock checks, 11/11 targeted route routing checks,
and the other existing cache suites passed. The existing real atomic-route
fixture passed 68/68, now using the actual runtime ledger participant instead
of fixture-only ledger SQL. The source exchange in that real fixture remains
synthetic. The callback is synthetic and not a LiteSpeed receipt.

This does not prove complete dependency coverage or stability of the
route graph between preview and commit. The preview refuses unlinked or
unpublished rates; it is not a generic commercial route planner. Actual
tenant filters, durable object-cache invalidation on crash, shared-cache
repopulation races, provider delivery, original admission and independent
receipt remain open. No live release, authority, cache setting or data change.
