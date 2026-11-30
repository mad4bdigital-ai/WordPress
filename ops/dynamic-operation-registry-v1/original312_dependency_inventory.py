"""Static source evidence for authority dependencies, never execution admission."""
import argparse
import hashlib
import json
import re
import subprocess

P = "wp-content/plugins/"
M = P + "mad4b-platform/modules/"
S = P + "mad4b-site-control-plane/includes/"
PORTFOLIO = P + "mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php"
# Explicit audit seeds, not an exhaustive call graph or runtime registry.
# Every reference must be located in the named method at the selected Git commit.
SEEDS = (
    ("central_identity", M+"operations/304-mad4b-central-dual-lane-registry.php", "central", "runtime_identity", ("wp_get_environment_type()", "DB_NAME", "home_url(")),
    ("provider_admission", M+"integrations/344-mad4b-original-native-operation-providers.php", "legacy_admitted", "runtime_provider", ("self::profile(", "call_user_func(")),
    ("provider_registration", M+"integrations/344-mad4b-original-native-operation-providers.php", "ensure_registered", "runtime_provider", ("company.remote.wpcli.full", "legacy_ready")),
    ("transport_admission", P+"mad4b-commerce/modules/commerce/304-mad4b-original-verified-wpcli-transport.php", "active", "runtime_provider", ("MAD4B_Company_Native_Host_Proof_V1::status(",)),
    ("company_target", M+"services/300-mad4b-manager-auto-write.php", "company_target", "option_and_identity", ("MAD4B_Company_Execution_Resolver_V1::discover(", "mad4b_company_default_execution_environment_v1")),
    ("environment_discovery", M+"operations/297-mad4b-company-environment-registry-v2.php", "discover", "dynamic_registry", ("MAD4B_Central_Company_REST_V1::directory(", "mad4b_central_companies_v1", "mad4b_tourism_company_site_registry_v1", "mad4b_portfolio_environment_sites_v1", "self::vault_status(", "MAD4B_Company_Site_Replacement_V1::stage_state(")),
    ("directory", M+"operations/160-mad4b-central-companies-rest.php", "directory", "option", ("mad4b_tourism_company_site_registry_v1",)),
    ("vault_status", M+"operations/240-mad4b-central-simple-connections.php", "status", "dynamic_option", ("get_option(self::STATE_OPTION", "get_option(self::key(")),
    ("replacement_state", M+"operations/159-mad4b-company-site-replacement-v1.php", "records", "option", ("get_option(self::OPTION",)),
    ("manager", M+"operations/301-mad4b-company-operation-admission.php", "manager_id", "option", ("MAD4B_Company_Portfolio_Manager_V1::MANAGERS",)),
    ("staging_delegation", M+"operations/318-mad4b-staging-manager-admission-bridge.php", "has_delegation", "user_and_option", ("self::binding(", "enrolled_owner(", "get_current_user_id(", "MAD4B_Company_Portfolio_Manager_V1::MANAGERS", "MAD4B_Company_Portfolio_Manager_V1::MEMBERS", "self::row(")),
    ("production_delegation", PORTFOLIO, "has_delegation", "user_and_option", ("self::staging(", "get_current_user_id(", "self::MANAGERS", "self::MEMBERS", "self::ASSIGNMENTS", "self::company_binding(")),
    ("owner_capabilities", M+"services/300-mad4b-manager-auto-write.php", "enrolled_owner", "user_and_role", ("oauth_user_ids(", "get_user_by(", "user_can(", "user_is_enrolled(")),
    ("site_urls", S+"class-mad4b-scp-site-profile.php", "site_urls_match_enrollment", "option_and_filter", ("get_option( 'home'", "get_option( 'siteurl'")),
    ("profile_user", S+"class-mad4b-scp-site-profile.php", "user_is_enrolled", "user_and_role", ("get_userdata(", "user_can(")),
    ("native_host_receipt", M+"authority/327-mad4b-company-native-host-proof.php", "status", "linked_option", ("get_option(self::RECEIPT", "MAD4B_Company_Native_WPCLI_Enrollment_V1::readback(", "MAD4B_Native_VPS_Principal_V1::existing(", "get_option($c::TRANSPORT_PREFIX.$r['transport_id']", "get_option($c::PREFIX.$r['grant_id']")),
    ("native_company_slot", M+"authority/325-mad4b-company-native-wpcli-enrollment.php", "readback", "linked_option", ("get_option(self::slot(", "get_option($c::TRANSPORT_PREFIX.", "get_option($c::PREFIX.")),
    ("native_principal_slot", M+"services/323-mad4b-native-vps-principal.php", "existing", "option", ("get_option(self::SLOT",)),
    ("native_principal_pair", M+"services/323-mad4b-native-vps-principal.php", "ledger", "linked_option", ("get_option($c::TRANSPORT_PREFIX.$r['transport_id']", "get_option($c::PREFIX.$r['grant_id']")),
)
METHOD = re.compile(r"\bfunction\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(")


def locate(source, method, anchors):
    methods = list(METHOD.finditer(source))
    found = [i for i, m in enumerate(methods) if m.group(1) == method]
    if len(found) != 1:
        return None
    i = found[0]
    start = methods[i].start()
    end = methods[i+1].start() if i+1 < len(methods) else len(source)
    section = source[start:end]
    if any(anchor not in section for anchor in anchors):
        return None
    return [source.count("\n", 0, start+section.index(anchor))+1 for anchor in anchors]


def inventory(read_source, commit):
    sources, rows = {}, []
    for name, path, method, kind, anchors in SEEDS:
        if path not in sources:
            sources[path] = read_source(path)
        raw = sources[path]
        lines = locate(raw.decode("utf-8"), method, anchors) if raw is not None else None
        rows.append({"dependency": name, "source": path, "method": method,
                     "kind": kind, "source_sha256": hashlib.sha256(raw).hexdigest() if raw is not None else None,
                     "anchor_lines": lines or [], "source_reference_observed": lines is not None,
                     "runtime_input_bound": False, "transaction_bound": False})
    return {"contract": "mad4b.original312.dependency-source-inventory.v1", "commit": commit,
            "source_reference_count": sum(r["source_reference_observed"] for r in rows),
            "dependency_count": len(rows), "dependencies": rows,
            "complete_dependency_graph": False, "runtime_inputs_bound": False,
            "authorizing": False, "execution_ready": False, "mutation_performed": False}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo", required=True)
    parser.add_argument("--commit", required=True)
    args = parser.parse_args()
    if not re.fullmatch(r"[0-9a-f]{40}|[0-9a-f]{64}", args.commit):
        parser.error("exact commit hash required")
    commit = subprocess.check_output(["git", "-C", args.repo, "rev-parse", args.commit+"^{commit}"], text=True).strip()
    if commit != args.commit:
        parser.error("commit mismatch")
    def read(path):
        r = subprocess.run(["git", "-C", args.repo, "show", commit+":"+path], capture_output=True)
        return r.stdout if r.returncode == 0 else None
    print(json.dumps(inventory(read, commit), indent=2))


if __name__ == "__main__":
    main()
