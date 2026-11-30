# Native JetEngine custom post metadata physical reader

Exact Resource Evidence 1.0.8 supports jetengine.custom_post_meta
with identity post_type:object_id. The original Resource Registry
observes the same exact Meta_Storage instance registered in native
get/update metadata hooks, refuses ambiguous owners, checks physical
post type and registered fields, resolves the DB object rather than
guessing a table name, and reuses the original table checker with
native meta_ID primary key and object_ID lookup. Bounded one-row
physical digest includes schema and field set; no raw values returned.
Ownership remains unclassified. Existing typed comparison and journal
binding reused; no new public operation or writer.

137/137 actual WordPress/MariaDB/Redis/JetEngine checks and 67/67
offline journal/catalog checks passed. Twelve new assertions cover
native metadata hook writes and reads, mixed native resource sets,
warm custom cache divergence, exact postimage comparison, missing or
wrong object, duplicate physical rows and ambiguous storage owners.
Ordinary physical post digest excludes custom storage, so the
custom resource must be included explicitly in the declared target.

Native non-post membership depends on extension filters; custom term
and user readers are not qualified. Matching hook owners does not
prove all third-party hooks route equivalently. No absent-row
certification, causal proof, complete effect closure, cache generation
integration, signed receipt, retry or write admission. Existing row
size bound 2 MiB and hook scan bound 500; full concurrency and
constraint coverage unverified. No live data, deployment or authority
changed.
