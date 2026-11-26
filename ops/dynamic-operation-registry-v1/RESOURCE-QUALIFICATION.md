# Native resource candidate qualification

This source-only change adds typed descriptor review to the existing Registry
class, independent of V3 owner enrollment. It deliberately does not admit new
command formats to the installed registry or execute payloads. The SHA256 fields
are declarative, not independently verified source or runtime proof.

Before enrolling any provider: review exact executor and verifier source,
operation-specific readback and recovery, and first-party installation provenance.
The V3 root role census currently pins the entire installed index SHA256; any
additive provider installation therefore needs an independently authorized
provenance transition that preserves all original role pins. Do not repin the
census automatically or treat a hosted delegate as a foundational owner.
The existing hosted signer is a delegated-service candidate, not an owner
bootstrap issuer. An approved original administrative enrollment channel remains
necessary; no local-device workflow is mandated by this candidate review.

## Native database reference contract (source only)

`database.plan.ref.v1` introduces an exact typed plan reference, not a
shell command or WordPress argv. Its canonical JSON digest binds operation
and plan SHA; the existing plan content binds the company, database instance,
table scope and metadata preimage. The first supported source contract is
`database.backup.capture` with the existing transactional backup plan.
Manifest validation requires distinct pinned handler/verifier/preclaim/finalizer
sources, the database resource scope and explicit disabled execution. No
production manifest or enrollment is delivered by this increment.

The legacy worker excludes this plan family from its command index before
association selection, and legacy 306 admission and 313 verification reject
direct attempts to use it. Existing WordPress and Host formats remain
unchanged. A dedicated native database admission, live target/preimage
resolution, capture handler and independent 313 proof still need integration
before dispatch. No new signer, grant, job or installed index is created.

## Native database admission (source only)

`database_admission.py` wraps the existing transactional backup review in
the original content-addressed plan envelope. The same canonical plan hash
is accepted by the existing plan store. It binds the reviewed table map,
the full resolved database/WordPress container identity, company/site,
environment, origin and the native command digest. The claimed job and
pending nonce must match that exact context. The original 312 verifier checks
a fresh, domain-separated Ed25519 proof using the explicitly purpose-pinned
`database_312_public_key_b64` in the protected original index. The pin can
refer to an existing issuer commissioned for this purpose; no signer/key is
generated or enrolled by this code. It cannot reuse the independent 313 or
plan-association key.

A verified proof is not execution permission. This increment does not
resolve the live target independently, create a job/grant, acquire the
database fence or issue a 313 receipt. Caller-provided target metadata must
not replace the original resolver at the executor boundary. The reviewed
plan remains staging-only, and preimage, capacity, runtime readiness and
independent verification still require live integration. Test fixtures use
ephemeral keys exclusively.

### Candidate Original313 database evidence binding

`database_independent_evidence.py` verifies a purpose-separated signed
Original313 statement against the existing independent public key, the
exact endpoint-bound plan, original 306 claim and a reverified Original312
signature at the declared capture start. It rebuilds the existing declared
capture/fence/restore review from the private gzip artifact, and binds the
provider manifest, artifact, per-table evidence, both instance identities,
claim nonce and time windows. The declared fence duration must fit the
capture window. This is source-only signature and consistency verification:
it is not independent live observation, provider enrollment, execution
authority or a Central 313 receipt. No signer or finalizer is installed.
The legacy worker continues to reject this native database operation.

The fixed no-argument `tests/run-signed-database-fixture.py` exercises
the typed evidence verifier with an actual disposable network-isolated
MariaDB backup and a distinct restored instance. It uses measured
monotonic fence events and the real artifact and per-table hashes from
the lab. The authority timeline is replayed after capture with fresh
ephemeral fixture keys; the WordPress endpoint and schema projection
are synthetic. This is not a live pre-capture authorization, a native
313 receipt, a real WordPress census, or deployment. No live signer or
company database is contacted.

### Typed database receipt handoff and replay review

`database_finalization_review.py` re-verifies the exact signed evidence
and private artifact before building a deterministic, typed handoff bound
to the original job, claim, provider, target, plan, endpoint and proof
digests. It compares an advisory projection of pending/finished handoff
digests. Same evidence requires original readback or finalization; changed
evidence is rejected, and a finish without pending requires original
reconciliation. It never writes a receipt, certifies a projection or
replays capture. The existing WordPress native_finish requires a WordPress
job and cannot accept this database scope. The typed Central admission,
independent live observation and transactional finalizer remain unimplemented
and unenrolled. The fixed isolated acceptance runner now tests the handoff
with actual fixture artifact and row digests and synthetic Central
projections; fixture authority remains replayed with ephemeral keys.

### Atomic Central receipt storage preconditions

`database_atomic_receipt_review.py` binds the verified handoff to the
canonical original job and claim documents and the exact pending/finished
projection. Canonical document hashes are not serialized option byte hashes.
The source review requires an independent original admission, exact
serialized preimages, one transaction for the job/pending/finish rows,
unchanged original claim, and independent postcommit readback plus the
WordPress cache lifecycle. It cannot write or certify a receipt.

The fixed network-isolated MariaDB fixture
`resource-inventory-v1/tests/database-atomic-receipt-lab.sh` uses an
InnoDB WordPress-shaped options table with synthetic serialized values.
It exercises byte-exact comparisons, a late SQL exception rolling back the
receipt and pending update, exact replay, conflict and partial state
rejection, and a waiting finalizer reading the committed result of a
separate transaction which stages all three expected postimages.
The attempted trigger/named-lock race harness was not accepted; the
deterministic two-session row-lock test replaced it. This is a storage
mechanics fixture, not an installed WordPress transaction adapter, live
Original313 finalizer, or central approval.
