# Central coordinator local source reconciliation

Exact live coordinator code and tests, private-host systemd unit definitions, and reviewed source identities. The original runtime remains the authority for execution. This directory is outside the WordPress package. Registry manifest hashes establish internal byte consistency only; they do not establish signed approval or close a HOLD. No signer material, credentials or signed grant is included.

## Forward-only baseline transition review

Run python3 -B guard_baseline_review.py to inspect the original installed guard and exact baseline bytes. The proposal binds the prior manifest, observed inventory and guard verdict. It never writes pins, signs or authorizes. Local release review includes this fleet observation without altering the selected target router verdict. Independent signed transition admission and deployment of this review source are separate prerequisites.


### Guard Baseline lifecycle observation

The existing release review now reports the guard generation, exact component
evidence match, current/selected release head distinction, and original intent
catalog observation in fleet_guard_baseline_lifecycle. The supplier adapter
revalidates the existing review digest, guard proposal, test fixture, site set
and all five current dependency files per site; other components need their own
review evidence. No new signer, registry entry, authority, release or baseline
change is introduced. The proposed guard.baseline.transition identifier is a
catalog discovery target only, not an executable operation. Catalog presence
alone never verifies a signed transition. A valid original transition admission
and its independent verification remain prerequisites to applying a new
baseline. This implementation is a read-only review lifecycle, not the
authorizing registrar or a substitute for original execution gates.


### Unified protected-component evidence

All protected components are discovered from the original guard manifest and
reported in the same mad4b.guard-component-evidence.v1 envelope, with exact
site rows, prior/current file hashes and guard generation. A digest binds each
packet and the complete inventory. Unchanged components require no transition;
this is not a behavioral-test pass. Changed components without matched
behavioral review remain pending. The legacy supplier evidence adapter is
retained only for its existing receipt format and normalized into this same
contract. No generated packet is authorization or signed transition evidence.
No new authority provider or activation route is installed.


### Protected configuration resource candidate validator

protected_configuration_resource.py defines a typed structural validator for
forward_only_guard_manifest_v4. It accepts only externally supplied candidate
bytes, checks exact previous bytes and observed change set, and rejects any
change to protection scope, paths, invariants, exclusions or authority flags.
It creates neither a candidate manifest nor an executable plan. Structural
validation does not confer behavioral approval, resource ownership, a signature
or publication authority. The existing Native Source Publisher currently
rejects JSON and the live guard resource is not enrolled in its host-owner
catalog. Integration requires separately reviewed original publisher ownership,
typed-resource admission, signature verification, atomic transaction and
independent readback changes; these are not installed by this module.

## Reconciliation status, 2026-11-25
SOURCE-MANIFEST.json records the original observed source, not the current
release manifest. The canonical coordinator now includes later source-router
and inventory fixes. The coordinator suite passed 129 isolated tests.
Checkpoint acceptance passed 13 tests using ephemeral keys, temporary storage
and the pinned original runtime. Observation-cadence manifest matched all
five installed files; isolated negative-cache checks passed. These results
do not approve or execute a release. The demo timer remains disabled.


## Bounded plugin deployment scheduling window

The root operator may reserve a 120-second optional-dispatch window with
`optional_wpcli_scheduler.py --reserve-plugin-deployment SCOPE SHA256`.
The response binds the scope and package digest to a unique reservation ID,
reports remaining seconds and whether existing optional tasks are idle.
`--inspect` observes the current window without modifying state.
`--release-plugin-deployment WINDOW_ID` releases only the matching active
reservation. A repeated request does not extend a reservation; a 600-second
cooldown from its creation prevents indefinite repeated optional-work yield.
Monotonic time and the scheduler boot identity bound the lifetime.

Only this optional scheduler yields new work. Active units, pending receipts,
retry counters, signed renewal priority, and original admission gates are
preserved. No installer, new authority, service stop, or CPU exemption is
introduced. The operator must separately verify target identity, package
provenance, existing locks, remaining time and current resource admission
before execution. Other independent schedulers remain unchanged; a window
does not guarantee idle CPU. On expiry or exact release, normal optional
dispatch resumes using its original gates.
