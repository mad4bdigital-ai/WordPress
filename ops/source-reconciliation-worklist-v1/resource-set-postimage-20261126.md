# Journal-bound multi-post physical comparison

Exact Resource Evidence 1.0.4 observes up to 20 distinct canonical
WordPress post IDs using the existing physical reader and one original
owned transaction. It repeats the complete sample and refuses missing
members, unstable samples, common site/preservation drift and schema
observation differences. It never consumes a caller transaction or
resets shared caches. This is a repeated physical sample, not a
certified cross-isolation snapshot or complete mutation closure.

Dynamic Recovery compares an exact canonically ordered set of targets
against a single set digest in the original complete journal, with a
second head observation after readback. It reports each member and
all-preimage, all-postimage, all-unchanged or mixed/other states.
A subset cannot use the full-set reference; duplicates are refused.
Existing single-resource contracts remain unchanged.

84/84 WordPress/MariaDB/Redis fixture checks and 68/68 original journal,
catalog and progressive requirements checks passed. Sixteen additional
fixture checks cover two synthetic posts, ordering, subset refusal,
duplicate and missing members, all-postimage/all-preimage/mixed state,
caller transaction preservation, bounded size and common preservation
drift. Parallel 033ed54460 reviewed and included in offline regression.
No new table, public operation, scheduler or authority.

The declared target set is caller-reported, not an authenticated
complete operation effect set. Repeated reads cannot rule out ABA
or all inconsistent reads under different isolation modes. CCT,
relation rows, WooCommerce and deferred effects remain outside this
comparison. No causal proof, signed receipt, retry eligibility,
live deployment or data changes. Existing shared-cache hold remains.
