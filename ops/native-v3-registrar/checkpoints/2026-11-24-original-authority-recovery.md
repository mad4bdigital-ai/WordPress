# Original authority recovery checkpoint — 2026-11-24

Live evidence obtained using existing read-only first-party diagnostic entrypoints.

## Original305
- original305_hold_triage_v2.py --check: ORIGINAL_REGISTRY_CHANGED_HOLD.
- Legacy incident: ISSUER_SIGNED_RESULT_UNCONFIRMED; incident SHA256 c9f60833f1be5bdc8813bf7e21a0f22b672491c9cc4ae2d2f14d2fdd3aa33462.
- Expected historical index SHA256 b3746d97f1440ecf69fdcb5a9b33042a4fcf1349122ea93420bd5002f43d3b12.
- Observed current index SHA256 b5a35ba0f2879cd1c002f8b7eaf260d8a34a4cd541ae8aae1c7199e0092c5f71.
- WP-CLI readback available; signed lease expired or unadmitted, not currently admitted.
- Timer enabled; lock not busy. Neither is evidence of authorized recovery.
- Next original diagnostic state: ORIGINAL_FIRSTPARTY_HOLD_INCIDENT_REVIEW.

## Original313
- Existing archive census verified one V2 signed current chain, 13 JSON files, 11 directories.
- Central staging UUID e5e64bca-ed62-48d2-b2b3-dff693cd702a not detected in known V2 archives.
- Cross-generation history not established; V3 predecessor not established.
- Archive SHA256 aa31a841078675a918914d7f237f2530c01cb268d0ee90940f3551bfbefe1780.
- Absence from known archive is not evidence of revision zero.

## Recovery disposition
No registered incident reconciliation operation identified in the available connector catalog. Existing company.code.release.receipt.reconcile is not evidence of authority to close a host-readiness incident. An independently authorized original incident review must establish the disposition of the previous signing attempt and approve any registry requalification. Original313 must establish the actual central predecessor or issue a first-enrollment witness through its authorized trust process. Only then can owner registration and hosted delegate certificate enrollment proceed through their existing verifiers.

No signing service invoked, private material accessed, hold cleared, registry pin changed, grant issued, or job dispatched. No V2-to-V3 authority inferred.

## Foundational request handoff — 2026-11-27

The administrator submitted the separate foundational enrollment request through the Central Host Authority page. WordPress readback confirmed the exact stored operation `owner.identity.enroll` for `mad4b-central / staging / e5e64bca-ed62-48d2-b2b3-dff693cd702a`. Local request ID: `1bd4c09666041a6ed01f03805cbf3a4812ad5c468aae496750f6926791618904`. Do not ask the administrator to repeat this recorded request.

The original registrar `bootstrap-preflight` returned `SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED`; `intent-plan` resolved `tours-central:staging` to the same UUID, with the independent bootstrap provider, `OWNER_NOT_REGISTERED`, and no verified provider registration. The WordPress option is an unsigned local record, not an intake signature or registration. No consumer of that option was found in the inspected Git source outside its own request class. The registrar accepts independent signed evidence at its fixed intake, not a WordPress option.

Next responsibility: the original independent issuer must establish the real owner identity and supply the signed foundational registration evidence through its authorized intake. Use the existing bootstrap preflight and registration readback to verify admission; do not create a parallel registrar, infer signatures from the request, or turn the local request into a grant. The retired device CLI and hosted delegate candidate are not substitutes for independent owner enrollment. No additional owner action is currently established.

The enrollment return-to-page UX change in `ee38f6cb41` is source-only until deployment is verified. No registration, grants, live deployment or signer activation resulted from this checkpoint.
