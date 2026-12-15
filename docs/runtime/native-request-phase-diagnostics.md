# Native request phase diagnostics

Runtime Components → Diagnostics has a permanent, administrator-started ten-minute capture window for actual PHP web requests on known MCP, OAuth and REST control routes. Capture is off by default; unrelated routes and CLI are excluded. The existing governed native-runtime-diagnostics read ability exposes the sanitized history. The page never starts capture on GET. A nonce-verified administrator POST starts or stops capture.

Samples are best effort, with up to 24 records per route family, seven-day read retention, and a 15-second per-family write throttle. Concurrent writes can lose samples. No request content, credentials, URLs, IPs, query text or arguments are retained. Phase durations overlap; PHP timing excludes gateway and transport latency and does not establish exact callback attribution. External CI remains unchanged. No Debug mode, additional MU plugin or permission change.

## Source-owned callback attribution

Explicit request-local spans measure MCP registration, Skill certification, Adapter registration and adaptive convergence without replacing WordPress callbacks. Inclusive times and query deltas overlap for nested spans. Native query-log signals, when already available, supply observed query duration; this does not enable SAVEQUERIES or claim complete SQL attribution. Paired WordPress HTTP API hooks supply observed outbound HTTP duration; unmatched requests are reported. No SQL, URL, arguments or response contents are persisted. Uninstrumented work is unattributed. These are diagnostic observations, not proof of the root cause or a change to release acceptance.
