# Native direct post instance dependency observation

The original Resource Dependencies and Resource Registry expose an
internal administrator-only direct instance observation. It resolves
the physical post, existing taxonomy memberships, registered native
custom post metadata owner, and incoming/outgoing edges of active
native JetEngine relations whose endpoint declaration matches the
post type. Relation rows are scoped by exact relation discriminator
and endpoint, with native lookup indexes checked. The original owned
transaction and seven-table schema observation are reused; the direct
candidate sample is repeated before rollback. Candidate identities are
compatible with the existing typed resource comparison.

148/148 real WP/MariaDB/Redis/JetEngine checks and 67/67 offline
journal/catalog checks passed. Eleven new checks cover root and
custom storage, taxonomy, shared/dedicated outgoing and incoming
edges, duplicate edges, missing custom row, ambiguous owner, stable
fingerprint and caller transaction preservation. Parallel 416721d837
reviewed: separate filter adapter and metadata contract changes,
not dependencies of the tested path; preserved on integration.

Limits: 20 candidate identities, 32 active relation definitions,
20 rows per direction and 500 metadata callbacks; exhaustion is
reported as a blocker. The digest describes membership and blockers,
not the values of each resource or schema of every dependency.
This is direct observation, not recursive closure or a mutation
effect plan. Relation endpoints themselves, orphan taxonomy rows,
CCT links, term/user custom stores, opaque hook effects, cache,
derived indexes and deferred work require additional qualification.
No automatic target admission or public MCP operation. No authority,
write, retry, signed receipt, certified snapshot or live deployment.
