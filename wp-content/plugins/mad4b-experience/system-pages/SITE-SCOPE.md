# Emergency page site scope: verified mapping (2026-12-01)

Do not infer a WordPress site's identity from the directory or migration project name.

| Actual site | Execution location | Verified identity | Scope |
| --- | --- | --- | --- |
| Wo Vacation | VPS Coolify compose `wkgtkzta35wkkgouwt6ruljc`, host path `/opt/hostinger-migrations/hosting-3/etg-commerce-staging/site-copy` | WordPress `blogname=Wo Vacation`, `home=https://tours.dev.mad4b.com`; public appearance JSON matches | Local Wo Vacation copy; **not ETG Staging** |
| Wayfa Tours | VPS Coolify compose `guxhp9y6vgh7oouuw8plxrlr` | WordPress `home=https://wayfatours.com`; public appearance JSON matches | Wayfa |
| Egypt Tour Gates | Remote Hostinger `hosting-3` (`egypttourgates.com`) | Registered SSH authentication and data access verified | Remote site; staging readback scope not enrolled as of this audit |
| All Royal Egypt | Remote Hostinger `hosting-2` | Registered SSH authentication and data access verified | Remote site; `hosting-2:staging:allroyal` readback scope registered |

## Deployment safety

- The legacy folder name `etg-commerce-staging` on the VPS does **not** authorize changes to the actual Egypt Tour Gates site.
- Keep the existing source-owned `wp-content/maintenance.php` intact unless its behavior is reviewed and migration explicitly approved.
- Run `audit-appearance.php` with the expected canonical origin before installing optional emergency drop-ins.
- An authenticated SSH connection is not the same as an enrolled staging readback scope. Do not claim remote files were inspected without a successful scoped readback.
- This document is a mapping correction, not a site rename, deployment, or DNS change.
