# MAD4B Universal Full Host Authority — dynamic source candidate

## Decision implemented

For **every company environment registered by the Original MAD4B Core**, advertise `full_host_authority` as the default *requested capability preset*, including Shell, WP-CLI, SQL, plugin install, content, services, native executor, Broker, and MCP. The company catalog is dynamic; there are **no ETG, ARE, Wayfa or other tenant-specific constants**, no per-site provisioning scripts, and no wildcard credential or global tenant grant.

`full_host_authority.py` consumes three independently obtained, verified snapshots:

1. `catalog.json`: `{ "contract": "mad4b.original-company-site-catalog.v1", "target_count": N, "targets": [...] }`. Each target has `company`, `environment`, `site_uuid`, `canonical_origin`, and `host_id`.
2. `host-policies.json`: mapping from `host_id` to existing `mad4b.native-vps-operator.v1` host-policy snapshots. It does not modify those policies.
3. `verified-evidence.json`: mapping `company:environment` to `mad4b.company-full-host-authority-evidence.v1` projections emitted by the **actual independent owner/manager/broker verifiers**, not user-supplied claims. These projections contain site binding, dynamic WordPress actor, assignment revision, verified signatures and 305/native-executor readback.

Example:

```sh
python3 full_host_authority.py \
  --catalog catalog.json \
  --host-policies host-policies.json \
  --verified-evidence verified-evidence.json
python3 -m unittest discover -s . -p 'test_*.py' -v
```

### Security and operational boundaries

- All enrolled staging **and production** sites are discovered, but **production activation remains independently approved**, even though its capability *preset* includes Full Host Authority.
- `allow_production_mutation` is proposed only for each exact production site; no global flip, no universal `*` grant.
- Requested Full capabilities **never constitute authorization**. Live enforcement remains with Original Core's owner/manager authority, host signature, per-site Host Scope, 305/306/312/313 and WordPress operation admission.
- Existing legacy SSH scopes and observer `operations: []` do not confer Original Core authority.
- `ADMISSION_EVIDENCE_COMPLETE_READ_ONLY` means a read-only comparison of independently verified records; it **does not certify an operation** or grant execution.
- Full Shell and SQL also require the host's existing global `allow_general_shell` / `allow_raw_sql` flags; this tool never changes them.
- This source candidate has **no `apply`, no shell executor, no signing keys, no database write, and no production deployment**. An independently reviewed privileged policy reconciliation service and certified issuer integrations are required to activate.

### Integration work still required

Connect the source to the **live authenticated** Original Core company catalog, **independently verified** owner/manager/provenance evidence, signed host policy ledger, scoped native executor, and reconciled Original 305 pair. Add staging acceptance with rollback and independent 313 receipts before production rollout. Do not treat a fabricated evidence JSON as permission to execute.

### Connected live readback (source integration slice)

`live_full_host_authority.py once` runs the **existing** `company-unified-operation-policy.py once` through a fixed local command on the authorized central VPS and reads its fresh Original Core report and root-protected signed host policy. It computes a source-backed capability census without issuing a Grant, making any remote call, or changing tenant site files.

- Requires a registered root execution context, exact root-owned policy/readback files, and a fresh report (maximum 300 seconds).
- Each registered company/environment appears in the output, including sites that have no original Site UUID or no exact Host Scope; missing bindings are reported, never inferred.
- A scope on another host or for another UUID is rejected. Any duplicate host claim fails closed.
- Source status remains `PENDING_SITE_SPECIFIC_AUTHORITY` even with an Original 305 active pair; the operator and independent `312/313` receipts must be verified before an operation.
- Production entries are discoveries only; their activation requires a separate owner authorization and rollback evidence.

On the central staging host, **after installing this reviewed source into the authorized tooling directory**:

```sh
python3 live_full_host_authority.py once
```

Source-only CI exercises the reconciler with deterministic fixtures. Successful tests do not certify live execution or signed owner/manager issuance.

### Native SQL scope observation

The existing live authority projection now reports native SQL independently
of full shell and WordPress breakglass. It distinguishes exact host scope,
read and mutation policy flags, including the production-specific mutation
flag. The observation is not a grant, does not expose an SQL endpoint, and
never routes caller-supplied SQL to an executor. The existing native operator
must verify the real runtime target and exact command/readback; mutations
still require the original backup, rollback and execution admission.

### Unified identity provenance

Original Core, root-protected Host Scope and the original Runtime Bindings
registry are compared per discovered company/environment. A matching runtime
binding is reported separately when legacy scope identity is incomplete.
This observation does not fill missing authorization fields, certify live
runtime identity, override conflicting evidence, or enable SQL. Existing
exact-scope enforcement is unchanged.

### Multi-administrator onboarding: current provider handoff

Use the existing RBAC role catalog and history verifier; do not create a
second owner registry. Local account observation is inventory only:

```sh
python3 host_admin_observation.py root kvmadmin
python3 host_admin_readiness.py root kvmadmin
```

The account names are example nominations, not a hard-coded trust list.
A full sudo rule does not authenticate the current actor or establish an
original principal binding. A single foundational owner registration is
distinct from multiple independently assigned administrator roles.

The current manager profile requests only release-scope review, verify,
and apply; it is not a general-purpose host or tenant administrator grant.
Both profiles remain candidates.

Acceptance for the existing management-provider integration:

| Requirement | Evidence needed |
| --- | --- |
| Foundational owner | Existing Registrar verifies active registration |
| Principal binding | Original authenticated provider identifies exact account and host |
| Management provider | Original catalog and independently verified enrollment |
| Role assignment | Existing exact request and verified signed decision history |
| Revocation | Independently verified current history head and revoked role state |
| Tenant isolation | Original site binding matches company, environment, UUID, origin and host |
| Runtime enforcement | Original admission checks remain effective for each operation |
| Release acceptance | Reviewed artifact, staging readback and rollback evidence |

As observed on 2026-11-28, the installed V3 intent catalog lists eight
operations, including owner enrollment and persistent authority lifecycle,
but no host RBAC assignment or principal registration operation. The
existing readback helpers cannot issue these records. This is a provider
commissioning dependency, not an account-permission or sudo issue.
No source-only test or Linux account observation satisfies it.

### User-inherited authority: native session versus autonomous agent

A verified native WordPress user session is the default principal model for
supported WordPress operations (delegated_user in the existing Control Plane
delegation mode). Native object permissions, exact site binding, existing
transport restrictions and release-specific safeguards remain in force.
A caller-supplied user ID or an independently authenticated agent is not a
native session. A WordPress administrator is not a Linux administrator.

For direct host administration, Linux authenticates the session and enforces
the executing identity's actual OS permissions, including command-specific
sudo restrictions. Account inventory and a UID-zero service process alone
do not prove delegation from a human operator. Host RBAC readiness describes
the independent MAD4B principal/provider path, not an extra Linux login
requirement. Its diagnostic output now separates native account evidence
from MAD4B agent binding evidence; legacy blockers remain compatible.

An unattended worker or a remote API must have its own verified execution
context and scoped authority. Do not convert the local UID, a catalog entry,
or a readiness report into a remote execution grant. Host source publication
keeps its existing exact scope, immutable source, preimage, backup, rollback,
audit and admission checks. No live policy, catalog or protected executor is
changed by this read-only review.
