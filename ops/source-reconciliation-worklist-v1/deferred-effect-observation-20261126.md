# Deferred effect observation

The existing Resource Registry effect normalizer now accepts bounded
enumerated scheduler and cron lifecycle signals, separate from table,
hook and external attempt identifiers. No job arguments, SQL, identities
or callback payloads are stored. Signals are aggregate observations,
not per-job correlation, completion receipts or authority. No live
hooks, background job, new MCP operation or execution policy installed.

41/41 offline and 123/123 real-engine fixture assertions passed.
The actual isolated Action Scheduler selected HybridStore; exact
synthetic job IDs were physically verified in actionscheduler_actions.
Only the synthetic jobs were processed through the native runner.
Enqueue and execution are separate; successful completion and canceled
jobs were ignored on sequential reprocessing. A failing callback
retained an earlier committed option effect. A caller-transaction
enqueue emitted the stored signal but its physical row disappeared on
rollback. This is not a guarantee of concurrent exactly-once delivery.

WP-Cron exact event scheduling and removal were exercised using native
APIs. Removal did not imply execution; a separate explicit synthetic
callback dispatch demonstrated that absence is ambiguous. No full
wp-cron.php runner or loopback request was exercised. No production
queue was drained, no payments or external delivery performed.
Existing minimal fixture warnings remain. The first test assumed
DBStore and failed; final test used the actual HybridStore selection
and confirmed physical row storage without forcing a provider switch.

Remaining: operation-scoped correlation and durable postimage
readback, scheduler migration and multi-worker/claim races, deferred
effect reconciliation, external receipts, complete rollback of
associated rows/caches, actual JFB action chains and live catalog
projection. No live configuration, authority or deployment changes.
