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
