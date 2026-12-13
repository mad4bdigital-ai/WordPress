# Bulk REST metadata discovery — deployed staging source

The exact Code Snippets editor payload is `bulk-rest-meta-exposure-v1.2.1.snippet` (no PHP opening tag). SHA-256: `b1de9b8fa952e1dad774323cb725639243a1470c00fcbb142944771429dab141`.

This is distinct from the earlier attachment-only v1.2.1 experiment in this directory. That historical source and its transform are retained, not recommended for new deployments. The bulk source does not categorically exclude attachments.

## Evidence (2026-12-13)

- Central and ETG Staging, snippet 24: native Code Snippets validation/save and active readback succeeded. Previous exact source SHA-256: `bedb685b8e2de8734f5af8bc4d8f9aac63644a8194f55bf68fb332699006b5bf`.
- ETG: 215 post + 88 term fields; Central: 162 post + 60 term fields. Each site's measured schema digest matched its own pre-change digest. Sixteen separately registered Astra fields in Central had no discovery samples both before and after.
- ETG measured REST registration queries: 391 to 21; snippet callsite queries: 372 to 2; all routes remained 2462 in the WP-CLI probe. Total queries approximately 893 to 522. REST and WPML HTTP status 200 on both sites.
- No proven material reduction in wall-clock registration latency; grouped queries still have a cost. CLI results are not a web-worker benchmark.
- Existing heterogeneous `tours-and-activities/custom_extra_items` schema remains string on the two validated sites. This is an explicit compatibility decision, not a general schema inference guarantee. The legacy LIMIT 1 had no ordering. New sites need their own before/after schema comparison.
- No deployment to Wayfa Production or ARE; ARE already used grouped discovery but with different source bytes. No auto-deployment, new persistent cache, or broader metadata allowlist.

## Use

Run the standalone PHP fixture `php tools/staging/etg-rest-meta/test_bulk_rest_meta_exposure.php`. The fixture checks a simulated inventory, not a real database. Deploy only after verifying target identity, current source, active/lock state, and native validation. Retain the prior snippet, check full registration and schema parity on a fresh process, and verify HTTP responses. Do not blindly synchronize the compatibility exception to untested sites.
