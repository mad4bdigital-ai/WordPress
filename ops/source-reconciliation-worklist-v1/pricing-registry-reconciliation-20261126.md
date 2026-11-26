# Pricing Registry source reconciliation — 2026-11-26

## Accepted into the integration source

- Dynamic Form6 drop-off template resolution using the existing Commerce Composition FormRouter for the current Tour and Rate. The current FormRouter and its templateIdentity contract are retained.
- Dynamic Package Readiness catalog from the original Package Stage Rate Guard and native JetEngine Tour/tier records. Canonical WPML source identities are used; no fixed Tour IDs or package-level term IDs remain in the readiness catalog. The query is ID-only and avoids found-row counting; all package-level terms are considered across WPML languages.
- The 29 WP-CLI migration tools, the transportation implementation record and the 16 transport acceptance tests are preserved as source artifacts. No tool was run.

## Deliberately not adopted from the candidate branches

- Removal of Pricing Admin Context and replacement with hard-coded admin page slugs. The existing dynamic page-context provider remains authoritative.
- Removal of Commerce Composition FormRouter templateIdentity or its existing fallback contract.
- Deletion of legacy commerce modules and existing regression tests as part of a clean-distribution operation.
- Any direct activation, media import, post publication, taxonomy/CCT migration, cost-profile activation, rate mutation or checkout change.

## Qualification

- Booking and Cache integration: 19/19.
- Dynamic package catalog: 6/6.
- Transport market display: 16/16.
- Transport source audit: 18/18.
- Pricing workspace DOM: 10/10.
- Form6 observer and translation: 8/8.
- 67 PHP files syntax-checked, including all 29 migration tools.
- All 29 tools statically verified to require WordPress/WP-CLI and a script-specific apply, migration, activation or rollback flag; no credential pattern found.

The live database, published content, supplier costs, Tour Rates, reservations, payment state and checkout authority were not changed. Site-bound acceptance tests were retained and syntax-checked only. Browser acceptance on a logged-in real Chrome session remains separate.
