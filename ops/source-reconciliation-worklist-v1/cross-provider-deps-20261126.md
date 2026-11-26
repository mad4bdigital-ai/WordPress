# Typed cross-provider dependency expansion

The original registry resolves native relation endpoint declarations
posts::, terms:: and cct:: against physical post type, unique registered
taxonomy or exact registered CCT definition and physical row. The
existing breadth-first graph traverses these typed identities under the
same owned transaction and repeated observation. Existing direct and
post-only graph contracts remain separate. Numeric IDs across stores
are not interchangeable. Missing or unsupported endpoints are blockers.

170/170 real WP/MariaDB/Redis/JetEngine checks and 82/82 offline
journal/catalog checks passed. Twelve additional real assertions cover
synthetic native relation rows from post to CCT to CCT to term, hop
distance, actual term endpoint link, deduplication, stable graph and
missing endpoint rejection. Native registered relation objects and
physical fixture rows used; no live data or external requests.

The new typed graph starts from a post, and expands through supported
native endpoint declarations and post taxonomy memberships. Reverse
taxonomy membership, term hierarchy, CCT single-post bindings,
mixed endpoint declarations, users and custom providers remain
unqualified. Default depth 2, max 3, global candidate limit 20 remain.
A graph is not a complete mutation-effect set or proof of write scope.
No new public operation, signed receipt, automatic execution,
authority change or live deployment.
