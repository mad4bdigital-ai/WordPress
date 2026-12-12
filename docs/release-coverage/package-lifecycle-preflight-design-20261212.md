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

## Maintenance worklist: authority-review boundary (2026-12-12)

Central's deployed MU-plugin `420-mad4b-host-v3-owner-console.php`
returns `mad4b_v3_admin_required` from its `view_permission()`
when a session lacks the authority-console viewing permission. This is
a denial of access to authority-review data, not evidence of a failed
archive check or a native installation admission decision.

For the maintenance worklist in every environment:

- Record the authority-review outcome independently of package verification.
  If that review is not needed for the supported maintenance route, do not
  request it as a routine prerequisite or count its absence as a package
  verification failure.
- Record an unavailable or denied review as such. Do not turn it into
  evidence that maintenance is authorized or that grants are valid.
- Use the selected maintenance route's actual authorization and admission
  requirements, including current site binding, source verification, exact
  approval where applicable, lease, rollback and runtime readback.
- An execution denial remains a stop for that operation. Do not substitute
  a different transport or principal to evade a permission decision.
- A verified artifact, successful SSH login or verified host identity alone
  does not prove authorization to replace live plugin files.
- Preserve the authority-console permission callback and its protections;
  no grants, policy flags, runtime code or deployment settings change here.

Acceptance: package evidence can be reported independently of an unavailable
authority-review observation; an unverified maintenance authorization
cannot be reported as ready to install; a denied authority review continues
to deny access to its own data. This amendment is an orchestration/runbook
clarification, not a new installer or a change to admission policy.
