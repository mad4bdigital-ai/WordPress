# Native and physical import fingerprint parity

Reuse the existing historical fingerprint field order and JSON
encoder, with a shared final fingerprint builder. Extend the original
physical bundle identity observer with an optional fingerprint mode
under its existing transaction guard, exact membership sampling and
seven-table schema checks. Observe ordinary post fields, ordered
physical postmeta values and all registered taxonomy memberships.
Decode only bounded scalar/array serialized metadata without class
instantiation. Refuse oversized, unsupported or orphaned data in
the fingerprint path. Compare the resulting group digest against
the recorded journal hash and the native reader digest independently.

235/235 actual isolated WP/MariaDB/JetEngine/JFB/WooCommerce fixture
checks and 92/92 offline PASS lines; replay runtime also exited
successfully. Six added checks cover ordinary physical fingerprint
parity with array and repeated metadata, fixture database title
drift without cache invalidation, stale native object-cache read,
physical restoration and agreement on native title drift.
Synthetic journal and result fixtures, not governed execution.

This is parity for the original import fingerprint fields only.
No complete physical postimage verification, shared certified
snapshot, source provenance, custom-table metadata, CCT, relation,
WooCommerce, deferred effect, or mutation-effect closure.
Physical sampling adds limits of 450 metadata rows, 256 KiB per
value, 2 MiB aggregate values per post, 2 MiB title/body/excerpt,
50 taxonomies and 200 relationships. Limit saturation and unusual
serialization not separately tested. Existing schema contract does
not separately type-qualify menu_order. No cache purge, new public
operation, live deployment or authority change.
