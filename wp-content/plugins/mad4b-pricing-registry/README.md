# MAD4B Pricing Source Registry

Read-only, additive provider discovery for Tours, Accommodation, Transportation, Market Adjustments, and Strategy Presets.

This plugin does not authorize quotes, change existing source arbitration, create WooCommerce orders, or mutate prices. Providers remain authoritative in their owning plugins. `mad4b/pricing_registry/definitions` permits separately registered providers. The REST GET `/wp-json/mad4b-pricing/v1/sources` requires `manage_woocommerce`.

Before enabling price resolution via registry, validate provider contracts, original Page Options priorities, fallback behavior, source evidence, parity across preview/cart/checkout, and safe failure behavior. Missing providers are reported as unavailable, not silently replaced.


## 0.2.0 source reconciliation

- Booking drop-off fields resolve the published form from the existing Commerce Composition FormRouter for the selected Tour and Rate. No fixed Form ID or company-host allowlist is used. The persisted request remains non-financial and cannot authorize checkout.
- Package Readiness discovers canonical package Tours and package-level terms from the native Package Stage Rate Guard and JetEngine taxonomy. No fixed Tour IDs or tier IDs are embedded in the readiness catalog. WPML translation IDs are normalized to source identities.
- The existing Pricing Admin Context provider remains the owner of admin-page matching. The candidate branch's hard-coded page-slug replacement and removal of that provider were not adopted.
- The historical transport implementation record and 29 WP-CLI-only migration tools are retained for auditability. Tools are not loaded by the plugin, are never run by activation, and require their own site and explicit apply/rollback gates.
- Existing Commerce Composition FormRouter behavior, pricing arbitration, booking approvals, rates, prices, reservations and checkout authority remain unchanged.

## 0.2.1 native read abilities

The WordPress Abilities API is the sole registration source. The pricing add-on declares ten reviewed read callbacks, each using the original source provider and original capability check. Registration checks callable dependencies; package operations require the native stage guard. The remote-operation projection verifies the registered object identity, schema and read annotations, preserves existing rows, and consults the existing add-on registry for certification. Uncertified rows are informational only. No production grant, mutation, price approval or checkout authorization is created.

The existing REST routes and admin interfaces remain unchanged. No migration script is registered or executed. Native ability registration does not establish live MCP tools/list or tools/call admission; the original Control Plane and its authority policy remain responsible for that.

Run tests/native-read-abilities.php against the integration tree with PHP 8.5. The isolated test uses the actual pricing providers, package stage guard and central remote-operation catalog with mocked WordPress services.

## 0.2.2 read coverage and source consistency

Four additional native read operations expose the original PDF review, self-provider catalog, reference preview and seasonal tour list. Source enums and quantity bounds are enforced; unknown city, vehicle, write-shaped requests and absent capabilities are rejected. No new pricing engine or mutation is introduced. The source candidate snapshot now reports comparison against the existing localized transcription of the same PDF, including missing-value distinctions. The current two transcriptions disagree in 26 cells across 13 Cairo rows (Luxury 7 Seats and Hiace); neither transcription is automatically chosen or changed. The original PDF needs independent column verification. Reference preview still returns the original localized calculation with no public-price or checkout approval.

No historical migration tool is promoted to a write ability. Original remote certification and live release remain separate.


## 0.2.3 original PDF column reconciliation

The original file `Transportation 2026 - Sheet1 (2).pdf` (SHA256 c3bde2be4ac89f1b7b9671720b552d39646c93ea9fa5a786fe2a9bde8f1644cd) was independently recovered from the owner's file library and its first page visually inspected. The Cairo column order is bus, coaster, Hiace, Luxury 7 Seats, limousine. Corrected exactly 26 cells in 13 Cairo localized source rows; preserved the source identity, missing values, every other city and all non-price data. The existing source candidate matrix now agrees with all 255 localized cells. Agreement is not commercial approval. Original-document assertions and negative conflict tests are retained. Three site-bound regression fixtures were updated to the verified values but not executed on a live site.

The historical saved-meta repair tool uses a November 20 backup and an earlier interpretation of the columns. It is not qualified for reuse with this correction. Do not apply or roll it back against the historical backup from this new release. First review saved source meta, the exact old/new before-images, translations and dependent cost references under a new migration scope. No live post meta, price, cost profile, approval or booking was changed.

### Corrected PDF saved-meta review v2 (non-authorizing)

The new WP-CLI-only review class in tools/review-pdf-vehicle-meta-v2.php builds an exact before/after observation from the corrected bundled source. It checks the original enrolled site identity, all five source cells, duplicate metadata, WPML language identity and coverage. It records explicit Transport Rate source links and Tour Rate simple selections, stage selections and component cost inputs. Its digest is not an execution grant or rollback receipt. It performs no database writes. Explicit post-meta references are not proof of exhaustive JetEngine relation or supplier-receipt coverage. The historical v1 backup is not reused.

The live invocation of the full review was rejected by the execution tool; no current per-site review digest or rollback snapshot is claimed. The isolated fixture covers complete review, conflict, reference discovery and identity failures. Original commercial write authorization and actual database reconciliation remain pending.

### 0.2.4 verified source consumption

Native Cost Inheritance and Transport Package Workflow now share the original self-provider's verified_post_rates() read contract. It checks the exact source key, document SHA, provider, a single metadata row and every vehicle cell before returning the original reference values. A conflicting source is not silently substituted: cost inheritance returns a diagnostic error and the package candidate remains visible for review without eligible cost values. The existing PDF route fallback already compares the selected stored value against the bundled reference. No policy, discount, profile override, approved price, existing booking or saved metadata is rewritten.

The present company.resource.cas.apply provider deliberately excludes commercial fields and admits only its narrow existing scalar scope. An array-valued transportation field requires a separately qualified original provider contract with exact source evidence, site scope, independent verification and guarded rollback. No live provider or authority policy was changed. The 104 previously observed affected records remain pending actual reconciliation, and the new consumer protection is not yet deployed.

### Exact typed storage review (non-authorizing)

The PDF metadata review now verifies the full bundled source content, not merely a caller-supplied PDF SHA claim. Its optional review_storage() method observes the single physical postmeta row, checks that WordPress typed values round-trip exactly to the stored PHP serialization, and binds the exact two-column exchange to the original document row. It records meta_id, post ID, field, raw before/after SHA256 and the inverse rollback comparison digests. It rejects unrelated cell edits, missing or duplicate rows, storage drift and noncanonical bytes. A repeat logical observation detects some concurrent changes but is not an atomic storage snapshot.

This is an evidence contract, not a CAS apply adapter. The original company.resource.cas.apply remains scalar, tenant-owned and noncommercial; no manifest, grant, executor, signing key, admission rule or independent verifier was changed. Before commercial execution, the original provider needs an admitted typed-storage contract, transactional executor-time comparison, complete dependency review, independent postimage and rollback qualification, and its own exact original authorization. No new live observation or backup is claimed. Historical backups and previous receipts remain untouched.

### Commercial provider qualification review (read-only)

The WP-CLI review discovers Cairo candidates by source key as well as by
document SHA; a wrong hash must not silently exclude a matching source row.
The document hash, source key, editorial language and self provider identity
must each have exactly one matching metadata value. Conflicting identity
rows are reported rather than used. Source discovery is bounded at 2048
candidates; explicit dependent-rate scans remain the prior limited-scope
review. The provider_review() method references the original SCP native
typed storage observation when available, and records source/storage
digests and unresolved qualification blockers. Neither the observation
nor this review is an apply plan, commercial grant or independent receipt.
The scalar rate_title CAS manifest, registered providers, original
authority and live data remain unchanged. Seven additional hermetic checks
passed; native WordPress query behavior and live identity coverage have not
been rerun for this revision. Actual commercial owner operation and
complete dependency coverage still require qualification.

### Exact outcome observation

The existing WP-CLI review offers observe_outcome(prior, direction) for
postimage or rollback comparison. It requires an intact prior review digest
and no recorded prior issues, then freshly compares each listed resource,
source owner/language/key, physical meta_id, raw byte digest and logical
WordPress value. It rejects duplicate prior rows, replacement metadata
rows, mismatching values and detected drift. Nine new hermetic checks passed,
alongside the previous PDF/source/market suites. This checks listed rows only;
a recomputed untrusted prior digest is not an authenticated plan, a complete
dependency proof, an atomic snapshot, a replay fence or an Original313
receipt. No execution interface or signer was added. The existing commerce.write
capability reader requires an independently signed Original312 proof and is
not itself a writer. The current scalar CAS scope is unchanged. Actual
commercial execution remains pending original provider admission and exact
authorization, followed by independent signed readback. No live data changed.
