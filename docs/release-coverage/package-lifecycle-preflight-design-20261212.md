# Package lifecycle preflight — proposed design

Status: Proposed; source implementation and deployment not certified.
Baseline: fb045878ba4be9771f3f1ed3d12e68f5938205a1.
Observed Control Plane release: 0.4.157.

## Context

The official package may be verified while the installation's existing
governed-write authority needs reconciliation. The native plan currently
reports package eligibility, continuation policy, authority handoff and
execution guidance separately. A consumer must not interpret package
eligibility as authorization or complete execution readiness.

## Decision

Keep one maintenance worklist that distinguishes the existing checks:
package provenance and lineage, maintenance readiness, continuation state,
execution authorization, and post-install runtime acceptance. Reuse existing
observations rather than inventing another trust or permission mechanism.
Expose unknown evidence explicitly and retain the original blocker codes.

This is a non-authorizing diagnostic and orchestration design. Do not modify
the effective permission policy, grant records, trusted source verification,
maintenance fence, approval binding, rollback requirements or site identity
as part of this change. Any future change to installation admission requires
its own review and tests; this document is not such an approval.

## Acceptance matrix

| Observed condition | Expected diagnostic outcome |
| --- | --- |
| Verified package, incomplete authority | Package verified; continuation blocked |
| Verified package, unknown continuation | Continuation not observed; no readiness claim |
| Missing or untrusted release evidence | Package preflight blocked |
| Exact installed release | Verify installed runtime rather than reinstalling |
| Existing maintenance fence | Preserve the blocker and supported retry guidance |
| Unavailable transport | Report unavailable execution route, not authorization |
| Missing exact approval | Execution not authorized |
| Successful authorized installation | Require exact disk and functional readback |
| Failed readback | Use existing authorized rollback and verify outcome |

## Scope

Existing source: class-mad4b-scp-self-update.php, native_plan,
continuation_policy_projection, native_execution_guidance_from_signals,
and maintenance_status_projection. Reuse existing tests:
native-update-routing-runtime.php and self-update-continuation-policy-runtime.php.

No new grants, source trust exceptions, automatic permission restoration,
cross-environment authority reuse or alternate execution after a denied
operation are introduced.

## Rollout

Qualify the implementation in a new branch, build the official release
from merged source, then use separately authorized maintenance for each
site. Record exact release identity, installed version, backup/readback
evidence and authority state separately. A blocked site's status remains
blocked until its approved remediation is completed.

This proposed design does not certify an implementation, release or live site.

## Implementation increment

The native plan exposes an additive `package_lifecycle_preflight` observation after the existing plan hash. Source preflight is not archive verification; matching source requests installed readback rather than claiming installation. Unknown authority has its own nonauthorizing route state. Existing admission, permissions, plan binding, lease, rollback and grant logic are unchanged. This increment does not certify a release or authorize deployment.
