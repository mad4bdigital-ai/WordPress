# Dynamic independent component release review

Use the existing exact Master verdict and original changed-plugin archives
obtained independently from the canonical GitHub repository. Refresh
origin/master before starting. Do not rebuild an official ZIP.

```sh
python3 -m tools.dynamic_component_release_plan \
  --packages /path/to/original/plugins \
  --verdict /path/to/MAD4B-RELEASE-VERDICT.json \
  --source "$SOURCE_SHA" --master "$MASTER_SHA" \
  --verdict-digest "$INDEPENDENT_VERDICT_DIGEST"
```

This command is read-only. It distinguishes exact pending candidates,
new versions, missing packages, source review requirements, identity
collisions and specialized release lanes. It reads the existing registry
from the observed Git commit, not the mutable working tree.

To retain independently verified candidate identities across runs, create
a dedicated caller-owned directory with mode 0700, outside WordPress,
then run the same arguments with module
`tools.component_release_journal` and `--journal /path/to/review-journal`.

The journal is append-only at the tool interface. It uses exclusive atomic
file creation and a cooperative process lock; repeats preserve the first
record and conflicting identities cannot overwrite it. The journal records
observations, not independently issued signatures. Its SHA-256 checksum is
integrity evidence, not tamper-proof authentication against the host owner.
Protect it with host permissions, retained backups and an independently
trusted publication mechanism. Do not expose it as a web-writable folder.
It is not a complete history of all released versions across the fleet.

Neither tool modifies the source registry, certifies a provider, changes
installed code or grants any environment deployment authority. The original
provider certificate, immutable publication and native package admission
must still be satisfied independently. The existing specialized Control
Plane, MCP Adapter and DFSB release lanes remain unchanged.

Verification: `python3 -m unittest tools.test_component_release_evidence`.

The permanent historical inspection also returns `provider_catalog_observation`.
It compares the verified original ZIP with the exact observed Master baseline
provider row, canonical first-party release asset identity and critical-file
hashes. Missing rows, differing baseline versions, and inconsistent metadata
are reported as review gaps. Version-profile selection remains the native
WordPress resolver's responsibility. A matching observation is not a certificate,
runtime compatibility result, or installation authorization.
