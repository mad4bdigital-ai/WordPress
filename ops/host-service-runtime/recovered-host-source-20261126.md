# Host runtime source provenance

Recovered from exact commit 69048403b434551021025e29605847fa2f6c9da7. Seven scripts and one policy match installed Host bytes. The original resolver fixture accompanies them. Source recovery only: no scripts executed, deployed or authorized; some historical helpers still have fixed target scopes and must not be treated as generalized providers. Newer reconciled inventory and appearance modules remain at their existing canonical locations.

- `ops/host-service-runtime/bin/central_staging_container.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/bin/central_staging_container.py`
- `ops/host-service-runtime/bin/company-experience-portable-source-bundle.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/bin/company-experience-portable-source-bundle.py`
- `ops/host-service-runtime/bin/company-plugin-package-preflight.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/bin/company-plugin-package-preflight.py`
- `ops/host-service-runtime/bin/company-plugin-target-readback-publish.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/bin/company-plugin-target-readback-publish.py`
- `ops/host-service-runtime/bin/company-plugin-target-readback.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/bin/company-plugin-target-readback.py`
- `ops/host-service-runtime/bin/company-reconcile-publish-inventory-v1.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/bin/company-reconcile-publish-inventory-v1.py`
- `ops/host-service-runtime/bin/mad4b-execution-channel-preflight.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/bin/mad4b-execution-channel-preflight.py`
- `ops/host-service-runtime/policies/mad4b-execution-command-contract.v1.json` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/policies/mad4b-execution-command-contract.v1.json`
- `ops/host-service-runtime/tests/test_container_resolver.py` — `ops/company-readiness-workflow/host-provisioning-runtime-v1/tests/test_container_resolver.py`

## External enrollment observation source recovery

The installed read-only collector `/opt/mad4b-company-provisioning/bin/company-native-external-enrollment-readback.py` was inspected on 2026-11-28. Its pre-change SHA-256 was `216175538e5c50e2183ce0475bfcc504f48fd9bc5ca587c302b162933f971c44`. The source candidate at `ops/host-service-runtime/bin/company-native-external-enrollment-readback.py` retains its original pinned transport and scope checks, adding optional bounded provider observations only when the Central registry profile digest matches. Its existing Central and host binding configuration is unchanged. This is source recovery and a CI candidate, not deployment, new enrollment, or certification.

## 2026-11-28 qualified readback candidate and actual scheduler observation

Source `4654489d1dcbe78ceedfea48208d23c882a31007` passed workflow run `46183915543` (20 + 23 Python tests and embedded PHP publisher regression). This is CI evidence only. Installed file SHA-256 values were observed separately; source Git blob identifiers are not installed SHA-256 values.

| File | Installed SHA-256 (preimage) | Qualified source Git blob |
|---|---|---|
| `company-native-external-enrollment-readback.py` | `216175538e5c50e2183ce0475bfcc504f48fd9bc5ca587c302b162933f971c44` | `5d7060a665383cf267902e33cc1edbb4e419019e` |
| `company-plugin-target-readback.py` | `54622041f2f7445b1bb8ba679bf05fe45477c9e7d0ceb90fe8744630ab085a0b` | `ba2cd36c5f341c262d87ac0f43fa855d637d516d` |
| `company-plugin-target-readback-publish.py` | `e062ca2e951062eab5fccb65238fbec90e8e98909c868d966d796b3906800425` | `55632b45d60a46bec18658a43990d88dbc0736c8` |
| `company-reconcile-inventory-refresh-v1.py` | `0ca43249133e08a7d515959f8a74348199889eecd33d32bdc3cf04e77e0b03d8` | `7b055fe143ff91f675eeb871f26ef3f740709a1d` (qualified-head baseline, scheduler candidate subsequently updated) |

The enabled `mad4b-company-reconcile-inventory-refresh.timer` invokes the existing WP-CLI scheduler. The installed refresh worker still contains the legacy default-company invocation; the repository already has scoped discovery and external publication. The qualified collector/publisher change therefore cannot become automatically effective by replacing only the three readback scripts. The external diagnostics report was observed present and recently updated, but its producing scheduled invocation was not identified from the inspected timer/unit files. The separate enabled `mad4b-host-v146-external-sites-readback.timer` executes `external_host_evidence.py --mode publish` and uses plugin-skipping identity readback; it is not the compatibility inventory collector. Keep that distinct original identity proof unchanged.

Deployment requires reconciling the existing refresh worker, report-producing invocation, collector/publisher and central consumer as a compatible set through their original maintenance/release path. No live file, timer, option or authority was changed in this review. The historical SHA256SUMS is not rewritten as installed parity evidence.
