# MAD4B Production Readiness Matrix — Dynamic CI

This directory contains the **non-authorizing** development source for the 170 controls / 21 domains and 11 independent signoff requirements from the 2026-10-18 acceptance workbook.

## Source and generated artifacts

- controls.json: stable ID, priority, owner, acceptance condition, source references, initial historical observation.
- tools/production_readiness_matrix.py: validates identities/source references and reads live repository policy definitions for 14 production stages, 23 workstreams, 13 core-required gates.
- .github/workflows/mad4b-production-readiness-matrix.yml: on PR changes, development-branch/master pushes, governed `readiness/v*` tag pushes, or manual dispatch; read-only token.
- GitHub Action artifact: readiness.json and readiness.md, plus Excel-compatible UTF-8 CSVs: controls.csv, production-stages.csv, feature-workstreams.csv, core-required-gates.csv, required-ci.csv and independent-signoffs.csv, all projected for the exact source commit.

## Usage

python3 tools/production_readiness_matrix.py validate
python3 tools/production_readiness_matrix.py self-test
python3 tools/production_readiness_matrix.py render --head-sha "$(git rev-parse HEAD)" --repo mad4bdigital-ai/WordPress

## Automatic read-only evaluation via Git tags

The matrix also runs on a Git **tag push** whose name matches `readiness/v*`,
for example `readiness/v2026.10.19-rc1`. This is in addition to PR, branch
push and manual `workflow_dispatch` triggers. It does **not** run for
unrelated tags such as `v1.0.0` or `release/v1.0.0`.

For a governed tag, `tools/readiness_tag_policy.py` first checks:
1. The tag ref matches `refs/tags/readiness/v<digit>...` and contains only
   a safe single tag-name segment after the prefix.
2. The GitHub event exact SHA, checked-out commit and resolved Git tag all match.
   Lightweight and annotated tags are supported (the tag is dereferenced to a commit).
3. The tagged commit is a verified ancestor of the fetched `origin/master`.
   An unmerged or divergent PR-branch tag is rejected, not treated as certified.
4. The evaluated source has no release/deployment privileges. Its receipt includes
   `authorizing=false`, `production_ready=false`, `production_authorized=false`.

The workflow runs fail-closed policy self-tests on every invocation and emits
`tag-trigger-evidence.json` plus Markdown in the existing 30-day artifact
bundle for matching tag events. Ordinary tag creation after the corresponding
workflow change is merged to `master` triggers the run automatically:

```bash
git fetch origin master
git tag -a readiness/v2026.10.19-rc1 origin/master -m "Readiness evaluation"
git push origin refs/tags/readiness/v2026.10.19-rc1
```

This is **not** an automatic Production release, a signed site acceptance or
proof that all 170 controls passed. The existing source-diff evaluation on
tag pushes compares the tagged HEAD with its first parent, not against every
historical release tag; live Staging evidence and independent Production
promotion approval are still separate. Protect readiness tags against rewriting
with a dedicated GitHub ruleset where appropriate. The trigger becomes
effective only once a commit containing this workflow is merged; adding a tag
to an older commit without the workflow does not retrofit this trigger.

## Run an exact-head PR Readiness check from ChatGPT / GitHub comments

Once `.github/workflows/mad4b-readiness-comment-dispatch.yml` is merged
into the default `master` branch, the enrolled owner (including the linked
GitHub account used by ChatGPT) can post **a new top-level PR conversation
comment** containing exactly:

```text
/run-production-readiness <40-character-current-PR-head-SHA>
```

The default-branch receiver listens only to newly created
`issue_comment` events on Pull Requests. GitHub Actions does **not**
support `commit_comment` triggers; the full commit identity must be supplied
in the PR command instead. Editing a PR description, posting a review
comment or editing an existing comment is **not** a trigger.

The dispatcher checks the event author against
`single_owner_safety.authorized_owner_logins` in the trusted repository
governance policy, verifies the **open, same-repository PR targeting master**
and current exact HEAD SHA, and finds an existing `pull_request`-sourced
`mad4b-production-readiness-matrix.yml` run for that PR/SHA/branch.
If the latest matching run is completed with failure, cancellation or
timeout, it requests **only an Actions rerun** using the bounded
`actions:write` permission. Completed-success or active runs are idempotent,
reported as `ALREADY_SUCCESS` / `ALREADY_ACTIVE`. Old-base runs fail closed.
The comment text is parsed as data and never passed to a shell.

Because an Actions *rerun* reuses its original triggering PR event, a PR
whose base was changed after the original run must receive a fresh normal
`pull_request` workflow first for up-to-date base-comparison evidence.
The dispatcher never authorizes a new base or infers Production readiness.

**Operational prerequisites:** the trusted receiver must first be merged
to `master`; `#429` must merge before full #426 dynamic-coverage CI can
use the historical controls baseline. Publishing a command before the
receiver reaches default branch does **not** queue a future request.
GitHub tag `readiness/v*` and manual workflow dispatch remain independently
supported as read-only entrypoints. Neither a command nor a green check
authorizes Staging changes, Production Promotion, Git merges or access grants.

## Trust boundaries

1. Historical spreadsheet observations are NOT authoritative. GitHub workflows are evaluated for the exact SHA only.
2. Missing, queued, cancelled and failed checks are NOT a successful repository CI verdict.
3. A passing matrix contract only means the data and binding are consistent; it does NOT certify WordPress runtime or sites.
4. Staging live receipts and signed, site-bound evidence come only from trusted producers. No CI outcome substitutes for these receipts.
5. Production is NEVER automatically marked Ready or Authorized; it needs an independent promotion decision, exact package/adapter identity, protected backup/restore verification, and owner approval.
6. This workflow has no release, SSH, WordPress write, secrets write, Developer, Breakglass, or Production deploy permissions.

## Editing

Edit source JSON in reviewable pull requests. Keep the original 170 IDs; new controls get new IDs.
The validator rejects duplicate IDs, missing referenced files, source-policy weakening, and removal of the baseline controls.
CI reports are generated outputs, not source or authority. For hard branch protection, an authorized ruleset administrator must separately require the status named Production readiness matrix contract.

## Dynamic Capability Registry & Coverage Enforcement (stacked feature)

Whenever a PR adds an Operation Registry ID, an Adapter family/provider, a WordPress domain overlay, a functional-gap family, a Feature 007 workstream, a literal MAD4B Ability in registrar PHP, a new PHP service or a new Admin JS/CSS asset:

1. CI compares the **exact PR base** against the **exact checked-out SHA**. No stale cached head or mutable master approximation is accepted.
2. A deterministic source-diff collector records new and retired IDs; every changed MAD4B plugin file is classified by potential impact (authorization, deployment, MCP, admin, database, automation, content, platform). It does not claim that static scanning proves runtime registration.
3. The developer adds one `reviewed_capabilities` record to `capability-coverage.json` for every new ID: `id`, `control_ids` (at least two, including an affected domain), `regression_tests` (at least one *changed in the same PR*), `owner_role`, `review_rationale` (at least 24 characters), `status: reviewed_for_ci_only`, `live_evidence_required: true`, `production_authorized: false`.
4. Removing a capability needs a `lifecycle` record with `state: deprecated` or `superseded`, reviewed rationale, and explicit replacement for supersession. Historical 170 control IDs may not be deleted; a superseded control keeps its identity with a `superseded_by` target.
5. Uncovered additions, unreviewed retirements, missing tests, stale/fabricated coverage, or self-authorizing entries make the **Production readiness matrix contract** CI check **FAIL**.
6. The generator writes `capability-impact.json`, `capability-impact.csv`, `capability-impact.md`, `capability-history-event.json`, plus `control-history.json` and `control-history.csv` (per-Control-ID exact-head observations; no CI-based live certification) in addition to the original eight readiness artifacts. Each CI artifact is run-scoped; its configured retention is 30 days. Long-lived definition history is preserved in Git commits and PR review history, **not** asserted as a permanent evidence archive.
7. Regardless of CI results, actual WordPress runtime and Staging tests plus owner-governed Production promotion remain separate. The dynamic registry only enforces review coverage; it never grants an Ability, WordPress permission, Site Profile promotion or Production deployment.

### Negative-test examples

- New Ability with no coverage: fail.
- New Ability with a preexisting untouched test: fail.
- New Ability with claimed `production_authorized: true`: fail.
- Removed capability without reviewed deprecation or supersession: fail.
- Deleted historical Checklist control: fail.

### CLI

```bash
python3 tools/production_readiness_registry.py self-test
python3 tests/production_readiness_registry_contract.py
python3 tools/production_readiness_registry.py evaluate \
  --base-sha "$(git rev-parse HEAD^)" \
  --head-sha "$(git rev-parse HEAD)" \
  --out artifacts/production-readiness
```

**Scope of static detection:** registry entries, literal `mad4b/...` references in PHP files containing Ability registration patterns, newly introduced PHP service files and Admin JS/CSS assets. Dynamically assembled Ability names, feature behavior changes without new identifiers, and external plugins still require additional runtime/reviewer evidence. The impact matrix lists changed code, but a passing static scanner is not a full code review.

## Growing readiness — three enforced directions

**1. Wider coverage (new capabilities).** Source-diff discovery now includes operation,
adapter, overlay, gap, workstream, static WordPress Ability, REST, AJAX and Cron
identifiers, plus new PHP services/Admin assets. A capability review must explicitly
choose `needs_new_control: true` and add mapped `new_control_ids` in the same PR,
or choose `false` with a substantive `coverage_reuse_rationale`. New control
definitions are proposed by impact analysis but never silently approved.

**2. Deeper behavioral coverage (existing code changes).** Every added or modified
runtime PHP source, tracked configuration JSON and Admin JS/CSS in supported
subtrees requires a persistent `reviewed_changes` record keyed by
`path` and the exact `source_blob_sha` from `git rev-parse HEAD:path`.
Include two or more mapped `control_ids`, `regression_tests` changed in the
same PR, `owner_role`, `review_rationale`, `status: reviewed_for_ci_only`,
`production_authorized: false` and `live_evidence_required: true`. Renamed
or removed entrypoints require lifecycle review. Editing implementation
without changing an Ability name still requires a new source review.

Example, when retaining existing controls:
```json
{
  "id": "ability:mad4b/feature-new",
  "control_ids": ["SECURITY-01", "MCP-01"],
  "regression_tests": ["tests/new-feature-contract.py"],
  "owner_role": "Security and Feature Owner",
  "review_rationale": "Permission boundary and capability contract were tested together.",
  "status": "reviewed_for_ci_only",
  "production_authorized": false,
  "live_evidence_required": true,
  "needs_new_control": false,
  "coverage_reuse_rationale": "Existing permissions and MCP controls already cover this feature."
}
```

**3. Historical control revisions.** In addition to `control-history.json/csv`,
the renderer emits `control-delta.json/csv` with a SHA256 fingerprint of every
control definition at the immutable comparison base and exact PR HEAD.
Per-control states are `NEW`, `REVISED` and `UNCHANGED`; these describe
source definition changes, *not* release readiness or signed live acceptance.
Run-scoped CI artifacts contain these projections, and Git history preserves
the reviewed definitions; long-lived signed evidence is a separate governed
store, not implemented by this workflow.

The comparison uses the immutable merge-base when an upstream PR base has
advanced. A source-coverage review is bound to the resulting PR tree and cannot
self-authorize Production or replace a real Staging runtime verification.
Static analysis may miss dynamically constructed WordPress registrations;
the source-change review gate still requires human judgment and same-PR tests.

## Long-term readiness architecture and policy lifecycle

Four deliberately separate responsibilities:

| Layer | Implemented source | Authority boundary |
| --- | --- | --- |
| Control/Capability Registry | `controls.json`, `capability-coverage.json` | Defines review questions; no Production authority |
| Diff and Coverage Engine | `tools/production_readiness_registry.py` | Exact-head candidate discovery; CI coverage only |
| Evidence Envelope Boundary | `tools/readiness_evidence.py` | Validates IDs/metadata and hashes; **does not verify cryptographic signatures or trust** |
| Read-only Release and KPI Projection | `tools/readiness_quality.py`, `quality-policy.json` | Reconciles CI facts and unresolved live evidence; always NO-GO without external authorization |

### Five operational KPIs

The read-only workflow generates `quality-scorecard.json` and
`quality-scorecard.md` at the exact PR SHA. KPI definitions/targets live in
`quality-policy.json`: 100% P0 source-review coverage; <5% adjudicated CI
false positives; <=10 minute p95 evaluation time; 100% independently
verified site-bound live evidence; and zero unauthorized Production promotions.

Unknown denominators or unavailable trusted sources become
`INSUFFICIENT_EVIDENCE`, **never zero or PASS**. Source-review coverage
is only a proxy for CI review quality, not site certification. Human-adjudicated
false-positive decisions, completed workflow timing, independently signed
Staging receipts and Production audit evidence are not connected by this
workflow. It does not pretend that manually supplied JSON can sign itself.

### Governed impact rule migrations

Previously reviewed impact rules cannot be modified silently. If a rule
requires correcting, add one `policy_migrations` record under
`capability-coverage.json` with a unique `id`, exact `rule_id`,
`from_sha256` and `to_sha256` calculated over canonical JSON with sorted
keys and compact separators, `owner_role`, a meaningful
`review_rationale`, a regression test changed in the same PR, and
`status: reviewed_for_ci_only`, `live_evidence_required: true`,
`production_authorized: false`. Historic P0 risk and linked controls
cannot be reduced. The migration only allows reviewable source evolution,
not independent owner approval or site mutation.

### Rollout and evidence maturity

**Phase A:** fix failing tests and preserve nonauthorizing CI/negative tests.
**Phase B:** build a reviewed baseline capability map and risk-weighted
regression inventory; verify detection against a real set of PRs.
**Phase C:** connect an external *trusted* Staging verifier and immutable
Evidence Ledger; verify signature, package hash, site identity, expiry and
revocation outside of this reporter.
**Phase D:** use authoritative completed workflow/audit samples to measure the
remaining four KPIs, and add a separately authorized Release Decision
service and approval workflow.

GitHub Actions artifacts have 30-day retention and are not a durable,
tamper-evident Evidence Ledger. This PR does **not** create signed runtime
receipts, merge a PR, change Branch Protection, grant permissions or deploy.

### Historical baseline inventory

The workflow also runs `tools/readiness_baseline.py` on the exact checked-out
SHA. It produces `baseline-inventory.json` and `baseline-inventory.csv`,
enumerating source catalog IDs and static PHP registrations, their possible
risk/Control mapping and the gap between `OBSERVED_UNREVIEWED` and
`REVIEWED_SOURCE_COVERAGE_ONLY`.

This replaces the misleading assumption that an empty historic reviewed
registry equals fully covered existing features. Even a source-reviewed item
has `live_site_verified=false` and `production_authorized=false`. The
inventory is a review backlog, not a migration that silently certifies all
older features. Dynamic WordPress registration still needs authenticated
read-only runtime census when external trust is independently available.

## Remediation: guarded risk mapping, executed regressions, safe reports

The mandatory regression policy locks the minimum runtime root,
`includes/`, `assets/`, `config/`, root PHP, and PHP/JS/CSS/JSON
extensions independently from editable coverage rules. Widening coverage
is possible, but silently shrinking the minimum source perimeter is not.
Six source classification probes must remain correct on every pull request.
Rules cannot add a generic shadow before existing domains.

Source-only review is not sufficient for new capabilities: the
`tools/readiness_test_execution.py` executor reads the exact-head
`required_regression_tests` plan and actually executes mapped standalone
Python regressions in the CI job; PHP requires a trusted PHPUnit runner.
Unsupported executors fail closed. A trivial test passing is *not* a proof
of correct behavior, and independently governed review is still needed.

All exported CSVs use `readiness_csv.safe_writer` to protect Excel users
against formula injection from untrusted descriptions and paths.

The repository workflow snapshot is provisional and nonauthorizing.
The GitHub Actions query uses bounded pagination and latest-attempt
selection; missing/truncated API data must never be reported as successful
final release CI. Completion reconciliation and authenticated Staging
evidence remain distinct release gates.

Neither passing CI nor a changed test file represents Production approval.

### Incremental source review planning

Every capability evaluation also emits incremental-source-review-plan.json.
Already-reviewed exact source blobs are reused, while uncovered changed sources
retain their existing review gaps. Candidate tests are discovered from base and
historical review mappings, plus literal source-file references in changed
tracked PHP/Python tests. Each candidate carries its current Git blob and
provenance. This includes fixture sources and lexical references that may
require an actual harness; a match does not establish executable coverage.

An existing Architecture Intelligence graph may be supplied through
--architecture-graph with its exact HEAD identity. The existing dependency
analyzer supplies declared and lexical impacted nodes separately. Missing
roots are reported, and no graph is required for the default CI planner.
Neither mode executes or approves proposed regressions, writes reviewed
coverage, or grants runtime or production authority. The original exact-source
review and test-execution gates remain mandatory.

When the coverage gate detects unresolved source changes, CI invokes the existing
readiness test executor in candidate mode. It re-derives the exact Git plan,
checks source and test blobs before and after execution, admits only already
reviewed standalone PHP fixtures (no privileged, WordPress, or paired-engine
execution), and bounds the batch by source-aware round robin. Candidate
receipts are recorded in incremental-source-regression-evidence.json.
Success is CANDIDATE_PASS_REVIEW_REQUIRED, never approved coverage.
The original coverage failure and mandatory mapped-test execution remain
unchanged. Deferred, unavailable and failed candidates are distinct states.

### Focused callable review candidates

The existing readiness evaluation emits callable-review-candidates.json in CI.
It uses the immutable focused PHP inventories for the unresolved source paths,
then indexes exact lexical test call sites and traverses uniquely defined
callables in those focused runtime files (including unchanged helper methods).
Cycles, ambiguous declarations and unresolved parent dispatch are not treated
as verified execution. The report binds test/source blobs and intermediate
call-site lines to the exact HEAD and records traversal budget truncation.
This is deliberately not whole-repository call-graph coverage, branch coverage,
assertion verification or production evidence. Neither a direct nor a
transitive candidate closes a source-review gap.

Callable review now expands the focused inventory on demand using the same
immutable Git definition discovery and inventory merge helpers as AJAX effect
review. Unresolved test entry owners are prioritized before additional
callable and class/trait references. The original source-review targets do
not change. A temporary content-addressed cache is shared by base, head,
test and dependency extraction during evaluation. The default discovery
budgets are 160 source files, four rounds and 500 search patterns per round;
they are configurable with --callable-max-files, --callable-max-rounds and
--callable-max-patterns (the original review scope is always retained).
Deferred files, unsearched patterns and extraction failures remain visible.
Expansion does not claim complete ownership, branch coverage or test assertions.

### Persistent advisory dependency index

Use --callable-cache-dir to retain the existing content-addressed extraction
cache and the dependency-search index across evaluations. The CI job restores
and saves this dedicated cache even for unresolved review gaps. Search entries
are bound to the exact Git plugin and MU-plugin tree identities, the discovery
implementation fingerprint and the normalized search batch. A documentation
or external test-only revision can reuse the index if those trees are unchanged;
runtime tree changes cause new searches, while unchanged blobs retain their
existing tokenizer/PHP-version cache identity. Corrupt entries are rejected,
failed searches are not cached, and writes are atomic. Cached paths are checked
against the current regular-file inventory. Cache data is advisory, not a
source of review approval or trusted execution evidence. Entry-owner candidates
receive priority over ordinary referenced definitions, but reachability and
runtime assertions still require independent evidence.

### Incremental callable graph fragments

The persistent advisory cache also stores resolved lexical call edges per
source fragment, keyed by exact source blob, lexical observations and the
resolver implementation. Each fragment records every positive and negative
definition, ownership, inheritance, trait and receiver-implementation lookup
that affected its resolution. The current symbol tables are rebuilt on every
run. A changed or newly defined dependency invalidates affected fragments;
unrelated fragments can be reused. Dispatch registration matching and
reachability are recomputed against the assembled current graph. Cached
fragments are not proof of execution, complete ownership or assertion coverage.
The report includes reuse, invalidation and rebuild counters.
