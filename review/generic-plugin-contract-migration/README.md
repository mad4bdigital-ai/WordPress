# Native plugin contract migration rehearsal

Scope: source review only, not installed or enrolled runtime. The active
exact_plugin_install_contract.py remains unchanged. Its hash at review time is
in original-source.sha256.

The extracted generic ZIP inspector preserves the original archive size,
entry count, expansion, path and file type checks. The slug and exact version
are explicit parameters. The historical v1 adapter fixes them to the original
1.2.5 values; it is a compatibility rehearsal, not a new plan loader.
The metadata comparison is stricter (exact version line, not substring).

Observed regression on the actual VPS artifacts:
- Existing 1.2.5 ZIP: 38 files, entire inspection result identical to original.
- Review-only Experience 1.2.7 ZIP: 45 files, archive SHA256
  51b05d775e3c477f6b490a7d2fecbe9eb89cc9ece6784856177fe5f1dcfcab63.
- New ZIP rejected when checked against 1.2.5.
- Six additional synthetic checks: two different plugin identities, wrong
  version, wrong slug, path traversal, unrelated archive root.
- Active original contract selftest: 28/28.

Remaining operational dependencies: artifact_context still loads the one fixed
plan and archive, fresh_probe is hardcoded to the Experience directory,
independent_readback requires the existing signed command and a fresh probe.
The existing activation/rollback worker is specific to that historic operation.
None of those runtime paths, command digests, trust pins, registrations, jobs
or signatures were changed. Generalized execution admission requires a new
originally authorized release contract. The extracted parser alone is not
sufficient for activation, and this candidate is not a deployable worker.

## Dynamic artifact and WordPress observation rehearsal

The review-only artifact context checks archive digest, size, version, file count and source tree digest against an unsigned review record. In the live central rehearsal the ZIP was also independently compared to a rebuild from the exact Git commit. The WordPress observation script reads the actual site UUID, home, environment, plugin version, activation and bounded stable file tree using a fresh WP-CLI process; slug is a validated input. It was tested on Experience 1.2.7 (54 files) and Provider Qualification Bridge 0.1.1 (2 files). The existing resolver returned the exact central staging destination. Comparing the Experience review ZIP to the live tree yielded 45 matching, 0 missing, 0 changed and 9 extra test/cache files. Full tree equality is false. The five isolated comparison tests passed. No original worker or readback service was replaced; these are observations, not authenticated Original313 receipts. No release registration or execution authority was granted.
