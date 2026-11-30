# Read-only durable portable import result observation

The original chatgpt-write-execute dispatcher completes Replay Policy
with the structured provider result. Durable Execution stores its
JSON and SHA-256. Reuse the existing ledger and transaction guard
to observe an exact completed result selected by scope, key, request
digest, epoch and result digest. Validate raw bytes, size, shape,
exact identifiers and repeated reads; roll back the owned read
transaction. No begin_idempotency, reclaim, replay or writer call.

The original Full Content adapter checks the stored replay and
dispatcher contracts and exact portable import result, then reuses
the physical bundle reader to compare the recorded map, group,
parent and declared taxonomy memberships. Reobserve the stored
result after physical observation. No extra metadata or table.

220/220 actual isolated WP/MariaDB/JetEngine/JFB/WooCommerce checks
and 92/92 offline PASS lines; replay policy runtime also exited
successfully. Eight additional fixture checks include a synthetic
completed ledger row, map recovery, request/epoch/digest mismatch,
raw byte drift, pending refusal and stable readback. The original
governed dispatcher was not run in the fixture. The host lacks PHP
CLI; lint and tests succeeded inside the PHP container.

This covers the specific completed Replay Policy result path only.
No proof every import channel persists results, no independent
Mutation Journal binding, signed receipt, source authentication,
complete postimage or certified common snapshot. No new public
ability, live mutation, production deployment or authority change.
