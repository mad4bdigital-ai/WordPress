"""Read-only comparison of local administrator observations and RBAC role catalog."""
import argparse
import json
import os
from host_admin_observation import observe
from host_rbac_manager import role_catalog

def review(observation, catalog):
    if (observation.get("contract") != "mad4b.local-host-admin-observation.v1"
            or observation.get("authorizing") is not False
            or observation.get("role_assignment_changed") is not False
            or observation.get("read_only") is not True
            or not isinstance(observation.get("accounts"), list)):
        raise ValueError("LOCAL_OBSERVATION_CONTRACT_INVALID")
    if catalog != role_catalog():
        raise ValueError("RBAC_CANDIDATE_CATALOG_DRIFT")
    rows = []
    seen = set()
    for row in observation["accounts"]:
        if (not isinstance(row, dict) or not isinstance(row.get("account"), str)
                or row["account"] in seen
                or row.get("principal_authenticated") is not False
                or row.get("mad4b_role_state") != "NOT_VERIFIED"):
            raise ValueError("LOCAL_ACCOUNT_OBSERVATION_INVALID")
        seen.add(row["account"])
        observed = row.get("linux_admin_observation")
        present = row.get("account_present") is True
        blockers = []
        if not present:
            blockers.append("LOCAL_ACCOUNT_NOT_FOUND")
        elif observed not in ("UID_ZERO", "FULL_SUDO_RULE_OBSERVED"):
            blockers.append("FULL_LINUX_ADMIN_RULE_NOT_OBSERVED")
        native_account_blockers = list(blockers)
        agent_binding_blockers = ["ORIGINAL_PRINCIPAL_BINDING_NOT_VERIFIED",
                                  "ORIGINAL_RBAC_MANAGEMENT_PROVIDER_NOT_VERIFIED",
                                  "INDEPENDENT_ROLE_HISTORY_NOT_VERIFIED"]
        # An observed account permission is not proof of the current caller.
        # Separate native account diagnostics from autonomous principal readiness.
        blockers.extend(agent_binding_blockers)
        rows.append({"account": row["account"], "account_present": present,
                     "linux_admin_observation": observed,
                     "native_account_review": {
                         "state": "ADMIN_RULE_OBSERVED" if not native_account_blockers else "ADMIN_RULE_NOT_OBSERVED",
                         "blockers": native_account_blockers,
                         "caller_authenticated": False,
                         "operation_authorized": False},
                     "mad4b_agent_binding_review": {
                         "state": "NOT_VERIFIED",
                         "blockers": agent_binding_blockers,
                         "operation_authorized": False},
                     "mad4b_role_state": "NOT_VERIFIED",
                     "blockers": blockers, "role_assignment_changed": False})
    return {"contract": "mad4b.local-admin-rbac-readiness.v1",
            "accounts": rows, "role_catalog": catalog,
            "read_only": True, "authorizing": False,
            "role_assignment_changed": False}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("accounts", nargs="+")
    args = parser.parse_args()
    if os.geteuid() != 0:
        parser.error("local root required to inspect sudo rules")
    print(json.dumps(review(observe(args.accounts), role_catalog()), sort_keys=True))

if __name__ == "__main__":
    main()
