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

## Single-file release alternative

`build_single_router.py` deterministically combines the reviewed router,
provider and fixed structural probe into `router.single.py`. The provider's
symbols are isolated from the original scalar routes, and the original probe
bytes and policy admission checks are retained. This is a packaging choice:
only the existing router.py target needs REPLACE. No new host file or PHP
source-publisher format admission is needed for this particular package.
The separate CREATE lifecycle work remains available for future owners.
The generated file is not installed. The original Host owner claim must
explicitly cover the exact new Git source path and existing target; the
original signed release and per-target read-operation admission remain
mandatory. No HOLD, scope or policy is changed by building the package.

## Dynamic release and policy coverage review

`database_release_readiness.py` checks the reproducible single-file source
candidate against the installed router preimage and the original protected
Host Source owner catalog. It independently projects the same typed database
read operation across registered staging and production environments using
the current original router's exact target and authority checks. Proposed
operation bindings are advisory only; no scope, credential, allowlist or
owner catalog is modified. Provider presence does not certify live SSH
connectivity or execution admission. A source-owner claim and the original
signed release are still needed to install the candidate. Per-target
operation admission is still needed before dispatch. Local and unmatched
targets are reported separately rather than silently omitted.

`prepare_original_release.py` hands the exact single-file router candidate
to the existing Host Source ownership plan builder only after verifying
the original setup gates, enrolled source/target claim, installed preimage
and immutable Git blob. It returns the original read-only plan, not a
publication grant. A missing claim or Original305 readiness blocks plan
preparation; no owner registration, HOLD removal or policy write is
attempted. The original scalar regression suite was also run against
the exact installed baseline and the candidate in isolated temporary
directories, with the existing binding-guard test mock retained.
