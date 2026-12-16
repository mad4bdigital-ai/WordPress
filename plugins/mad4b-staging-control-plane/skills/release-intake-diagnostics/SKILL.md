---
name: release-intake-diagnostics
description: Diagnose MAD4B historical master intake and Release Verdict failures in read-only fail-closed mode without granting deployment authorization, package rebuilds, or bypasses.
---
# Release Intake Diagnostics

Inspect MAD4B historical package validation, pinned component handoffs, and Release Verdict CI failures while preserving strict fail-closed governance.

## Safety Boundary

- Operate strictly read-only. Never bypass historical validation, authorize deployment, trigger production rollout, or rebuild packages to force a passing verdict.
- Keep failure diagnostic artifacts projected and non-authorizing; never upload partial export bytes through diagnostic paths.
- Treat GitHub run metadata and recorded SHA-256 digests as metadata availability evidence only, never as byte-level qualification.

## Diagnostic Workflow

1. **Identify Exact Provenance**: Record the exact pinned source commit SHA, candidate component version, target workflow run, and failing intake phase.
2. **Classify Per-Component Rejections**: Extract structured per-component rejection reasons from CI output and verify whether each historical verdict run and package artifact is present, unexpired, and SHA-256 recorded.
3. **Separate Metadata from Byte Qualification**: Explicitly distinguish between metadata presence, local isolated handoff test results, and live Master historical export verification.
4. **Report Blockers Clearly**: Summarize exact remaining blockers before any governed owner review, CI sign-off, or release decision.
