# Incremental source observation

The review session discovers all selected Git tree entries with the original path mapper and budget policy, hashes only previously unseen content-addressed blobs after its baseline, rejects conflicting canonical/legacy aliases, and calculates affected component counts. Live target inventories are still fully read. The optional full archive comparison checks raw Git equivalence; export attributes can make archive contents differ.

Read-only usage:
```
python3 -B incremental_source_review.py --base EXACT_COMMIT --ref SELECTED_BRANCH --verify-full
```

This is a review-only session, not a persistent cross-process cache. The CLI initializes its baseline on each invocation. No cache or observation replaces the original full source preflight, attestation, signing, deployment or approval. The current candidate is not installed in the live worker. Future worker integration should retain a private bounded session or independently qualified persistent cache and refresh component progress separately from certification.

Persistent candidate: private per-site cache slots, atomic replacement, nonblocking locks,
repository/policy/implementation identity, exact previous Git tree rediscovery and a
24-hour idle validity window. The host worker publishes a request-bound advisory
observation outside the document root. It does not use cached hashes for signing,
release admission or the original full preflight. Corruption and expiry rebuild the
cache. This change has not been deployed. WordPress component display is not yet wired.

The Host Worker publishes private component-review.json from the original full reconciliation action list, with request, exact commit, total and plan digest. This is a separate display-only observation, not a replacement for the original preflight or evidence signature.

Full reconciliation observations now compare exact prior action rows using the existing request-bound report marker and receipt digest. Unchanged, changed, newly observed and no-longer-different counts are advisory only; unchanged is not accepted, and no-longer-different is not a deployment receipt. Missing or changed prior evidence omits the progress projection. Full inventory, action list, and signing conditions are unchanged.

### Completed immutable cache work when HEAD advances

A completed raw Git scan is saved under the exact scanned commit even when the branch moves during the scan. The original moving-HEAD rejection remains in place for the current observation; no stale result is returned as current. The next cycle restores the bounded private cache, reindexes its own commit, and hashes only missing blobs. This does not qualify archive equivalence or any signed release.
