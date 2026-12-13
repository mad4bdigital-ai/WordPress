# SQL prefilter candidate v1.2.2

Candidate SHA-256: `2ba0d6ebcd9d451cf81c74dc903ce17150e1fb01a77a3c7fe0cc3006a3c34d49`.

This is a follow-up to the deployed v1.2.1 bulk discovery source. It uses the existing policy arrays to construct bound SQL candidate filters before grouping. SQL comparisons deliberately use the column collation (not BINARY), with literal LEFT prefix comparisons rather than LIKE wildcard interpretation. Strict PHP admission, excluded keys, explicit Elementor definitions, cache priming, compatibility field type and edit capability are unchanged. SQL is not an authorization boundary.

Five alternating paired read-only samples on each live staging database, December 13, 2026:

| Site | Inventory | Original median ms | Filtered median ms | Exact eligible sample map |
|---|---|---:|---:|---|
| Central | post | 226.950 | 41.821 | 162/162 |
| Central | term | 9.385 | 3.451 | 60/60 |
| ETG | post | 213.204 | 34.823 | 215/215 |
| ETG | term | 17.587 | 4.486 | 88/88 |

No changed keys or sample IDs on these sites. This measures the grouped SELECT, not request latency. Grouping under different database collations or changing data may affect representative keys; require fresh per-site comparison, including case/accent variants and schema, before deployment. No persistent cache or schema migration.

Tests: `php tools/staging/etg-rest-meta/test_bulk_rest_meta_prefilter.php`. Fixture checks bound placeholder count, literal prefixes, grouping, strict PHP rejection of broader SQL candidates, compatibility type and existing permission callback. It does not simulate actual DB collation. Keep v1.2.1 for rollback. This candidate has not been deployed; require native snippet validation, exact active-state readback, fresh schema digest and HTTP checks before closing deployment.
