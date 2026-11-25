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
