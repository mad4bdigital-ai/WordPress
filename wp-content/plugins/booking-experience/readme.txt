=== Booking Experience ===
Version: 0.7.8
Requires PHP: 8.1
License: Proprietary

Generic inquiry and booking presentation and advance-payment preview policies.

WooCommerce integration:
- WooCommerce > Settings > Booking Experience
- WooCommerce > Extend · Booking Experience
- Product data > Extend · Booking
- Custom content types may expose the Inquiry / Booking Experience meta box

Fluent Forms is required to display configured forms, but form identifiers are not
hardcoded. Values are defined separately per site. Commerce and payment collection
remain disabled. No cart or checkout logic is modified by this plugin.

The existing shortcode [shared_booking_action_panel] remains supported as a
compatibility alias for [booking_experience_panel].

Dynamic pricing source statuses appear in WooCommerce > Settings > Booking Experience; sources are read from existing taxonomies and optional Pricing Engine adapters.

WooCommerce > Market Pricing provides approved-profile rules scoped to one Product, Tour or Rate. Nationality values come from the connected selector; no GeoIP or client price calculation is accepted.

Optional Pricing Presets v0.5: editable factory recipes, Save as New, Reset to Default, assignment revision approval and globally off by default. Woo Product, CPT and Tour Rate preview only.

0.5.1 Local Lab: read-only Accommodation Booking Core bridge, transport certified-Woo-price guard, existing property/vehicle/guide-language taxonomy contexts and optional guide-language term tier metadata. Property Rates and transport fare sources must be configured before sellable quotes; checkout remains disabled.

0.5.2 Local Lab: Inventory is OPTIONAL for pricing. Native Accommodation Booking Core quotes remain valid without a stock policy or a populated allotment calendar; availability reported separately; transport accepts explicitly approved existing unit price and canonical glossary unit with typed quantity. No automatic sale or checkout authorization.

0.6.0 Local: unified traceable Accommodation and Transport price previews, no inventory required for price_only, reviewed native Market + Preset adjustments, signed-revision-style SHA-256 unit price approval with explicit administrator UI, public read-only quote API with protected QA exclusion, front-end transport price-preview shortcode, canonical guide-language selections and tier revision guards, additional isolated QA fixtures. Commercial checkout/payment and inventory mutations remain disabled. Staging/Production certification outstanding.

0.6.1 Local: editable native Group-size Tier presets (4–8, 9–16, 17–30, 31–50, 51–99, 100–999), Guide Language tiers (standard / specialist / rare) on existing Guide Language taxonomy terms, commercial price-source templates with no monetary defaults, version-safe group and language selectors, Save / Save as New / Reset + idempotent seeding under WooCommerce > Tier Presets. Rate-specific financial rules require separate explicit approval. Inventory remains optional for price-only quotes. Booking v2 group preview now supports 1–999 travelers and resolves a tier only if assigned to the Tour, requiring private choice below the first enabled tier when Private is offered. No default Group Rate or cost is published.

0.7.0 Local: Optional Rate-specific Custom Package / Multi-country accommodation stages with OR alternatives per stage and independent AND stages, safe traveler-group overlap policy, JetEngine Property→Unit relation reuse, per-Unit Room Services and Property Rate Meal Plan selection, transport sources reused from the existing Tour section, public inquiry/preview REST and Elementor-shortcode component. Server-only amounts; prices without inventory; separate included/additional/inquiry ledgers and per-currency totals; no cart, checkout, order or payment authority. Elementor insertion and Local QA fixtures shipped as explicit optional Local assets, not an automatic activation side effect.

0.7.1 Local: Promote existing transport-rates CPT (already WPML-translatable) to canonical Rate source; migrate historical JetEngine CCT transport rate records with immutable source copies and retained IDs; rate-specific units from native Glossary 305, currency from Glossary 101, validity periods, non-Egyptian and Egyptian amounts, sale/inventory metadata; signed SHA-256 pricing approvals that reject unapproved revisions; language-copy numeric metadata and independently translatable titles/notes; optional transport rate selector in Tour Stay preview, date-scoped rate lookup; Elementor rate table and transport price labels sourced from the CPT. Retired parent product pricing editor fields; parent meta and old CCT data remain for safe rollback. Legacy sorting by parent price suspended until unit/currency/date-comparable Rate indexes are approved. Preview is not inventory, checkout, or payment authority.

0.7.2 Local: Read-only route presentation for Train and Air Transportation Products using existing trans_train_stops, train_line_stops fallback, and trans_plain_transit; ordered stops via sort_num and WPML station names with route-direction validation. Transport Content Elementor section retained, new reusable [booking_transport_itinerary] shortcode inserted after current rate panel; compact itineraries in Tour Stay selection. Rail supplier fare filters and opt-in Amadeus flight offers search via server-only credentials, admin-restricted price preview REST; no provider credentials configured by default. External prices are time-limited, indicative only, never auto-imported or approved for checkout. Railway times in legacy data are intentionally not presented as verified timetables. Station CPT has an optional IATA code for airport entries. Public standalone Transportation pages remain governed by site Service Activation.


0.7.4 Local: Brand-neutral supplier catalog, external supplier quote and import preflight contracts, with Custom Post Type WooCommerce Integration 2.2.11 as the existing CPT->WooCommerce product identity provider. Live mappings presently cover Tour and Tour Rates only; Property, Unit, Transportation and their Rate CPTs remain unconfigured and are never implicitly enabled. Rate engines continue owning sale price and availability. The supplier repricing contract now uses a replaceable neutral provider hook; old repricing engine class is registered only inside its existing owning plugin for backward compatibility. No automatic WP All Import publishing, supplier cost-to-price write, approval, or checkout mutation.


0.7.5 Local: Preserve JetEngine Service Activation as a single global options page while introducing explicit channel availability for Properties and Transportations: standalone_and_tour, tour_only, disabled. Unit and Rate CPTs inherit the parent service mode; inactive legacy checkboxes are backward-compatible when no explicit choice exists. Property/Transport standalone pages, Elementor service sections, Rate and Tour stay selectors, verified quote previews, CPT UI, and supplier public offers honor the context.  Tour-only mode does not register products in CPT WooCommerce Integration, grant standalone checkout, payment or inventory authority. Public independent quote paths are blocked, whereas server-verified Tour composition paths can reuse existing Rate engines and relations. No plugin vendor settings, saved Rates, production or staging mutated.

0.7.6 Local: Read-only bidirectional destination discovery for Tour, Property/Hotel, and Transportation CPTs, based on exact local destinations taxonomy and native Tour Rate/Accommodation Stage relationships. Lookup never creates duplicate JetEngine relations. A matched locality is an inquiry suggestion; explicit Tour Rate relations are marked separately. Tour Stay now includes lazy-loaded locality and optional follow-on-date suggestions. Existing standalone Property and Transportation pages remain closed when Service Activation mode is tour_only; discovery permits inquiries, not standalone quotes or purchase. Tour Rate validity is not a certified departure schedule, and transportation destination terms do not verify pickup or drop-off. WPML-aware display, protected/QA filtering and brief mode-scoped cache. No payment, inventory, supplier credentials or confirmed availability implied.


0.7.7 Local: Cross-Service Discovery & Recommendations is now configured entirely in the EXISTING JetEngine Service Activation Options Page (13 new admin fields), not in a duplicate settings page or a WooCommerce global setting. Controls: enable, page surfaces, independent directional targets, ranking priority, secondary sort, max results, exact locality vs child areas, optional/required/Rate-window date policies and search horizon, external supplier catalog opt-in. Published/supplier permissions, matching, caching, Tour Stay lazy widget and Elementor snippets read these settings dynamically. Licensed DMC content requires original source approvals and published local CPT/destination mapping; no supplier costs or checkout approvals displayed. Elementor Property, Transportation and Destination Term Content templates reuse [booking_destination_services]; existing native sections stay intact. Legacy Tour-only modes and Rate/Inventory approval boundaries are preserved.

0.7.8 review candidate: stricter form identity and preview money validation; preserve native site policy, legacy identifiers and all existing checkout/QA boundaries.

0.7.9 review candidate: pass exact native tour Rate render scope to the existing Commerce Composition owner; no client-authored scope or payment authorization.

0.7.10 review candidate: original booking panel exposes its exact mapped form, product and rate to nonfinancial frontend projection. Inquiry panels do not expose a booking binding.

0.7.11 review candidate: opt-in [booking_experience_panel dynamic_rates="yes"] renders native nonfinancial booking form instances once per distinct form ID. Switches according to eligible source Rate policy; preserves only mapped date/count fields between instances, not contact, consent or hidden financial fields. Unavailable or incompatible contexts remain on request. Live Fluent/browser acceptance pending.

0.7.12 review candidate: accept the explicitly disabled optional form ID (0) in the saved global policy while keeping strict sparse override validation. Native WordPress/Fluent Forms/WooCommerce sandbox verified rendering and Y-m-d Flatpickr transfer; no financial acceptance.

0.7.13 review candidate: original tour-stay overlay checks public source and exact IDs, verifies stage-derived dates, marks missing stages/occupancy and inquiry transport as unresolved; all-traveler stages cannot overlap subgroups. Included components never add a charge. No financial authority.

0.7.14 review candidate: native approved Transport Rate quote uses the stage service date, exact Rate preset scope, strict explicit quantities and protected source rejection. No new transport supplier or checkout authority.

0.7.15 review candidate: supports display=discovery mode in booking_tour_stay_options shortcode.
