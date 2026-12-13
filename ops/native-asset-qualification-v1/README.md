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
