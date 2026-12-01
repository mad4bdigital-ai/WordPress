# WordPress System Pages integration — PR #1107

## Current status
Candidate-only implementation inside `review/experience-1.2.7-source-candidate/source`. It is **not** the installed production plugin, a signed release, or a deployment.

## Existing owners first
Before replacing any live styling, inventory Central and Wayfa site-specific wp-admin/login CSS and existing `wp-content/maintenance.php`, `php-error.php`, `db-error.php`, and any fatal-error-handler drop-in. Record SHA256, ownership, WordPress hooks, priority, settings and screenshot comparison. Preserve working live assets until acceptance.

## Runtime surfaces
- `admin_enqueue_scripts`: opt-in accent only, does not dequeue/replace existing styles.
- `login_enqueue_scripts`: opt-in accent only.
- Settings: `Settings → Experience System Pages`; capability `manage_options`; WordPress Settings API nonce and sanitization.
- Brand accent: theme mod `accent_color` or `mad4b_experience_system_accent_color` filter; strict six-digit hexadecimal validation.
- No environment or company allowlists. Both controls default off.

## Failure isolation
Do not assume plugin hooks execute for WordPress fatal PHP or DB errors. For those surfaces, generate static self-contained drop-in files only after verifying the current site-owned drop-ins and backing them up. No Elementor, database calls, remote fonts, or plugin runtime in the emergency HTML. Preserve native WordPress recovery email and diagnostic logging. Do not overwrite `maintenance.php` without comparison and explicit activation. Never edit WordPress core.

## Acceptance
1. Compare Central and Wayfa screenshots at desktop/mobile, RTL/LTR, and WordPress login/admin.
2. Test default-disabled compatibility and opt-in styling.
3. Verify permissions, CSRF nonce, settings sanitization, and brand color validation.
4. Verify fatal/database/maintenance drop-ins under isolated failure injection.
5. Run PHP lint, isolated unit tests, full plugin activation and CI on exact PR HEAD.
6. Stage on each company independently, verify readback, then consider release. Do not merge/deploy on this document alone.

## Local contract test
`php review/experience-1.2.7-source-candidate/tests/test-system-pages.php`

## Confirmed repository owner discovery (2026-12-01)
The existing admin design is not hypothetical. Source:
- `wp-content/plugins/mad4b-platform/modules/compat/286-mad4b-admin-design-system.php` registers `admin_body_class` and `admin_enqueue_scripts` at priority 90.
- `wp-content/plugins/mad4b-platform/legacy-mu-tree/mad4b-admin-design-assets/admin-design.css` contains the existing `mad4b-design-v2-page` CSS.
- The current legacy loader is restricted to `tours.dev.mad4b.com`, `staging`, `manage_options` and a fixed page list; it points to MU-plugin assets. These are repository observations, not evidence of the active installed files on Wayfa/Central.
- The canonical Experience plugin is `wp-content/plugins/mad4b-experience/` version 1.2.8, distinct from the 1.2.7 review candidate. System surface integration is now also present in the canonical plugin.

### Ownership migration boundary
Preserve `mad4b-design-v2-page` selectors and existing assets when migrating ownership. Do not load the same stylesheet from both Platform and Experience. First identify the active loader per site, compare CSS/JS hashes, then replace the loader through an explicit ownership handoff. Do not carry the old hardcoded staging host/page restrictions into the Experience runtime. Use site-scope and capability checks, and preserve the existing admin page layout. The small opt-in accent CSS is not a replacement for the existing full admin design.

### Unverified
No live wp-admin visual capture, maintenance drop-in discovery, or PHP test execution yet.
