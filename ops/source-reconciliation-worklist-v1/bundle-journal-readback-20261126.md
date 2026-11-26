# Original mutation journal and durable bundle readback

Add a read-only observation to the original reversible adapter
envelope, reusing its rollback payload decoder and native state hash.
Require exact verified journal identity, provider, ability, target,
rollback contract, before and after hashes, payload integrity and
matching native reader state. Reobserve the journal and native state.
The existing Full Content adapter reuses the recorded replay result
and physical bundle structure observation, checks its original
mutation evidence and recorded per-post fingerprints, and compares
native readback with the journal after hash. The physical structure
and durable result are reobserved. No new persistence or writer.

229/229 isolated actual WP/MariaDB/JetEngine/JFB/WooCommerce checks
and 92/92 offline PASS lines, plus successful replay runtime exit.
Nine additional checks use a synthetic completed replay result and
mutation record, with fingerprints from the original reader. They
cover agreement, nonauthority, wrong target, payload byte drift,
undone status, native title drift without structure drift, restoration
of fixture title and missing journal refusal. No governed executor,
approval or actual undo invoked.

The observation confirms consistency of local records and native
provider readback, not independently signed provenance or a complete
physical postimage. Native WP_Query, metadata and term reads may be
cache/filter dependent. The physical reader checks group structure
only, not all fingerprint material. The samples do not share a
certified snapshot. No proof every import path persists the result
or every source item is authenticated. No new public operation,
live deployment, production mutation or authority change.
