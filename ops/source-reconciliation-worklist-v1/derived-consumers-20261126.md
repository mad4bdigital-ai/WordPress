# Native instance-to-definition consumer candidates

The existing typed instance graph records observed declarations for
expanded resources. Resource Dependencies reuses its original full
definition reference graph, traversing reverse resolved edges from
observed post type, taxonomy and CCT declarations. Registered core
objects outside inventory can seed exact slug references. Ambiguous
or missing seed references are blockers. Output contains candidate
definition identities, fingerprints, one observed path and distance.
Instance graph is reobserved after the separate definition scan.
No query is intentionally executed by the projection itself; original
definition discovery callbacks are reused.

141/141 real WP/MariaDB/JetEngine/JFB/WooCommerce fixture checks and
82/82 offline journal/catalog checks passed. Nine additional real
checks cover native direct queries, merged query and synthetic
listing source, unrelated query exclusion in the tested graph,
stable observation, and the actual physical instance bridge using
the original transaction schema. The temporary listing is removed
before the existing fixture preservation assertions.

Candidates are type-wide, not actual query result membership or
mutation effects. Original definition coverage is incomplete and
opaque expression references are not evaluated. Native Smart Filters,
Elementor and Data Store edges are reused where available; these
providers were not separately booted for this new bridge test.
Only expanded instances seed the projection. Limits: 20 declarations,
100 consumers and four reference hops; saturation not separately
tested. No certified common snapshot, cache invalidation, scheduler
correlation, operation-specific write scope, public MCP registration,
execution authority or live deployment.
