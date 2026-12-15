# MAD4B Browser QA Concurrency — independent site safety

The original Critical CSS public-route worker and homepage owner already use
the host lock /run/lock/mad4b-native-lazy-browser-global.lock, but earlier
ad hoc Chromium runs and several additional monitors had their own separate
locks. As a result two heavyweight browser runs could overlap, increase host
load and PHP latency, even though both individual workers were correct.

On 17 November 2026, the exact issue was reproduced while an original
Wayfatours public CSS qualification was running. The manual Tour CSS combine
test also started Chromium without acquiring the shared global browser lock.
The original public worker completed its normal measurement and recorded a
visual/LCP hold. It was not hung and was not killed.

## Permanent host slot

Use qa-coordinator.sh for all new MAD4B manual browser runs and the four
Systemd services under systemd/. This wrapper uses the SAME global lock
as the existing Critical CSS engine. The flock supervisor keeps the lock
descriptor and closes it in the worker. A detached child cannot retain the
slot after the worker exits. A collision does not launch another browser.

Modes: private-mobile-wayfa, frontend-wayfa, presentation, tour-story,
manual. Existing original service commands and own inner locks are retained.
Normal one-shot services return a traceable DEFER status on lock contention
and are attempted again by their existing timers. Manual QA waits up to
45 seconds for the slot, returns exit 75 on sustained contention or high
host load, and requires an explicit worker timeout.

The original WordPress response performance, pricing, checkout, signed Woo
sessions, content and HTML cache rules were never altered to fix the QA load.
Public/production browser services are not restarted as part of this slot.

## Scoped stale cleanup

Systemd's mad4b-stale-playwright-qa-cleanup.timer enrolls the EXISTING
audited stale-playwright-qa-janitor-v1.py every 30 minutes, 60-minute age
threshold and a maximum 8 one-shot containers per run. The janitor never
uses generic Docker prune or blanket chrome/process kill. Its existing
source tests pass 17/17. Its first live run found zero abandoned eligible
one-shot containers or managed API child tasks. The production Playwright
service was preserved healthy.

## hPanel worker orphaned Chrome processes

A separate hPanel read-only browser worker had 104 long-lived defunct
Chrome/Crashpad descendants, all parented to Python PID1, with no active
browser child and no established client connection. These were historical
zombie processes, not current CPU load. Only the hPanel worker container was
recreated while idle with Docker `init: true` (Tini PID1) in its original
Compose file, preserving the /browser-profile mount, 127.0.0.1:13871 bind,
restart policy and security settings. The worker returned HTTP 404 for an
unknown health-probe path as expected, and global zombie count became zero.
The source Compose snapshot is in hpanel/. Do not restart this worker just
because its Docker container exists.

## Recovery and existing business alerts

The live original unit service files were saved at
/opt/mad4b-company-provisioning/ops/browser-qa-concurrency-v1/.
rollback-overrides.sh removes ONLY the four coordination drop-ins, never
changes Nginx, WordPress, application data or the original unit files.

The disabled cart still uses payment_only and the temporary Tour CSS
combiner QA MU-plugin 377 was removed. The experimental HTML was discarded
after recording non-sensitive hashes and original verified counts.

The distinct company-browser-cache-context audit had an ALERT on Wayfatours
checkout. It is a cache-policy test result, not a hung Playwright process;
do not reset/suppress that failure as part of CPU or zombie cleanup.

Permanent code exists in the original company-neutral ops source; Company
specific service identifiers are adapters, not engine branding.

## Advisory scheduling review

`scheduling_review.review()` ranks supplied due jobs using the longest
overdue period, then observed deferrals and the nearest known evidence
expiry. It distinguishes source review, future due dates, busy shared slot
and high host load. Missing source evidence is not treated as parity.
A review order is not a dispatch plan, certificate renewal, evidence-reuse
approval or a replacement for the original lock. Actual service discovery,
evidence collection and scheduling integration must be qualified separately.
The original coordinator and all installed timers remain unchanged.

`scheduling_observation.py` reads the manager timer list and exact direct
coordinator argv, then binds journal events to the observed service and
job. It reports a bounded 24-hour journal tail, not a certificate history.
An admitted slot is not a successful browser test. The next timer and
oldest observed deferral are distinct; source dependency and slot evidence
remain unknown until separately established. Native Lazy direct workers
are outside this first-party coordinator observation's coverage.

The observation also reports direct, no-argument shell workers whose
loaded command points to a root-owned provisioning script containing the
original consecutive shared-lock and deferral statements. This is lexical
evidence only. Their exact bound journal skips are reported separately;
no admission or certificate completion is inferred from missing skips.
Interpreter wrappers and indirect dependencies remain outside this view.

The shared slot observation compares the existing lock file's device and
inode before and after reading the local kernel lock table. It counts
matching FLOCK holders separately from waiting entries. A missing or
unreadable observation remains unknown. No lock is acquired or reserved,
and the instantaneous result must never replace the original acquisition.
Certificate freshness and dependency parity are not inferred.

The original Native Lazy coverage classifier preserves validator-bound
certificate timestamps as historical observations in its coverage matrix.
`certificate_timing_review()` groups references to the same cohort within
a single coverage document, flags conflicting timestamps and sorts review
rows by expiry. Its four-day review marker is advisory, following the
existing renewal worker's threshold; it does not establish eligibility
for that worker or current certificate validity. Legacy reports without
timing remain unobserved. The original admission queue is unchanged.

The unified observation reads the original discovery worker's latest
completed report pointer and reviews its discovery/coverage pair.
It checks site, market, candidate identities, generation references,
status counts and, when present, exact native timing bindings.
The latest pointer and bounded root-owned files are read without editing
them. A legacy report supplies historical coverage only. No current source
or certificate validity is inferred, and no scheduling operation is issued.


## Staging fair dispatch (opt-in)

`staging_fair_dispatch.py` previews the next due diagnostic worker, using the
least recently attempted worker first. The first enrollment consists of the
existing asset-staging and remote Renderer oneshot services. Renderer is due
only when its registered queue has an eligible pending job. Existing idle
intervals (90 and 120 seconds respectively) are retained from the observed
manager configuration. This does not enroll production or certificate writers.

The default CLI is read-only preview. `--dispatch` requires a pre-provisioned
root-private state directory and both enrolled original timers disabled and
inactive. The manager identities, original CPU admission and shared browser
slot are rechecked; the worker still owns final admission. One invocation
dispatches at most one existing service. The dispatch intent is persisted
before the manager call, and uncertain outcomes remain on hold for review.
A known pre-start admission race clears the intent, retains the previous
fairness age, and sets a 30-second recheck. A confirmed terminal failure
with a changed manager start timestamp quarantines that worker in private
state. The other enrolled worker may proceed if both are quiescent and
their identities remain valid. Unknown execution outcomes still hold all
dispatch; a failed worker is never automatically reset or replayed.
Quarantine recovery requires a separate reviewed repair and state update.
Successful service return is not a browser result or certificate, and
attempt fairness is not proof of browser-slot admission fairness. The next
interval begins after completion, not dispatch start.

Installation of a central timer, retirement of original timers, live cutover
and rollback are separate operational qualification steps. The existing
production and Native Lazy services are not changed by this module.


## Registered environment parity

The Renderer queue, observer and source verification use the same public-route
diagnostic contract for WordPress staging, production, development and local
environments. The environment must match the registered scope and independently
observed site identity, transport, origin and WordPress root. Registration is
not inferred from a hostname or environment suffix. The dispatcher considers
explicitly queued new scopes even before their worker state exists.

Remote Chromium uses the same anonymous request restrictions for every scope:
non-GET/HEAD requests, private routes, non-asset subrequests and other document
navigations are blocked; service workers and WebSocket connections are disabled.
This is bounded diagnostic QA, not proof of complete absence of site-side
effects, freshness, performance certification, or publication authority.

The installed service names, state contract and existing asset-staging adapter
remain compatible. No new site or environment is automatically enrolled;
asset observation outside the existing staging worker requires a registered
environment-capable asset adapter. Only explicitly enrolled Renderer routes can
reach the existing identity and resource checks. CI runs the environment-parity,
dispatch, scope-binding and browser-network regression suite on PRs and master.

### Per-worker CPU admission

The fair dispatcher mirrors the existing asset worker load ceiling (strictly below 5.6) before selection and immediately before service start, in addition to the existing host guard and shared slot check. A temporarily ineligible asset worker keeps its original fairness age. A due Renderer worker remains eligible under its unchanged admission contract. No worker-side guard is removed and no CPU threshold is raised.
