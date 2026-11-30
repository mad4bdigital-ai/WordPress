# Provider-scoped scheduled Content Readiness reconciliation

The original scheduled runner, tenant opt-in, exact-plan confirmation, shared
ledger lock, audit, storage bounds, and existing scope-specific closure rules
remain mandatory. This change does not enable MCP Write or authorize deployment.

Discovery separates native, shared external, listing media, content completeness,
locale experience, geo quality, brand experience, and presentation integrity.
An incomplete group contributes no findings to the scheduled partial reconciliation.
A partial reconciliation accepts only findings from complete groups; cross-group
identity conflicts and global capacity overflow fail closed. Historical unknown
ownership is retained. Absent findings can resolve only with known completed scope
and existing rule coverage. Shared external and listing media findings cannot be
resolved by absence in a partial run because their legacy interfaces do not
supply independent provider completion evidence.

Only the private path reached from fresh original scheduled discovery accepts
partial coverage. Public reconcile callers retain the complete-scan requirement.
The existing audit records scan_partial separately from scan, with scope status,
and the original CLI plan and scheduled runner both observe the configured scan
interval after a partial result. Partial is not complete coverage certification.

Verification: focused provider-scoped-reconciliation.php uses an isolated ledger
and the real reconciler; it does not run live WordPress discovery or change tenant
data. The older isolated-contract.php fixture lacks get_post_status() required by
the pre-existing source_backed_hotel_pickup() implementation and was not credited
as passing. Shared external hook producer-specific completion receipts, selective
retry, and release/live verification remain follow-up work.

Follow-up verification: discovery exposes bounded source failure reasons and a
separate closure_covered field. Stale locale evidence and content-completeness
unknown observations are not evidence that an old finding has disappeared.
Non-array producer payloads cannot be interpreted as empty complete results.
The focused fixture now exercises the actual scheduled discovery-to-ledger
path, including independently failed presentation and external sources and
interval throttling. No tenant storage is involved in these tests.

Independent external recovery: when the shared legacy aggregate fails, the
original, currently registered CP4 cost and Transport PDF discovery providers
are independently re-evaluated once within the same scan. Each must return
its own complete source-bound results; original admissible and can_resolve
checks remain mandatory. The central validator is reused unchanged. No arbitrary
callback invocation or reordering of the shared filter chain is introduced.
A healthy aggregate is not repeated. Other shared-hook producers remain grouped
until their own independent coverage contracts are verified. This is not a
persistent selective retry queue or a live deployment; the focused regression
fixture uses stand-in providers and the real central validator and reconciler.

Extended native recovery covers Destination Term Meta and Media Origin Integrity.
Term coverage must match the exact current site, taxonomy and issue count, and
closure still calls original can_resolve. Media requires a complete read-only
site-bound census with exact count; independent media recovery never closes
absent findings. A thrown legacy filter exception is isolated as incomplete.
WPML, photo quality, policy intelligence and other legacy producers remain grouped
until their complete coverage and inter-producer dependencies are proven.

Bounded selective retry: the existing CLI scheduler now shares a read-only
scheduled_window contract with the original scheduled runner. After a scheduled
partial full scan, at most one retry is due halfway through the configured full
interval (minimum 15 minutes; no extra retry for a 15-minute interval). Only
failed independently registered scopes are eligible, excluding unavailable
providers and identity conflicts. The exact previous audit receipt, site UUID,
and current policy digest bind the selection; the CLI plan includes the mode,
scopes and basis digest, and the runner rejects a changed window. Retry outcomes
are recorded as scan_retry or scan_retry_failed, never as full coverage. The
next full scan retains its original due time. No extra timer or resource gate
change. The original ledger reconciliation, source closure rules and tenant
policy still apply. The focused isolated suite exercises 50 cases including
successful and failed retry, unchanged full cadence and stale-plan rejection.

## Canonical integration requalification, 2026-11-25

The scanning and reconciliation traits now own the restored behavior; the
legacy monolithic class is not reinstated. All 50 provider-scoped assertions,
77 isolated ledger assertions and 9 closure protection assertions pass.
The earlier fixture failure recorded above is historical, not current.
Live scheduled execution and release acceptance remain independent gates.
