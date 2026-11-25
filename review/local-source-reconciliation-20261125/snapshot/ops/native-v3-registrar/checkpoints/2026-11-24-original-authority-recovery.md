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
