# Original scalar CAS resource closure 1.0.2

The original scalar executor now observes the six-table resource storage
contract, compares the native preimage sampled outside the transaction
against its locked physical preimage, and uses inspect_owned_post for both
transactional images. The existing lock path locks each referenced
term_taxonomy and term row, in sorted order, and rejects missing identities.
The scope policy and signed proof format remain unchanged.

31/31 offline executor assertions passed, including missing taxonomy/term,
physical/native preimage mismatch and owned reader use. The original guard
and topology suites passed. The existing owned-evidence real-engine fixture
passed 50/50 across eight PHP processes, including direct invocation of the
original lock method solely in the disposable fixture. An independent
MariaDB connection timed out trying to acquire each referenced taxonomy
and term row lock, then could acquire the term lock after rollback.

The shared object-cache qualification hold is intentionally retained:
actual tenant filters, concurrent cache repopulation, atomic cache intent
persistence and postcommit delivery are not qualified by this patch.
The lock experiment covers existing referenced rows, not all gap-lock,
concurrent relationship insertion, isolation-level or DDL races. The
native preimage comparison is not a proof of invariant postimage filters.
No new commercial operation, provider admission, signatures, deployment,
live cache configuration or tenant mutation was performed.
