# Transaction-local resource evidence 1.0.1

The original resource reader shares postFacts digest construction between
its original WordPress API path and inspect_owned_post, an internal,
read-only physical observation requiring a current owned guard lease.
The new path reads only the exact post, ordered raw metadata, native term
relationships and the existing preservation option set. Resource payloads
do not enter the WordPress object cache. Serialized option objects and
unsupported encodings are refused. The original API and digest format
remain unchanged; no apply surface or authorizing claim is introduced.

The existing isolated Redis runner adds owned-evidence mode. Six fresh
PHP processes passed 29 checks against real WordPress/MariaDB/fixture
Redis, including duplicate array meta, a taxonomy term, an array option,
native digest parity before and after commit, old shared metadata during
the uncommitted update, exact rollback, expired lease rejection, and
independent committed readback after explicit targeted cache deletion.
The original offline evidence suite passed 16/16.

Native filter parity is explicitly uncertified: physical reads can differ
from site-specific WordPress/WPML filters, virtual options and term
visibility. Identity and capability checks still use the original WP API.
The fixture uses a synthetic profile and CI Redis drop-in, not tenant
LiteSpeed or vendor filters. No assertion of full snapshot isolation,
concurrent cache repopulation safety or complete taxonomy locking.
The executor's shared-cache qualification guard is deliberately retained
until these are qualified. No scope expansion, provider admission, live
release, cache purge or commercial data modification.
