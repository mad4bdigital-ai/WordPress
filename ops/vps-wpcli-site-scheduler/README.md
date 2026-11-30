# VPS WP-CLI site scheduler

This directory snapshots the running VPS site scheduler, service-scope configuration and CPU admission guard. It is distinct from `ops/central-execution-coordinator/optional_wpcli_scheduler.py`.

Runtime paths:
- `/opt/mad4b-company-provisioning/bin/wpcli-site-scheduler.py`
- `/opt/mad4b-company-provisioning/bin/wpcli-service-scopes.json`
- `/usr/local/libexec/mad4b-cpu-admission.py`

The scheduler checks the enrolled dynamic-site registry before dispatching fixed service commands. `wpcli-service-scopes.json` is an explicit service-to-site assignment, not a discovered source of service identity. Site registry verification does not grant execution authority. Central retains its legacy serial lock and two-slot admission. Other site locks are distinct.

Before deploying, run `python3 wpcli-site-scheduler.py --selftest` in the actual VPS environment, verify the service mapping, and validate existing systemd units. No WordPress database migration is performed by these files. Do not deploy this snapshot automatically to other hosts.
