# Registered term creation identity observation

Extend the original creation impact contract to the native taxonomy
create-term registration and its existing TERM_BINDING_META and
term-create rollback target. Reuse the post creation observer with
explicit typed storage selection, original transaction guard, and
seven-table schema check. Before creation, project taxonomy consumer
candidates with no invented identity. Observe exact physical binding
rows in termmeta joined to terms and term_taxonomy, reject ambiguous
taxonomy assignments, duplicate binding rows, mismatched taxonomy
and multiple values on the same term. The supplied rollback-shaped
target is not independently journal-bound.

198/198 actual isolated WP/MariaDB/JetEngine/JFB/WooCommerce checks
and 92/92 offline journal/catalog/progressive checks passed. Twelve
additional checks cover registered taxonomy impact, synthetic native
term metadata, physical identity and original rollback reader parity,
wrong taxonomy, duplicate values, cross-taxonomy collision and
fixture cleanup. Initial fixture lacked the database version option;
WordPress rejected term metadata. Initialized db_version from the
actual core wp_db_version, asserted native add_term_meta success and
reran the complete fixture. No WordPress filter disabled.

No governed creation executor or new approval used. Synthetic
binding metadata only. No certified absence, complete effect
closure, causal proof, common snapshot or runtime cache invalidation.
Content bundle import and portable source-to-destination remapping,
CCT creation and journal-bound verification remain unqualified.
No new public ability, live deployment, mutation or authority grant.
