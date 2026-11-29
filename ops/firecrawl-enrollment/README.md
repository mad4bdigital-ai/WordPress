# Firecrawl enrollment issuer core (not deployed)

This offline state machine accepts arbitrary unregistered installation public keys, verifies a short-lived Ed25519 challenge, and holds the installation in `VERIFIED_PENDING_APPROVAL`. No HTTP listener, credential minting, gateway policy update, or production enrollment is included.

`approve()` is an internal primitive, not a public endpoint. Its two boolean preconditions MUST be supplied only by a separately authenticated and audited authorization workflow; never map caller-supplied request fields to these arguments. Domain control verification, authenticated administrator approval, key storage, token issuance, rotation, revocation, rate limits, and deployment remain open.

Run: `python3 -m unittest discover -s ops/firecrawl-enrollment -p test_issuer.py -v` (requires `cryptography`).

## Local HTTP prototype

`http_api.py` provides a loopback-only, single-request-at-a-time HTTP adapter for challenge initiation and signature proof. It does not expose an approval endpoint, a credential issuer, or a public service. Its SQLite database is local; the API has no public rate-limiting or abuse prevention yet and MUST NOT be routed through the public Gateway. The public discovery document must continue to advertise `enrollment_available=false`.

Tests: `python3 -m unittest discover -s ops/firecrawl-enrollment -p 'test_*.py' -v`.

## Abuse resistance in prototype

The local adapter now enforces a process-wide sliding-window bound (30 POST requests per 60 seconds), rejects query strings, limits request bodies to 1024 bytes, and avoids reissuing a challenge to the same public key within 30 seconds. These limits are only defense-in-depth for local tests: a real public deployment still requires reverse-proxy limits, durable per-identity throttling, authenticated site-control verification, and audited issuance. Do not publish this prototype.

## Offline credential lifecycle

`credentials.py` implements independently scoped `firecrawl.scrape` credentials per approved installation, stores SHA-256 token digests rather than raw tokens, rejects expired/revoked/cross-installation tokens, and supports fail-closed rotation. Tokens are currently opaque local test values, **not** accepted by the deployed Nginx Basic-auth gateway. Issuance and approval are deliberately not exposed through the HTTP prototype. The present `approve()` boolean parameters are internal test-only preconditions, not independently verified evidence; an audited site-control and administrator-authorization workflow must replace them before any public rollout. Rotation currently revokes old credentials immediately and must be adapted to a controlled handoff before deployment.

## Site-control evidence contract (offline)

`site_control.py` defines a deterministic HTTPS `/.well-known/mad4b-enrollment/{id}` proof bound to the enrollment ID and installation public key, with strict origin validation and constant-time evidence comparison. This module does **not** perform DNS resolution, HTTPS retrieval, domain control verification, or admin approval. A production verifier must pin validated public DNS answers for the entire connection, prevent DNS rebinding, reject redirects and private networks, and independently authenticate the administrator before approval. Do not pass client-supplied `verified_site_control` flags into the issuer.

## DNS-pinned HTTPS proof retrieval

`https_verifier.py` resolves the submitted HTTPS hostname, rejects DNS answer sets containing any non-global IP, connects directly to a validated IP while preserving the original hostname for TLS SNI and certificate verification, refuses redirects and compressed responses, and caps the evidence body at 256 bytes. Unit tests use an injected resolver and transport; no external site was contacted. The verifier is not yet connected to issuer approval. Public rollout additionally requires authenticated administrative ownership checks, per-installation origin binding, edge rate limiting, audited approval, and actual remote-host testing.

## Approval orchestration (local only)

`approval_workflow.py` binds a successful installation-key challenge to a DNS-pinned HTTPS site proof and an internal authenticated reviewer identity. It records the approved origin and a reviewer-identity fingerprint, then moves the installation to `APPROVED`; credential issuance succeeds only afterward. Tests inject the verifier, so they do not prove real remote site control. The `reviewer_authenticated` argument is an internal trust boundary, **not** proof of authentication by itself: only a trusted, independently authenticated administrative adapter may call it. There is no public approval endpoint, no production gateway credential integration, and no live deployment.

## Signed administrative reviewer evidence

`reviewer_authority.py` verifies single-use, short-lived Ed25519 reviewer assertions against operator-pinned public keys, bound to enrollment ID and approved origin. `ApprovalWorkflow.approve_signed()` composes the signed assertion with the installation challenge and independent HTTPS site proof. Public clients cannot enroll reviewer keys, and no public approval endpoint is exposed. The earlier `approve()` primitive remains internal/test-only; deployment adapters must exclusively use `approve_signed()` with a separately authenticated signing authority. These are local simulated tests, not production administrator login integration.

## Revocation and approval atomicity

`Issuer.revoke()` invalidates an approved installation and its active credential rows in a single SQLite transaction. A revoked installation key cannot restart enrollment by requesting a new challenge. Signed approval now uses one site evidence fetch and a transaction that combines single-use reviewer assertion consumption with the approval record; it no longer fetches site proof twice. The legacy boolean `Issuer.approve()` and `ApprovalWorkflow.approve()` remain internal test helpers and must not be exposed as public routes.

## Gateway authorization policy (offline)

`gateway_auth.py` verifies opaque Bearer credentials against the shared enrollment database, allowing only `POST /v1/scrape` with `firecrawl.scrape` scope and an approved, non-revoked installation. It rejects other methods, paths, malformed headers, expired credentials, and credentials invalidated by rotation/revocation. The authorizer is **not** an HTTP service, is **not** wired into Nginx `auth_request`, and has no deployed token transport or client handoff. The existing Basic-auth gateway remains unchanged. Before rollout, a loopback-only authorization sidecar, reverse-proxy request method/path binding, credential delivery to the approved installation, and coexistence with existing Basic credentials require integration and end-to-end verification.

## Loopback gateway authorization sidecar (prototype)

`gateway_sidecar.py` provides an import-only HTTP `GET /internal/authorize` prototype on `127.0.0.1`, returning 204 for approved Bearer scrape requests and 403 otherwise. It uses a read/write SQLite connection for the authorization store but does not issue tokens. This endpoint trusts `X-Original-Method`, `X-Original-URI`, and `Authorization` headers from the caller; **loopback binding alone does not prevent untrusted local processes from spoofing them**. Before any Nginx integration, isolate the service with a Unix socket and file permissions or equivalent authenticated transport, strip all inbound client-provided internal headers, and set trusted values in the reverse proxy. Do not publish the endpoint, do not alter existing Basic-auth routes, and do not advertise enrollment until remote E2E tests pass.

## Unix socket auth_request transport (offline)

`gateway_unix.py` offers an HTTP auth_request listener on an AF_UNIX socket, with default socket mode 0600 or 0660 for an explicitly configured group. It rejects existing socket paths rather than unlinking them and rejects world-writable parent directories. Nginx must be configured to reach the socket via a private shared mount and must override internal request headers; never forward client-provided `X-Original-*` headers. Socket access controls do not themselves prove the calling process is trusted if it runs under an allowed UID/GID. This module is not started as a service and has not been connected to the production gateway. No change to Basic Auth or public discovery has been made.

## Production integration preflight

`nginx_integration.py` checks that the currently observed gateway still protects its root API with Basic Auth and advertises `enrollment_available=false`. This is an offline preflight, not a complete Nginx parser or a live `nginx -t`. The rollout checklist requires private Unix-socket mounting, internal header overwrites, Basic Auth compatibility, outage fail-closed tests, and external-site E2E before any activation. `gateway_unix.py` now closes its server and removes only its own newly created socket on post-bind setup failures. No production gateway configuration was changed.

## Nginx candidate (not deployed)

`nginx_candidate.py` renders a narrowly scoped exact `/v1/scrape` candidate that uses `satisfy any` to preserve Basic Auth while optionally accepting an approved Bearer token through an internal Unix-socket `auth_request`. All other paths remain under existing Basic Auth. It sets internal method/path headers from Nginx variables rather than client-supplied values. This is a *candidate snippet only*, not a validated complete Nginx configuration; verify the auth_request module, Unix socket path inside the gateway container, upstream behavior, Nginx syntax, and both credential modes in an isolated test before rollout. Production remains unchanged.

## Candidate syntax verified against deployed Nginx binary

On 2026-11-30, the running gateway container reported Nginx 1.28.3 built with `--with-http_auth_request_module`. A candidate generated from the observed production `server` configuration plus `nginx_candidate.py` passed `nginx -t` when wrapped in an isolated temporary `events {}` / `http {}` main config inside the existing container. This was **syntax validation only**: Nginx was not reloaded, the candidate was not installed as its active configuration, and no sidecar/socket was mounted. The candidate also strips `Authorization` and internal `X-Original-*` headers from upstream scrape requests; these secrets are used only in the internal authorization subrequest. Production Basic Auth and public discovery remain unchanged. Runtime behavior and upstream compatibility must still be tested before deployment.

## Subrequest method correction

Nginx `auth_request` performs an internal subrequest; `$request_method` within its location must not be assumed to be the original client method. The candidate therefore restricts the exact scrape location to POST and passes literal trusted `POST` and `/v1/scrape` values to the Unix socket authorization service. The revised candidate passed `nginx -t` inside the deployed gateway container using a temporary standalone config. No active Nginx reload occurred. A live isolated traffic test remains necessary to validate `satisfy any`, Basic Auth compatibility, and failure behavior.

## Isolated Docker runtime finding

An opt-in Docker test (`MAD4B_TEST_NGINX_RUNTIME=1`) uses a disposable Nginx container, fixture-only credential database, Unix socket, and mock upstream. It found a real authorization bug: `limit_except POST { deny all; }` combined with `satisfy any` allowed a valid Bearer token to authorize GET. The candidate now uses an explicit `if ($request_method != POST) { return 405; }` return in the exact scrape location. After the fix the isolated runtime test passed, including valid Bearer, malformed Bearer, revoked Bearer, no credentials, disallowed GET, and sidecar outage. The test does not use the production Firecrawl API and does not deploy or reload production Nginx. Basic-auth positive-path runtime testing remains to be added.

## Basic-auth compatibility runtime check

The isolated Docker runtime test now generates a disposable htpasswd fixture with OpenSSL and verifies a successful Basic-auth scrape request before and after shutting down the Bearer authorization sidecar. It also verifies valid Bearer access, revoked/invalid Bearer rejection, unauthorized requests, and disallowed GET. The mock upstream is local to the disposable Nginx container; production secrets, gateway config, and Firecrawl API are untouched. This does not validate remote WordPress enrollment or production deployment.

## Preflight signed approval before network verification

`ApprovalWorkflow.approve_signed()` now verifies the pinned reviewer Ed25519 assertion before attempting outbound HTTPS site-control verification. Invalid or expired assertions cannot trigger site proof fetches. The reviewer nonce is still consumed only after site verification succeeds. An offline regression test confirms a forged signature causes zero verifier calls. The deployment remains blocked on trusted administrative signing integration and remote enrollment E2E.

## Atomic credential rotation and early revocation

Credential rotation now checks installation approval and revokes previous tokens and inserts the replacement within one SQLite transaction, avoiding nested transaction context managers. A simulated insertion failure rolls back revocation, preserving the previous credential. Installation revocation also succeeds before the optional `scoped_credentials` table is initialized. Both paths have regression tests. These are local lifecycle improvements and do not enable production enrollment.

## Signed approval through isolated Nginx integration

The opt-in Docker runtime fixture now uses a real Ed25519 installation challenge signature, a separately generated pinned reviewer key, a signed single-use reviewer assertion, the `ApprovalWorkflow.approve_signed()` state transition, scoped credential issuance, and Bearer authorization through Nginx/Unix socket. The HTTPS site-control verifier is a local fixture predicate, **not** an external site proof. This exercises signed approval to Gateway access without exposing an approval endpoint or touching production. External WordPress site ownership and credential delivery still require E2E testing.

## HTTP enrollment through isolated gateway test

The opt-in Docker integration fixture now starts the actual loopback `http_api.make_server()` against the same test SQLite database. The installation obtains its challenge through `POST /v1/consumer-enrollments`, proves its Ed25519 installation key via `POST /v1/consumer-enrollments/{id}/prove`, then receives fixture-only signed administrative approval and a scoped credential, and exercises the token through disposable Nginx and a Unix socket. The reviewer signing and HTTPS origin verification remain controlled local fixtures, and credential delivery to a real external WordPress installation is not implemented. This is **not** production or external-site E2E.

## Installation-key-bound credential claim (offline)

`credential_claim.py` implements an offline one-time challenge for APPROVED enrollments. An installation must sign `mad4b-credential-claim-v1:<enrollment_id>:<challenge>` using its previously verified Ed25519 private key. Challenges expire after 180 seconds, are not reissued while an unconsumed challenge is active, and cannot be replayed. A valid signature atomically consumes the challenge and inserts a scoped 24-hour credential; failed issuance rolls back challenge consumption. Revoked or unapproved installations cannot claim. Tests cover forged signatures, replay, expiry, revocation and DB rollback. **This is not a public credential-delivery API**; HTTPS-only delivery, rate limits, key custody, WordPress client storage, and remote E2E are still required before deployment. Never expose the raw `CredentialStore.issue()` method to clients.

## Opt-in loopback credential claim HTTP routes

`http_api.make_server(..., enable_credential_claim=True)` now exposes two **loopback-only prototype** POST routes: `/v1/consumer-enrollments/{id}/credential-challenge` with `{}` and `/v1/consumer-enrollments/{id}/credential-claim` with a signed `signature` value. Routes are disabled by default. The first returns a short-lived challenge only for an approved installation; the second verifies the installation's Ed25519 signature and returns a one-time scoped Bearer token with `Cache-Control: no-store`. Both are subject to the existing process-local request gate and body bound. Tests cover disabled-by-default behavior, unapproved installation rejection, invalid signatures, replay and token validity. **Do not publish this HTTP server**: it is plaintext loopback, lacks TLS termination and an authorized administrative approval service, and is not integrated with WordPress credential storage. External HTTPS transport, edge limits, and remote E2E remain mandatory.

## Signed approval transaction rollback regression

The signed reviewer approval path now uses one SQLite transaction for consuming the reviewer nonce, inserting the origin approval record, and transitioning the enrollment to APPROVED. `ReviewerAuthority.verify_and_consume()` no longer owns a nested transaction or duplicated unreachable verification logic. An injected approval-insert failure confirms the nonce and enrollment state both roll back; retrying the same signed assertion then succeeds. The legacy internal approval helper is unchanged. This fixes a local atomicity defect but does not establish remote WordPress E2E readiness.
