# Native writer closure: disposable storage experiment

Core metadata hooks occur before or after SQL and cannot alone make
an arbitrary native writer and generation advance atomic. The existing
native-generation-race fixture compares an alternative at the
physical storage boundary. Three temporary AFTER triggers, restricted
to the exact synthetic fixture database, update only existing valid
resource generation heads in the same statement transaction as
postmeta insert, changed update and delete. No trigger migration or
runtime plugin DDL was added. Test UUID hashes are not a qualified
production token generator.

Both reviewed LiteSpeed variants passed 114/114 checks each (39 new
per variant) across 14 fresh PHP processes. Native add/update/delete,
by-mid update/delete, bulk deletion, direct SQL and caller rollback
were exercised. The old-bound writer advances the current physical
head, subsequent independent requests select the newest value, and
an unenrolled neighbor has no head created. A no-op does not advance
the head in the tested case. Both source and head remain invisible
to a separate connection before commit and restore on rollback.
All temporary triggers were removed before final observation.

This is a candidate comparison, not a decision to install production
triggers. The actual runtime still has its explicit CAS participant;
native writer coverage and provider binding are not activated.
Before choosing a storage owner, assess existing trigger conflicts,
DDL ownership and upgrade/restore lifecycle, replication and writer
privileges, bulk cost, lock ordering and deadlocks, row moves,
malformed heads, ordinary writes without a head, direct SQL bypass
via TRUNCATE/DDL, and interactions with the CAS participant (including
double generation changes). This experiment does not cover transaction
cache publication, mixed-version deployment, all JetEngine storage
families, page-cache intent generation by native writers or live WPML.
No production data, configuration, provider admission or authority
changed. The original shared-cache execution hold remains in place.

Parallel commit 4de98458b3 changed only progressive operation discovery
response formatting; inspected diff and confirmed tested source
dependencies unchanged before convergence.
