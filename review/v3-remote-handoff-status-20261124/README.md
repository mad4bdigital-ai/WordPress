# V3 remote handoff status review candidate

Baseline: live `wp-content/mu-plugins/425-mad4b-original305-remote-handoff.php`, SHA256 `3da64f2318354d7626ae33aef5a084eb7c732eb4caecd3f98b239dc5fb890cbd`. This file was not tracked in the selected local control-plane checkout. The candidate is therefore archived here for explicit source reconciliation, not installed in the live MU-plugin directory.

Changes: report a verified exact signed Root offer instead of a constant NOT_ESTABLISHED; return the actual negative offer reason; guard absent Original312 public pin before accessing it. All existing signed offer and owner proof validation stays in place. No signature, owner approval, enrollment, activation, or write entitlement is produced. Root independent reverification remains required. Existing `owner_stepup_signed=false` is retained because global status is not request-specific proof.

Tests: PHP 8.3 lint; `php test_status.php 425-mad4b-original305-remote-handoff.php`; same command with `--no-312`. Ephemeral fixture keys only, no live options or WordPress bootstrap. Nine checks passed. Candidate is not a certified release. The independent registrar and cross-generation predecessor authority remain necessary for issuance; this is not their implementation.
