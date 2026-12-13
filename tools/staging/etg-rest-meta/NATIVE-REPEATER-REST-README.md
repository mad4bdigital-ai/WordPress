# Shared JetEngine-native optional extra repeater contract v1.3.0

Candidate SHA-256: ba1abb8947f4b13089754d3790764fe5a040a7d9c9181f772093538ecc50d3e4.

## Live source evidence (2026-12-13)

Central, ARE and ETG each declare exactly one tours-and-activities/custom_extra_items field in JetEngine's native get_fields_for_context registry: repeater, show_in_rest=true. Installed native Jet_Engine_Rest_Post_Meta::get_field_type returns object, get_rest_schema returns additionalProperties=true and prepare_object_value. Central registration trace shows native object at init, then snippet replaces it with string at rest_api_init. Current ARE array-of-string registration is also incompatible with structured rows.

Storage audit: Central 63 rows (17 empty strings, 28 empty arrays, 17 keyed arrays, 1 list); ETG 62 (17 empty strings, 28 empty arrays, 17 keyed arrays); ARE 192 (2 empty strings, 19 keyed arrays, 171 lists). No duplicate post IDs. Four anonymous published samples per site all returned null for stored arrays under current registration.

Native definitions are NOT identical at child level: Central/ETG have 8 children including price, egyptians_price and unit_type; ARE has 11 children including cost, cost_per, currency, nationality, language and residence. ARE stored data contains both generations. This change unifies the outer contract, not business pricing semantics. Never equate cost to sale price or rename/delete historical keys without commercial migration evidence.

## Candidate contract

One common source for three sites, no site-specific type overrides. Reviewed scope is the optional-extra field, identified by native provider class, field identity, subtype and repeater type. Native schema and sanitize callback are preserved. Generic scanner no longer overwrites this field; unexpected provider contract fails closed. The shared SQL prefilter and other generic fields are unchanged.

The prior public endpoint samples returned null, and ARE contains internal cost values. Correcting the schema must not inadvertently make those values public. The field is edit-context-only; per-object read/write checks plus existing edit_posts requirement are enforced, including collection responses. Native preparation is reused and existing row keys are retained in a JSON object; empty string/array becomes an empty object. No stored data is rewritten. Public projection of guest extras, if needed, requires separate approved field/price mapping. The context change is intentional and must be verified against actual consumers before deployment.

Tests: php tools/staging/etg-rest-meta/test_native_jetengine_repeater_rest.php. Fixture covers actual candidate bytes, native registration, sanitizer preservation, authorized object output, per-object denial, anonymous denial, omitted fields, empty/keyed values, unexpected provider and existing SQL checks. Fixture is not live authorized REST acceptance. Require actual site qualification, full schema diff allowing only this reviewed change, HTTP and authenticated consumer checks, and rollback prior source. No deployment performed by this change.

Previous v1.2.2 and ARE profile are retained as rollback references; after v1.3.0 acceptance they are not the recommended active source. Wider native-first migration of unrelated fields requires independent inventory and consumer qualification.
