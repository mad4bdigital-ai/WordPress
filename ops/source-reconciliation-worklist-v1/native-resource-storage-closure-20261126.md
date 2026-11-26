# Native resource storage dependency observation

The original SCP schema observer now shares its existing inspection logic
between wordpress_typed_storage_status (unchanged two-table contract) and
wordpress_resource_storage_status (six-table dependency closure). The latter
includes posts, terms, term_taxonomy and term_relationships, checks native
table identity, InnoDB, required column types, primary and lookup indexes
including the ordered composite relationship primary key, and stable writer
and observation digests. No native table is added to governance DDL.

The real disposable WordPress/MariaDB schema fixture passed 39 checks,
including rejection of nontransactional engines on each added table, a
reversed composite key, narrow post content, restored readiness and narrow
contract compatibility. The original owned-evidence WordPress/MariaDB/CI
Redis fixture passed 41 checks, including extended storage observation before
transactions and stable digest before commit. All DDL and data changes were
limited to disposable fixtures.

This is a read-only physical observation, not a certification of every schema
constraint or a complete concurrency/locking proof. The executor is unchanged;
it still uses the narrower contract and its shared-cache restriction. The
next step is integration with exact row locks and transaction-local resource
readback, with native filter parity and cache delivery still pending. No live
configuration, permissions, provider enrollment, data or release changed.
