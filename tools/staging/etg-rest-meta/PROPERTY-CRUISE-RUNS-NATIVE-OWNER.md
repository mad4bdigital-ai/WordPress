# Native Property Cruise Runs owner
- Live Central MU source matches the GitHub ancestor byte-for-byte: SHA-256 741859327aa003a76be70efc887dfccabec5e673ba78924a8825ca7f6e5d1de0; original import commit 425f9a43ac.
- Commerce 0.1.28 loads one owner in an operational Commerce or Presentation runtime; existing MU owner wins until explicitly retired after runtime verification.
- Preserve native JetEngine Runs and Exceptions fields, CLI, read-only matching, source pricing restrictions and operator confirmation. No schema or postmeta writes occur on plugin boot.
- Discover all exact vessel taxonomy candidates, preserve result pagination with no fixed last-page cap, return all matched runs, identify classic Nile programs by local taxonomy slug or route context instead of site-specific term IDs.
- Central live census: 29 vessels, 80 draft runs, 80 missing departure time, 69 missing validity windows, 8 missing references, 6 expired. Do not promote them to operator_confirmed or infer commercial authority.
- Rollout: verify native owner and schema on all staging sites; qualify existing optional composer, rate guard and price fallback dependencies; reconcile local term and vessel identities before copying any draft schedules. ARE has two incomplete Program definitions and requires separate term-content and translation reconciliation. Authenticated external HTTP acceptance remains separate.
- Tests: fixture Commerce and Presentation 15 assertions each; existing legacy owner 1 assertion; closure suite 13 tests. Synthetic large-catalog fixture is not a live WordPress load test.
