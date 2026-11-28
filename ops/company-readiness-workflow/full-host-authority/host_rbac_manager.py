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
