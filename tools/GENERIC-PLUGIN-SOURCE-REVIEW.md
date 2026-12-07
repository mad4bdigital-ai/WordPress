# Generic plugin source review (v1)

The existing Local Release Router exposes an additive, read-only command:
`plugin-source-review --plugin <slug> --commit <40-character SHA>`.
The optional `--review-version` selects an existing committed review snapshot by
the repository's review naming convention, not a registered or approved release.

The command measures immutable Git blobs (not the worktree), the plugin version,
file count, byte count and deterministic SHA256 tree digest. It rejects missing
entries, non-regular Git entries, invalid paths and oversized trees. It does not
accept company, environment, site UUID, arbitrary repository or archive arguments.
The bounded source layout discovers exactly one top-level regular PHP file with\na WordPress Plugin Name header, regardless of whether its basename equals the\nplugin directory. Missing or ambiguous entries are held for review. Source,\nversion edit and candidate archive records bind the same exact entry path.\nThe conventional plugin directory or explicit review-snapshot convention remains.
This is source review, not a build or installation contract.

Next native stage: original release candidate review. Existing signed package
registry, provider qualification, Broker claims and Original312/313 verification
are unchanged. A matching digest is not a registration or permission.
No source package is admitted by this command; no native job is created.
The existing Control Plane routing commands retain their original contracts.

Experience live observation baseline: commit c119e2bdbbf291b23ad1a2973e9e201f92feb32b,
45 source files, version 1.2.7, digest
3d859165c81e1ce408aa7575a16ce2f3003bfa8f3141dd164b532708cfc4902f.
This is the captured source snapshot, not the later standalone reconciled
Site Scope candidate or an approved release. Original registration and
qualification remain separate, outstanding steps.

## Unsigned package preview

The same router now accepts `plugin-build-preview` with the source-review
arguments. It builds an in-memory single-root ZIP from immutable Git blobs,
using sorted entries, fixed timestamps, normalized regular file modes and
stored compression, then checks every archive member against the original
bytes. It returns a SHA256 and size, not a registry record or deployment grant.
The 24 MiB archive ceiling is inherited as a conservative build limit.

The actual Experience review ZIP and unsigned review JSON were saved under
`/opt/mad4b-company-provisioning/artifacts/generic-plugin-review-20261124-experience-1.2.7/`.
This is not a native release intake directory. The package uses the captured
45-file snapshot, excluding the separately proposed site-scope reconciliation.
It has no production admission and no new native job. The existing signed
registry and original qualification process are unchanged.

## Generic installation contract preflight (review only)

The router command `plugin-contract-review` accepts the existing source review
arguments plus an exact company:environment target and site UUID. It calls the
existing Dynamic Site Binding resolver in plan mode; it does not create an
execution grant. The generic package contract compares reproducible archive
bytes against the selected Git commit. The internal package_preflight function
can independently compare a stored review ZIP to that expected build.

The generic plugin-state comparator compares supplied observations of site UUID,
origin, environment, binding fingerprint, plugin, version, active/inactive or
absent state, directory existence and tree hash. It supports installed and absent
pre-state comparison. It does NOT authenticate independent readback, verify DB
rollback, execute restoration or certify Original313.

Live preflight results: Experience 1.2.7 / All Royal Egypt staging has a resolved
exact destination; Wayfatours production has NO_UNIQUE_VERIFIED_INSTALL_DESTINATION.
The stored review ZIP matches the reproducible Git build. Neither target has been
admitted by this preflight. No old contract, signed index, registry enrollment,
Broker, grant, or original worker changed. The preflight always reports the
outstanding original release registration, execution authorization and independent
readback requirements. The legacy exact 1.2.5 native contract remains operationally
separate; replacing it requires the original authorized lifecycle migration.

### Native package review renderer

The existing generic build-preview and package comparison use the original DFSB deterministic renderer for its exact plugin tree. The renderer consumes verified immutable Git bytes and produces the same package as the DFSB source workflow, including its generated identity and content manifest. The two generated files are checked independently. Other plugins retain the existing source-only ZIP behavior until a trusted local review renderer is implemented. No unreviewed plugin-supplied command or path is executed; no native registration, certificate or installation grant is issued.

Generic contract preflight now reports the original atomic transaction plugin and admission environment observed from exact committed source, with source hashes and explicit scope mismatch/unverified blockers. This is static observation, not evidence of an enrolled operation, and never grants execution.

The generic contract preflight also returns `package_target_review`, a deterministic digest of the exact package and observed destination (including company, environment, site UUID, host and binding fingerprint). Changed source or destination produces a different review digest. Missing destination remains explicit; the digest is neither a signature nor a Broker plan and cannot grant execution.
