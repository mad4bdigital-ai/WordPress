# Registered fixed metadata field-group impact

Extend the existing explicit impact binding to the original fixed-key
metadata storage contract. The SEO adapter publishes its existing
Rank Math alias-to-physical-key map, only when the original rollback
contract is available. Progressive discovery validates the map,
selector schema, cardinality and rollback declaration. The read-only
observer accepts an identity and a list of selected aliases, not a
mutation object or values. It resolves physical keys canonically,
projects native query definitions once, aggregates per-field query
references and merged-query propagation, and retains other consumers
for context review. Existing single-key operations retain their
contract and output. A one-field group retains group evidence shape.

166/166 real WP/MariaDB/JetEngine/JFB/WooCommerce fixture checks and
92/92 offline journal/catalog/progressive checks passed. Twelve new
real checks cover native SEO adapter registration, alias resolution,
group union, per-field evidence, selection ordering, excluded
priority for unselected fields, invalid selectors and no authority.
Rank Math provider presence was simulated by a fixture-only version
marker; actual Rank Math plugin behavior was not tested. No SEO
mutation or value readback was performed. Parallel 50456a16ee changes
only the separate owned-evidence fixture and is preserved.

Limits: 32 declared aliases, one post identity, explicitly registered
fixed field groups. This is impact prioritization, not complete
effect closure, validation of the full mutation, or authority.
Multi-resource, CCT, taxonomy, relation and commerce operation
contracts remain to be qualified. No cache purge, public ability,
live deployment, mutation or authority change.
