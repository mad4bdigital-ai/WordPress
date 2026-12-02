# Emergency page site scope: verified mapping (2026-12-01)

Do not infer a WordPress site's identity from the directory or migration project name.

| Actual site | Execution location | Verified identity | Scope |
| --- | --- | --- | --- |
| Wo Vacation | VPS Coolify compose `wkgtkzta35wkkgouwt6ruljc`, host path `/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy` | WordPress `blogname=Wo Vacation`, `home=https://tours.dev.mad4b.com`; public appearance JSON matches | Local Wo Vacation copy; **not ETG Staging** |
| Wayfa Tours | VPS Coolify compose `guxhp9y6vgh7oouuw8plxrlr` | WordPress `home=https://wayfatours.com`; public appearance JSON matches | Wayfa |
| Egypt Tour Gates | Remote Hostinger `hosting-3` (`egypttourgates.com`) | Registered SSH authentication and data access verified | Remote site; legacy connector scope not enrolled, but existing VPS Registry transport `hosting-3:staging` has verified read-only `site-root` and doctor identity |
| All Royal Egypt | Remote Hostinger `hosting-2` | Registered SSH authentication and data access verified | Remote site; existing VPS Registry transport `hosting-2:staging` has verified read-only `site-root` |

## Deployment safety

- The legacy folder name `etg-commerce-staging` on the VPS does **not** authorize changes to the actual Egypt Tour Gates site.
- Keep the existing source-owned `wp-content/maintenance.php` intact unless its behavior is reviewed and migration explicitly approved.
- Run `audit-appearance.php` with the expected canonical origin before installing optional emergency drop-ins.
- The direct connector's `hosting-3:staging:etg` scope is not enrolled; the pre-existing VPS Registry transport accepts `hosting-3:staging`. Its read-only `site-root` and doctor commands have succeeded. The doctor reports `LIVE_HOTFIX_DRIFT` (103 modified manifest files), so do not treat plugin source as release-clean or apply a deployment.
- This document is a mapping correction, not a site rename, deployment, or DNS change.

## Remote emergency file inventory (read-only, 2026-12-01)

| Site | WordPress home / blogname | maintenance.php | db-error.php | php-error.php | public appearance JSON |
| --- | --- | --- | --- | --- | --- |
| ETG Staging | `https://staging.egypttourgates.com` / Egypt Tour Gates | Present, 7,686 bytes, SHA256 `4d1589f2762e5ce833d7895174feb5dc7bfeac066e3ef4c41a7264c3fa64782f` | Missing | Missing | Missing |
| All Royal Staging | `https://staging.allroyalegypt.com` / All Royal Egypt | Missing | Missing | Missing | Missing |

ETG's existing maintenance template calls `require_once $wp_load` to retrieve branding and other WordPress options. That approach is **not** guaranteed to work during bootstrap or database failures. It also contains a hardcoded `alt="Dona Tours"` string, inconsistent with the verified ETG WordPress identity. Do not replace this site-owned template blindly: preserve its visual design while moving emergency-safe branding into a validated static public contract, then test without WordPress bootstrap. All Royal requires a separate opt-in deployment plan.
