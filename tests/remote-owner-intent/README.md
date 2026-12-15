# Owner attestation remote actor binding
Run the isolated fixture with PHP:
php tests/remote-owner-intent/remote_actor_context_test.php wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-staging-write-owner-intent.php

This change binds newly issued OAuth MCP owner intent receipts to the verified subject, issuer, client, operation, site UUID, environment and review digest. Existing plan, signature, TTL, audit and single-use claim checks remain. A renewed bearer for the same actor is allowed; missing or altered attribution fails closed. The local browser path is unchanged. This is not a global owner enrollment, cross-company grant, or Production authorization. Legacy remote receipts lack this binding and need a fresh reviewed intent; historical records are not modified. No new operation is registered by this change.

The original intent class now has an exact receipt readback for registered host WP-CLI only. It checks the existing site HMAC, audit marker, expiry, site and single-use claim; it never signs or claims. The root registrar exposes intent-catalog, intent-plan and verify-intent. Signed site binding v2 includes the verified OAuth subject/issuer/client fingerprints in the existing owner + Original313 signature contract; v1 remains readable but cannot identify a remote OAuth actor. The generalized catalog describes seven new target operations and the existing convergence operation; it does not enroll their providers. Only the original convergence receipt reader is implemented. verify-intent requires the active Global Owner, the exact signed site binding and a live readback from the registered provider, and returns non-authorizing intent-match evidence. Separate exact grant, independent high-water and executor admission remain necessary. Owner identity bootstrap is separately scoped to the central site; it does not depend on an already-issued owner receipt.

## Native SSH / WP-CLI transport
The root registrar exposes native-intent-plan and verify-native-intent without OAuth. The first resolves the current registered target and checks the installed original operation registry. The second verifies an exact, short-lived owner-signed intent supplied through the protected intake, using the enrolled owner public key and signed site binding. The native contract signs the complete operation target, including the plan digest, site UUID, host, environment and channel. A transport key is not an owner signing key. Both entrypoints are non-authorizing; no private signer is installed, no owner signature is produced by the SSH adapter, and neither entrypoint claims a Broker job. Persistent entitlement verification, signed exact operation admission and Broker reservation remain independent; do not feed a verification receipt directly into an executor. No native remote signer or new operation is enrolled by this change.


## Persistent remote registration — contract and next integration

The existing intent-catalog now exposes a separate persistent_registration
observation for activation and revocation, without changing the eight
operation targets or their signed digest. It reports the missing receipt
provider explicitly, including for a verified owner. Native SSH and OAuth
intent plans are not grant registration.

The intended lifecycle must distinguish a reviewed, revocable, exact-scope
standing delegation from a short-lived request intent. The latter retains its
existing TTL and single-use protection. A standing delegation must be bound to
the authenticated principal, company, site and environment, and an exact
reviewed capability/provider/contract scope; source upgrades are not new
principal consent. Reuse the existing capability contract observation and
native reconciliation plans. Compare schema, classification, provider and
execution lane, not ability names alone. Explicit denies, revoked identities,
changed scopes, new capabilities outside the reviewed scope, and unverified
provider transitions must remain excluded. Do not migrate an expired receipt
into standing authority.

The existing activation/revocation receipt verification branch remains
unavailable until the original receipt provider and executor are qualified.
No automatic grant or cross-environment delegation is introduced by this
increment. A future independently verified activation must record the policy
revision and audit evidence; revocation must invalidate use before subsequent
reconciliation. MCP, REST, CLI and Admin should consume the same policy
lifecycle and current readback rather than create parallel grant stores.
