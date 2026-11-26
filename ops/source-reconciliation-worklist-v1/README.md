# Reconciliation worklist v1

Root finding: the source-selection preflight compares the entire owned live inventory while the candidate package manifest covers the Control Plane shipping files. A live baseline and a forward candidate are different artifacts. Treat every delta as open until exact source, dependency, behavioral and target-scope evidence exists. A historical match is a candidate, not a release approval. Keep the current signed host preflight and original authority chain unchanged.

This offline planner groups the original delta list into shared source recovery, site overlay review, untracked provenance recovery, semantic merge preserving successor, and new component review. It never reduces original conflicts. It binds each worklist to the source commit, target inventory and original plan digest, and includes the peer inventory digest. Stale historical hashes cannot qualify a path. No signing, install, authorization, live writes or changes to the worker are implemented. Re-run with fresh inputs after source changes.

Run: python3 plan.py --receipt <current-preflight.json> --history <ref-scan.json> --peer-inventory <peer-inventory.json> --output <worklist.json>
Tests: python3 -m unittest test_plan.py -v

Observed on 2026-11-24: all 580 deltas retained; 127 shared recovery, 53 overlay provenance, 165 unmatched live provenance, 216 semantic merges, 19 new components. 6 unit tests pass. Actual worklist conservation passes. Do not infer certification from these results.

Future architecture: recover a complete immutable live baseline first, keep exact target-specific overlays explicitly versioned, and separately review forward-release changes with regression and rollback evidence using the original approved release mechanism. This tool is not that release mechanism.

## Completed report worktree retention

At task completion, after tests pass, the exact commit is merged, reports are
stored outside the checkout, and the task owner has stopped all its workers,
run `worktree_retention.py` with the integration checkout, report root,
completed checkout path and full commit SHA. Default mode is review only.
The explicit `--retire-completed` flag retires only that checkout using
normal Git worktree removal (no force). Preserve the JSON outcome alongside
the task report. Do not run blanket cleanup across parallel workstreams.
A clean checkout and a process cwd scan alone do not prove task completion.
This helper is not a scheduled service and does not delete branches, volumes
or evidence files.

Fleet review: use `plan.py --fleet --receipt <original-preflight.json> --output <fleet-worklist.json>`. Groups only byte-identical original delta rows across discovered targets, including both content hashes and policy disposition. Validates each original plan digest and keeps every target obligation open. Review reuse is not release certification or a conflict reduction. Different target preimages stay separate. The single-site historical review remains unchanged.

Callback contract review (`callback_contract.py`) compares literal named registrations by hook, callback identity, priority and accepted argument count. It does not evaluate PHP, infer ownership from a shared hook, or classify an existing test filename reference as behavioral evidence. Dynamic expressions, anonymous callbacks and ambiguous class context remain unresolved. Use the result to prioritize original behavioral suites, not to retire legacy code.

For bulk callback reviews use `review_batch` with receipt-bound legacy and candidate bytes and the existing test inventory. It indexes exact test basename references once instead of rescanning the entire test corpus for every candidate. Preserve the previous single-file API; reject stale content hashes. Reuse one immutable Git archive per source generation. On an opaque transport error, inspect the existing receipt before retrying; a missing response does not establish that work stopped. The 2026-11-26 replay matched all 58 rows and 375 candidate comparisons against the original report, with 1,803 test files. The replay does not include a new preflight or candidate discovery. No transport deadline or release gate has been relaxed.

Optional fleet storage evidence: supply `--storage-review <exact-receipt-bound-review.json>` with `--fleet`. The static source scanner in storage_contract.py recognizes only bounded literal option/meta API calls and table-prefix references, indexes each source once and distinguishes operation modes. Sensitive-looking identifiers and user/comment metadata are excluded; no option or business values are read. A reference is not a declared JetEngine field, ownership, DDL, activation, or migration approval. Constants, runtime-generated keys and CCT field layout remain for original native observers. Preserve all original obligations and reject mismatched report generation or incomplete coverage.
