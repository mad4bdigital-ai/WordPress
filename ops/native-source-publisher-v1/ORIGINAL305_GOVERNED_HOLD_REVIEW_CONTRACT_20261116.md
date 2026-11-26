# Original305 — first-party signed incident review contract

## Why the old HOLD remains

The legacy `original305-readiness-ambiguous-write-HOLD.json` protects an execution result that could have committed a signed WordPress Option before the original service lost the acknowledgement. The original V1 supervisor logged only `ORIGINAL_BROKER_ERROR_REDACTED`; a newer signed Option was later observed but is now expired. It cannot be used as current readiness or proof that the particular failed write succeeded. Current Broker V8 and Supervisor V6 eliminate the known stale-prewrite/postwrite misclassification, but cannot retroactively attribute this failed historical write.

## Safe independent review proposal (source only)

`python3 ops/native-source-publisher-v1/original305_incident_signed_review_v1.py --plan` produces an exact review request pinned to the existing root-owned HOLD bytes, enrolled Registry V8, installed Supervisor V6, and an incident-specific approval ability `mad4b/original305-incident-review`. The request is read-only and carries `host_release_authorized=false`.

`--verify-approval /path/to/root-owned-private-signed-approval.json` checks an Ed25519 signature against the **already enrolled** Master Admin public-key pin from original Native Source Publisher Policy V2; checks exact request/incident/registry/supervisor bindings, distinct signer identity, and max 15-minute expiry. It never reads or creates a private signing key. Failed or unverifiable approvals cannot be treated as accepted.

The **ability and original WordPress ticket admission are NOT registered by this candidate**; `original_wordpress_ticket_admission_verified=false` is intentionally returned even for a cryptographically valid envelope. A signature-only check is *not* approval to close a historical incident. No current native first-party route was discovered that issues an approved/revocable ticket specifically for Original305 incident reconciliation.

## Real remaining first-party work

Register a dedicated original Master review action in the governed approval console and ticket authority, with exact incident SHA-256, binding hash, nonce, review timestamp, current ticket status and registered ability. Require independently authenticated/revocable ticket status and a valid signed approval. Only then let an owner-authorized incident-reconciliation finalizer archive the old marker under CAS and retain a signed audit receipt, without changing Broker keys or Host 312/313 release permissions. Never use the existing `mad4b/host-source-release` ability for this incident because that is a different, more powerful authorization domain.

When completed and reviewed through the provider-approved execution channel, enable **the existing** Original305 Systemd timer, verify at least two completed genuine signed renewal cycles and independent nonce-bound WordPress acceptance, and confirm `host_release_authorized=false`. Until then, keep the existing timer disabled and the historical HOLD unchanged. Previous upstream safety checks blocked an ad hoc attempt to directly alter this marker; this source-only reviewer does not evade those checks or make such an alteration possible without new signed governance.

## Recurrent incident and future evidence (26 November 2026)

The archived 16 November incident is distinct from the current 18 November
V7 HOLD. `original305_recurrent_incident_review.py` compares the archived
receipt and exact archived bytes with the current independently observed
registry roles, HOLD and WordPress lease. The old receipt cannot authorize
the current incident. The current historical transition is documented but
not independently signed; the failed attempt nonce is unavailable.

`original305_readiness_supervisor_v8.CANDIDATE.py` preserves the original
fail-closed decisions and adds pre-dispatch issuer/registry digests, attempt
start/observation timestamps and a safe detailed error code to future HOLD
markers. These are diagnostic snapshots, not proof of the exact signed
nonce, or permission to resume. The enrolled V7 source is unchanged. The
V8 marker requires downstream review/observer compatibility and original
release acceptance before enrollment. No current HOLD, timer or grant was
modified by this source increment.

### Versioned HOLD evidence observation

`original305_hold_evidence.py` is an additive read-only consumer for V1,
V7 and the V8 candidate markers. It checks exact schema, rejects duplicate
fields and any extra authorization fields, compares root-owned HOLD/index
bytes before and after the original triage and distinguishes recorded
registry digest from current registry digest. It reports clock ordering
without refusing to record a HOLD after a backwards wall-clock step. It
does not verify that a recorded issuer hash was used for a particular
signed attempt or recover a missing nonce. Existing V7 enrollment and V2
incident approval logic remain unchanged.

Live verification on 26 November: the current marker is V7 without attempt
evidence, and WordPress reports expired or unadmitted signed readiness.
The installed incident UI has no review_preflight/current_incident_context
methods despite those methods existing in the integration source. The
existing observer publishes basic telemetry only. Publishing the newer
review UI and completing its independently authorized incident workflow
are still necessary. No attempt to clear a HOLD, sign a lease or modify
live telemetry is made by this reader.

### Control Plane 0.4.130 interface acceptance

The previously built deterministic 0.4.130 package at source
fb81108d30c570d6f38f0941948c60055538c19f contains the incident review
interface byte-for-byte as in the integration source. Its stored QA31
source parity report remains blocked; that historical report is not a
fresh publication verdict.

`test_original305_interface_preflight.php` exercises the actual source
interface in an isolated PHP fixture. The current-registry observation
is useful diagnostics but does not satisfy the historical registry
admission check. An exact request with valid diagnostic prerequisites
does not create a ticket, sign an approval or close an incident. Existing
browser and independent-review requirements are unchanged. This test
does not claim live REST or browser acceptance. No Control Plane
package content is changed by this test.

### Original registry provenance coverage

The existing Original V3 registrar verifies each transition after its
root census genesis using the three original role public keys. The
additive coverage reader verifies the existing chain, then determines
whether the historical incident's index is actually in it. The live
census genesis is the current index, with no recorded signed transitions.
The historical V8 index is outside this verified chain. Its documented
pre-genesis history is not a signed transition. The coverage report binds
the exact current HOLD and rechecks the census, policy, index and
transition records after reading. No retroactive signatures, pin changes,
new grants, incident approval or automatic retry are created.

The next original review must explicitly address the historical
pre-genesis evidence, rather than pretend it is a post-genesis transition
or revert the registry to an older digest. Existing review admission and
the live HOLD remain unchanged.

### Exact pre-genesis evidence dossier

`original305_pre_genesis_dossier.py` independently compares the three
fixed historical/current registry index snapshots and reads every
current manifest. It checks the original manifest rows and recorded
resource-312/independent-313 pins stayed unchanged, lists the actual
additions and later changed rows, and binds the comparison to the current
HOLD, historical report and verified provenance coverage. The canonical
dossier digest identifies evidence only. It is not a signed transition,
an incident ticket, a review approval or proof of the lost attempt.
On 26 November, all four original manifest entries were preserved,
two anchor provider entries were added and then changed, and six current
manifest hashes matched. No history, HOLD, service or policy was changed.
