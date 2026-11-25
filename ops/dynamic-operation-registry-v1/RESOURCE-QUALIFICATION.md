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
