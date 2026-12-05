---
name: wordpress-change-safety
description: Review a proposed WordPress change for scope, reversibility, authority, provider certification, and verification requirements before any content, plugin, schema, file, or database mutation is attempted.
---

Use this skill before a WordPress mutation or whenever the user asks whether a proposed change is safe.

1. Read the current runtime authority and the affected provider status.
2. Confirm the exact environment and target object. Never infer that Staging authorization applies to Production.
3. Classify the change as content, provider configuration, plugin state, schema/model, filesystem, database, admin recovery, or breakglass.
4. Identify prerequisites: provider certification, expected-current-state guard, backup or reversible mutation support, approval ticket, exact grant, and verification method.
5. Prefer the narrowest provider-owned mutation path. Do not substitute generic filesystem/database mutation when a bounded provider ability exists.
6. If mutation authority is disabled, stop at a change plan. Do not suggest bypassing the global gate.
7. For destructive or high-impact changes, require explicit confirmation at execution time even when the plan is already approved.
8. Return target, proposed delta, authority state, prerequisites, rollback path, verification, and a GO/NO-GO decision.

## Elementor native MCP and CSS mutation gate
- A local `elementor/*` Ability is not the Elementor-owned MCP handshake. Verify native Elementor MCP `site_enabled`, an actual authenticated initialize/tools-list exchange, exact tool schema, session identity, WordPress role and target edit permission before selecting it.
- For Elementor Custom CSS, use the original editor UI (not raw `_elementor_data` meta, direct SQL, WP-CLI or global injected CSS), with a correctly authorized `unfiltered_html` actor as needed. The registered Elementor metadata sanitizer can replace `>` with `&gt;` for an anonymous operator.
- When a CSS write is rejected or an exact round trip fails, stop, preserve the original, use the native editor to restore it and require computed-style browser readback. Never turn off Elementor/WordPress sanitization or invent a passing receipt.
- Treat an unavailable Elementor MCP as a route-specific HOLD; do not block unrelated editorial jobs or grant site/production authority by changing a policy file.

## Multi-provider MCP isolation and inherited handshake preflight
- Inspect provider and shared class provenance with `mad4b/mcp-provider-readiness-matrix`. A mixed Rank Math / official Adapter class set is a compatibility finding, not authorization to rewrite loaded classes or run a repair in the OAuth/MCP protocol request.
- Every external native MCP peer needs its own authenticated initialize, tools/list, schema, principal, site/tenant and exact tool-binding evidence. A registered Abilities namespace or generic MCP Adapter installation never substitutes for those proofs.
- Do not share MAD4B Control Plane OAuth grants/tokens with Elementor, Rank Math or any third-party MCP provider. Never create credentials, enable a provider MCP endpoint, restart a class loader, or switch server identities automatically as a diagnostic.
- If a provider-specific MCP read/write route is unavailable, mark that route UNVERIFIED/HOLD; existing MAD4B Control Plane connectivity and unrelated Content Jobs stay independent. Native mutation uses only the original scoped authorized executor and readback.

## Dynamic MCP provider updates: missing static baseline must not stop operations
- A new official provider/Adapter version can appear at any time after a native update. Resolve the *installed* plugin version and its active runtime dynamically; never interpret an absent hardcoded version entry, an old preferred release target, or `baseline_missing` as proof of corruption or a global Control Plane/Content Jobs blocker.
- For unknown MCP Adapter releases, check the installed main-file version and real source layout, preserve read-only discovery/ordinary Content Jobs, and report `updated_release_layout_ready_source_unverified` as a non-blocking advisory. Do not certify the new release by simply hashing untrusted installed bytes.
- On an authorized non-protocol maintenance request, verify installed files against the exact HTTPS official WordPress.org distribution for that release, cache a version-scoped digest of the verified files, and invalidate/revalidate when any verified byte changes. This is dynamic source integrity, not a mandatory manual release certificate.
- Provider-native writes or runtime bootstrap replacement still require original authorization, independent source provenance and a matching authenticated MCP protocol handshake. A mixed Rank Math 0.5 / MCP Adapter 0.7 PHP class set is a real compatibility finding, kept separate from release baseline freshness and MAD4B OAuth.
- Distinguish `read_ready`, `dependency_ready`, and `write_certification_ready` in each receipt. A missing profile may set the last false while the first two stay true. Genuine missing code, mismatched official bytes, mixed vendor APIs, wrong site, or failed provider authorization remain meaningful failures for the affected operation.

## Cross-settings mutation safety and rollback

For any reconciliation involving JetEngine Options Pages, WooCommerce or MAD4B Company Options, first assemble a per-field owner/read-write-consumer matrix and run a read-only snapshot. Validate scope, current source fingerprint, native API availability, permissions and expected value before writing. Do not mirror unrelated fields just because labels overlap (Woo taxes versus Tour tax overrides; Woo order sender versus public contact; cart checkout versus Tour booking eligibility). Avoid side-effect writes in `admin_init`, plugin GET, WPML language discovery or render hooks. Preserve existing manual Tour overrides and original company/market/language boundaries. After a native bounded write, confirm value, downstream readback, templates/filters, Woo behavior, WPML translations, and cache invalidation; keep precise rollback metadata. A Skill is documentation, never a substitute for a provider or site owner's write authority.


## Full-page z-index and sticky safety — mad4b.page-layer-stack.v1
Before an Elementor template/widget CSS or layout mutation, map its exact rendered page consumers and collect the full-page stacking baseline. Include nested templates, header/navigation, sticky contents, booking/forms, popups/dialogs and other fixed/sticky stacking-context owners. Never approve a numeric `z-index` from an isolated template preview. CSS stacking contexts are hierarchical: compare actual overlapping hit-test order and context ancestry, not global numeric values. Preserve existing priority relationships; allow intended sticky-over-content behavior only when higher-priority page controls remain visible/reachable. Incomplete consumer inventory, ambiguous context ancestry or unresolved overlap means HOLD. Do not automatically set/raise z-index. Apply the smallest native editor-owned change in the correct page/section owner, then verify the entire page before/after at affected viewports and locales. An intentional layer relationship that changes must be explicit in the exact reviewed plan.

- The governed Elementor adapter enforces the full-page baseline again immediately before persistence; the baseline fingerprint is diagnostic and scope-binding evidence, not approval to override editor permissions or semantic layer priorities.

## Original-template integrity — mad4b.elementor-native-template-parity.v1
For Elementor changes, identify the existing native document and its WPML source/translation family before planning a write. Reuse existing Elementor widgets and JetEngine listings; do not deploy competing custom HTML, duplicate listing surfaces or CSS overlays to mask cache defects. Keep the original conditional containers, query bindings and locale-specific content. The governed adapter refuses visibility-owner/JetEngine-consumer drift; an editor-owned redesign requires an independently verified new baseline and normal authorization. Check Elementor CSS and front-end DOM in every affected locale, at desktop/mobile/RTL breakpoints. Missing browser validation is UNVERIFIED, not success.

Before changing a shared Elementor template, enumerate candidate callers from native widget/shortcode references and active plugin/MU-plugin/theme PHP direct-render calls. Confirm actual route consumers from complete browser observations of rendered `data-elementor-id` document identities, matched to current document hashes and exact WPML language/viewport. Theme Builder conditions must be evaluated against the public page inventory, not inferred from the presence of a template record. Dynamic PHP IDs, database snippets, generated code and unresolved display conditions remain explicit HOLD reasons; a source call by itself is not a proven page consumer.
A PHP file's `loaded_at_scan` flag is inventory context only; it is not a function-call trace. Direct invocation candidates remain separate from route membership until the full-page DOM observation records that exact template document.
