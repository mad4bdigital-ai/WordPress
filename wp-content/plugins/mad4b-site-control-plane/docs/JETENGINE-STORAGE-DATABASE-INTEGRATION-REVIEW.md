# JetEngine storage / native database integration review

Reviewed 2026-11-26. Definition branch baseline b90e948a04; original database integration branch baseline ccfd2e821f. This document records a proposed integration contract, not an admitted operation or executable migration.

## Reuse existing owners

All paths below are relative to ops/company-reconcile/resource-inventory-v1 in the integration branch.

| Evidence or step | Existing owner | Remaining integration |
|---|---|---|
| JetEngine local resource identity and table links | database_jet_storage.py | Join exact provider definition preimage to native table observations; distinguish shared storage from dedicated tables |
| Physical metadata census | database_schema_census.py | Bind same target identity, complete relevant table set, column and index evidence |
| Resource ownership candidates | database_resource_catalog.py | Resolve ambiguous or missing ownership; preserve target-only resources |
| Current schema preimage | database_schema_preimage.py | Independently re-read immediately before any authorized migration |
| Backup scope and readiness | database_transactional_readiness.py, database_transactional_backup_plan.py | Resolve application dependencies including definition storage; verify instance impact and capacity |
| Capture evidence | database_plan_bound_evidence.py | Bind exact backup receipt, artifact and target session to migration plan |
| Independent restore | database_restore_scope_review.py | Reuse per-table schema and row digests; count equality alone is not sufficient |

The existing dynamic operation registry recognizes database.schema.migrate as a candidate type with mad4b.schema.exact-resource-plan.v1, but its database.plan.ref.v1 enrollment path currently supports database.backup.capture only. The migration candidate is not an enrolled executor. The reviewed transactional backup planner still checks staging explicitly; do not advertise production parity for that code.

## Proposed handoff

1. Consume the exact native JetEngine definition plan, its definition and schema digests, resource kind and local identity.
2. Join the original company/site/environment and database endpoint resolver. Never infer cross-company identity from numeric JetEngine IDs or same-named tables.
3. Resolve definition storage and all affected native physical tables; include dependency closure and shared-storage ownership. If observations cannot be joined, report unresolved.
4. Classify intended change and compare observed physical schema against the native current and desired projections. A matching column projection alone is not a full DDL safety proof.
5. Reuse the existing exact-scope backup plan and independent restore evidence contracts. A backup plan is not backup completion.
6. Require a distinct admitted migration provider before dispatch. Do not encode an unadmitted operation in the backup reference or legacy command format.
7. Verify definition, complete affected schema, stable identities and preserved data independently after execution. DDL recovery is a separate compensation procedure, not ordinary transaction rollback. Reconcile actual state before retry.

Neither this review nor a passing unit test grants execution authority.

## Evidence

Tours.dev observations: two CCT tables with 53 physical columns including their primary keys, 15 records total; both InnoDB. The 51 native-visible non-primary columns match projected SQL types after integer display-width normalization. No configured custom CPT storage observed. All 45 registered relations use shared storage, with 162 links and 17 relation metadata records. These counts are point-in-time observations, not a consistent backup snapshot.

Re-ran six existing integration-branch unit suites against ccfd2e821f: Jet storage 6, plan-bound evidence 11, resource catalog 4, restore scope 13, schema preimage 6, transactional backup plan 9. Total 49 passing. No real backup or migration was performed during this review. The three-way migration classifier and native migration executor remain unimplemented/unqualified. No production authorization, deployment or merge is claimed.
