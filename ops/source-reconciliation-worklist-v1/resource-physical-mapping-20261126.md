# Native resource physical storage mapping

The existing Resource Registry observes native JetEngine data owner
public table and option declarations. It resolves table names through
the original Jet_Engine_DB table-name resolver, restricted to that
loaded implementation, and observes exact current-site table existence
and engine through information_schema. WordPress post/meta families
map their existing native wpdb properties. Shared definition table
status selectors and known JetEngine option/migration-marker names
remain distinct. Option values, SQL text, absolute paths and arbitrary
extension-supplied table names are not exposed. Table metadata queries
are deduplicated per discovery call with a 64-query bound. The original
progressive catalog projects these observations separately from
mutation symbol and registered operation coverage.

31/31 isolated catalog checks and 49/49 disposable WordPress/MariaDB/
actual Central JetEngine fixture checks passed. Native CPT and query
creation DML trace matched jet_post_types; the native Meta Boxes writer
trace matched options and the exact shared option readback.
Taxonomy jet_taxonomies was physically observed but taxonomy writes
were not traced in this batch. Engine observation alone is not
schema/lock or complete side-effect qualification. The fixture traces
only table names for the tested DML forms, not complete SQL effects.

CCT and relation instance row stores, JetFormBuilder actions,
WooCommerce data stores, custom CPT storage, multi-table mutations,
physical indexes and independent effect closure still require separate
qualification. Relation legacy options are declarations, not evidence
that the current writer uses those rows. Runtime projection retains
mutation_effects_verified=false, storage_closure_verified=false and
authorizing=false. No new authority, live mutation, cache configuration
or deployment. Existing CAS shared-cache hold unchanged.
