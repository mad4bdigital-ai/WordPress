# Native provider custom metadata routing evidence

Parent b29c388908. Extend the existing isolated resource group fixture using the original JetEngine adapter, real WordPress and JetEngine custom metadata hooks, and disposable MariaDB. The test uses a temporary exact-field policy grant limited to the synthetic resource. No live policy or provider registration changes.

269/269 checks passed, including ten new checks: native seed, edit permission callback, default field-policy refusal, reversible capture, stale digest refusal, exact physical custom column update preserving the complete core metadata set and custom row identity, native reversible readback, native/physical parity, exact restoration and native restored state. The native audit class is loaded, but audit chain acceptance is not asserted. Existing JFB/WooCommerce fixture initialization warnings remain.

This is evidence for an existing plain scalar in a single declared custom store. It does not certify overlapping stores, absent fields, multi-row or serialized values, concurrent write safety, independent-process cache readback, or full MCP admission. No new runtime writer, public operation, authority or deployment. Continue with storage identity-bound review and trusted desired-value evidence rather than infer repair readiness from a matching native projection.
