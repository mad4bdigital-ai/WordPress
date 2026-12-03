# Form #6 — native Rate, single-stay and pricing-tier parity

This is the exact on-server UI source read from Tours.dev and Wayfatours Production on 18 November 2026. Both live site copies were byte-identical for the three files recorded in manifest.json. The Git commit/PR does not itself redeploy or authorize a financial release.

## Reproduced behavior
- A Rate's one eligible linked Property is selected by the shared selection broker, with its native JetEngine card marked selected/aria-checked=true. Multiple-property stages continue to allow an explicit choice.
- Form #6 does not repeat a single predetermined hotel. Room Type, Meals and Number of rooms are hidden unless the source-linked Property exposes eligible stay units/boards. Do not create fictional options.
- Native Elementor Single, Double, Triple price cards become the explicit pricing-tier selector while visible; Form #6 pricing tier is shown as the fallback after collapsing the accordion. Choosing another Rate clears the prior pricing tier.
- The original server still validates booking eligibility, dates and prices. This code does not certify availability or payment.

## Acceptance and cache caution
Offline gate: python3 ops/site-runtime/form6-native-rate-stay-20261118/verify-source-contract.py plus node --check of both JS files. Optional read-only live browser acceptance (requires Python Playwright+Chromium) is in qa/. Previously observed against the reference Rate IDs 60820 / 60830 at widths 412px and 1365px; these QA IDs are fixtures, not hardcoded into frontend implementation.

Known issue outside this source change: LiteSpeed compiled JavaScript can remain cached independently of the origin files. A future deployment must generate content-addressed asset URLs and invalidate affected page/asset cache keys (including normal authenticated sessions and public variants) before claiming complete rollout. Do not assume a source SHA match means each browser has the new code.

## Source ownership
These three files are stored under their actual site MU-plugin paths and are not changes to the historically frozen packages/mad4b-shared-product-core Local Lab snapshot. The code is site-runtime presentation logic, not a replacement for the signed BookingExperience/Woo financial source. When converging the MAD4B platform's newer legacy-mu-tree and shared-core packages, reconcile these hashes against their latest upstream branch rather than blindly overwriting newer work.


## 2026-11-28 integration candidate
The historical manifest remains unchanged. The new integration-candidate.json pins the current three presentation assets, including the verified-catalog-only room detail change from commit 2e49932e3bb1f72ee93c2228b02ab540956d1ee0. CI now checks the candidate using `--candidate`, retaining the original guardrails and adding checks for the verified catalog contract. The default checker still checks the historical live source exactly. Neither the candidate nor CI demonstrates current live parity or authorizes deployment.


## Native integration successor v2 — December 4, 2026
The original two manifests are unchanged. Their exact blobs are retained under
archive/<sha256>/<filename>. The default verifier checks the historical archive,
not current live parity. The --candidate verifier additionally checks the
archived v1 candidate and the separate native v2 manifest. The three shared MU
source copies were retired only after exact byte comparison with the v2 owner;
the checker now rejects their reintroduction. Historical and native v2 hashes
are unchanged. v2 keeps the stricter native card eligibility, complete visible
tier/rate coverage, unique form and broker acceptance rules. No live install
or deployment authorization is asserted. The old Local Lab package is not
changed by this reconciliation.
