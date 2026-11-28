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
