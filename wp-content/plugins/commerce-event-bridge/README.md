
## 0.2.2 source reconciliation

Recovered the reviewed 0.2.2 bridge from `e29e422fdd` without altering the newer Operations Bridge. Explicit Commerce Composition dependency and callable guards prevent invocation of partially available providers. Disabled request and contact hooks return before source lookups; the existing signed webhook, exact site binding, environment policy and event allowlist remain unchanged. Isolated contract checks: 17 plus five partial-provider/disabled-hook paths. No live activation, external event, or queue mutation is certified by this source change.
