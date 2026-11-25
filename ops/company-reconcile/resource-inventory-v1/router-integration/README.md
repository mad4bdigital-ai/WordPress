# Original pinned Hostinger resource inventory candidate

Source-only integration with the existing root-owned Unified Execution Router.
The patch is against the exact base digest in manifest.json. Its fixed
inventory-read.php payload is shared with the existing local/staging reader.
The scalar option path remains unchanged; resource reads use a typed interface.

A reviewed original release must install the exact router, provider and probe,
and explicitly admit wordpress.resource.inventory.read in the original read
policy and in each exact registered target's resource_inventory_read entry
(operation, enabled, probe_sha256). Neither site identity nor home.read grants
this capability. No policy or runtime installation is performed by this candidate.
No arbitrary WP-CLI command, remote PHP argument, caller-supplied host/path or
new general shell permission is introduced.

The original scope and SSH pin checks apply before and after one structural
probe. Errors never fall back or replay. Results have a bounded structural JSON
contract and reject duplicate keys, extra top-level fields and identity drift.
This is not independent semantic reconciliation, a signed execution receipt,
or proof that WordPress/plugin initialization has no incidental side effects.
Local process output is now bounded while reading both pipes, with a deadline.
An SSH timeout terminates the local process; remote process cancellation and
actual Production load still require acceptance. Catalog registration and
original release acceptance remain to be verified.

## Exact source handoff

router.py is the full candidate Git blob derived by applying router.patch to
the original router whose SHA-256 is pinned in manifest.json. The original
scalar route regression suite is run against the base and candidate in an
isolated directory, never against a modified live router.

The existing Host Source publisher requires an enrolled exact source/target
claim, an existing regular target file with a pinned preimage, and an allowed
source format. The current live owner catalog does not claim this router
family. The provider and probe are new files; the PHP probe is not supported
by the current host publisher format allowlist. Operation policy registration
is a separate authority decision, not an incidental code deployment. No
placeholder files, synthetic preimages, owner claims or approvals are created
to overcome those boundaries.
