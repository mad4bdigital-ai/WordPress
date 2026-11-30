# Registered portable content bundle impact and identity observation

Extend the original content-import-bundle registration with the native
bundle selector, status selector, existing portable v2 contract and
shared import binding metadata key. Progressive discovery validates
this explicit declaration against the original input schema and
rollback declaration. The original adapter reuses its normalization
and destination taxonomy slug resolver. The read-only projection
retains source IDs and parent chains, refuses cyclic or missing
parents, reports destination term IDs and definition consumers without
allocating post IDs. Portable v2 only; legacy numeric references
are not adopted. Maximum 20 posts and 100 term references, existing
20-declaration consumer limit.

For a supplied source-to-destination map and original-shaped binding,
the observer samples physical binding rows and destination post
identities twice within the original transaction guard and seven-table
schema check. It checks exact group membership, unique marker per
post, post type/status, remapped parent and declared taxonomy
memberships. Reobserves the plan after physical sampling.
The group marker is shared, not per-item provenance. Structurally
equivalent siblings may be indistinguishable, and the supplied map
is not journal-verified. No proof of actual source-to-destination
provenance, full content/metadata equality, physical slug uniqueness,
undeclared taxonomy membership, WPML semantics, certified snapshot,
or mutation effects. Native taxonomy slug resolution is reused,
not replaced with a new semantic identity engine.

212/212 actual isolated WP/MariaDB/JetEngine/JFB/WooCommerce fixture
checks and 92/92 offline journal/catalog/progressive checks passed.
Fourteen new checks cover portable planning, parent chains, local
term resolution, missing references, cycle rejection, exact group
and parent structure, original rollback reader group parity,
extra members, status drift, swapped/duplicate IDs, term drift
and multiple markers. Synthetic rows only; original governed import
executor was not run. No live deployment, mutation, approval,
public ability or execution admission.
