# Typed mixed post/term resource comparison

Exact Resource Evidence 1.0.5 adds an owned physical term reader using
native terms, term_taxonomy and termmeta. It shares the original term
manifest builder and rejects ambiguous/unregistered terms, missing
members and excess metadata rows. A separate seven-table observation
uses the original native schema checker; the six-table contract stays
unchanged. Mixed post/term members use typed identities, canonical
ordering, repeated physical reads in one original owned transaction,
and common site/preservation checks. Dynamic Recovery reuses the
existing comparison implementation with a separate typed target-set
digest contract. Unsupported provider types remain unavailable.

97/97 real WordPress/MariaDB/Redis checks, 60/60 real schema/journal
checks and 68/68 offline journal/catalog/progressive checks passed.
The fixture initially lacked the WordPress db_version option, so the
native term metadata prefilter rejected metadata. Set the correct
version only in the isolated fixture, kept the original filter, and
reran. Tests cover native term digest parity in the sample, mixed
post/term states, unsupported provider and duplicate rejection, and
physical termmeta engine refusal with old six-table contract unchanged.
Parallel 236ae2f39b reviewed and included in offline regression.

No snapshot, causal effect closure, receipt or retry authority claimed.
Term digest excludes count and reverse relationships as in the original
manifest; custom metadata filters are not proven equivalent. Typed
dispatch explicitly supports only implemented post/term readers.
Deferred actions currently require a separate transaction-free reader;
CCT, relations, WooCommerce and options require additional qualified
readers. No deployment, new table, public ability or authority changes.
