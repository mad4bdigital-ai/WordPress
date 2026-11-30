# Commerce effect observation

The existing Resource Registry now has a pure bounded normalizer for
caller-observed table, hook and mail/HTTP-attempt identifiers. It stores
no SQL text, arguments, payloads, or values. It marks truncation and
invalid events and explicitly does not verify committed effects or
closure or grant authority. No runtime trace hooks or new MCP operation
are installed. This is reusable normalization, not automatic live
effect discovery.

39/39 offline assertions and 101/101 disposable real-engine assertions
passed. Actual Central WooCommerce 11.2.1 was booted with synthetic data.
Five traces: draft product creation; pending order with an item in CPT
and HPOS modes; internal note in both modes. Product creation attempted
DML against seven tables, including wc_product_meta_lookup, posts,
postmeta, options and three Action Scheduler tables. CPT order creation
attempted DML against nine tables, including item/meta, downloadable
permission storage and Action Scheduler. HPOS order creation attempted
DML against eight tables, including its four primary tables, item/meta,
posts and options. Notes attempted DML against comments and posts.
These are observed statement targets, not verified changes in each
table. Async work was not drained. HPOS sync option was disabled in
the isolated experiment; other sync modes remain untested.

No payment completion or status transition to paid was executed.
Physical product stock remained 10 and both order objects remained
pending without a paid date. No WordPress mail/HTTP attempts were
recorded in the five trace windows; callbacks blocked those paths and
the container had no network. No external delivery guarantee is
inferred. The initial fixture product factory read returned false;
the final run used exact physical stock readback instead. Native
fixture style/filesystem warnings remain. Native product read parity,
queued work, transaction rollback, complete SQL syntax and hooks,
external effects outside WordPress APIs, actual JFB action execution,
and scope-qualified runtime graph projection remain unverified.
No tenant data, authority, live config or deployment changed.
Parallel 6e225de700 changed release readiness and its separate test;
reviewed separately and preserved without changing tested dependencies.
