# Trust lifecycle transition rehearsal

This is a synthetic acceptance model, deliberately outside deployable source.
The legacy dependency graph abstracts the owner/issuer/release circularity
observed during recovery. It is not a machine-extracted exhaustive graph.

The proposed lifecycle separates independent issuer review, bootstrap release
review, owner registration, runtime release review, and guard transition review.
The independent issuer is an existing authorized administrative trust source;
a transport identity, local admin role, or unsigned claim is not such evidence.

The model checks graph acyclicity, ordered progression, and simulated failure
handling. Fixture events are not signatures or real approval receipts.
Returning to the simulated hold is not a real rollback implementation.

Actual transition acceptance requires an independently authorized issuer and
a verified migration/recovery procedure, exact current source and site
evidence, preservation of existing authorization boundaries and revocation
state, and independent post-deployment readback. Existing protected release
and Guard Baseline decisions remain unchanged. No deployment, provider
activation, trust migration, new grant or owner enrollment is performed here.
