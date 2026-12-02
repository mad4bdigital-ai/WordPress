# VPS WP-CLI site scheduler

This directory snapshots the running VPS site scheduler, service-scope configuration and CPU admission guard. It is distinct from `ops/central-execution-coordinator/optional_wpcli_scheduler.py`.

Runtime paths:
- `/opt/mad4b-company-provisioning/bin/wpcli-site-scheduler.py`
- `/opt/mad4b-company-provisioning/bin/wpcli-service-scopes.json`
- `/usr/local/libexec/mad4b-cpu-admission.py`

The scheduler checks the enrolled dynamic-site registry before dispatching fixed service commands. `wpcli-service-scopes.json` is an explicit service-to-site assignment, not a discovered source of service identity. Site registry verification does not grant execution authority. Central retains its legacy serial lock and two-slot admission. Other site locks are distinct.

Before deploying, run `python3 wpcli-site-scheduler.py --selftest` in the actual VPS environment, verify the service mapping, and validate existing systemd units. No WordPress database migration is performed by these files. Do not deploy this snapshot automatically to other hosts.

## Enrolled WP-CLI scope validation

`stdio_scope.py` resolves a WordPress runtime from an enrolled site-binding
registry. `MAD4B_SITE_BINDING_REGISTRY` can override the registry location;
`MAD4B_COMPANY_ID`, `MAD4B_SITE_ID` and `MAD4B_HOST_ID` optionally narrow
the lookup. If multiple enrolled bindings match, selection fails rather than
silently choosing a tenant. The WordPress path comes from the selected binding.

Run hermetic checks before any deployment:

```sh
python3 -m unittest discover -s ops/vps-wpcli-site-scheduler -p 'test_*.py' -v
```

These checks do not start Docker, invoke WP-CLI, or change a live site.
They do not replace the on-host `--selftest`, service unit review or live
identity readback. The scheduler's existing service-to-site scope mapping
remains a separate configuration and is not automatically generalized.
