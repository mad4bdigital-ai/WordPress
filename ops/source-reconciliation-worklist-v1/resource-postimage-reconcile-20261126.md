# Journal-bound committed resource postimage comparison

Exact Resource Evidence 1.0.3 reuses the original transaction guard,
six-table storage observation and transaction-local physical reader
to sample a committed WordPress post. It refuses an existing caller
transaction, never resets shared cache, and checks schema observation
before/after. A successfully closed read transaction returns only
identity and digest material, not raw values. Dynamic Recovery
compares this sample against an exact caller-provided target whose
digest is referenced in the complete original operation journal.
It distinguishes preimage, postimage, unchanged target, other state,
identity/preservation mismatch, missing reference and unavailable
readback. The journal head is reobserved after the physical read.

68/68 real WordPress/MariaDB/Redis fixture checks and 67/67 original
journal/catalog hermetic checks passed. The new phase covers exact
event binding, unbound target rejection, matching postimage and
preimage despite warmed cache, distinct state, preservation drift,
caller transaction preservation and no journal advancement.
An initial fixture assertion compared a DB numeric string to an
integer; corrected the test and reran the complete real fixture.

This is a single WordPress post comparison, not complete resource-set
closure, independent signed receipt, proof of causation, or authority
to retry. The expected target is caller-reported and journal-bound
but not a signed admission plan. No provider side effects, deferred
jobs, external receipts, concurrent ABA changes, or multi-resource
snapshots are certified. Execution Receipt construction is unchanged;
the comparison explicitly returns execution_receipt_eligible=false.
No public operation, new table, live deployment or authority change.
The shared-cache execution hold remains unchanged.
