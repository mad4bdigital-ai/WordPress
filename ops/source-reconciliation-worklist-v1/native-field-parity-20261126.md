# Native field scalar parity and custom storage semantics

Reuse the existing physical field inventory and custom row reader
to compare native single-value metadata reads with ordinary postmeta
or the declared native custom column. Keep native reads outside the
owned physical read transaction. Repeat the native and physical
observations; do not purge caches, remove filters or emit values.
Require an existing single plain string, at most 256 KiB; exclude
serialized, NULL, protected and sensitive data. Overlapping stores
are not qualified. A scalar match is an observation, not proof
of native routing, filter invariance or writer eligibility.

259/259 actual WP/MariaDB/JetEngine/JFB/WooCommerce checks,
292/292 WP/MariaDB/Redis/JetEngine checks, 92/92 offline checks.
Counts may overlap across suites. Eleven new checks passed:
ordinary and custom scalar parity, virtual filter drift, protected
and non-scalar refusal, stale custom cache, overlap refusal,
native update exact custom column and no core row, native readback,
native delete clearing rather than deleting metadata existence,
and native fixture restoration. Native CRUD was performed only
on disposable test data using original WP APIs.

Important: the observed custom delete behavior is not equivalent
to ordinary postmeta deletion. Existing provider rollback contracts
are not changed or certified by this fixture. No full writer or
adapter dispatch admission, trusted desired values, signed historical
baseline, common certified snapshot, or production provider parity.
No new public operation, live mutation or deployment.
