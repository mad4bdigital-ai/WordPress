# MAD4B Cloud Cron Bridge

External VPS wake-up for native WordPress Cron on remote Hostinger sites. WordPress owns due-event selection; Bit Flows Free and Action Scheduler keep their existing callbacks.

## Runtime
- VPS dispatcher: `/opt/mad4b-cloud-cron/dispatch.py`
- VPS configuration: `/opt/mad4b-cloud-cron/sites.json`
- Systemd: `mad4b-cloud-cron-staging.timer` every five minutes
- Staging only enabled initially. Production entries are disabled.

Example config (replace URLs with verified site bindings before deployment):

```json
{"contract":"mad4b.cloud-cron-sites.v1","sites":[
{"id":"all-royal-staging","environment":"staging","url":"https://staging.allroyalegypt.com","enabled":true},
{"id":"etg-staging","environment":"staging","url":"https://staging.egypttourgates.com","enabled":true},
{"id":"all-royal-production","environment":"production","url":"https://www.allroyalegypt.com","enabled":false},
{"id":"etg-production","environment":"production","url":"https://egypttourgates.com","enabled":false}
]}
```

The current implementation sends GET requests to WordPress's public `wp-cron.php` and records **HTTP delivery**, not completion of individual callbacks. Per-site file locks prevent overlapping local dispatches; they do not replace WordPress's own cron locking or guarantee exactly-once callback execution.

## Deployment and acceptance

1. Validate configured URLs and site identities against the authoritative site registry. Do not infer production enrollment from staging.
2. Run `python3 -m py_compile dispatch.py`, then `python3 dispatch.py --environment staging --dry-run`.
3. Run staging once; verify HTTP status and actual WP-Cron due-event readback separately.
4. Enable and inspect the systemd timer. Monitor event lateness and Action Scheduler backlog for at least 24 hours.
5. Only after acceptance, disable visitor-triggered WP-Cron and enable production dispatch independently.
6. Keep Hostinger cron scripts unregistered as rollback candidates until the external scheduler is proven.

Future hardening: validate URLs strictly (HTTPS, no redirects to unapproved hosts), run with an unprivileged systemd identity, add delivery metrics and a signed REST endpoint if callback-level readback is needed. Do not treat HTTP 200 as job completion.

Health review requires a non-empty set of sites, at least 24 actual hours, every observed site in every sample, no ERROR/LATE/unknown state, and no sampling gap exceeding 900 seconds (three five-minute periods, configurable with `--max-gap-seconds`). A review-ready report is not callback-level certification. Run all hermetic checks with `python3 -m unittest discover -s ops/mad4b-cloud-cron -p 'test_*.py'`.

Observation scope is derived from enabled entries in the validated `sites.json` for the selected `--environment` (default staging). `--sites-config` allows an explicit configuration path. Missing, unexpected, empty or invalid site scope prevents readiness; this checks current configuration membership, not historical configuration identity or authoritative registry enrollment.
