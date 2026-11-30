# Firecrawl dynamic enrollment for any Control Plane MCP site

## Scope

A WordPress site with the MAD4B Control Plane MCP plugin may request provider access even when it has no Company Manager entry. Company Manager registration is optional and cannot be the source of truth for credential issuance.

## Trust and discovery

1. The plugin discovers the provider capability through a versioned, unauthenticated metadata endpoint. Discovery returns no credentials and does not imply authorization.
2. The plugin generates and retains an installation keypair locally and derives a stable installation identifier from the public key. Never trust a caller-provided company name, environment label, hostname, or site UUID as proof of identity.
3. The plugin requests enrollment with its public key, supported contract versions, and a short-lived nonce. The issuer returns a challenge; the plugin signs it using the local key. Verify key possession, nonce freshness, and request replay protection.
4. Before issuing a credential, the service must establish administrator consent and control of the claimed site through an approved, verifiable channel. A signed request alone proves key possession, not domain ownership. Unverified installations remain PENDING, not provisioned.
5. Once approved, issue an independent scoped credential for the installation, with explicit provider abilities, expiry, rotation, revocation, and usage quotas. Never grant WordPress mutation abilities through a Firecrawl scrape credential.
6. Store credentials only in a protected secret store or file readable by the runtime account. Do not put them in Git, logs, REST responses, WordPress options, or plaintext MCP messages.
7. Provide an idempotent renewal flow and explicit revoke/disconnect action. Rotation overlaps briefly, and old credentials are invalidated after successful cutover.
8. Support STAGING and PRODUCTION as metadata, not hardcoded identity components; the issuer assigns separate installation credentials where required. Prevent cross-installation token reuse.

## Runtime contract

- `GET /.well-known/mad4b-provider-capabilities`: versioned discovery, no secrets.
- `POST /v1/consumer-enrollments`: create or resume a pending enrollment; signed request and idempotency key.
- `GET /v1/consumer-enrollments/{id}`: bounded status, authenticated by installation key.
- `POST /v1/consumer-enrollments/{id}/rotate`: credential rotation, authorized installation only.
- `DELETE /v1/consumer-enrollments/{id}`: revoke credentials.

These routes are **proposed** and MUST NOT be advertised as live until implemented, reviewed, and verified end-to-end. Existing Gateway Basic auth remains in place until the issuer is ready.

## Acceptance tests

- Unknown site can discover provider without a Company Manager record.
- Unknown site cannot obtain credentials from discovery or a self-declared hostname alone.
- Authorized administrator can enroll a new site and obtain a scoped credential.
- Duplicate enrollment is idempotent; replayed/expired challenges are rejected.
- One installation cannot read, rotate, or revoke another installation's credential.
- Credentials rotate and revoke without downtime or secret leakage.
- Valid site can scrape an allowlisted HTTPS URL; denied site gets 401/403.
- Reinstalled or cloned sites cannot impersonate an existing installation by copying public metadata.
- All tests pass on external Staging before any Production admission.
