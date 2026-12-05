# QA31 — Commerce Staging ↔ GitHub source reconciliation (non-authorizing)

This inventory compares the **exact pinned build** of ETG Commerce Staging at
`0.4.0-rc.118` with the **GitHub PR #557 code baseline**
`86f0b4f40ea86dbc714c89f32d9d94cc8a2b2da7`, which still declares
`0.4.0-rc.104`. Different version numbers alone are not enough to select
which source is correct.

## Verified inventory

| Category | Files | Rule |
| --- | ---: | --- |
| Shared files with matching SHA-256 | 778 | Preserve |
| Staging-only protected source | 46 | Import only after provenance, capability/security review |
| GitHub-only protected source | 3 | Preserve GitHub, verify compatibility on staging |
| Divergent protected source | 48 | Three-way semantic review and regression |
| Generated/build differences | 5 | Regenerate from approved source |
| GitHub-only tests/support | 1,067 | Preserve test history; do not copy runtime over it |
| Verified Staging build manifest | 877 | No package hash drift |

The 48 divergent source files include 16 **additive-only** cases, 28
text-replacement cases, and four removal/mixed cases. The private VPS
review candidate incorporates 46 Staging-only sources and 16 exact
line-additions, but **is not a distributable package or certified merge**.
Its 679 PHP files passed syntax checks, not behavioral or live-site certification.

## Authority and ordering

1. GitHub stays the source of reviewed, versioned code. Staging is evidence of
   deployed behavior, **not** permission to overwrite GitHub.
2. Every imported or merged PHP source requires same-PR regression, exact blob
   capability coverage and governance acceptance. Test and provenance files
   must be retained; do not bulk replace `wp-content/plugins/`.
3. For remaining 32 non-additive conflicts, review the origin of each code path,
   including Owner Activation, Site Profile, WooCommerce integration, MCP and
   company communication. No automatic "prefer Staging" policy.
4. Repeat pinned source inventory, rebuild package provenance, run CI,
   install only on a disposable Staging environment with rollback, and retest
   actual roles/REST/WPML/WooCommerce/Fluent Forms behavior.
5. Signed exact-head owner approval and independent Production promotion are
   **separate**, and cannot be inferred from this report.

## Tooling

- `tools/qa31_source_reconciliation.py`: verifies the Staging package SHA
  manifest and local Git HEAD, then produces a SHA-only, path-only inventory.
- `tools/qa31_release_source_gate.py`: validates the curated evidence against
  GitHub files. A version mismatch, missing module or unexpected source hash
  leaves the release **BLOCKED**.
- `tests/qa31_release_source_gate_contract.py`: hermetic negative tests for
  tampered source, unsafe paths, duplicate coverage and unauthorized evidence.
- `MAD4B QA31 Source Parity Evidence` workflow: PRs validate evidence; manual
  `require_parity` uses a **strict blocking** gate. The PR check does not grant
  release authority.

The evidence is deliberately non-authorizing and contains no source bodies,
SMTP credentials, user data or company database records. The live site,
Production, and `master` remain unchanged during reconciliation review.

## Live readback update — 2026-12-05

The earlier RC118 runtime statement above is a historical observation, not the current live state. A fresh read-only readback against the exact ETG Staging site UUID now reports **Control Plane 0.4.130**, with `manifest_present=false`, `manifest_valid=false`, empty runtime source SHA and package-manifest digest, `runtime_manifest_match=false`, and `stale=true`. The registered SSH/WP-CLI transport and exact site identity both verified. The MCP edge returned HTTP 401, so no authenticated MCP session was claimed. No remote write or release apply occurred.

A SHA-256 inventory of the live plugin directory contains 2,307 regular files and no symlinks. Compared with the locally retained 0.4.130 reference package (`882499a`, 1,045 manifest files), 1,043 files match exactly; the main loader differs and `includes/mad4b-destination-taxonomy-query-fix.php` is absent. The main-loader difference is specifically the removal of the `require_once` for that file. The remaining 1,263 remote-only files are all under `tests/`, outside the reference package manifest. This is source drift, not a certified package identity.

The RC118 candidate held locally is a separate snapshot: source `ab3298c2...`, manifest digest `c2cf66a0...`, 890 manifest files. Its source SHA does not equal the historical QA31 Staging build SHA `0e83ec7...`; the candidate remains local-snapshot-only with no independent repository verification or Git source registration. It must not be described as the installed runtime or as the original RC118 build.

### QA31 gate correction — pinned evidence versus moving HEAD

The 97 historical source records were all verified against their exact pinned GitHub baseline commit `86f0b4f4...`: 48 divergent, 46 Staging-only and 3 GitHub-only. The former gate incorrectly compared that historical evidence against the moving current checkout (`a54a268b`, version `0.4.131`), making later source evolution appear as 70 unexplained historical mismatches. The gate now validates the evidence against the exact pinned Git commit and reports current-HEAD drift separately. Current result: 97 source decisions remain pending, zero evidence-integrity surprises, three reviewed CI-only successors, 94 paths differ from the historical baseline in the current HEAD, including 70 unreviewed current-HEAD changes. Version parity remains false (`0.4.0-rc.104` baseline versus historical `0.4.0-rc.118` Staging evidence).

The non-authorizing live readback is recorded in `governance/release-parity/qa31-live-etg-staging-readback.json`. The gate remains blocked until the live installed package identity is reconstructed from an independently verifiable source/artifact and the 97 historical decisions are reconciled against the correct target build. No historical ledger was overwritten, and no release, Staging or Production mutation was authorized.

The 0.4.130 reference itself was independently checked against Git commit `882499a14f95ce6e1499d7db9c5a7bfcf62a079e`: all **1,045/1,045** package manifest entries resolve to exact Git blobs, with zero missing or differing blobs. This establishes the reference package's source identity. It does not repair the live installation's missing manifest or the two coordinated runtime removals.

The verified 0.4.130 source commit is present in the local Git object database but is **not an ancestor** of the selected current HEAD `a54a268b` (0.4.131). A direct plugin-tree comparison reports 66 changed paths. The exact 0.4.130 package-to-commit match therefore proves that reference artifact's own source identity, not a continuous ancestry or automatic upgrade path to the selected HEAD.

### Alignment to the current PR #1113 head

The source-qualification changes were carried onto the actual PR #1113 head `102671b73f3504eabbf0eb103a266b2223630379` (`integration/unified-closure-1107-20261202`), rather than remaining on the earlier detached inspection checkout. The current head declares Control Plane `0.4.144`. Re-running the pinned-baseline gate on this exact PR head preserves the same historical result: 97 pending, zero unexpected evidence records, three reviewed CI-only successors, 94 post-baseline path changes and 70 unreviewed current-head changes. Strict mode exits 4, correctly keeping release qualification blocked.

The PR head advanced during this work and was refreshed before final qualification. All changes were reapplied to the latest branch head `723a2c31521601bdab3e237378cd48086d1b6e19`; the complete targeted suite was rerun there. The head remains `0.4.144`, and the pinned QA31 verdict remains 97 pending / 0 unexpected / 3 reviewed successors / 94 post-baseline drift / 70 unreviewed drift. The live ETG readback remains `0.4.130` with no valid manifest. No remote deployment action was performed.

### Candidate staging path verification

The observer now checks the exact `candidate_manifest_staging_path` from the RC118 plan through the registered pinned SSH read lane. The live readback confirms the manifest is absent and the `.mad4b-control-plane-updates` root plus the exact candidate directory are missing. The expected manifest SHA-256 is `38dc1376...`; no observed digest exists. The RC118 candidate source commit `ab3298c2...` and historical Staging build commit `0e83ec7...` are both absent from the local WordPress Git object database and were not found by the connected GitHub repository/org commit lookups. The observer reports `candidate_staging=blocked_dependency`, `candidate_manifest_staged=false`, and keeps release apply blocked. This check is read-only.

The candidate-manifest readback enhancement was tested on the current PR head `c7acb2f589fc1110367723b2ff357189c9dba605`. The live result now independently reports `candidate_staging=blocked_dependency` (`candidate_manifest_not_staged_on_target`), and the workflow reason is `candidate_not_staged_and_installed_manifest_missing`. Ten observer tests pass, including missing and mismatched staged-manifest cases. No remote files were changed.

The observer enhancement and evidence update were refreshed onto PR head `b70725b64bde068a9c23523c17dd545c029843ea` after another concurrent integration commit. All 111 targeted regression tests passed on this head; strict QA31 remains blocked with 97 pending source decisions and zero unexpected evidence records. The direct ETG readback continues to show the RC118 candidate manifest absent and the installed 0.4.130 manifest missing. No staging or production mutation was performed.

The final targeted validation in this continuation was repeated on PR head `7095b40a7394c7c981fb5b66cdf8919267e250fd` after the Memcached fixture update. The 111 focused tests pass; strict QA31 remains intentionally blocked (97 pending / 0 unexpected / 3 reviewed successors). The current live ETG staging candidate path and installed package manifest are still absent. No remote write was made.
