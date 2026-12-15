# Native request phase diagnostics

Runtime Components → Diagnostics has a permanent, administrator-started ten-minute capture window for actual PHP web requests on known MCP, OAuth and REST control routes. Capture is off by default; unrelated routes and CLI are excluded. The existing governed native-runtime-diagnostics read ability exposes the sanitized history. The page never starts capture on GET. A nonce-verified administrator POST starts or stops capture.

Samples are best effort, with up to 24 records per route family, seven-day read retention, and a 15-second per-family write throttle. Concurrent writes can lose samples. No request content, credentials, URLs, IPs, query text or arguments are retained. Phase durations overlap; PHP timing excludes gateway and transport latency and does not establish exact callback attribution. External CI remains unchanged. No Debug mode, additional MU plugin or permission change.
