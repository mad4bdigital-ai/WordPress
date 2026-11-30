# Native CCT physical resource reader

Exact Resource Evidence 1.0.6 extends the existing typed reader dispatch
with jetengine.cct, whose identity is slug:definition_id:row_id.
The existing Resource Registry resolves the registered native CCT factory
and DB object, verifies site table prefix, InnoDB, column identities and
single full primary _ID, and reads a bounded exact physical row inside
the existing owned transaction. Definition, column and row digests
contribute to the manifest. No raw data returned; ownership remains
unclassified. The existing typed set comparison and journal contract
are reused. No arbitrary table input, CRUD invocation, or new store.

112/112 real WordPress/MariaDB/Redis/JetEngine checks and 67/67 offline
journal/catalog checks passed. Fifteen new checks exercise synthetic
CCT and post comparison, exact definition identity, unknown instance,
changed physical row, mixed states, nontransactional table and missing
row. Vendor source was copied from Central; no live database was used.
Additional schema-drift and three-type tests were not executed because
the subsequent tool invocation was blocked; they are not in this batch.

Explicit native CCT reader only. No generic arbitrary-provider dispatch,
full index/constraint or dependency closure, linked single-post
semantics, native filter parity, signed receipt, retry or writer
qualification. Repeated samples are not certified snapshots. Relations,
custom metadata, WooCommerce and deferred actions remain outside the
mixed reader. No live deployment or authority changes.
