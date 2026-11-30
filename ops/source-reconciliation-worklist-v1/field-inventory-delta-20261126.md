# Automatic physical metadata field inventory and delta

Discover safe field groups by post ID using the existing exact
postmeta row reader and native JetEngine custom storage owner/row
reader. The existing native owner scan distinguishes no observed
owner from ambiguous or incomplete ownership. Compare double
samples under an owned transaction and native schema check.
Record separate storage locations, row cardinality and field
digests; exclude protected and policy-sensitive field keys.
Compare current and supplied historical inventories and project
registered selector references only for changed single-row
core fields with matching row identity and no observed overlap.
Retain ambiguity without inferring native API routing or values.

255/255 WP/MariaDB/JetEngine/JFB/WooCommerce checks, 285/285
WP/MariaDB/Redis/JetEngine evidence checks and 92/92 offline checks.
Counts can overlap across suites. Twelve new checks cover ordinary
and custom field discovery, change/arrival, protected and sensitive
key exclusion, unchanged inventories, selector references and
overlapping storage. Initial custom fixture lacked read_post after
restoring the previous user; reran with the existing disposable
administrator, without weakening the production permission check.

Bounded 450 ordinary rows, 64 reviewable ordinary field groups,
198 custom declared fields; protected/sensitive rows only counted,
not compared. No complete postimage or native routing verification;
hashes are local unsigned evidence, not desired values. No new
public ability, mutation, live deployment, or authority change.
