# Historical reference recovery review — 2026-11-26

Scope: central staging, read-only. Historical observations are diagnostic, not repair authorization.

Two source database dumps were inspected without restoring them:
- `qa/REV115-SOURCE-DATABASE.sql.gz`: 305 native definition rows, 34 taxonomy rows, 25,776 post rows.
- `qa/rev134-company-migration-decisions-20261029/before/db.sql.gz`: 307 native definition rows, 34 taxonomy rows, 25,785 post rows.

Both observations agree:
- Internal ID 322 is a glossary, not a query (six query references still require recovery).
- IDs 93, 170, 171, 220 and 53 were not found in the selected native definition table.
- `activity-types`, `location-tax`, and `guides-language` are historical built-in taxonomy definitions. This is not evidence that their current replacement identities are known.
- Post 15099 was absent. Post 66390 existed as an Elementor library document.

Current native provider inspection identifies document 66390 as `Jet_Listing_Item_Document`, with template type `jet-listing-items` and exact main ID. Listing Grid's native path obtains the Elementor document by ID; a storage post-type mismatch is not, by itself, a missing listing. The dependency observer now resolves this exact document contract as an alternate family node, preserving the source reference unchanged. Four edges are resolved by this rule. Full rendering is not certified.

Current graph: 1,470 nodes; 2,432 observations; 2,296 local resolutions; 108 unresolved; 28 registered WordPress objects outside inventory. The 108 unresolved observations comprise 30 unregistered post type references, 4 unregistered taxonomy references, 68 native definitions outside the expected family inventory, and 6 missing post references. Of these, 28 visibility conditions are explicitly enabled; 80 have unknown activity.

No name-only or reused-numeric-ID replacement, restoration, data modification, or automatic repair is authorized. A different historical source or verified migration manifest is needed to establish missing identity continuity. The historical observer accepts the selected line-oriented dump format and emits narrow identity evidence and definition hashes, not SQL or post content.

## Cross-company historical evidence — phase 33

Six verified migration exports dated October 22 were selected by exact siteurl:
Tourism Almallah Group, Wo Vacation, All Royal Egypt production and staging,
Egypt Tour Gates production and staging. These are historical observations,
not live remote reads or independent attestations. The Wayfa native MCP
inventory reported zero of 13 native bridge operations available because
the provider transport was not registered.

Across 15 distinct unresolved target references (108 graph observations):
- 9 targets / 67 observations have one historical definition variant.
- 4 targets / 34 observations have conflicting historical definitions.
- 2 targets / 7 observations have no matching historical evidence.

Five exports agree exactly on historical query 93 (Single tour Country List),
170 (Country included Tours), 171 (City included Tours), 220 (property related
units, custom-content-type), and relation 53 (City To Blogs, posts::cities to
posts::post). None has an exact args+fields hash match or exact name match
in the current central native family inventory. Recreating these old
definitions unchanged would reintroduce obsolete dependencies.

Query 322 exists as a terms query named Query of Current Tour PACKAGE Level
Terms in the two All Royal Egypt exports, with different argument hashes.
The same ID identifies a glossary in three other exports. Central query 351
has the same name but no exact args+fields hash match; it remains a candidate
only. Countries, cities and attractions also have two historical field
definition variants. Continents and the three old built-in taxonomies have
one historical variant. Cars and listing 15099 remain absent.

The new historical consensus helper groups exact typed definition fingerprints
without majority voting, and explicitly distinguishes absence, wrong type,
type conflict and definition conflict. Duplicate source scope is rejected.
It does not attest historical source identity, grant authorization, or
rewrite references. Six unit checks passed; the previous six observer checks
also passed. The live graph remains unchanged at 108 unresolved references.
