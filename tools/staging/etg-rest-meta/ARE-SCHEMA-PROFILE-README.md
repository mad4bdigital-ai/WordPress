# ARE staging compatibility profile

The existing ARE staging snippet ID 7 (version 1.2.0, SHA-256 9745c574625d478b81ba06d82e3f7f5f794cf36b41123eb4df6f31bacf16ce54) already groups metadata samples. Its registered tours-and-activities/custom_extra_items schema is array with string items. Central/ETG deliberately preserve their legacy string type instead.

Do not install the Central/ETG artifact on ARE unchanged. The deterministic offline renderer derives the ARE profile from the exact merged v1.2.2 source, retaining ARE's existing inferred type rather than forcing string. No site name is hardcoded in runtime, no new option, no additional query, no wider allowlist. The only source differences are the version label and removal of the Central/ETG-specific type override.

```sh
python3 tools/staging/etg-rest-meta/render_bulk_rest_meta_profile.py --profile are --output /tmp/are-reviewed.snippet
php tools/staging/etg-rest-meta/test_bulk_rest_meta_prefilter.php --are /tmp/are-reviewed.snippet
```

ARE candidate SHA-256: df72b5a21acedb1ac43b2f58c822527d1023bf5db169a53c1019286361dd2f92

Read-only preflight (2026-12-13): 221 post + 40 term candidate fields; 261/261 exact eligible sample maps equal, zero changed keys. Median of five paired SELECT samples: post 167.076 to 47.564 ms; term 16.008 to 3.009 ms. This is SQL latency, not HTTP or full runtime latency. Existing schema digest must match after native validation and deployment, including the array field. Central and ETG remain unchanged. Deployment is separately authorized and site-bound; this change does not install anything.
