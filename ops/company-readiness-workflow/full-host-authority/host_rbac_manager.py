"""Host-principal role management candidate. No live authority or persistence.

Role definitions and exact requests are reusable by an independently enrolled
management provider. Nothing here authenticates a host user, issues a grant,
writes a protected policy, or substitutes for original execution admission.
"""
from __future__ import annotations

import hashlib
import json
import re
from full_host_authority import _exact_site, CATALOG_CONTRACT

CONTRACT = "mad4b.host-rbac-management-request.v1"
POLICY_SCOPE_APPLY = "company.code.release.scope.apply"
ROLE_PROFILES = {
    "host_policy_reader": ("company.code.release.scope.review",
                           "company.code.release.scope.verify"),
    "host_policy_manager": ("company.code.release.scope.review",
                            "company.code.release.scope.verify",
                            POLICY_SCOPE_APPLY),
}
PRINCIPAL = re.compile(r"[A-Za-z0-9][A-Za-z0-9_.-]{0,79}\Z")
SHA = re.compile(r"[a-f0-9]{64}\Z")


def digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, separators=(",", ":"),
                                     ensure_ascii=False).encode()).hexdigest()


def require(ok, code):
    if not ok:
        raise ValueError(code)


def role_catalog():
    return {"contract": "mad4b.host-rbac-role-catalog.v1",
            "roles": [{"role": name, "requested_operations": list(ops),
                       "registration_state": "CANDIDATE",
                       "execution_authorized": False}
                      for name, ops in sorted(ROLE_PROFILES.items())],
            "authorizing": False}


def management_request(catalog, site, principal, role, action, revision,
                       principal_binding_sha256):
    """Bind an assignment/revocation request to an exact registered site."""
    require(action in ("assign", "revoke"), "ROLE_ACTION_INVALID")
    require(role in ROLE_PROFILES, "UNKNOWN_ROLE")
    require(isinstance(principal, str) and PRINCIPAL.fullmatch(principal),
            "EXACT_HOST_PRINCIPAL_REQUIRED")
    require(type(revision) is int and revision >= 0, "REVISION_INVALID")
    require(isinstance(principal_binding_sha256, str)
            and SHA.fullmatch(principal_binding_sha256), "PRINCIPAL_BINDING_DIGEST_INVALID")
    identity = _exact_site(site)
    require(isinstance(catalog, dict) and catalog.get("contract") == CATALOG_CONTRACT
            and isinstance(catalog.get("targets"), list), "CATALOG_INVALID")
    matches = [row for row in catalog["targets"] if _exact_site(row) == identity]
    require(len(matches) == 1, "EXACT_SITE_NOT_UNIQUE")
    body = {"contract": CONTRACT, "action": action, "role": role,
            "identity_mode": "host_user", "principal": principal,
            "principal_binding_sha256": principal_binding_sha256,
            "company": identity[0], "environment": identity[1],
            "site_uuid": identity[2], "canonical_origin": identity[3],
            "host_id": identity[4], "expected_revision": revision,
            "requested_operations": list(ROLE_PROFILES[role]),
            "duration": "until_revoked"}
    return {**body, "request_sha256": digest(body),
            "state": "MANAGEMENT_PROVIDER_ENROLLMENT_REQUIRED",
            "principal_authenticated": False, "role_assignment_changed": False,
            "grant_issued": False, "authorizing": False,
            "execution_authorized": False}


def verify_request(request, catalog, site, principal, role, action, revision,
                   principal_binding_sha256):
    """Detect drift without interpreting the request as an approval."""
    expected = management_request(catalog, site, principal, role, action, revision,
                                  principal_binding_sha256)
    require(request == expected, "ROLE_REQUEST_DRIFT")
    return {"state": "EXACT_REQUEST_VERIFIED", "request_sha256": expected["request_sha256"],
            "authorizing": False, "role_assignment_changed": False,
            "execution_authorized": False}


DECISION_CONTRACT = "mad4b.host-rbac-management-decision.v1"
DECISION_DOMAIN = b"MAD4B_HOST_RBAC_MANAGEMENT_DECISION_V1\n"
DECISION_FIELDS = {"contract", "request_sha256", "revision", "prior_sha256",
                   "state", "signatures"}


def decision_message(decision):
    return DECISION_DOMAIN + json.dumps(
        {k: v for k, v in decision.items() if k != "signatures"},
        sort_keys=True, separators=(",", ":"), ensure_ascii=False).encode()


def verify_decision_readback(request, decision, previous, trusted_pins,
                             catalog, site, principal, role, action, revision,
                             principal_binding_sha256):
    """Verify a decision from an already enrolled issuer and independent verifier.

    The caller must obtain pins and prior journal head from authenticated,
    independently verified original authority sources. This candidate is not
    a trust-pin loader or an authority issuer, and has no live entrypoint.
    """
    import base64
    from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PublicKey
    verify_request(request, catalog, site, principal, role, action, revision,
                   principal_binding_sha256)
    require(type(decision) is dict and set(decision) == DECISION_FIELDS
            and decision["contract"] == DECISION_CONTRACT,
            "ROLE_DECISION_CONTRACT_INVALID")
    require(decision["request_sha256"] == request["request_sha256"],
            "ROLE_DECISION_REQUEST_MISMATCH")
    require(type(decision["revision"]) is int
            and decision["revision"] == revision + 1, "ROLE_DECISION_REVISION_MISMATCH")
    if previous is None:
        require(revision == 0 and action == "assign", "ROLE_GENESIS_INVALID")
        prior = "0" * 64
    else:
        # The prior record must already have been verified against its own
        # request and the trusted journal; this function does not load a journal.
        require(type(previous) is dict and set(previous) == {"revision", "decision_sha256",
                "principal_binding_sha256", "scope_sha256", "state"}
                and previous["revision"] == revision,
                "ROLE_PREVIOUS_RECORD_INVALID")
        scope = {k: request[k] for k in ("company", "environment", "site_uuid",
                 "canonical_origin", "host_id", "principal", "role")}
        require(previous["scope_sha256"] == digest(scope)
                and previous["principal_binding_sha256"] == principal_binding_sha256,
                "ROLE_PREVIOUS_SCOPE_MISMATCH")
        require(previous["state"] == ("ACTIVE" if action == "revoke" else "REVOKED"),
                "ROLE_TRANSITION_INVALID")
        prior = previous["decision_sha256"]
        require(isinstance(prior, str) and SHA.fullmatch(prior), "ROLE_PREVIOUS_DIGEST_INVALID")
    require(decision["prior_sha256"] == prior, "ROLE_DECISION_PREIMAGE_MISMATCH")
    require(decision["state"] == ("ACTIVE" if action == "assign" else "REVOKED"),
            "ROLE_DECISION_STATE_MISMATCH")
    roles = {"management_issuer", "original313"}
    require(type(trusted_pins) is dict and set(trusted_pins) == roles
            and all(type(key) is bytes and len(key) == 32 for key in trusted_pins.values())
            and len(set(trusted_pins.values())) == 2, "ROLE_TRUST_PINS_INVALID")
    require(type(decision["signatures"]) is dict and set(decision["signatures"]) == roles,
            "ROLE_DECISION_SIGNATURE_SET_INVALID")
    for name in roles:
        try:
            sig = base64.b64decode(decision["signatures"][name], validate=True)
            Ed25519PublicKey.from_public_bytes(trusted_pins[name]).verify(sig, decision_message(decision))
        except Exception as exc:
            raise ValueError("ROLE_DECISION_SIGNATURE_INVALID") from exc
    return {"contract": "mad4b.host-rbac-decision-readback.v1",
            "state": "SIGNED_DECISION_MATCHED",
            "decision_sha256": digest(decision),
            "decision_revision": decision["revision"],
            "reported_role_state": decision["state"],
            "read_only": True, "authorizing": False,
            "role_assignment_changed": False, "execution_authorized": False}


def verify_role_history(entries, trusted_pins, catalog, site, principal, role,
                        principal_binding_sha256, expected_revision,
                        expected_decision_sha256):
    """Rebuild a decision history against an independently observed journal head.

    Inputs must come from the original authenticated source, not a chat
    caller or a role being assigned. No persistent role is created here.
    """
    require(type(entries) is list and type(expected_revision) is int
            and 0 <= expected_revision <= 4096
            and len(entries) == expected_revision, "ROLE_HISTORY_LENGTH_MISMATCH")
    require(isinstance(expected_decision_sha256, str)
            and SHA.fullmatch(expected_decision_sha256), "ROLE_HISTORY_HEAD_INVALID")
    # Even an empty history must refer to a valid exact site, role and
    # principal binding. Otherwise an unknown scope could look unassigned.
    management_request(catalog, site, principal, role, "assign", 0,
                       principal_binding_sha256)
    roles = {"management_issuer", "original313"}
    require(type(trusted_pins) is dict and set(trusted_pins) == roles
            and all(type(key) is bytes and len(key) == 32 for key in trusted_pins.values())
            and len(set(trusted_pins.values())) == 2, "ROLE_TRUST_PINS_INVALID")
    previous = None
    for index, entry in enumerate(entries):
        require(type(entry) is dict and set(entry) == {"request", "decision"}
                and type(entry["request"]) is dict, "ROLE_HISTORY_ENTRY_INVALID")
        action = "assign" if index % 2 == 0 else "revoke"
        request, decision = entry["request"], entry["decision"]
        verified = verify_decision_readback(
            request, decision, previous, trusted_pins, catalog, site,
            principal, role, action, index, principal_binding_sha256)
        scope = {k: request[k] for k in ("company", "environment", "site_uuid",
                 "canonical_origin", "host_id", "principal", "role")}
        previous = {"revision": verified["decision_revision"],
                    "decision_sha256": verified["decision_sha256"],
                    "principal_binding_sha256": principal_binding_sha256,
                    "scope_sha256": digest(scope),
                    "state": verified["reported_role_state"]}
    head = previous["decision_sha256"] if previous else "0" * 64
    require(head == expected_decision_sha256, "ROLE_HISTORY_HEAD_MISMATCH")
    return {"contract": "mad4b.host-rbac-history-readback.v1",
            "state": "EXACT_HISTORY_VERIFIED",
            "revision": expected_revision, "decision_sha256": head,
            "reported_role_state": previous["state"] if previous else "UNASSIGNED",
            "read_only": True, "authorizing": False,
            "role_assignment_changed": False, "execution_authorized": False}
