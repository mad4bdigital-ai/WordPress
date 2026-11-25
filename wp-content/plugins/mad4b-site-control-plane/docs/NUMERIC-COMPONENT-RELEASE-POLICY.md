# Numeric component release policy

New first-party package identities use MAJOR.MINOR.PATCH. The number is
independent of candidate, lab, QA, staging, certification and promotion
state. It never replaces a commit, content digest, dependency certificate
or original release admission.

Each package retains its own sequence. Reuse an unchanged, exactly
identified artifact; assign a fresh version when releasing changed bytes.
Use the maximum previously issued or observed version of that package as
a lower bound, including company-specific variants. When the inventory or
history is incomplete, the proposed version is only a source candidate.
Never renumber a historical artifact, certificate, rollback package or
external provider. Do not rewrite contract/schema versions.

The original component review engine proposes numeric patch successors
and a numeric successor for legacy zero-patch RC chains. Other legacy
suffix families require explicit component review; the policy does not
infer ownership from naming or grant release authority.

Source migration batch:
- Control Plane: 0.4.0-rc.129 -> 0.4.130 (previous batch).
- Commerce Suite: 0.1.0-dev -> 0.1.1.
- Content Hub: 0.1.0-dev -> 0.1.1.
- Tenant Sync: 0.1.0-dev -> 0.1.1.
- Country Switcher: 0.1.0-local -> 0.1.4, above observed central
  0.1.1-local and Wayfatours 0.1.3-expiring-market. This does not
  establish functional parity with either live variant.
- Company Management: 0.4.3-company-addon -> 0.4.4.

These numbers are source assignments, not registered releases. Preserve
existing development status and the original release gates. The DFSB
prerelease builder/attestation workflow and other neutral/legacy packages
need their own contract review before migration.

Additional source migration batch (legacy labels remain in historical changelogs):
- Accommodation Booking Core: 0.1.2-dev -> 0.1.3.
- Commerce Composition: 0.16.0-qa.11 -> 0.16.1.
- Commerce Event Bridge: 0.2.0-qa -> 0.2.1.
- Commerce Operations Bridge: 0.1.0-lab -> 0.1.1.
- Traveller Nationality Switcher: 0.5.5-local -> 0.5.6.

The central and Wayfatours installed headers were inspected, not an
exhaustive fleet or historical artifact census. No commercial behavior,
activation, booking readiness, QA status or release grant is changed.
The legacy ETG DFSB source has exact historical CI and artifact bindings;
the neutral DFSB source has prerelease-specific admission contracts.
Both remain pending dedicated migration review.

## Environment parity

A reviewed immutable package has one version and one archive digest across
Local, Staging and Production, and across companies. Environment, company,
deployment state, installed version and target version are separate
observations. Never add an environment suffix to a new package version.
Per-company configuration is separate from the shared package. Any actual
code variant must be reconciled before parity is claimed; do not relabel
old deployed bytes or historical receipts. A promotion must preserve the
exact reviewed artifact identity and its original environment admission.

Neutral Dynamic Filter SEO Bridge: 0.4.0-alpha.15-rc.2 -> 0.4.16.
The existing review-only builder, dispatcher and attestation workflow
accept numeric identities with the same exact-source and owner gates.
The historical local-only builder retains its old bounded purpose.
Legacy ETG DFSB remains tied to its exact historical CI/release artifact;
do not renumber that artifact or certify it through the neutral lane.

## Legacy replacement and parity readback

The native cross-plugin source registry marks ETG DFSB as
legacy_retirement_pending and identifies the neutral DFSB as replacement.
Do not produce a new legacy release simply to rename its historical
version. Keep its exact historical artifact identity until the original
replacement workflow is admitted and site-specific readback verifies the
replacement. This policy does not deactivate either plugin.

The existing company resource reconciliation observation now reports
plugin header version differences separately from activation differences.
The reader covers all observed plugins; it does not infer first-party
ownership or require installation of every source plugin. Equal headers
never constitute exact package parity or an accepted release receipt.
Missing environments and unobserved versions remain unresolved.
