# Registered operation impact binding

Extend the original adapter registration with an optional explicit
resource impact selector declaration, currently for single-key post
metadata. Original Full Content set/delete and JetEngine update
registrations declare their actual ID/key parameter names. Progressive
Operation Discovery validates the declaration against the existing
metadata storage and rollback declaration and required input schema,
projects it in the original catalog, and resolves an exact currently
filtered WordPress ability. The existing metadata impact observer no
longer enumerates operation names. It validates identity selectors
against the registered schema, reobserves the binding and instance
graph after definition discovery, and accepts no mutation payload.
No callbacks, permission callbacks, or mutation executors invoked
by this new registration lookup itself.

154/154 real WP/MariaDB/JetEngine/JFB/WooCommerce fixture checks and
92/92 hermetic journal, catalog, progressive and raw-registration
checks passed. Five new real assertions exercise native adapter
registrations via the actual WordPress Abilities API, equivalent
JetEngine impact, original parameter mapping, wrong selectors,
read-only operation rejection and mutation payload rejection.

Only explicitly declared single-key post metadata semantics qualify
for this observer. Smart Filter definition metadata and fixed key
groups do not automatically become instance impact operations.
The existing normalized observer now requires a registered binding;
unregistered or filtered-out abilities are unavailable. The new
catalog projection is source-local, not proof of MCP admission or
provider authority. It does not validate full mutation input, prove
actual query membership, authorize invalidation, grant execution,
or certify effect closure. No live deployment or data changes.
