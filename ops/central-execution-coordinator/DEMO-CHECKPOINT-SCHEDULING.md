# Retire redundant periodic demo readback (2026-11-24)

The demo-only checkpoint is fixed to tour 69449 and a November 9 candidate. Its last report is DRIFT_HOLD, REVIEW_AND_RELEASE_SOURCE_DRIFT. It bootstraps WordPress and checks source provenance, binding, brand and demo publishing every 20 minutes. No executable consumer was found in the inspected provisioning bin/source-release-gate, central execution-preflight, systemd unit and local Git source trees. This is not proof that no human reads its report.

Operational decision: disable only mad4b-demo-release-lifecycle-checkpoint.timer. Preserve its service, script and last report. Central source release status and execution dependency coordinator remain active. Original305/312/313, HOLD, grant checks, certified release admission and production controls are unchanged. The demo-specific report will no longer refresh automatically; run the existing service on demand if its tour/brand observations are required.

Rollback: systemctl enable --now mad4b-demo-release-lifecycle-checkpoint.timer
On demand: systemctl start mad4b-demo-release-lifecycle-checkpoint.service
Expected reduction: 72 scheduled demo observations per day, not measured resource savings.
