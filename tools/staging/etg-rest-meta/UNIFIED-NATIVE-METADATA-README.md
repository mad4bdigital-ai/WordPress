# Unified Native Metadata Resolver 1.4.0 — candidate slice 2

This additive candidate starts from the merged 1.3.0 source. The generic post and term metadata scanner now preserves existing subtype and global registrations, including native callbacks and deliberately non-REST registrations. Explicit Elementor registration and the reviewed edit-only optional-extra repeater contract remain unchanged. The grouped SQL prefilter and legacy fallback inference for unregistered allowlisted keys remain unchanged.

The 2026-12-13 saved inventory contains 349 declared/registered fields and 19 observed type differences (Central 8, ARE 5, ETG 6). A provider type difference alone does not prove an error. In particular, changing a stored multi-value array to a provider string schema may break consumers. This slice prevents generic overwrites; it does not establish that every existing provider schema is semantically correct or that all 19 differences are resolved.

Verification: the native repeater, bulk exposure, prefilter and unified resolver standalone PHP fixtures pass. Candidate SHA-256: bdeeff8dd1dc1557292cd4e6d234f68bb14c42b2b3ce5a7b3d50415949c1d259.

Remaining qualification before deployment: capture provider definitions, registration order, multiplicity settings, full storage shape counts and consumer expectations; compare candidate versus baseline registered schemas and authorized REST response shapes on all three sites; verify anonymous response privacy, object-level authorization, and SQL query parity. Correct provider mismatches only when the observed field contract warrants it. No site-specific profile or stored data migration is included. This candidate has not been installed on a live site.

## Native multiplicity qualification (Central, 2026-12-13)

The installed JetEngine get_field_type implementation reads `multiple` for Posts and Select, but the actual native definitions use `is_multiple`. The observed multi-select also declares `is_array=true`. The candidate adds a field-type filter for explicitly declared multi-value Posts and array-backed multi-selects only; an existing legacy multiple setting, conflicting settings, already typed fields and taxonomy-backed fields are left unchanged. Gallery is not forced to array. Native schema generation and native array item types (string or integer) remain provider-owned.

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

Probe source: native-metadata-provider-probe.php. It is a staging WP-CLI diagnostic; render its marker with the exact field-type filter from the candidate before running. The probe does not register metadata or persist changes. ARE and ETG execution and authorized HTTP acceptance remain pending.
