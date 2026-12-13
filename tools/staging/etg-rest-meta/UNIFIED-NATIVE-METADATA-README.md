# Unified Native Metadata Resolver 1.4.0 — candidate slice 3

This additive candidate starts from the merged 1.3.0 source. The generic post and term metadata scanner now preserves existing subtype and global registrations, including native callbacks and deliberately non-REST registrations. Explicit Elementor registration and the reviewed edit-only optional-extra repeater contract remain unchanged. The grouped SQL prefilter and legacy fallback inference for unregistered allowlisted keys remain unchanged.

The 2026-12-13 saved inventory contains 349 declared/registered fields and 19 observed type differences (Central 8, ARE 5, ETG 6). A provider type difference alone does not prove an error. In particular, changing a stored multi-value array to a provider string schema may break consumers. This slice prevents generic overwrites; it does not establish that every existing provider schema is semantically correct or that all 19 differences are resolved.

Verification: the native repeater, bulk exposure, prefilter and unified resolver standalone PHP fixtures pass. Candidate SHA-256: 1e47bd6438dc6fab5d14343acc960e0824786910c401fc94938364aa845747e2.

Remaining qualification before deployment: capture provider definitions, registration order, multiplicity settings, full storage shape counts and consumer expectations; compare candidate versus baseline registered schemas and authorized REST response shapes on all three sites; verify anonymous response privacy, object-level authorization, and SQL query parity. Correct provider mismatches only when the observed field contract warrants it. No site-specific profile or stored data migration is included. This candidate has not been installed on a live site.

## Native multiplicity qualification (Central, 2026-12-13)

The installed JetEngine get_field_type implementation reads `multiple` for Posts and Select, but the actual native definitions use `is_multiple`. The observed multi-select also declares `is_array=true`. The candidate adds a field-type filter for explicitly declared multi-value Posts and array-backed multi-selects only; an existing legacy multiple setting, conflicting settings, already typed fields and taxonomy-backed fields are left unchanged. At this slice only URL-format gallery definitions are corrected to the existing list contract; unqualified formats remain unchanged. Native schema generation and native array item types (string or integer) remain provider-owned.

Live read-only provider-method probe on Central: 115 REST-enabled post-field definition occurrences scanned; 5 type changes from string to array, 493 stored rows examined. These are provider-method results, not installed route schemas. No native constructor or metadata registration was invoked by the probe.

| Field | Rows | Lists | Strings | Empty arrays | Null | Schema validation failures |
|---|---:|---:|---:|---:|---:|---:|
| related_properties_id | 203 | 155 | 48 | 0 | 0 | 0 |
| tour_optional_extras | 97 | 34 | 0 | 0 | 63 | 63 |
| vehicles_transport_services | 65 | 3 | 0 | 0 | 62 | 62 |
| train_transport_services | 64 | 2 | 0 | 0 | 62 | 62 |
| air_transport_services | 64 | 1 | 0 | 1 | 62 | 62 |
| Total | 493 | 195 | 48 | 1 | 249 | 249 |

The separately observed Gallery storage is 260 strings, so no list coercion is justified by the current evidence. The scalar cruise selector declares is_multiple=false and is_array=false. The nullable legacy storage and actual endpoint projection require qualification; do not rewrite stored nulls or silently change client-facing null to an empty list. The 48 scalar relationship values passed WordPress schema validation, but semantic equivalence of the sanitized projection still requires checking.

Probe source: native-metadata-provider-probe.php. It is a staging WP-CLI diagnostic; render its marker with the exact field-type filter from the candidate before running. The probe does not register metadata or persist changes. ARE and ETG provider-method execution is now complete; authorized HTTP acceptance remains pending.


## Cross-site projection qualification (2026-12-13)

The enhanced diagnostic `native-metadata-projection-probe.php` compares the actual registered type/schema after REST initialization to the exact candidate provider filter and compares WordPress default projections for every stored row. It never prints stored values. It does not install the candidate, invoke custom prepare callbacks, or dispatch authenticated requests.

All three sites contain one REST-exposed URL gallery definition. The current runtime already exposes it as array with string/integer items, although the provider method returns string. The candidate now retains the existing list contract for the URL format. Other formats and already typed provider contracts are unchanged.

| Site | Definition occurrences | Original differences inspected | Schema and default projection matches | Matched storage rows | Nulls preserved |
|---|---:|---:|---:|---:|---:|
| Central | 115 | 8 | 6 | 753 | 249 |
| ARE | 119 | 5 | 4 | 514 | 61 |
| ETG | 116 | 6 | 5 | 512 | 256 |
| Total | 350 | 19 | 15 | 1779 | 566 |

All 12 Posts/Select list instances and all 3 URL gallery instances match the registered schema and default projected values exactly. All 48 legacy scalar relationship values project to a one-item list, unchanged from current runtime. Gallery rows total 757. The definition occurrence count is not a unique-field census.

The 566 historical null values are already projected as null by WordPress. A hypothetical null-to-empty-list projection passes array validation but would change all 566 values. Do not silently implement it: consumer semantics and explicit null reset behavior must be qualified. WordPress get_registered_fields rejects a top-level union type, so array|null is not a viable registered metadata schema. No persistent data migration has been performed.

Remaining four differences: Central scalar cruise selector is registered as integer, whereas all three provider definitions declare a single scalar manual Select and ARE/ETG currently register string; and three optional-extra repeater registrations differ from the native object contract. The dedicated repeater protection in the candidate must be tested separately, not via default preparation, because authorized edit-only projection is intentional. No live authenticated REST acceptance or deployment is claimed.

Full aggregate diagnostic evidence on VPS: runtime-performance-profiler-v1/unified-native-projection-1.4.0.json.


## Diagnostic correction and deployment readback (2026-12-13)

The original 566 reported nulls were a measurement artifact, not a data defect:
WordPress wpdb::get_col() delegates to get_var(), which returns null for empty
strings. Both provider and projection probes now use get_results(..., ARRAY_A)
and read the metadata column without coalescing. The historical tables above
retain the original observation; their null counts and validation failures
attributable to empty strings are superseded by the corrected census.

| Site | Empty strings previously reported as null | Actual SQL nulls | Empty strings valid as array schema |
|---|---:|---:|---:|
| Central | 249 | 0 | 249 |
| ARE | 61 | 0 | 61 |
| ETG | 256 | 0 | 256 |
| Total | 566 | 0 | 566 |

No data migration is warranted. Empty strings project to empty arrays using
WordPress native validation and preparation. Actual SQL nulls, if discovered
later, must still be distinguished and qualified independently.

The exact merged 1.4.0 snippet is installed and active on Central, ARE, and ETG
Staging with SHA-256 1e47bd6438dc6fab5d14343acc960e0824786910c401fc94938364aa845747e2.
Fresh registry readback confirmed 5056 effective field occurrences and 8013
routes, unchanged from the immediate pre-deployment baseline. Public HTTP
home and REST index returned 200 on each site; public extra-repeater samples
returned 200 with the field hidden, anonymous edit requests returned 401.
Installed-source in-process REST dispatch checked 98 public and 98 authorized
edit samples with no mismatch or leakage. This is not external authenticated
HTTP acceptance. Cruise Property ownership parity remains separate work.
No production deployment or stored tour data change is claimed.
