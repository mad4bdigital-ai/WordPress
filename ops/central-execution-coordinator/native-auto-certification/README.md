# Native auto certification

Live source reconciliation for the existing central certification service. Missing legacy enrollment evidence is a negative result for the exact scope, never a grant. Previously reconciled receipt digests are retained as dedup history, not current authority. The signed job and independent receipt checks remain unchanged. The existing service timer remains the polling fallback. Tests run in the original project with its dependencies.

Central WPCLI lock covers observation only; reconciliation starts after release. Resource and signed-job priority are rechecked after acquisition. The original parity check uses the same admission gates. A skipped/failed reconcile cannot acknowledge a receipt without a fresh original report.

## Canonical source recovery — 2026-11-25
All five historical manifest files were byte-matched to the installed service.
Six runtime dependencies were also recovered from the original project with
exact hashes, including the original signed evidence verifier and PHP job
observer. The isolated fixture suite now runs from this source directory.
The service and scope-lineage suites passed 12 tests using fixture evidence
and mocked reconciliation. This does not prove live full-cycle certification.
No timer, service configuration, grant, signature, or tenant state was changed.
