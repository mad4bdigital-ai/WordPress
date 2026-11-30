# Native relation physical resource reader

Exact Resource Evidence 1.0.7 extends the original typed comparison
with jetengine.relation identity relation_id:parent_id:child_id.
The active native relation manager supplies its registered edge and
metadata DB objects. Reuse the CCT physical table/primary key checker,
require the original relation discriminator even for dedicated stores,
verify the leading lookup indexes and read exactly one edge and up to
100 metadata rows ordered by physical ID. Rows over 32768 bytes
invalidate the observation rather than being silently excluded.
Definition, schema, edge and metadata row digests contribute to the
manifest. Ownership remains unclassified. Existing journal binding,
transaction guard and typed comparison are reused.

125/125 real WordPress/MariaDB/Redis/JetEngine checks and 67/67 offline
journal/catalog checks passed. Thirteen new checks cover shared and
dedicated stores, isolation of neighboring relations using identical
parent/child IDs, metadata changes, mixed native resource types,
journal binding, pre/post comparisons, unknown/reversed/duplicate
edges, oversized and empty metadata. An initial fixture repeated
shared-table creation and emitted a dbDelta key parsing warning.
Avoided redundant fixture initialization and reran successfully.

This is a bounded physical edge and metadata observation, not all
relation cardinality, endpoint existence, parent-rel dependency,
native filter parity, or delete/insert effects. A missing edge is
unavailable, not a verified absent postimage. No complete constraint
or concurrent snapshot proof. Custom metadata, WooCommerce and
deferred actions remain outside this typed reader. No live writes,
deployment, new public operation, signed receipt or authority grant.
