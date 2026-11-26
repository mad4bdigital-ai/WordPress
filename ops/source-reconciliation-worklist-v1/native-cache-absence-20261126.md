# Native cache absence observation

Cache Lifecycle 1.0.14 uses the existing SCP Object Cache Diagnostics
owner for LiteSpeed-specific absence observations. The actual installed
backend and wrapper files were read-only inspected on Central and Wayfa.
The two distinct wrapper implementations have the same relevant forced
read and miss accounting semantics. Exact reviewed file digests gate
the observation. The public native APIs and compatibility read accessors
are used without deriving backend keys, reading credentials, modifying
provider configuration or adding probes. A fresh backend miss counter
increment, matching total increment, false found/value and native
last_get_missed are required. An earlier miss flag alone cannot qualify
a local miss. Unsupported implementations and bypassed/unavailable reads
remain unconfirmed.

A successful native absence observation permits recovery of an already
deleted key after a lost acknowledgement. Both exact vendor code trees
were independently tested with fresh WordPress/MariaDB/Redis fixtures:
15/15 checks each, five fresh processes each; actual socket unavailability,
restoration, prior deletion, durable event retention and unrelated
key preservation. The original passive/staging-only diagnostics suite
passed, as did 38 ledger checks and 68 cache regression checks. No
production or staging tenant configuration was copied; only vendor
plugin code and core were used with synthetic configuration and data.

The exact implementation pins are intentionally narrow and require
review after vendor updates. This is a request-local provider observation,
not a signed provider receipt or multi-node health certification.
Concurrent stale repopulation after observed absence, actual tenant
configuration and WPML route completeness remain unqualified.
No provider enrollment, new write grant, live deployment or commercial
mutation. The original scalar CAS shared-cache restriction remains.
