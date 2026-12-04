# MAD4B Platform Field Mapping Discovery

Owner: `MAD4B Platform` (`MAD4B_Field_Mapping_Discovery_V1`).

Contract: `mad4b.field-mapping-discovery.v1`.

This is a shared, read-only schema service. It enumerates registered WordPress post-type/taxonomy metadata and typed JetEngine Meta Box definitions, including nested Repeater shape. It does not read customer record values, invoke metadata callbacks, write data, certify costs, grant capabilities, or authorize publication.

## Consumer API

```php
$schema = MAD4B_Field_Mapping_Discovery_V1::discover('post_type', 'property-rates');
if (is_wp_error($schema)) {
    // Context is not registered or unavailable.
    return;
}

$fingerprint = $schema['schema_fingerprint'];
$field = MAD4B_Field_Mapping_Discovery_V1::field($schema, 'your_selected_field');
```

`contexts()` enumerates native WordPress contexts plus provider-owned contexts registered through the context adapter filter. `discover()` returns field definitions, storage API candidates, enumeration completeness, provider provenance, and a fingerprint. Repeater children remain nested and are never promoted to independent metadata keys.

## Provider adapters

A plugin can add contexts with `mad4b/field_mapping_discovery/contexts` and definitions with `mad4b/field_mapping_discovery/schema_adapters`.

Context rows use `kind`, `slug`, `label`, and optional `provider`. Adapter rows are keyed by a provider slug and include `context_kind`, `context_slug`, `complete`, and `fields`. Every field must explicitly declare `field_type`, `storage`, `independent_storage`, and `selectable`. The core service validates names, bounds, and context identity; a provider must not report complete unless it has enumerated its full declared schema.

## Site identity and security

Schema discovery does not require Site Enrollment. If an exact Site Profile is available, its identity is returned as provenance; otherwise the result is explicitly `unbound_or_unverified`. Consumer permissions remain consumer-owned. Cost mapping writes still require the Pricing Registry's capabilities and nonce. Discovery itself does not read record values or mutate data.

## Change handling

Consumers persist `schema_fingerprint` with their own mappings. At save/use time they rediscover the schema and reject stale fingerprints. A partial enumeration does not certify a complete source inventory. Nested/ambiguous fields stay non-selectable for independent storage mappings.

## Native JetEngine CCT adapter

`MAD4B_JetEngine_CCT_Field_Discovery_Adapter_V1` is registered by the owner plugin. It enumerates only live registered CCT factories from JetEngine's native manager, verifies the exact factory slug, definition ID and native DB object, then reads declared fields through `get_fields_list('all', 'blocks')`. It does not enumerate CCT row values. Top-level CCT fields are marked `jetengine_cct_row`; Repeater descendants are nested and not independently selectable.

Cost Source Registry can bind a CCT source to a product only through an explicit native JetEngine Relation. It reads one exact `_ID` row through that registered Factory's native DB query and maps only the selected declared fields. The result is still a `reverify` cost reference: `cost_receipt_qualified`, `commercially_authorized` and `included_in_commercial_total` remain false until a separate source-specific admission and signed receipt workflow qualifies it.

## Generic cost value qualification

`MAD4B_Cost_Source_Qualification_V1::evaluate($mapping, $candidate)` is the owner-level, read-only validation contract for schema-bound amounts. It re-discovers the current source schema, checks the exact schema fingerprint, amount/currency/unit/Cost Role field bindings, scalar types and value shape, then binds source identity, the raw Cost Role value and normalized amount into `evidence_binding_sha256`.

This proves only that a value is structurally valid for the selected source field and row. Its result is deliberately `qualified=false` and `admission_state=awaiting_source_admission`; source-specific documentary evidence and the separately signed supplier receipt remain mandatory. It cannot approve pricing, contribute to a commercial total, publish a rate or authorize checkout.

## Supplier document evidence

`verifyEvidence()` accepts only a local WordPress attachment ID, recomputes SHA-256 from the binary, checks declared and detected MIME agreement, limits size to 20 MiB, binds supplier identity and validity dates, and checks the selected source/value fingerprint. It fails closed unless two independent consumer hooks return literal `true`: `mad4b/cost-source-evidence/verify-private-storage` and `mad4b/cost-source-evidence/verify-authority`. The first must prove the file is stored and served privately for the correct tenant; ordinary public Media Library attachments do not pass by default. The second must verify the supplier's source authority.

Even after both checks pass, the result remains `qualified=false` and awaits the existing separately signed supplier cost receipt. The service does not accept a URL, download remote documents, create signatures, or grant pricing/checkout authority. A service date is optional at reference-preview time; validity is not treated as covering a future booking until an exact service date is bound.

The Cost Source Registry editor exposes optional discovered fields for the supplier attachment ID, attachment SHA-256, supplier identity, validity interval and source service date. These field selections are persisted as part of the Mapping revision and revalidated against the live schema. A mapping may remain a value-only reference when document fields are not mapped; it will not pass generic evidence admission.

No production private-storage or source-authority verifier is registered by this change. The two filters above are extension points, not a substitute for those providers. Hermetic tests inject test-only providers to prove the contract; live evidence remains blocked until a tenant-bound implementation proves private access and supplier authority. A document with a future validity window but no exact service date stays `awaiting_service_date_context`.
