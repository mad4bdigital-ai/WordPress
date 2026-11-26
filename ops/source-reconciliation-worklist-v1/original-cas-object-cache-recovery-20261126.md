# Durable object-cache recovery for original scalar CAS

Cache Lifecycle 1.0.12 and scalar CAS 1.0.4 persist a targeted post_meta
deletion intent alongside route revisions in the existing route ledger,
within the same guarded source transaction. Reserved resource keys survive
replacement of route revisions; exact revision acknowledgement protects
a newer change of the same resource. Recovery is bounded at three resource
keys per invocation, observes cache absence after targeted deletion, and
only then acknowledges the exact resource revision. Pending object keys
are distinguished from route counts in status. No object-cache flush,
source mutation replay, new schedule or separate persistent queue.

The existing first-delivery path conservatively postpones route dispatch
while any object intent is pending, including normal queue delivery.
This is a site-wide hold rather than a fully mapped per-resource route
dependency fence; a persistent failure or malformed row can delay
unrelated route delivery. This bounded candidate needs operational
qualification and refinement before production adoption.

The original scalar executor mock suite passed 34/34. Ledger tests passed
34/34, including failure, route replacement, stale acknowledgement and
targeted deletion. Existing release/forward/cron/rate/privacy/relation
suites passed (68 checks). The original atomic-route disposable
WordPress/MariaDB/CI Redis fixture passed 76 checks across ten PHP
processes: old metadata survives simulated post-commit process loss,
a newer page revision preserves the resource intent, and the existing
recovery removes the stale metadata before synthetic route delivery.
The inverse also recovers independently.

Cache absence is not a backend health or native provider receipt. A cache
miss caused by a backend outage and delayed concurrent stale fills are
not fully qualified. The real source exchange remains a synthetic row;
native LiteSpeed/WPML behavior, complete dependency fences, independent
receipts and actual provider admission remain pending. The original
shared-cache execution hold and commercial exclusions are unchanged.
No live configuration, data, permissions or release changed.
