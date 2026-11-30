# Operation-scoped effect observation reference

The original operation journal accepts resource_effect_observed only
with both exact-head CAS preconditions and an exact bounded reference.
The reference distinguishes immediate/deferred scope and includes a
resource-set digest, observation digest and deferred job identity
digest (null for immediate). These are caller-reported references,
not verified resource identity or a persisted evidence body. Raw
payloads and extra metadata are refused. The journal explicitly sets
authorizing and committed_effects_verified false. Under the original
head lock, only planned/running nonterminal operations accept this
event. Lifecycle, terminal outcome, heartbeat and stale_after are
preserved; no provider entry or operation success is granted. The
existing journal transaction and hash-chain are reused.

49/49 real WordPress/MariaDB schema fixture checks passed (10 new).
26/26 original journal hermetic CAS checks and 41/41 existing resource
catalog checks passed. Real tests cover exact-head requirement,
missing job digest, stale replay, wrong operation binding, arbitrary
payload rejection, unchanged heartbeat/lifecycle, complete trace and
closed operation rejection. No new table, scheduler, public ability,
or deployment.

This is durable correlation of reported digests in a journal, not
an independent effect receipt, verified job binding or exactly-once
reconciliation. Actual native observers still need to provide scoped
material and verify physical postimages and job identity; no automatic
attachment from WooCommerce or JetFormBuilder yet. Repeated references
with a fresh valid journal head are not deduplicated. Terminal
operations need an independent reconciliation path rather than
reopening a completed journal. No live data or authority changed.
