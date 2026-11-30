# Hosted delegated signer candidate

A dedicated unprivileged Linux account and a hardened, network-isolated
one-shot initializer generate a distinct Ed25519 service key and signed
public proof. The initializer is not enabled at boot and exposes no signing
endpoint. Re-running it reads and verifies the existing candidate rather than
rotating the key. The private PEM is filesystem-protected, not encrypted at
rest or hardware-backed; VPS root and host backups remain in the trust
boundary. Strong independent signing requires external KMS/HSM isolation.

The original registrar's Global Owner and role identities are not replaced.
The certificate verifier requires the active original owner registration,
a distinct service public key, independently verified target identity and
signatures from Owner, Original305 and Original313. Certificates scope the
delegate to exact company/environment/site/host-binding and an allowed
operation set. Identity bootstrap, grant creation/activation/revocation and
independent verifier issuance are outside the delegated operation set.
Certificate verification is not standing entitlement, exact job admission,
or dispatch. A live certificate journal, independent revocation/highwater
readback, authenticated request admission and Original306 dispatch are
still required before enabling operational signing. There is deliberately no
arbitrary-message signing interface and no self-enrollment.

Live installation: /usr/local/lib/mad4b-delegated-signer (root-owned source),
/var/lib/mad4b-delegated-signer (service-owned 0700 state), and
/etc/systemd/system/mad4b-delegated-signer-init.service.
Read-only public proof status: original-v3-registrar-v1/hosted_signer_status.py.
Never include the private PEM or actual service-state directory in Git.

## Certificate journal and readiness
The root registrar supports hosted-signer-plan and register-hosted-certificate
with exact target, site UUID and operation. The protected certificate store
records only independently signed certificate revisions from the fixed intake
filename hosted-certificate-<site_uuid>.json. It performs append-only local
chain validation, atomic no-overwrite publication and readback; signed
revocation revisions are retained. No private key is read by the status
command. The readiness report uses the original registered provider index,
current owner and site binding and actual signed certificate history.
A local journal does not establish independent high-water freshness or
prevent a privileged rollback; those remain mandatory before operational
signing. Standing grants and exact Broker claims are not issued or verified
by these commands. No remote signing interface has been enabled.

## Legacy device CLI retirement — 2026-11-25

The historical owner-device enrollment CLI is retired: every command exits
before prompting, generating a key, or writing a proof. Its historical
verification helpers and archived source remain available for audit. The
original V3 registrar continues to accept only independently signed
registration evidence and enrolled role pins. Hosted delegation is a
separately verified certificate, not a replacement owner identity, automatic
signer enrollment, standing grant, or operational signing endpoint.
