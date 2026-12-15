# Native request phase diagnostics

Runtime Components → Diagnostics has a permanent, administrator-started ten-minute capture window for actual PHP web requests on known MCP, OAuth and REST control routes. Capture is off by default; unrelated routes and CLI are excluded. The existing governed native-runtime-diagnostics read ability exposes the sanitized history. The page never starts capture on GET. A nonce-verified administrator POST starts or stops capture.

Samples are best effort, with up to 24 records per route family, seven-day read retention, and a 15-second per-family write throttle. Concurrent writes can lose samples. No request content, credentials, URLs, IPs, query text or arguments are retained. Phase durations overlap; PHP timing excludes gateway and transport latency and does not establish exact callback attribution. External CI remains unchanged. No Debug mode, additional MU plugin or permission change.

## Source-owned callback attribution

Explicit request-local spans measure MCP registration, Skill certification, Adapter registration and adaptive convergence without replacing WordPress callbacks. Inclusive times and query deltas overlap for nested spans. Native query-log signals, when already available, supply observed query duration; this does not enable SAVEQUERIES or claim complete SQL attribution. Paired WordPress HTTP API hooks supply observed outbound HTTP duration; unmatched requests are reported. No SQL, URL, arguments or response contents are persisted. Uninstrumented work is unattributed. These are diagnostic observations, not proof of the root cause or a change to release acceptance.

## Historical performance comparison

The existing read-only diagnostics projection compares the latest sample with prior samples of the same route family, HTTP method, HTTP status, version and exact build provenance digest. Older samples without these fields remain visible but do not establish a comparison. At least three distinct earlier observations with a metric are needed. The descriptive upper envelope is the greater of the prior maximum and median plus three median absolute deviations; no absolute latency budget is imposed. Rank increased measured phases by delta from their median. This is not statistical proof of causality or equivalent workload; nested times can overlap, partial SQL/HTTP observations are not complete totals, and no repair or authorization is triggered.

## Optional plugin dependency diagnostics

The existing governed `mad4b/native-runtime-diagnostics` ability accepts `include_plugin_dependencies: true` to project active missing/inactive declared dependencies from the original Plugin Capability Graph. Default reads do not invoke discovery. Partial coverage remains explicit; the graph does not prove a performance cause or authorize changes.


## Optional callback and included-file ownership inventory

The existing private `mad4b/native-runtime-diagnostics` read ability accepts
`include_callback_ownership: true`. Without an explicit boolean true, the
reflection module is not loaded and the result is `NOT_REQUESTED`.

For the native phase hook set, report registered callback counts by definition
owner (plugin, MU plugin, theme, core or unresolved), and included file counts
by the same ownership categories. Resolve only already-loaded definitions; never
autoload a class, invoke a callback, change hook priority or replace a callback.
Paths outside known real roots and internal functions remain unknown. No raw
paths, callback names, arguments, SQL, URLs or user identifiers are returned.

Inventory describes the current request context, including WP-CLI when relevant.
Registered callbacks are not a trace of executed callbacks. File counts are not
load times. Do not distribute phase timings across owners by count, infer
causality, or authorize any remediation from this inventory. The existing
governed read permission and native timing spans remain unchanged.
