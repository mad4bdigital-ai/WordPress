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

## Adaptive resource planning (observation only)

The new adaptive planner computes candidate concurrency from measured CPU
cores, memory and I/O capacity minus a measured foreground reserve, rather
than a fixed WP-CLI count. It preserves due dates, retry eligibility, pending
work, exclusive keys and critical-job priority. Missing or unverified data
is not treated as available capacity. A plan is never dispatch authority.

Run the read-only observer on an enrolled VPS:

```sh
python3 -B adaptive_resource_observation.py
```

It reads the original root-owned optional-service inventory, kernel PSI,
memory availability and systemd accounting. Completed invocation averages
are not peak demand bounds. Unavailable counters are null, never zero. The
observer does not claim available disk throughput or qualified task costs.
Before integration, qualify per-unit accounting and workload cost profiles,
foreground reserve and device capacity, and implement atomic admission with
existing site locks. Current live admission, timers and signed work are
unchanged. No service is opted into the adaptive planner automatically.

The accounting review (`python3 -B adaptive_accounting_review.py`) separates
enabled accounting from retained counters. It proposes accounting-only
drop-ins for loaded, existing optional oneshot services, without installing
them. Missing counters on an already enabled service require invocation
measurement, not another accounting override. Review output is not a release
receipt or an execution instruction.

### Invocation accounting history (candidate, not installed)

`adaptive_completion_observation.py` reads only the calling allowlisted
service's own cgroup before cleanup, with boot and invocation identity,
and emits a structured journal message. After an exact unit-owner review,
it can be appended as a non-fatal ExecStopPost command alongside existing
completion hooks; do not clear or replace those hooks. The deployed helper
and its imports must reside in a reviewed root-owned directory. I/O
accounting must be enabled and journal identity readback verified first.

`adaptive_cost_history.py` reads JSON journal records from standard input,
checks their systemd unit, invocation, boot and root UID metadata,
deduplicates identical observations and excludes conflicting invocations.
It reports observed CPU totals, memory peaks and I/O totals from successful
complete samples. Missing data is unknown. These observed totals do not
establish peak rates, future workload bounds or verified available disk
capacity. Neither helper replaces admission or authorizes dispatch. No
completion hook or I/O accounting drop-in has been installed by this PR.

`adaptive_hook_review.py` produces an exact-preimage candidate for the
accounting and completion hook of each eligible existing optional service.
It checks loaded oneshot identity, root execution, journal output, daemon
reload state and hashes the existing fragment and drop-ins. It does not
install the helper, change systemd, or start any unit. Before a real rollout,
review helper ownership and imports, recheck all preimages and effective
configuration under the deployment lock, and independently verify the
appended hook and journal records.
