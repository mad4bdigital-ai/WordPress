# Cross-storage candidate preimage and postimage correlation

Compare the original cross-storage candidate observations with their
local outer and nested physical observation digests. Require common
site/preservation identity, discovery roots and depth, exact member
identity and unique rows. Distinguish observed state changes from
candidate membership changes. A missing or newly discovered candidate
does not establish deletion or creation. Preserve discovery blockers.
Only equal candidate sets project the existing typed postimage target
set contract; never submit a truncated intersection. Reuse original
Dynamic Recovery journal comparison without appending events.

273/273 actual isolated WP/MariaDB/Redis/JetEngine checks and 82/82
offline journal/discovery checks passed. Twelve added checks cover
changed and unchanged candidate states, missing journal reference,
synthetic fixture journal reference, exact postimage comparison,
later drift, digest mismatch, depth mismatch, candidate departure
and arrival, no truncated comparison and unchanged journal head.

Depth is now explicit in candidate observations; older observations
without it are not accepted by this comparison. Hashes provide
local integrity checks only, not authenticated historical provenance.
The existing journal comparison binds the target set digest, not
independent signed historical samples. It does not establish a
certified snapshot, causal closure, absence, new identity provenance
or permission to write. No new persistence or public operation.
No live deployment or production data mutation.
