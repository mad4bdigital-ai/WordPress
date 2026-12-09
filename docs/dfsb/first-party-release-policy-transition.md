# First-party release policy transition — proposed

Issue #565 and merged PR #1139 establish the DFSB release pipeline's recurring
issuance gap. This PR starts the first-party release policy transition with
a shared evidence schema and automatic detached receipt derivation from the
existing owner-reviewed, deterministic, Sigstore-verified package pipeline.

## Target policy

For repository-owned plugins, a trusted master release decision should bind
exact merged source, version, verified archive SHA256, installed manifest, and
CI evidence once. External provider certification should be optional for
ordinary native plugin operation. Capability/write certification, endpoint
permissions, local configuration, safe rollback and deployment authority
are distinct and must not be inferred from package integrity. Third-party
provider trust requirements are unchanged.

## This increment

The existing trusted workflow produces `mad4b.first-party-release-evidence.v1`
and `etg-dfsb-provenance.txt` from exact checked package bytes, after its existing
two attestation verification steps. The receipt is a digest-bound metadata
record, **not** an issuer signature or a standalone authorization. No
existing gate, review-only boundary, credential, deployment permission, or
certificate catalog is changed. Reports are consumed inside the trusted
workflow, not as assertions supplied by a caller.

## Remaining integration

Before native boot accepts the new policy, implement the trusted release
decision consumer using the established repository release authority and
durable distribution channel. Authenticate that decision and bind it to
the installed manifest; reject absent, stale, mismatched, or revoked
evidence. No trust-on-first-use, unauthenticated local option, or
self-asserted report can satisfy release trust. Keep MCP write admission
separate. Retain existing certificate path during migration.
Test exact positive and negative cases, then qualify staging install and
rollback. This draft does not approve DFSB 0.4.19 or authorize a site change.
