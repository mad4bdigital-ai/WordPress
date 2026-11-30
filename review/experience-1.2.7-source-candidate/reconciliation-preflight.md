# Experience candidate reconciliation — 2026-11-24

Review only. The captured 1.2.7 source snapshot and its observation manifest are unchanged.
- Candidate site-scope-reconciled-candidate.php preserves the central HTTPS rule and the explicit environment binding check already used by Wayfatours. Origin and UUID checks remain unchanged. The presentation guard is not execution authority.
- Isolated PHP candidate regression: 8/8 cases passed (HTTPS staging/production, HTTP staging/production, environment mismatch, origin mismatch, home query, optional environment). These are synthetic fixture cases, not tenant enrollment verification.
- Live Chromium home pages: Tours.dev and Wayfatours, 1440x900 and 390x900, 4/4 HTTP 200. Both sites show 4 desktop grid tracks and 1 mobile track; no observed footer element overflow. Language container has a layout box in all four checks. Header contact links: central 0, Wayfatours 4 in both widths. The social container anchor count includes possible language links and is not a social-profile count.
- Keep the existing footer CSS pending tests of legacy contact markup, empty social content and multilingual/RTL pages. No stylesheet replacement was made. Browser check measures existing layout at DOMContentLoaded, not full visual certification.
- Candidate not registered or released. No original signatures, job or grant created. Live site scope and footer unchanged. Original source acceptance and actual Native Release Lifecycle are still required.
