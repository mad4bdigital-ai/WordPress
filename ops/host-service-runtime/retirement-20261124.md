# Host service retirement and recovery — 2026-11-24

- Experience observation: disabled duplicate unit pair and untracked copies archived in `backups/retired-experience-observation-20261124`.
- ETG Woo Lab readiness: disabled unit pair referenced absent scripts; archived in `backups/retired-etg-woo-lab-readiness-20261124`.
- Host Local WP-Cron: both timers disabled, referenced worktree absent, live WordPress native cron enabled on both sites. Archived template, timers, historical state and journal in `backups/retired-host-local-wp-cron-20261124`. No active cron configuration changed.
- Historical destination QA: transient task from November 8 exited 1. Read-only observation found zero remaining QA tour posts and zero QA destination terms. Archived unit, script, state, journal and disposition in `backups/retired-destination-qa-20261124`. Removed only the historical transient failed state. Original QA remains failed, not replayed or certified.
- Network wait-online: original configured service completed successfully, exit 0, without changing network configuration.
- CDN edge: original scheduled audit completed successfully on both enrolled sites, 22/22 checks.

Archive locations are relative to `/opt/mad4b-company-provisioning`. Protected archive contents are not stored in Git. No security guard, grant or trust pin changed. Skipped services are not counted as validated passes.
