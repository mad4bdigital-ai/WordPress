# Native resource generation storage contract

Cache Lifecycle 1.0.15 extends its existing owned cache transaction
participant with an indexed, site-local post_meta generation head.
It uses the native options unique option_name index and a nonautoloaded
row per changed resource, not a new schema, queue or scheduler.
Opaque fresh 256-bit tokens avoid numeric rollover and ordinary
counter reset reuse. Reads use the physical row and do not trust
the WordPress options cache. Invalid or absent heads are distinct
from valid observations. The private participant locks the exact head,
inserts or compares and replaces it, reads back the new bytes and
checks the existing guard lease and writer connection. It does not
begin, commit or independently authorize a transaction. A failure
returns false to the original caller for rollback.

The existing scalar CAS already invokes this participant, so the
candidate source now includes head persistence along with source,
replay reservation, object and route intents. The execution scope
and shared-cache hold are unchanged. The advisory head reader is
not a runtime namespace binder or provider certification.

The disposable atomic-route fixture passed 110/110 checks across
12 PHP processes. It verifies first head creation, invisibility
before commit, rollback on malformed head, rollback of an existing
head, independent committed readback, stale options cache rejection,
untouched unrelated resource, and a fresh generation on inverse.
Source changes in this fixture are synthetic. The 38 ledger checks
and 68 other cache regression checks passed.

No native provider is yet bound to these heads. Normal WordPress
metadata writers, in-flight request bindings, mixed vendor versions,
early bootstrap, multi-key paths, request-local state and retirement
must be integrated before activation. The indexed option design is
not benchmarked at production scale; no direct option cache consumers
are permitted by this contract. Missing heads require an explicit
qualified transition, not a silent default namespace. Tenant live
data, configuration, deployment, admission, commercial permissions
and provider trust remain unchanged.
