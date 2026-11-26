# Cross-storage candidate evidence

Compose the existing typed instance discovery and committed typed
resource set reader. Accept distinct exact post root IDs, sort and
deduplicate candidates across roots, retain discovery blockers,
refuse a union larger than the existing 20-resource reader bound,
and reobserve discovery around the physical set sample. Do not
silently drop unreadable candidates. Distinguish graph changes
from physical content changes by separate digests. No new storage,
mutation or alternate evidence engine.

261/261 isolated WP/MariaDB/Redis/JetEngine checks and 82/82 offline
journal and discovery checks passed. New fixtures exercise actual
post, term, custom post metadata, CCT and relation discovery and
physical readback, custom storage drift without graph drift,
multi-root deduplication, stable ordering, duplicate root rejection,
frontier preservation and unavailable member refusal. The initial
fixture shared a term with earlier relation tests and therefore
expanded additional resources; corrected by using an isolated
taxonomy. Full fixture reran successfully.

This observes current candidate evidence, not effects of an actual
import or any other mutation. Separate graph observations and the
physical set read are not a certified common snapshot. Existing
depth 0-3 and 20 resource bounds remain; union overflow path is
not separately tested. Requires the original MU evidence reader
and exact enrolled site identity; provider coverage incomplete.
The import journal observer does not yet consume this candidate
evidence. No signed pre/post effect baseline, execution admission,
new public ability, cache purge or live deployment.
