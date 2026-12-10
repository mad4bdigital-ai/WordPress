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

## Repository verdict evidence consumer

The repository-verdict binding has an independent offline-package and live
attestation verifier. Run it against the exact downloaded verdict artifact:

```sh
python3 tools/dfsb-neutral/verify_repository_verdict_binding.py \
  --repo . --directory /path/to/verdict-artifact \
  --source-sha <merged-master-sha> --version <version> --run-id <run-id>
```

It recomputes Git/package parity and the verdict binding, requires the
specific workflow invocation, and re-verifies both attested subjects with
the exact master signer using the bundle and GitHub's online index.
Its result remains review evidence only. The durable distribution and
native runtime decision integration still need separate implementation.

## Durable verdict distribution

After a successful master verdict and exact-source attestation, the
publication job re-verifies both signed subjects and distributes the four
original evidence inputs in a content-addressed ZIP through the existing
release channel. It never replaces a prior asset or changes the Control
Plane update pointer. Downloaded bytes are compared with the local asset.
This is durable review evidence, not an install or Full Boot permit.

## Operator readback from durable evidence

The same verifier accepts a downloaded content-addressed asset directly,
checks the outer digest and exact member set, and re-verifies both signed
subjects against GitHub. With `--installed-root`, it also compares the complete
installed directory with the verified ZIP (no file writes; unexpected files
are rejected). This strict readback applies to an unmodified package tree;
a detached receipt stored inside that directory must be reviewed separately.
Results remain diagnostic only and cannot clear BootGuard.

## Native boot handoff

The existing external verifier can now publish the exact verified master binding
using `--distribution-asset ... --installed-root ... --publish-boot-binding`.
It requires root, fresh signature verification and complete installed parity.
The fixed root-owned path is `/etc/mad4b/dfsb-release-verdicts/<source-sha>.json`;
all parent directories must be root-owned and not group/world-writable.
The PHP runtime must see the same path (read-only mount for a container).
BootGuard validates the installed identity and manifest against that binding;
the old provider certificate is an alternative, not an extra condition.
No deployment, MCP write or provider capability authorization is derived.
Remove the trusted host binding to revoke that release locally. No online
signature check is performed per web request. No binding is published by CI
or by WordPress itself; this is part of the trusted host installation path.

### Containerized SSH update handoff

The same host verifier accepts `--container <running-php-container>` in place
of `--installed-root` (optionally `--container-plugin-path` for a nonstandard
WordPress root). It resolves the actual host-mounted plugin tree via Docker,
rejects nested plugin mounts, requires the exact shared root-owned evidence
bind mount at `/etc/mad4b/dfsb-release-verdicts:ro`, re-verifies the signed
asset and installed files, and checks the binding through an unprivileged PHP
process in the same container. It does not recreate containers or modify their
Compose configuration. Provision the directory and a read-only bind in each
PHP service's existing deployment definition before invoking the handoff.
A shared evidence store does not grant site-specific mutation authority.

### Native WordPress distribution format

The existing publication job also retains the exact inner, signed plugin
ZIP as `dynamic-filter-seo-bridge-<source-sha>-<archive-sha256>.zip`.
The package is suitable for the ordinary WordPress installer without
repacking or unpacking the evidence bundle on the website. The companion
evidence bundle remains mandatory for verifying the signed subject.
Both assets are content-addressed, non-overwriting and read back.
This does not confer Full Boot or deployment authority; the unresolved
shared-hosting runtime trust handoff is separate from ZIP distribution.
