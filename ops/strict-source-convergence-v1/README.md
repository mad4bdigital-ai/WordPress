# Strict Source Convergence V1

Policy: identical managed runtime code and immutable stable release across enrolled sites; differences in feature flags, tenant settings and business data do not authorize source drift. Functional equivalence is evidence, not a physical parity waiver. The planner consumes the existing original and expanded reports, binds the exact candidate commit and baseline receipt digest, retains every observed difference and groups by component. It does not create release selection, change access, activate or deploy plugins, delete files, or certify release. Original protected differences remain original-contract review. Third-party code requires pinned upstream provenance and local patch review. The observed scope is only Tours.dev and Wayfa and the existing runtime inventory; excluded assets, other enrolled sites, actual plugin version parity, schema and configuration validation remain outstanding. No full strict parity claim can follow even a zero-drift observed receipt. The runner is an explicit repeatable invocation, not a timer. A missing source manifest is reported, not fabricated. Tests use synthetic data; actual two-site plan separately exercised.

## Repository convergence (migration)
The repository identity policy and read-only guard distinguish the canonical Git object store (including its linked worktrees) from the standalone legacy Control Plane tree. The guard reports upstream ancestry independently of runtime parity, and does not authorize release. The archived legacy history remains available as refs/archive/local-control-plane-20261125; archive retention is not functional integration. The legacy tree remains present pending reconciliation of active variants, dirty worktrees and dependencies. No timer, deployment pipeline or enforcement hook is changed by this candidate.

## Commit-level legacy reconciliation

Run `python3 commit_reconciliation.py --repo <canonical-repository>` from
this directory. The base and archived main ref are governed by the same
repository policy as the integration ref. Output resolves immutable commit
IDs, tracks each legacy commit and all changed path identities, and rejects
a moving source or target ref. Archived review evidence is not active runtime
code. An exact older blob at another path is a relocation candidate, not
proof that the new location is loaded. Intermediate changes replaced in the
legacy history remain subject to review.

Optional `--reviews <json>` accepts explicit review records with contract
`mad4b.commit-reconciliation-review.v1`, archive_head and decisions keyed
by original commit SHA. Each entry records disposition, rationale,
target_paths covering every touched path (including null for absent files),
and evidence_paths. Each identity is {mode,kind,oid}. Bindings are checked
against the current target; changed files invalidate the recorded decision.
A recorded decision is not independent validation of test execution.
No report grants deployment or retirement authority. Do not import the
generated report or turn an archived snapshot into executable code merely
to increase matching counts.

The report also classifies exact evidence-only review artifacts independently
from semantic decisions. All touched paths must be in recognized review-only
locations, present and byte-identical at the target. Mixed source/evidence
commits and intermediate drift remain unreviewed. This observation neither
certifies runtime behavior nor authorizes repository retirement.

The semantic queue derives connected review batches from shared non-evidence
paths and current bound dispositions. A divergence is separately reported as
record-covered only when every historical commit touching that path has a
current closed disposition; an open or stale review never closes it. Exact
review-only artifacts remain distinct from source acceptance. This queue
does not itself assign equivalence or authorize deployment/retirement.
