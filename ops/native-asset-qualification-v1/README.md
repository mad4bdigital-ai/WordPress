# Registered-environment native asset observation

This candidate generalizes the existing VPS asset observation worker, not
the legacy Critical CSS capture/verification service. Its original worker
source was read from reconciliation-runtime-v1/native_asset_qualification_worker.py
(SHA-256 4c03449d4667c05b9d564da8fb11b3eaab3cecac1f9c85427670f17a9ec187b8).
Existing native transport, mutation_guard and presentation_browser_assets
modules are required from the installed reconciliation runtime.

The candidate uses the registered scope, transport readiness, canonical
HTTPS origin, site UUID, matching live environment and registered WordPress
root where present. Registration is checked before and after the snapshot.
Evidence is separated by complete scope under by-scope, with a new observer
and network-policy key; old checkpoints remain unchanged and are not reused
as guarded evidence.

The standalone entrypoint is preview-only by default:
- No scope arguments: read-only registry readiness inventory.
- Repeated --scope arguments: select the next explicitly listed ready scope.
- --dispatch: requires an explicit scope list, private state root, shared
  browser slot and existing host resource guard. It must not be nested inside
  the original lock-owning coordinator.
- Dispatch intent persists before browser work. Uncertain calls remain held.

The same anonymous diagnostic request policy applies to every scope.
Service workers, WebSockets, non-GET/HEAD requests, private routes, alternate
document navigations and non-asset subrequests are blocked. This limits
browser interaction; it does not guarantee absence of all server-side
effects or demonstrate full AJAX parity, performance or publication
certification. Each observation records the network policy and block count.

CI executes the worker source with fixture host dependencies and four
environment types, including identity/transport mismatches, fair rotation,
isolated evidence, guarded requests and uncertainty handling. A live import
and registry preview have also been verified on VPS. Existing timers and
legacy asset-staging coordinator remain untouched by this source candidate.
A separate release integration is needed for the original Critical CSS
capture/verify adapter, scope-specific evidence readers and coordinator
binding before replacement of the combined live worker.


## Ordered Renderer handoff

`asset_renderer_handoff.py --scope <registered-scope> --path <public-path>`
is a read-only proposal from a fresh native asset snapshot and the exact
scope checkpoint directory. It only accepts an observation whose context
still matches the current native plan, source-before/source-after matches,
public diagnostic network contract, and a completed first-party stylesheet
response in the final document generation. It retains observation problems.
The browser observer redacts URL query strings; these observations are route
hints, never a CSS byte or revision proof.

The proposed route goes to the existing ordered Renderer capture/assembly/
verification pipeline, not the old LiteSpeed-only capture tool. The same
selection rules apply to all four environment types. The registered source
capability selects external SSH or local WP-CLI, not a cache provider or an
environment label. Both independently verify UUID, canonical origin,
environment and WordPress root before explicit admission. The local adapter
uses the existing census transport and checks identity, canonical file paths,
read stability and CSS digests for each batch. Unknown or unenrolled
transports remain in review; the existing registry determines which scopes
can actually execute.

With explicit `--admit`, the command reuses the existing Renderer scheduler
queue contract, lock, validator and atomic writer. It adds only the selected
scope/path, leaves existing entries and scheduler state unchanged, and
does not start a worker. Duplicate entries are not reset or replayed.
The scheduled Renderer independently binds the native route catalog,
rendered object and stylesheet bytes before diagnostics. Neither a proposal
nor a queue admission constitutes publication or performance certification.

No live queue enrollment or service replacement is performed by this source
change. The legacy combined scheduler remains active until its replacement
is separately qualified and activated. The existing
browser-qa-environment-parity CI job automatically discovers the handoff tests.


## Candidate shared service replacement

The existing asset unit may be separately qualified with
`asset-observation-service.override.conf.CANDIDATE`. No unit is installed or
activated here. Its exact argv is accepted by the shared dispatcher alongside
the original coordinator. The service reads a root-private
`asset-observation-environment-v1/service-scopes.json` containing contract
`mad4b.asset-observation-service-scopes.v1`, an explicit list of registered
full scopes, and limit 1–4. It takes its own shared browser lock and retains
the original 5.6 load ceiling plus the existing host CPU guard. Never run it
inside the old coordinator. The same new scoped worker observes one batch
and reports a current public route inventory without acquiring the Renderer
scheduler lock or admitting routes. An inventory failure does not replay
a completed browser observation. Existing legacy checkpoints, timers and
production publishing remain untouched. Activation requires independent
source/dependency readback and an explicitly approved private scope list;
the old service must be quiescent, its pending work and evidence reviewed.

### Exact source-change diagnostics

A rejected post-observation context now records bounded reason codes for CSS epoch, native breakpoint plan, mobile critical plan, route source token or device changes, and no-longer-eligible route/viewports. The original mismatch remains a rejection; no token values, new certificate, automatic queue admission or relaxed checkpoint identity are introduced. Older receipts remain readable without the optional detail.

### Initial source failure isolation

A typed exception is emitted only from the initial snapshot, before Chromium admission. A bound nonzero WP-CLI census exit with empty stdout records a redacted no-browser receipt and holds only its registered scope; a source timeout rotates normally for a later scheduled opportunity. Existing source holds survive successful work on other scopes. Unknown failures, partial source responses, identity failures, and later snapshot failures preserve the original uncertain intent. A held scope needs explicit source review before release; there is no automatic hold clearing, certificate, or queue acknowledgement. Existing historical inflight state is not automatically recovered by installation.

### Bounded JavaScript diagnostics

The existing public diagnostic browser attaches an independent page-error
listener before navigation. Private observations retain bounded error
categories, allowlisted dependency hints, document generations and first-party
WordPress script coordinates (no query, raw exception message, stack, arbitrary
function name or external URL). Document/unknown/external frames carry no
source path. Counts remain complete even when detail is capped; blocked
request types are separate correlation evidence, never a claimed cause.
An error from either listener keeps the existing JavaScript review requirement.
No new navigation, request permission, retry, certificate or checkpoint
identity is introduced. Successful historical observations remain reusable.
The old observer and its existing request classification remain unchanged.

For network/fetch errors only, an optional snapshot counts earlier blocked fetch
and XHR requests by same/other/unknown origin in that browser context since
the last main-frame navigation. The snapshot excludes later blocks and prior
main-frame generations; subframe activity may contribute. No request URL or
query is retained. Temporal correlation is not proof of causation and never
removes the existing JavaScript review requirement or changes network policy.

### Explicit held-source recovery

An operator can request one exact held scope and original hold timestamp using
`asset_observation_dispatch.py --recover-source-hold SCOPE --expected-hold-started-at NS`.
Recovery requires the bound private original initial-failure receipt, no inflight
intent, existing scheduler/global locks, and the existing resource guard. It
performs the normal identity-bound snapshot and plan only; no Chromium, route
admission, checkpoint reset or certificate. Failure retains the hold. A verified
source review receipt is persisted before releasing only the specified hold,
preserving all other holds and rotation. The next normal scheduler cycle handles
that scope. This command is never called automatically by the timer.

## Explicit filtered archive source preflight

`filtered_archive_preflight.py --scope <registered-scope> --path <exact-native-tour-filter-path>` is a read-only, separate diagnostic plan for the ASCII native tours archive route family. It requires exact registered site identity, native provider and parser agreement, a unique term in the selected WPML language, and restored language context. It reports the current FAQ template and listing bindings without creating or repairing them. Encoded or ambiguous paths remain unsupported. The source digest binds the result to the exact route, scope, terms and observed FAQ document revisions; it is not a certificate or freshness guarantee.

The original asset queue, browser request policy, Renderer handoff, publication controls and resource guards are unchanged. This preflight never launches a browser or grants browser admission. A separately reviewed filtered-route diagnostic execution contract is still required for responsive and interactive evidence. Ordinary route checkpoints are not reclassified or discarded.
