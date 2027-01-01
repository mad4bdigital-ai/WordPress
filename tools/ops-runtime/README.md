# Mad4b Shared Ops Runtime Tools

Canonical repo mirror of host-level operational scripts shared across the Mad4b WordPress fleet.

## Layout

- `alerts/mad4b-alert-dispatcher-v2.py` — Dispatches host alert notifications via external SMTP config loaded from environment/protected config (no credentials stored here).
- `backup/mad4b-backup-freshness.py` — Checks backup freshness across configured backup paths.
- `backup/mad4b-redis-backup-v1.2.sh` — Performs Redis backup snapshots inside Docker containers using container-side `REDIS_PASSWORD`.
- `cloud-cron/` — Cloud cron health collector, Action Scheduler backlog monitor, dispatch runner, delivery/observation summaries, and unit tests (`test_dispatch.py`).
- `bin/mad4b-cleanup-preflight` — Read-only cleanup safety guard merging protected paths from `/etc/mad4b/protected-paths.conf`, active Docker/Coolify mounts, and `/usr/local/bin` symlinks.
- `bin/mad4b-php-batch-lint` — Locked batch PHP syntax linter for source directories.

## Verification

```bash
python3 -m unittest discover -s tools/ops-runtime/cloud-cron -p 'test_*.py'
python3 -m py_compile tools/ops-runtime/alerts/mad4b-alert-dispatcher-v2.py tools/ops-runtime/backup/mad4b-backup-freshness.py
bash -n tools/ops-runtime/backup/mad4b-redis-backup-v1.2.sh tools/ops-runtime/bin/mad4b-cleanup-preflight tools/ops-runtime/bin/mad4b-php-batch-lint
```

## Exclusions

Do not commit secrets, `.sqlite3*`, `.lock`, `.receipt.json`, `.bak*`, `*.before-*`, `__pycache__/`, `*.pyc`, or `fleet_sites_registry.json`.
