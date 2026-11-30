# Bounded recursive native post dependency observation

The original Resource Dependencies engine now traverses verified
WordPress post endpoints of active native JetEngine relations in
both directions. Exact physical endpoint post type must agree with
the native relation declaration. The existing direct discovery and
owned transaction are reused, with repeated graph observation.
Breadth-first traversal tracks unique typed resources and expanded
post identities. Membership links are not execution prerequisites.
Unsupported endpoint providers or identity mismatches are blockers.

158/158 real WP/MariaDB/Redis/JetEngine checks and 67/67 hermetic
journal/catalog checks passed. Ten new checks include a two-hop
chain, depth frontier, cyclic graph termination, deduplication,
stable graph fingerprint and missing root rejection.

Default depth 2, maximum 3, 20 total candidate resources; existing
direct scan limits remain. The result is an advisory typed resource
list, not a signed target set or complete mutation-effect closure.
Global candidate truncation and unresolved direct dependencies
remain blockers. The numeric limit path is implemented but not
separately saturated in this fixture. CCT and non-post endpoints,
cache, derived indexes, deferred effects and operation-specific
write scope remain unqualified. No live deployment, authority
change, new public operation or automatic execution.
