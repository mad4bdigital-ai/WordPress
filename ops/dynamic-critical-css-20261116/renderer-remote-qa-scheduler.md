# Remote staging diagnostic scheduler

This service schedules one guarded Chromium diagnostic stage per tick.
It does not issue certificates, alter WordPress, start production jobs,
replace existing timers, or authorize a release.

Deployment contract (not an installation script):
- Deploy the qualified merged source to the release directory referenced by
  systemd/mad4b-remote-renderer-qa.service.
- Provision the root-owned mode-0700 scheduler directory and a mode-0600
  queue.json. The queue uses the existing enrolled staging scope and exact
  public catalog route, not a host path. Example fixture:
  {"contract":"mad4b.renderer.remote-qa-queue.v1","jobs":[{"scope":"example:staging","path":"/about/"}]}
- Validate with renderer-remote-qa-scheduler.py --check-queue.
- Run one supervised tick and inspect its receipt before enabling the timer.
- Keep production and the existing local workers unchanged.

The worker checks the original CPU budget before dispatch and before each
browser stage. The timer waits two minutes after the preceding service
finishes, with jitter. Eligible jobs are ordered by last attempt; resource
deferrals use bounded backoff. Successful artifacts remain source/policy-bound.
A changed or expired checkpoint cannot be reused. A failed diagnostic or
uncertain dispatch is held for operator review, not replayed automatically.
A completed diagnostic is not a performance certificate. Queue/state files
and diagnostic evidence remain private. To retire the scheduler, disable
its own timer; do not remove its evidence or stop unrelated services.
