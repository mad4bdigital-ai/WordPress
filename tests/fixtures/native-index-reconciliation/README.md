# Real native index reconciliation acceptance

Run only in a newly provisioned, internal-network WordPress fixture with
MariaDB, PHP CLI, JetSmartFilters and no external object cache. The scripts
refuse other paths, database names, table prefixes and site URLs. Never copy
live data, credentials or index tables into the fixture.

Fixture prerequisites:

- WordPress root mounted at /fixture-wp; WP_ENVIRONMENT_TYPE=local;
  WP_HOME and WP_SITEURL set to https://fixture.example.test.
- Database resource_fixture, prefix fixture_, and a fixture administrator
  with user ID 1; MAD4B_JE_ISOLATED_FIXTURE=true.
- Activate JetSmartFilters with use_indexed_filters=true,
  avaliable_post_types={"post":"true"} and use_auto_indexing=false.
- Mount the current index calculation and reconciliation classes at
  /fixture-code, and the fixture executor under /fixture-code/adapters.
- Copy acceptance.php and rollback.php into /fixture-code.

Run:

    MAD4B_ISOLATED_NATIVE_FIXTURE=1 php /fixture-code/acceptance.php
    MAD4B_ISOLATED_NATIVE_FIXTURE=1 php /fixture-code/rollback.php

The first test creates three synthetic posts, two taxonomies and two
metadata fields using native filter definitions. It swaps two index
memberships without changing the aggregate count, rejects a stale plan,
and uses the native post_updated() writer to recover exactly twelve rows
while preserving the third post.

The second test intentionally corrupts a numeric index write using a
temporary trigger on the isolated index table only. It verifies actual
database rollback, removal of the fault, and successful retry.
It requires trigger privileges in the dedicated fixture database.

Both tests passed on WordPress 7.2-alpha-63448, PHP 8.5.12, MariaDB 11.8.9
with the JetSmartFilters archive used by the local development checkout.
This is fixture-specific evidence; it does not certify live concurrency,
production admission, cache invalidation, WPML, or browser closure.

## Cache owner handoff
After base acceptance, use cache-handoff.php with the same isolated fixture.
Mount the complete current Site Control Plane includes directory at
/fixture-code/render-observer and the native page-dependency-cache.php at
/fixture-code/page-dependency-cache.php. The fixture repeats real native
index repair and rollback, seeds two synthetic dependency graph nodes,
invokes the actual Cache Lifecycle invalidator and persists a native
browser recheck generation. Verify the affected epoch advances, the
unrelated epoch remains unchanged, and the absent Origin purge service
does not produce a successful closure. No live admission is provided.

The cache handoff also persists a native WP-Cron retry for the exact
repair generation when the Origin coordinator is unavailable. Retries
reuse the native cache owner, not the index writer; the queue remains
open until the origin acknowledgment and fresh browser evidence arrive.
The synthetic fixture verifies durable scheduling, not live cron
delivery or the production Origin daemon.

For native cron recovery, load recovery-observer.php in the same isolated
fixture after cache-handoff.php. Set the synthetic pending repair retry
due, clear only its exact scheduled retry and watchdog events, and call
ensure_index_cache_recovery_schedule() as the fixture administrator.
Run the real wp-cron.php after the retry becomes due. Verify the same
generation's attempt count increments, the full synthetic index digest
remains identical, and a subsequent retry is scheduled while the origin
is unavailable. The retry policy is configurable in the readiness option
under index_cache_recovery (base_seconds, max_seconds, watchdog_seconds).
