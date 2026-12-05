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

`verifyEvidence()` accepts only an opaque private Vault reference, re-reads the HMAC-protected manifest and binary SHA-256, checks the exact tenant and owner binding, and revalidates the selected source/value fingerprint. It separately verifies the Vault storage, the live supplier assignment, and a detached supplier signature through the tenant-scoped signing-key resolver. Public Media Library attachments do not pass as evidence.

Even after both checks pass, the result remains `qualified=false` and awaits the existing separately signed supplier cost receipt. The service does not accept a URL, download remote documents, create signatures, or grant pricing/checkout authority. A service date is optional at reference-preview time; validity is not treated as covering a future booking until an exact service date is bound.

The Cost Source Registry editor exposes optional discovered fields for the supplier attachment ID, attachment SHA-256, supplier identity, validity interval and source service date. These field selections are persisted as part of the Mapping revision and revalidated against the live schema. A mapping may remain a value-only reference when document fields are not mapped; it will not pass generic evidence admission.

The Platform now supplies a tenant-local signing-key resolver, but the registry is empty by default. Hermetic RSA fixtures prove the cryptographic verification contract only; they do not establish any real supplier trust or PKI chain. Live evidence remains blocked until a real supplier key is enrolled after proof-of-possession and explicit out-of-band issuer review. A document with a future validity window but no exact service date stays `awaiting_service_date_context`.

## Private supplier evidence vault

The Platform vault stores supplier documents outside `ABSPATH` and `DOCUMENT_ROOT`, under a per-site directory with 0700 directory / 0600 file permissions. It does not use public Media Library attachments or `/tmp` as a persistence fallback. Each company must provision a durable writable directory outside the webroot and set `MAD4B_PRIVATE_SUPPLIER_EVIDENCE_ROOT` to a durable directory outside the webroot and `MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEY` to a dedicated random secret of at least 64 characters in its protected `wp-config.php`. If it is absent, linked, web-accessible, or unsafe, upload and verification remain blocked.

The authenticated REST upload is `POST /wp-json/mad4b/v1/supplier-evidence` with multipart `file`, `supplier_ref`, `valid_from`, `valid_to`, and `owner_id`. It returns an opaque 32-hex `evidence_ref` and SHA-256. Map the reference into a scalar/text JetEngine field; map the digest, supplier identity and validity fields separately. The vault manifest is tenant-bound (preferring the stable Site Profile UUID) and HMAC-protected with the dedicated evidence key, independent from WordPress auth salts. A private-file integrity check still does not prove the supplier issued the document; the existing supplier identity assignment check and signed cost receipt remain separate gates.

Before binding the Vault manifest, generic evidence qualification re-reads the exact owner-to-source relationship. CCT and Post Type mappings use the configured live JetEngine Relation endpoints; taxonomy sources must still be assigned to the owner; a Post Type may refer to itself only when the source and owner IDs/types are identical. A caller-supplied source ID alone is never enough.

The current supplier authority adapter compares the source's supplier reference against the company's live supplier assignment through `MAD4B_Package_Company_Supplier_V1`. This proves assignment consistency only. It does not authenticate the supplier's authorship of the PDF or replace the signed supplier cost receipt.

Evidence states are intentionally separate: `document_integrity_verified` means the private binary/manifest are intact; `supplier_assignment_verified` means the owner currently assigns that supplier; `supplier_document_authenticity_verified` requires a detached signature verified against the exact tenant- and supplier-scoped public key returned by the signing-key resolver. `evidence_verified` is true only when all three checks are true. No real supplier keys are installed by this change, so live documents remain at `awaiting_supplier_document_authority_verifier` until a company administrator enrolls a verified supplier key.

For owner types other than Tours, a first-party source adapter may implement `mad4b/cost-source-evidence/resolve-assigned-supplier`. It must return the current tenant, `identity_resolved=true`, `supplier_mode=self|external`, and the exact assigned supplier ID for the supplied owner, mapping and source identity. Missing, stale or cross-tenant identities are denied. The built-in Tours adapter reuses `MAD4B_Package_Company_Supplier_V1`; no generic self/external supplier is invented for other owner types.

## Binding generic evidence into existing commercial receipts

`MAD4B_Cost_Source_Qualification_V1::bindCommercialReceipt($receipt, $nativeContext, $verifiedEvidence)` constructs a tenant-bound `mad4b.generic-cost-commercial-evidence.v1` context binding. It requires the receipt's private document reference, SHA-256, supplier ID, currency, basis and minor-unit amount to exactly match the independently verified Vault evidence and normalized source value. It sets `requires_generic_cost_source_evidence=true` and incorporates the evidence binding into `source_evidence_sha256`.

The existing `MAD4B_Package_Cost_Receipt_Gate_V1` now checks this binding when the context opts into generic evidence. The existing Ed25519 commercial approval consequently signs both the exact receipt and the context containing the Vault binding. Legacy receipt contexts that do not opt in retain their original contract. This step never signs, records, or approves the receipt; all native source validation, availability, supplier authority, and the external commercial signer remain mandatory.

## Supplier document authenticity verifier

The Platform verifies a detached supplier signature over `supplierDocumentSignatureMessage()`. The canonical subject binds tenant, owner post type/ID, source kind/slug/ID, exact Mapping key, private Vault reference, binary SHA-256, supplier reference and the evidence validity interval. The signature field is selected through the same live JetEngine schema Mapping as the other evidence fields.

The trust-store adapter is `mad4b/cost-source-evidence/resolve-document-signing-key`. It must resolve an exact tenant- and supplier-scoped key record with contract `mad4b.supplier-document-signing-key.v1`, key ID, issuer and credential references, supported algorithm, public PEM, active/revocation state, current key validity dates and `issuer_reviewed_out_of_band=true`. The Platform independently validates key type/strength and verifies the signature using OpenSSL SHA-256. RSA keys must be at least 2048 bits; EC keys must be P-256. The built-in registry is a local trust-anchor registry: an authorized administrator explicitly attests that issuer and credential identity were checked out-of-band. Before returning a key it also reuses the live company/source supplier-assignment resolver for the exact owner; key enrollment never assigns a supplier to a service or tour. It does not fetch or validate public certificate chains or external CRLs; deployments requiring PKI-chain validation must add that verification before enrollment. Missing, malformed, expired, revoked, cross-tenant or mismatched-supplier keys fail closed.

The detached-signature tests use an isolated RSA fixture key and an isolated test enrollment. They prove proof-of-possession and verification logic but do not establish any real supplier's trust. Commercial approval and the existing Ed25519 receipt remain independent.

The Platform registers `mad4b/cost-source-evidence/resolve-document-signing-key` through `MAD4B_Supplier_Document_Trust_Registry_V1`. The Registry admin page reports active/revoked key counts and warns when no supplier keys are enrolled. Test fixture keys exist only in hermetic tests and are never deployed as trust anchors.

## Tenant-local supplier signing-key enrollment

`MAD4B_Supplier_Document_Trust_Registry_V1` supplies the tenant-local key resolver. It stores public keys only in the site option `mad4b_supplier_document_signing_trust_v1`; no supplier private key is stored in WordPress. Key enrollment is a two-step authenticated workflow:

1. `POST /wp-json/mad4b/v1/supplier-document-key-challenge` with supplier reference, key ID, issuer and credential references, algorithm, public PEM, and validity dates. The Platform returns a tenant-, reviewer-, supplier- and key-specific nonce/message with a 10-minute TTL. The supplier signs that exact message with the private key.
2. `POST /wp-json/mad4b/v1/supplier-document-keys` with nonce, Base64 signature and the exact confirmation `I_VERIFIED_SUPPLIER_CREDENTIAL_OUT_OF_BAND`. The Platform verifies proof of possession before persisting an active public-key record. The confirmation is an explicit authorized administrator attestation that the supplier identity and credential were verified out-of-band; this is not an automated certificate authority or PKI chain validator.

A key is selected by exact supplier reference and `document_key_id`, and resolves only while that same supplier is assigned to the exact owner through the native Company Supplier Identity resolver; unassigned, cross-supplier, cross-tenant, inactive, revoked or expired keys do not resolve. Key rotation uses a new key ID. `POST /wp-json/mad4b/v1/supplier-document-keys/revoke` immediately marks an enrolled key revoked with reviewer and reason. The Registry page reports active/revoked key counts and warns when no key is enrolled. The registry is empty by default: this change does not enroll real suppliers or create trust in any issuer automatically.
