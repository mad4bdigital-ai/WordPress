"""Read-only local account inventory for administrator onboarding review.

Never authenticates a caller or creates a MAD4B principal, binding or role.
The explicitly nominated names are observation targets, not a trust list.
"""
import argparse
import json
import os
import pwd
import re
import subprocess

NAME = re.compile(r"[a-z_][a-z0-9_.-]{0,63}\Z")
FULL_SUDO = re.compile(r"^\s*\(ALL\s*:\s*ALL\)\s*(?:NOPASSWD:\s*)?ALL\s*$", re.M)

def observe(names, lookup=pwd.getpwnam, runner=subprocess.run):
    if not names or len(names) > 32 or len(set(names)) != len(names):
        raise ValueError("EXACT_UNIQUE_ACCOUNT_NAMES_REQUIRED")
    if not all(isinstance(name, str) and NAME.fullmatch(name) for name in names):
        raise ValueError("INVALID_ACCOUNT_NAME")
    rows = []
    for name in sorted(names):
        row = {"account": name, "account_present": False,
               "linux_admin_observation": "NOT_OBSERVED",
               "mad4b_role_state": "NOT_VERIFIED",
               "principal_authenticated": False}
        try:
            account = lookup(name)
        except KeyError:
            rows.append(row)
            continue
        row.update(account_present=True, uid=account.pw_uid,
                   login_shell=account.pw_shell)
        if account.pw_uid == 0:
            row["linux_admin_observation"] = "UID_ZERO"
        else:
            try:
                result = runner(["/usr/bin/sudo", "-n", "-l", "-U", name],
                    capture_output=True, text=True, timeout=8, check=False,
                    env={"PATH": "/usr/bin:/bin", "LC_ALL": "C"})
                if result.returncode == 0 and FULL_SUDO.search(result.stdout):
                    row["linux_admin_observation"] = "FULL_SUDO_RULE_OBSERVED"
                elif result.returncode == 0:
                    row["linux_admin_observation"] = "OTHER_SUDO_RULES_OBSERVED"
            except (OSError, subprocess.TimeoutExpired):
                pass
        rows.append(row)
    return {"contract": "mad4b.local-host-admin-observation.v1",
            "accounts": rows, "read_only": True,
            "role_assignment_changed": False, "authorizing": False}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("accounts", nargs="+")
    args = parser.parse_args()
    if os.geteuid() != 0:
        parser.error("local root required to inspect sudo rules of other accounts")
    print(json.dumps(observe(args.accounts), sort_keys=True))

if __name__ == "__main__":
    main()
