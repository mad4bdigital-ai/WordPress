# Incremental source observation

The review session discovers all selected Git tree entries with the original path mapper and budget policy, hashes only previously unseen content-addressed blobs after its baseline, rejects conflicting canonical/legacy aliases, and calculates affected component counts. Live target inventories are still fully read. The optional full archive comparison checks raw Git equivalence; export attributes can make archive contents differ.

Read-only usage:
```
python3 -B incremental_source_review.py --base EXACT_COMMIT --ref SELECTED_BRANCH --verify-full
```

This is a review-only session, not a persistent cross-process cache. The CLI initializes its baseline on each invocation. No cache or observation replaces the original full source preflight, attestation, signing, deployment or approval. The current candidate is not installed in the live worker. Future worker integration should retain a private bounded session or independently qualified persistent cache and refresh component progress separately from certification.
