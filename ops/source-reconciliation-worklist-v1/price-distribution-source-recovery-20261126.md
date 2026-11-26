# Distribution price and channel readiness source recovery

Two missing MU providers are recovered byte-for-byte from the installed Central runtime. The price distribution provider has two changes relative to historical `69048403b4`: direct currency and selling unit now use the existing `MAD4B_Component_Selling_Basis_V1` when available. No new pricing engine, no external transport, no approval or data migration. The existing distribution and content readiness consumers remain authoritative.

The original WP-CLI integration tests are recovered but were not run against live WordPress as part of this source-only reconciliation. The new isolated fixture covers 16 checks, including native selling basis preference (stubbed native provider), indicative/verified price distinction, separate submission eligibility, fee/occupancy/availability/checkout checks, issue lifecycle and unauthenticated write refusal. It is not browser or full live provider acceptance.

Selective rendering policy is site/environment scoped; the current Central and Wayfatours manifests differ and must not be copied into a fleet-wide package. The historical static CSS bypass and archive epoch hook remain under semantic review rather than being reactivated beside current owners.
