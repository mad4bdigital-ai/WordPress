# Actual generation head binding and native writer compatibility experiment

The existing native-generation-race runner now continues from the prior
synthetic generation experiment to the actual Cache Lifecycle 1.0.15
indexed resource head, through the original guarded cache transaction
participant. Synthetic fixture metadata only. The existing test-only
provider key seam is retained; no provider production binding or new
runtime API is installed.

Both reviewed LiteSpeed variants passed 75/75 assertions each across
12 PHP processes (43 additional assertions per variant). Native get,
add, set, replace, delete, get_multiple, add_multiple, set_multiple,
delete_multiple agree with the bound generation for the selected
resource. Unrelated metadata stays correct. Actual guarded commits
advance the indexed generation with the synthetic source.

An old binding can still execute legitimate native update_post_meta.
The database changes but the head remains unchanged, and native cache
deletion addresses only the old generation. A fresh process then reads
the stale value from the current namespace. This is an intentionally
reproduced failing production property, not a passing coherence claim.
A subsequent guarded synthetic source change plus head advance restores
the correct current value. This is not an automatic repair for ordinary
WordPress writes.

Do not activate the binding on this evidence. Correctness requires an
integrated source mutation and generation advance for all enrolled
metadata writers, or a qualified alternative that never publishes
unverified stale data. Merely deleting both old and current namespaces
cannot prevent a later stale fill. Native add/update/delete metadata,
by-mid, bulk, SQL, JetEngine and third-party writes, caller transaction
ownership and mixed-version deployment need explicit coverage. Existing
shared-cache hold, provider authority and commercial exclusions unchanged.
No live data, configuration, vendor source or permissions changed.
