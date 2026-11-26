# Native resource reader parity 1.0.2

The original evidence reader now has an advisory observe_native_post_parity
method. It compares native WordPress evidence before and after a separate
owned physical read transaction. It never enters a caller transaction, never
removes filters, and returns only differing digest/identity field names and
non-authorizing observation metadata. This is not a trusted execution plan or
proof of invariant filters. Uncertain transaction closure is not reported
as successful parity.

The existing real WordPress/MariaDB/CI Redis fixture passed 38 checks across
seven fresh PHP processes, nine more than the previous fixture. The new phase
checks ordinary parity, a virtual preservation option, virtual post metadata,
filtered taxonomy visibility, restored parity, and protection of a caller
transaction. The original offline resource evidence suite passed 16/16.

The executor shared-cache restriction is unchanged. Actual WPML and company
filters, live resource coverage, complete taxonomy storage and row locking,
and native provider delivery still require qualification. The fixture uses
synthetic data and filters; no production write, approval, authority change,
cache configuration change or release was performed.
