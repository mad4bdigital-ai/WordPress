# MAD4B Company Code Release v1

General local-Git release lifecycle: Plan -> Prepare -> Apply -> Readback -> Rollback.

The source of truth is a reviewed full Git commit SHA; artifacts are read from immutable Git blobs, not mutable working-tree files. At execution, the original root-owned FAORE Native Operator dynamic resolver verifies the exact site profile, Coolify service and database, current PHP container, and Docker mount. The pinned plan must name the currently verified container: any container rotation requires a fresh Git plan and a new independent Broker grant. A stale static container alias in the host registry cannot be used as an identity shortcut. The release request identifies the company, environment, site UUID, exact target filenames and expected target preimage SHA256. The fixed root-owned policy constrains the source repository, company identities, runtime registry, Docker mount, destination files, and pinned Broker Ed25519 public key. The same policy pins one root-only receipt directory, preventing replay of a signed grant against an alternate ledger.

Plan is advisory and does not modify the site. Prepare stores a private persistent recovery backup without touching WordPress. Apply checks a separately issued signed Broker grant bound to the plan, action, company, environment, site UUID, expiry and nonce. It rechecks the native company runtime binding and container site mount, atomically installs files, performs hash readback and PHP lint, and automatically rolls back on failed verification.

Rollback requires a separate, valid Broker-signed action plus a successful previous Apply receipt, and refuses intervening edits. Receipts are independent host records: original_313_receipt remains false until the original company Broker issues its own 313 receipt.

No shell commands can be supplied in a release manifest. No WordPress database changes, publishing, pricing changes, user grants or broad file-system writes are authorized by this module.

## Company-agnostic behavior

The host policy maps an exact company:environment binding to target root, container, site UUID, canonical origin and explicit files. Staging, Production, QA and other registered environments use the SAME rules: there is no environment-name-based override or separate production_enabled switch. The release executor contains no Wayfatours-specific paths. Wayfatours is the first request fixture only.

## Capability ownership, not file retention (source/tenant parity)

`company_code_release.py` now calls the existing plan/confirm/apply/readback
path's **read-only** `capability_owner_snapshot` rather than using any protected
MU filename inventory. The snapshot is hashed into the immutable release plan;
`confirm_plan` rechecks it before an independently signed Apply and after write.
It neither changes the approved path catalog nor creates a grant.

The Commerce native adapter layout `legacy-mu-tree/shared-product-core/adapters/` is recognized for owner observation under the same transition fence as `src/` and `modules/`. An optional exact `owner_class` records its declaration file separately from hook evidence; it confers neither semantic parity nor transition authority.

The ownership graph is discovered dynamically from `mad4b-portability.json`
profiles (contract `mad4b.plugin-portability-profile.v1`) in **both**:

- the exact source Git commit's plugin manifests; and
- the enrolled tenant's current plugin manifests and MU/plugin file preimages.

`company_specific_legacy_mu_replacements` records describe a **capability**
transition: `legacy_file` -> `replacement`, scoped by the actual plugin
manifest and its reconcile contract. A legacy MU file is not protected forever:

- **Legacy owner still live:** continue bounded maintenance of the current
  legacy owner under the existing file CAS and signed Broker authority.
- **Canonical plugin already installed, MU physically retired:** updating the
  canonical module is permitted, subject to existing allowlist, signed grant,
  tenant binding, PHP/WordPress acceptance, and independent readback. The old
  file need not be restored to satisfy an inventory count.
- **Both files physically present:** file presence alone is **not** proof of
  runtime ownership. Replacing the plugin's owner module must stop until a
  separate original, read-only **runtime-owner and semantic-parity receipt**
  proves that the MU is not the active handler. The current generic file release
  deliberately cannot issue this receipt or migrate two active handlers.
- **Both owners in one ordinary file release:** fail closed. This executor does
  not implement atomic MU retirement / plugin activation as a filename rename.
- **Source-only migration metadata:** also applies to the tenant. Missing
  target portability metadata cannot silently hide a source MU->Plugin move.
- **Conflicting source and tenant owner mappings:** hold and reconcile the
  *capability*, not by overwriting either site or permanently pinning the MU.
- **Unrelated MU files:** not protected, blocked or auto-deleted by name/count.

A verified migration is a separate owner-lifecycle transaction: read current
hook/class owner, preserve live tenant settings and translated Elementor/JetEngine
conditions, compare behavioral contracts, check one active handler, then perform
an original signed tenant write, independent runtime readback, and rollback if
not equivalent. This code's snapshot is an admission fence, **not** a claim that
such a signed migration or full operational parity is already implemented.
It never changes the WordPress database; Elementor document writes remain with
the original native Elementor/CAS provider.

The owner index rejects unsafe paths, duplicate owners and unexpected profile
changes. Git Worktree changes cannot alter a pinned source migration, and a
concurrent MU reappearance invalidates an already approved canonical plugin
plan. The manifest's free-text `replacement_activation_check` is informational;
it is **not** executed or trusted as a runtime proof.

## Multiaxis release hardening (source-only, additive)

The canonical signed release path now checks more than a file SHA:

| Dimension | Release-time proof | Boundary |
|---|---|---|
| Functional ownership | Source-Git and tenant Portability Profile lineage, migration contract fingerprint, single-target owner graph | Does not infer active hooks or permit automatic MU retirement |
| Dynamic admission | Registered immutable catalog component → plugin or MU code/assets, plugin feature in tenant-portable profile | Requires unchanged per-company policy, signed Broker plan, exact source equals target for dynamic paths |
| Tenant state | Actual tenant portability profile SHA, plugin identity and current feature inventory | No imported source demo options, WPML settings or Elementor document writes |
| Dependency | Literal PHP `__DIR__` requires/includes resolved against the **target** runtime; missing includes denied before any write | Dynamic variable includes cannot be proven statically; mandatory post-apply WordPress boot remains |
| Concurrency | Target file preimages, non-target dependency SHA, source Git SHA, actual container/site binding and profile changes | Conflict means fresh plan, never silent overwrite |
| Readback | Executor-time original CAS plus independent file SHA, PHP lint, WordPress bootstrap | Native Elementor content must be handled by its separate original WP CAS provider |
| Incident & rollback | Protected backup, separate signed rollback grant, `ROLLBACK_UNVERIFIED` incident for concurrent edits | No success claim or nonce replay while rollback evidence is missing |
| Runtime owner observer | `runtime_owner_observer.php` observes loaded class origins and WordPress hook callbacks | Read-only, **not** an independent functional-parity certificate or signed migration grant |
| Regression automation | `.github/workflows/mad4b-capability-owner-release-contract.yml`, Python contract + PHP observer fixture | Host production rollout still requires original first-party enrollment |

### Dynamic catalog: portable native Plugins

Existing MU component catalog entries remain valid. A new native Plugin
component may declare `id`, `files` and `capabilities`, where each capability
must appear in that Plugin's **immutable Git** `mad4b-portability.json`.
The profile must identify the same plugin and explicitly require
`scope=tenant-portable`, `sensitive_central_authority_not_included=true`,
and `financial_or_customer_data_automatic_write=false`.
The catalog cannot bundle two Plugins into one component, duplicate a path,
include vendor/tests/uploads paths or redirect source blobs to another target.
No catalog entry on its own is write authority. A signed Broker grant,
original execution enrollment, host policy and precise CAS are still mandatory.
Source-only manifest review never means the tenant has already activated it.

A legacy plugin slug such as `commerce-composition` is no longer an engine
constant. Non-prefixed plugins require a tenant-portable, identity-matching
immutable source profile with explicit relative `release_files`, the exact
file's membership in a typed component, and explicit per-company host target
enrollment. All three are mandatory. Source and target must be identical.
The existing prefixed-plugin rules are unchanged. This does not grant
financial execution, change activation, or remove the original signed Broker
grant requirement. Profiles without an exact file declaration are not
eligible through this route. A source change is not an installed host policy;
earlier non-prefixed plans must be replanned against the new profile contract.

### Observability and evidence

The read-only WordPress observer reports plugin and legacy file SHA,
actual `get_included_files()` membership, declared PHP class origins and
callback counts in the real `$wp_filter`. It distinguishes observed legacy,
canonical and dual-hook states, but does not execute a replacement, import
translations, inspect customer bookings or claim semantic parity.

A real Wayfatours readback observed 3 legacy hook callbacks vs 0 canonical
for the portable Options Bridge. Tours.dev's alias is implemented by the
native Plugin, without the legacy MU file. Neither state authorizes an
automatic owner transfer. The independent signed transition still needs
field/option parity, WPML group retention, one active handler, production
feature smoke tests and post-apply receipts.

Full release acceptance should run the immutable Git + tenant CAS contract,
actual Company runtime metadata, original 306/312/313 authority, Elementor and
JetEngine semantic reconciliation, native WPML coverage, asset-cache/cold-load
checks, independent browser behavior and an approved rollback. This release
module handles **code files only**; it must not duplicate Elementor/JetEngine
DB writers or claim their success.

For the production fail-safe journal, just-in-time CAS, prewrite syntax
verification, interrupted Apply/Rollback recovery, review dimensions and
operational limits, see
[`docs/transaction-journal-cas-audit-v1.md`](docs/transaction-journal-cas-audit-v1.md).

## Files

- company_code_release.py: host release planner, original-305/312/313-aware non-authorizing doctor and signed executor.
- company_lifecycle_broker.py: generic per-company read-only bridge to original enrolled WordPress 305, original 312 verifier and 313 registered handler inventory; the old staging diagnostic is not a production execution permission.
- original_313_code_release_contract.py: pure, source-only exact original 306 Job / 312 claim contract with immutable Git+plan command digest and independent host readback projection. It does not sign or dispatch anything.
- original_313_enrollment_gate.py: pure candidate metadata projection; even an all-true test fixture cannot add a digest to the running original worker. It requires separate first-party enrollment and independent 313 receipt handler.
- tests/test_original_313_contract.py and tests/test_original_313_enrollment.py: original claim, signature-scope and unenrolled-provider negatives.

### Original 305/306/312/313 integration

The running 306 worker binds allowed operations to a SHA-256 digest of an exact WordPress CLI argv array, not a generic executor name. The candidate operation uses fixed argv ["mad4b","company-code-release","apply","--plan_sha256=<exact-sha256>"]. The canonical command SHA is computed using the same compact JSON-array hash as the original worker, then bound to one immutable local Git plan and an enrolled company UUID.

Before activation, original first-party authority must register the exact operation and its 313 independent handler and verify the existing WordPress Broker dispatch Ability. It must also have a real eligible original 306 Job and 312 command-hash authorization, a pinned host release policy, and a separately signed plan-specific release grant. The current original 313 worker has no company.code.release handler, and neither this source code nor synthetic metadata can register it. Do not copy a patch directly into the live worker as a substitute for original enrollment, or claim an original 313 receipt from a local hash readback.

A local source-only test never changes production. The previously denied Wayfatours Production Validator deployment remains unchanged and awaits that actual operation enrollment.

- tests/test_release.py: hermetic release, rejection, backup and rollback tests.
- policy.example.json: NOT an installed or execution-authorized policy. Its Wayfatours PHP container is the exact dynamically verified snapshot as of 2026-11-08, not a permanent alias. Refresh it through the original resolver before any new plan.
- operation-catalog-candidate.json: pending Broker enrollment descriptor; not live.
- overlays/wayfatours/: reviewed first release candidate code, committed to local Git.
- requests/wayfatours-content-readiness.request.template.json: fill in the full immutable local commit SHA when planning.

## Commands

For offline testing:
    python3 -m unittest discover -s tests -v
    python3 company_code_release.py plan --request /private/request.json --policy /private/preview-policy.json
    python3 company_code_release.py doctor --plan /private/plan.json --policy /private/preview-policy.json

After independent authorized native company Broker enrollment, using the fixed root-owned policy at /etc/mad4b/company-code-release-policy.json and an exact Broker-issued grant:
    python3 company_code_release.py prepare --plan /private/plan.json --receipts /private/receipts
    python3 company_code_release.py apply --plan /private/plan.json --grant /private/grant.json --receipts /private/receipts
    python3 company_code_release.py readback --plan /private/plan.json
    python3 company_code_release.py rollback --plan /private/plan.json --grant /private/rollback-grant.json --receipts /private/receipts

Acceptance checks are an allowlisted set of exact runtime checks: wp_boot and copy_coverage_readiness. The Wayfatours source request requires both, including the live Copy Coverage producer hook, the Readiness discovery contract and the bounded shape of emitted Copy Coverage advisories; a failed check triggers rollback. Other unrelated Content Readiness findings may legitimately make the site's global complete flag false, and must not turn a correctly installed Copy Coverage adapter into a false deployment failure. They remain visible to normal Content Readiness diagnostics. An attacker cannot submit arbitrary shell commands or PHP as an acceptance hook.

The production CLI deliberately ignores user-supplied policy paths for mutations. It requires a fixed owner-protected policy and a separately signed grant, never issues its own grant, and does not accept a GitHub PR as production authorization.

## Current rollout boundary

This local Git branch implements the module, tests and release artifacts. It does not install the privileged host operator, register the native Broker Ability, install an authority policy, mint a signed grant or deploy Wayfatours Production. Earlier security denial remains binding. Catalog registration and independent 313 receipts are a separate required deployment gate. A Git commit or PR merge is not proof of running production functionality.


### Original 313 Host & Independent Readback — source candidate

The source-only module original_313_host_handler.py includes a fixed-plan host CLI for an ALREADY registered and original-312-verified Code Release Job. The production entrypoint re-verifies the LIVE original worker and 312 authority itself: callers cannot pass a boolean claiming enrollment or a fabricated 312 response. Before any execution it checks the real 306 worker digest table AND the original 313 executor operation choices, then verifies the exact company/site/origin identity, a real original 312 grant tied to the same job, an independently signed host release grant containing original_job_id, a root-owned pinned production policy, and a one-use private receipt ledger. It has no API to issue a Job or to enroll itself.

The source-only original_313_independent_readback.py separately checks the original 312 claim, the signed plan grant, exact pre/post release SHA-256, root-only host receipt, current runtime/Coolify binding, and WordPress acceptance. Its success state is HOST_READBACK_VERIFIED_PENDING_ORIGINAL_313 — not a certified central 313 receipt. Original 313 WordPress finish/receipt endpoint still requires first-party enrollment and separately signed receipt evidence; it is NOT silently installed or implemented by a local readback.

The environment-neutral host policy at /etc/mad4b/company-code-release-policy.json, original worker handler, original provider dispatch Ability, independently signed 306/312 Job, and original 313 finish are NOT active for this operation. Do not invoke the candidate executor via SSH as a substitute for an enrollment refusal. All tests are fixture-based or local temporary-file tests; they are not a Production acceptance run.


### Environment-neutral Code Release lifecycle

The host release executor does not special-case staging, production or QA.
A valid exact company:environment entry is required, but labels do not
change eligibility. The original 305 enrollment, exact original 306 Job,
original 312 signed scope, independent broker release grant, unchanged Git
source, exact target preimage, pinned protected host policy, and original 313
receipt remain mandatory for every environment.

The existing generic MAD4B enrollment dispatcher remains Staging-only
and explicitly denies Production mutation for *all* of its other registered
operations. The environment-neutral Company Code Release must use its own
originally enrolled native Broker execution lane instead; this source
change is not a waiver of the dispatcher and does not install a new
Production authority or route around a previously denied release.

Tests cover staging, production, QA, wrong environment signatures and
non-enrolled targets. Tests use isolated temporary fixtures; none is a
live Production Apply.


### 313 proof contract gap (verified against original live Central)

The original Central WordPress 313 proof verifier loaded from mad4b-platform
currently advertises mad4b.native-313-independent-host-proof.v1. The
original 306 worker lists exact read and plugin install operations, not
company.code.release. A host-side SHA readback is NOT an original 313
WordPress receipt; installing the new handler alone is not sufficient.
The original first-party 313 WordPress proof contract must separately
admit the code-release operation and its independently signed evidence.
No local preview or fixture marks this complete.

### Dynamic 306/313 integration
The Host handler accepts an actually installed first-party dynamic registry and immutable enrolled plan, or legacy original Worker registration. A local source preview alone is not authority. See ../dynamic-operation-registry-v1/README.md.

### Original 305: Native CLI without WordPress --user

The first-party 305 intake must not reject all WP-CLI solely because WP_CLI
is true. integrations/patch_305_native_cli.py provides a separately signed
Native VPS route for existing company wpcli.full grants, not a WordPress
user impersonation.

The original REST owner, nonce and Unified Administrator paths remain
unchanged. The signed Native path checks the exact company, environment, site,
host, original Grant, enrolled actor ID, method, route, body SHA-256,
short expiry and one-use nonce. It then evaluates the original delegated
operations.write entitlement. No wp_set_current_user or --user is required.

Native CLI can only use the enrolled commands and command-readback routes;
it cannot mint grants, register transports or revoke owner authority.
Original sealed-argv, Broker 306, signed 312, Host Policy and independent
313 remain unchanged. Signature replay, revoked Grant and changed body
fail closed. Isolated hermetic PHP tests under tests/ use synthetic keys.

### Permanent pinned recovery guard

The actual original 305 has a first-party, known-hash restoration guard running
at the beginning of the existing 30-minute original source-release timer.
Its reference source is the pinned version of
integrations/305-firstparty-native-no-wp-user.php, with SHA-256
55a305f2b216f06344f8686e44b2d41b3b2c50a4accc8e1c9eb50fe66efec1e3.
Only two known older source preimages can be restored automatically; a newer
unknown revision is never overwritten. The registered guard's source and timer
are in integrations/guard_original_305_no_user_release.py and
integrations/mad4b-original-source-release-with-305-first.service.

Read-only checker:
python3 ops/company-code-release-v1/integrations/check_original_305_no_user_regression.py

The scheduled one-shot source-release job also manages other independent
modules; a failure in one of those later modules must not prevent its
first original 305 guard from running.

### Original 313 v4 / 306 signed preclaim source guard migration

The 30-minute original source-regression timer previously pinned the legacy
313 v3 verifier and pre-dynamic 306 Worker. This made the original unit stop
with UNKNOWN_RELEASE_SOURCE_DO_NOT_OVERWRITE, even though the actual VPS
was running independently accepted 313 v4 and job-bound signed Grant preclaim.

integrations/guard_original_313_v4_release.py pins the independently
validated 313 v4 verifier to the exact Git snapshot at
ops/dynamic-operation-registry-v1/php/313b-first-party-dynamic-v4.php.

integrations/guard_original_313_worker_preclaim_release.py pins the current
306 source to the same, independently checked, no-grant-fails-closed Worker
snapshot at ops/dynamic-operation-registry-v1/integrations/claimed-job-worker-signed-grant-preclaim.py.

Both continue to restore only specifically known older preimages, preserving
private rollback receipts. An unknown/newer hash is never overwritten.
The original scheduled source-release service is updated to select v4 and
signed-preclaim guards by name and to retain the full original guard chain.
These guards do not issue 305 Jobs, Broker Grants or 313 receipts.


### Tours.dev live source — exact staging preview (non-authorizing)

Run the **existing** `company_code_release.py live-staging-plan` on the enrolled
VPS only, after enrolling the two `live_source_staging_preview_targets`
with `preview_only: true` in the Root-owned policy. This reads the pinned
778-file Tours.dev LIVE source manifest/package, independently verified
V146 five-site identities and V149 offline-restored Staging plugin preimages.
It emits exactly scoped changed/missing file digests and leaves tenant-only
files untouched. It does **not** copy files to a remote host, sign a grant,
register a new executor, or modify Original305/312/313; its output **cannot**
be passed as a v1 signed apply plan. The existing `targets` and signed
Git-backed apply/rollback semantics remain unmodified.

Any future remote apply requires a separately reviewed first-party operation,
verified full backup/restore, current owner/Original313 evidence and exact
per-site signed authority. No SSH transport or preview scope substitutes
for that authority; do not upgrade rc.127 using the stale rc.104 pointer.

### Canonical migration review (read-only)

Run from the exact reviewed integration checkout on the trusted host:

    python3 -B /opt/mad4b-company-provisioning/bin/release-source-preflight-v1/central_source_identity.py | python3 -B ops/company-code-release-v1/canonical_migration_review.py

The review compares the original enrolled provider index and SHA-pinned components with the selected canonical Git candidate, and verifies immutable historical plan blobs through the existing canonical reader. It is deliberately non-authorizing. It neither changes the live policy nor enrolls a provider, issues grants, rewrites historical plans, declares a prior job terminal, or permits worktree retirement. Full original lifecycle and rollback qualification remain mandatory. The candidate manifest drift must be reconciled through the original provider upgrade, not by replacing the live pinned manifest.

### Canonical provider V6 source candidate (not enrolled)

The source manifest now pins the canonical read/identity, preflight and worker Python helpers alongside the original code release components. The local helper loader also verifies the exact source policy JSON, rejects untrusted files and avoids reusing same-named modules already loaded by another provider. The source preview index is updated only for this candidate. Selected isolated tests: helper closure 3, manifest closure 3, canonical/legacy release tests 120. The original live Registry remains V4. Host Source Release V8 shares the core dependency and requires separate shared-dependency qualification; historical V7/V8/V9 source manifests are not rewritten. No combined registry validation, provider enrollment, policy switch, historical rollback qualification, grants or live release is claimed. The old worktree must remain until the actual original lifecycle and provider upgrade are qualified.

### Canonical provider V8 source reconciliation

The selected central source resolver, preflight worker and source policy have
advanced since the V7 candidate. V8 pins their current reviewed bytes and the
original release engine; the preview index is not an installed registry.
The local helper loader also checks the exact non-executable policy JSON.
The existing host provider has shared dependencies and needs coordinated
qualification before installation; do not rewrite historical manifests or
replace an enrolled provider outside its original upgrade lifecycle.

### Joint canonical source candidate

The Company V8 and Host V10 source manifests now share the same exact
company-code-release core digest. Host V10 also pins the existing read-only
create review dependencies used by the current native source publisher.
The historical Host V9 manifest remains unchanged. Joint registry tests
use temporary fixture keys only, retain both original command contracts,
and reject stale shared core pins. No live registry index or policy is
updated by this source candidate.

The existing canonical migration review also reconstructs the complete
enrolled operation set in a temporary directory using both source candidates.
It verifies all shared component pins, exact original command and evidence
contracts, and the helper policy JSON. It reports exact before/after hashes
and generated index separately, retaining old manifest files via versioned
candidate names. It is read-only qualification, not an installer or authority
grant.


## Native user authority boundary (release policy review)

The intended user-inherited model uses the authenticated user's actual native
permissions in the originating channel, never a caller-supplied identity.
Direct OS administration and WordPress administration are distinct contexts.
A WordPress user is not a host principal; an unattended root worker does not
prove an authenticated user's delegation. Native permission checks and
transport restrictions continue to apply.

The admission doctor now labels the existing HOLD as independent Broker
release readiness and reports native-user release provider availability
separately. A missing Broker enrollment is not a diagnosis of Linux account
permissions. The native-user release provider has not been verified for this
executor; neither lane is authorized by this diagnostic. No fallback from
a refused Broker operation is permitted. Existing Apply and Rollback grant
verification, target scope, source/preimage, locking, backup and independent
readback remain unchanged. Any future native-user publication integration
requires a verified original entrypoint with equivalent operation-level
authorization and transaction guarantees.

### Native policy discovery in the architecture graph

The existing immutable PHP token inventory recognizes literal versioned
contract identifiers emitted through the native policy hook namespace
(mad4b/native_*_policy/*). The graph exposes native_policy_candidates,
grouped by exact hook and contract ID, with emitter and subscriber source
locations, blob identities, placement and declared release component
candidates. File-level source dependency candidates are bounded and
explicitly non-causal; they are not a complete call graph. Dynamic
contract IDs remain unresolved, multiple emission sites remain visible,
and test-path candidates are excluded. Argument payloads are not
recorded. Newly named policy contracts in this protocol require no
policy-specific extractor changes.

Discovery does not register or qualify a policy, infer semantic behavior
from its name, prove runtime activation or ownership, or authorize
execution. Existing typed runtime/browser contracts and qualification
rules remain unchanged. Runtime emitter/source correlation and explicit
qualification descriptors are separate subsequent work. A focused scan
does not certify complete inventory coverage.

### Runtime native policy evidence

The optional MAD4B_Architecture_Runtime_Policy diagnostic observer attaches
to the WordPress all hook only during an explicit observation window.
It recognizes the versioned native policy protocol, keeps request-local
object ordinals, and records direct global do_action callsite path,
line and on-disk source fingerprints. It does not retain payloads,
execute policies, change their decisions or enable policy-specific
subscribers. Samples are bounded; indirect, unknown and unsupported
emission sites are unresolved. On-disk source hashes are not opcode
attestation, and event order is not a complete causal trace.

The architecture review accepts a trusted out-of-band JSON array via
--runtime-policies. It compares the exact hook, policy ID, file, line and
Git blob with the existing immutable graph. Source drift, absent and
ambiguous emission candidates are distinguished; the report does not
certify ownership, qualification, full execution coverage or authority.

The isolated runtime-policy-readback.php exercises the existing service
and home destination owners with their persisted synthetic JetEngine
queries, using exact source copies at their original relative plugin
paths inside the disposable fixture. The three observed emission sites
match the immutable Git inventory. This is opt-in diagnostic evidence,
not live deployment or proof of all discovered policy contracts.
