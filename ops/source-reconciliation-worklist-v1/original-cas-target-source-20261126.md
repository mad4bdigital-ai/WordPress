# Original target CAS source convergence, 2026-11-26

Recovered five missing files byte-for-byte from historical commit a9f4ab145555107a19855a482af04a30153be551 into the integration branch. The two PHP target components and their JSON scope policy were independently hashed on Central Tours.dev and Wayfatours; all three match historical Git blobs exactly on both sites.

| Target file | SHA256 |
| --- | --- |
| mad4b-company-exact-resource-evidence-v1.php | 69185b5696bd675ca5809246145bf8871a9e42c52fa22afc2ec44a32e4b8b245 |
| mad4b-company-executor-time-cas-v1.php | 2e64006f25168775b17856c1e9f084df05e30a743cdc10cf2805375e636896a7 |
| mad4b-company-executor-time-cas-policy-v1.json | e9720076f16f7dbb80ef488c79d23d1e8afb2d3497e3d0f70f4e94b226c9f056 |

Existing original offline tests passed 16/16 resource assertions and 22/22 CAS assertions. Initial CAS fixture rejected the policy because git archive extraction inherited group-write permission; the disposable fixture files were corrected to the protected mode before successful rerun. No production file permissions or data changed. Test signatures were ephemeral, never original grants.

The current enrolled registry contains six provider manifests, not company.resource.cas.apply. Target-side scope remains tenant-owned tour-rates/rate_title only, commercial_pricing_allowed=false. The original commerce.write worker path is scoped to draft policy metadata, not this transport correction. The target CAS source also predates the new transaction guard and cache intent integration; its raw START TRANSACTION and cache reset are not qualification for commercial storage. This restores source completeness, not deployment approval, commercial executor admission, or Original313 certification. No provider registration, manifest change, grant, signer, job or live mutation was performed.
