#!/usr/bin/env python3
"""Read-only transition proposal for the existing Forward Only Guard.

The installed guard is the authority for its own current verdict. This module
never replaces the manifest, approves a baseline, signs, or dispatches a release.
A proposal is bound to exact prior manifest bytes and exact observed file bytes;
a future independent authority must validate those bytes again before admission.
"""
import hashlib
import json
import re
import stat
import subprocess
import sys
from pathlib import Path, PurePosixPath

GUARD_DIR = Path("/opt/mad4b-company-provisioning/reports/wayfa-production-gate-reconcile-20261119/selective-live-forward-only-20261121")
MANIFEST = GUARD_DIR / "live-first-forward-only-current-guard-v4-20261121.json"
GUARD = GUARD_DIR / "forward-only-candidate-gate.py"
CONTRACT = "mad4b.guard-baseline-transition-review.v1"
HEX = re.compile(r"[a-f0-9]{64}")
LIMIT = 32 * 1024 * 1024

def digest(data):
    return hashlib.sha256(data).hexdigest()

def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(",", ":"), ensure_ascii=False).encode()

def need(condition, reason):
    if not condition:
        raise ValueError(reason)

def read(path):
    need(path.is_absolute() and path.resolve(strict=True) == path, "unsafe_observation_path")
    before = path.stat()
    need(stat.S_ISREG(before.st_mode) and 0 < before.st_size <= LIMIT, "unsafe_observation_file")
    data = path.read_bytes()
    after = path.stat()
    need((before.st_dev, before.st_ino, before.st_size, before.st_mtime_ns, before.st_ctime_ns) ==
         (after.st_dev, after.st_ino, after.st_size, after.st_mtime_ns, after.st_ctime_ns)
         and len(data) == before.st_size, "observation_changed")
    return data

def trusted_control(path):
    s = path.stat()
    need(s.st_uid == 0 and not s.st_mode & 0o022, "untrusted_guard_control")
    return read(path)

def inventory(manifest, reader):
    need(manifest.get("contract") == "mad4b.live-first-forward-only-guard.v4", "unknown_guard_contract")
    need(manifest.get("release_approved") is False, "unexpected_manifest_authority")
    sites = manifest["sites"]
    need(isinstance(sites, dict) and bool(sites), "empty_guard_scope")
    rows = []
    for site, config in sorted(sites.items()):
        root = Path(config["root"])
        need(root.is_absolute(), "invalid_site_root")
        seen = set()
        for key, entry in sorted(config["protected_files"].items()):
            name = entry["path"]
            rel = PurePosixPath(name)
            need(not rel.is_absolute() and ".." not in rel.parts and str(rel) == name
                 and name.startswith("wp-content/") and name not in seen
                 and isinstance(entry["sha256"], str) and HEX.fullmatch(entry["sha256"]), "invalid_protected_entry")
            seen.add(name)
            rows.append({"site": site, "component": key, "path": name,
                         "prior_sha256": entry["sha256"],
                         "observed_sha256": digest(reader(root / name))})
    need(bool(rows), "empty_protected_inventory")
    return rows

def proposal(raw, guard_sha, rows, verdict, exit_code):
    need(verdict.get("contract") == "mad4b.forward-only-candidate-gate.v1"
         and verdict.get("site") == "both" and verdict.get("mutation_performed") is False
         and verdict.get("release_approved") is False
         and verdict.get("checked_live_files") == len(rows), "guard_verdict_unverified")
    changes = [r for r in rows if r["prior_sha256"] != r["observed_sha256"]]
    expected = {f'{r["site"]}:{r["component"]}:LIVE_GUARD_DRIFT' for r in changes}
    errors = verdict.get("errors", [])
    need(isinstance(errors, list) and expected.issubset(set(errors)), "guard_observation_mismatch")
    extra = sorted(set(errors) - expected)
    if changes:
        need(exit_code == 2 and verdict.get("state") == "DENIED_REGRESSION_OR_LIVE_DRIFT", "guard_hold_not_preserved")
        state = "PENDING_INDEPENDENT_BASELINE_REVIEW" if not extra else "BLOCKED_ADDITIONAL_GUARD_FAILURES"
    else:
        need((exit_code == 0 and verdict.get("state") == "PASS_READ_ONLY" and not errors)
             or (exit_code == 2 and bool(errors)), "guard_verdict_inconsistent")
        state = "NO_BASELINE_CHANGE" if exit_code == 0 else "BLOCKED_ADDITIONAL_GUARD_FAILURES"
    body = {"contract": CONTRACT, "prior_manifest_sha256": digest(raw),
            "guard_code_sha256": guard_sha, "protected_inventory_sha256": digest(canonical(rows)),
            "changed_files": changes, "checked_files": len(rows),
            "additional_guard_failures": extra, "original_guard_state": verdict["state"],
            "state": state, "independent_signed_transition_required": bool(changes),
            "review_only": True, "authorizing": False, "baseline_changed": False,
            "release_approved": False, "mutation_performed": False}
    return {**body, "proposal_sha256": digest(canonical(body))}

def observe():
    raw = trusted_control(MANIFEST)
    guard_raw = trusted_control(GUARD)
    manifest = json.loads(raw)
    before = inventory(manifest, read)
    p = subprocess.run([sys.executable, "-B", str(GUARD), "current"],
                       capture_output=True, text=True, timeout=20)
    verdict = json.loads(p.stdout)
    need(raw == trusted_control(MANIFEST) and guard_raw == trusted_control(GUARD)
         and before == inventory(manifest, read), "observation_generation_changed")
    return proposal(raw, digest(guard_raw), before, verdict, p.returncode)

def safe_observe():
    try:
        return observe()
    except (ValueError, OSError, KeyError, TypeError, AttributeError, subprocess.SubprocessError):
        return {"contract": CONTRACT, "state": "OBSERVATION_UNAVAILABLE",
                "review_only": True, "authorizing": False, "baseline_changed": False,
                "release_approved": False, "mutation_performed": False}

# The catalog is observed, never edited or enrolled by this review module.
ORIGINAL_INTAKE = Path("/opt/mad4b-company-transport/native-313-independent/original-v3-registrar-v1/root_intake.py")
REVIEW_ROOT = Path(__file__).resolve().parents[2] / "review/package-supplier-admission-20261124"
LIFECYCLE = "mad4b.guard-baseline-lifecycle-observation.v1"
PROPOSED_OPERATION = "guard.baseline.transition"

def original_catalog():
    trusted_control(ORIGINAL_INTAKE)
    p = subprocess.run([sys.executable, "-B", str(ORIGINAL_INTAKE), "intent-catalog"],
                       capture_output=True, text=True, timeout=20, check=True)
    return json.loads(p.stdout)

def evidence_match(p, e, manifest, reader, fixture):
    """Match existing supplier review to current bytes, not to a new approval."""
    body = dict(e)
    sha = body.pop("review_evidence_sha256", None)
    need(sha == digest(canonical(body)), "review_evidence_digest_mismatch")
    need(e.get("contract") == "mad4b.supplier-admission-bound-review-evidence.v1"
         and e.get("review_only") is True
         and all(e.get(k) is False for k in ("signed_transition_verified","release_approved",
                                             "baseline_changed","live_mutation")), "review_evidence_authority_invalid")
    need(e.get("guard_proposal_sha256") == p["proposal_sha256"]
         and e.get("guard_manifest_sha256") == p["prior_manifest_sha256"]
         and e.get("guard_code_sha256") == p["guard_code_sha256"]
         and e.get("checked_protected_files") == p["checked_files"]
         and e.get("guard_verdict") == p["original_guard_state"], "review_evidence_generation_changed")
    need(e.get("isolated_fixture_sha256") == digest(fixture), "review_fixture_changed")
    changes = p["changed_files"]
    need(bool(changes) and all(x["component"] == "package_supplier_admission" for x in changes),
         "review_evidence_component_not_covered")
    name = "mad4b-package-supplier-admission-v1.php"
    deps = e["exact_current_dependency_hashes"]
    need(set(deps) == {name,"mad4b-accommodation-weight-policies-v1.php",
          "mad4b-package-company-self-supplier-v1.php","mad4b-package-cost-receipt-gate-v1.php",
          "mad4b-package-stage-sourcing-v1.php"}, "review_dependency_set_mismatch")
    sites = {x["site"]:x for x in e["site_evidence"]}
    need(len(sites)==len(e["site_evidence"])==len(changes)
         and set(sites)=={x["site"] for x in changes}, "review_evidence_site_mismatch")
    for x in changes:
        row = sites[x["site"]]
        need(row["supplier_pinned_sha256"] == x["prior_sha256"]
             and row["supplier_current_sha256"] == x["observed_sha256"] == deps[name]
             and row["historical_receipt_signed_authority_verified"] is False
             and row["pinned_to_intermediate_signed_transition_verified"] is False,
             "review_evidence_lineage_mismatch")
        root = Path(manifest["sites"][x["site"]]["root"]) / "wp-content/mu-plugins"
        for dep, expected in deps.items():
            need(isinstance(expected,str) and HEX.fullmatch(expected)
                 and digest(reader(root / dep)) == expected, "review_dependency_changed")
    return {"state":"MATCHED_REVIEW_EVIDENCE", "review_evidence_sha256":sha,
            "reviewed_development_head":e["reviewed_development_head"],
            "observed_sites":sorted(sites), "dependency_count_per_site":len(deps),
            "test_scope":e["test_scope"], "independent_signature_verified":False}

EVIDENCE_CONTRACT = "mad4b.guard-component-evidence.v1"

def component_evidence_inventory(p, manifest, reader, legacy_review=None):
    """One review envelope per dynamically discovered protected component.

    Byte identity is not behavioral qualification. Unchanged rows do not need
    a baseline transition; changed rows need exact independent review. The
    existing supplier receipt is adapted, never used as a generic approval.
    """
    rows = inventory(manifest, reader)
    need(p.get("protected_inventory_sha256") == digest(canonical(rows))
         and p.get("checked_files") == len(rows), "component_inventory_generation_changed")
    changes = [x for x in rows if x["prior_sha256"] != x["observed_sha256"]]
    need(changes == p.get("changed_files"), "component_drift_set_changed")
    groups = {}
    for row in rows:
        groups.setdefault(row["component"], []).append(row)
    packets = []
    for component, members in sorted(groups.items()):
        drift = [x for x in members if x["prior_sha256"] != x["observed_sha256"]]
        matched = bool(drift and component == "package_supplier_admission"
                       and isinstance(legacy_review, dict)
                       and legacy_review.get("state") == "MATCHED_REVIEW_EVIDENCE"
                       and legacy_review.get("observed_sites") == sorted(x["site"] for x in drift))
        # The legacy receipt is already checked by evidence_match; a future
        # generic receipt verifier must obtain evidence from an original source,
        # not from arbitrary caller claims or a self-generated digest.
        packet = {
            "contract": EVIDENCE_CONTRACT, "component": component,
            "guard_proposal_sha256": p["proposal_sha256"],
            "guard_manifest_sha256": p["prior_manifest_sha256"],
            "protected_inventory_sha256": p["protected_inventory_sha256"],
            "guard_code_sha256": p["guard_code_sha256"],
            "protected_rows": members, "changed_rows": drift,
            "byte_observation_verified": True,
            "behavioral_review_state": ("LEGACY_BOUND_EVIDENCE_MATCHED" if matched
                else "REQUIRED_NOT_VERIFIED" if drift else "NO_TRANSITION_REQUIRED"),
            "behavioral_evidence_sha256": legacy_review["review_evidence_sha256"] if matched else None,
            "test_scope": legacy_review["test_scope"] if matched else None,
            "independent_transition_signature_verified": False,
            "review_only": True, "authorizing": False, "release_approved": False,
            "baseline_changed": False,
        }
        packet["component_evidence_sha256"] = digest(canonical(packet))
        packets.append(packet)
    body = {
        "contract": "mad4b.guard-unified-evidence-inventory.v1",
        "guard_proposal_sha256": p["proposal_sha256"],
        "protected_component_count": len(packets),
        "protected_file_count": len(rows),
        "changed_component_count": sum(bool(x["changed_rows"]) for x in packets),
        "changed_component_evidence_matched_count": sum(x["behavioral_review_state"]=="LEGACY_BOUND_EVIDENCE_MATCHED" for x in packets),
        "changed_component_evidence_pending_count": sum(x["behavioral_review_state"]=="REQUIRED_NOT_VERIFIED" for x in packets),
        "components": packets, "review_only": True, "authorizing": False,
        "release_approved": False, "mutation_performed": False,
    }
    body["inventory_evidence_sha256"] = digest(canonical(body))
    return body

def lifecycle_state(p, evidence, catalog, head, selected):
    # Deliberately never interprets catalog registration as a signed transition.
    out = {"contract":LIFECYCLE, "guard_state":p.get("original_guard_state"),
           "proposal_sha256":p.get("proposal_sha256"), "current_head":head,
           "selected_head":selected, "development_head_matches_selected":head==selected,
           "review_evidence":evidence, "review_only":True, "authorizing":False,
           "baseline_changed":False,"release_approved":False,"mutation_performed":False,
           "transition_signature_verified":False,"deployment_allowed_by_review":False,
           "proposed_operation":PROPOSED_OPERATION}
    valid = (isinstance(catalog,dict)
             and catalog.get("contract")=="mad4b.remote-owner-intent-catalog.v1"
             and catalog.get("authorization_conferred") is False
             and isinstance(catalog.get("operations"),list))
    rows = [x for x in catalog["operations"] if isinstance(x,dict)
            and x.get("operation")==PROPOSED_OPERATION] if valid else []
    out["original_catalog_observed"]=valid
    out["transition_operation_advertised"]=len(rows)==1
    out["original_catalog_operation_count"]=len(catalog["operations"]) if valid else None
    out["owner_identity_state"]=catalog.get("owner_identity_state") if valid else None
    if p.get("state")=="NO_BASELINE_CHANGE":
        state="NO_TRANSITION_REQUIRED"
    elif p.get("state")!="PENDING_INDEPENDENT_BASELINE_REVIEW":
        state="BLOCKED_GUARD_OBSERVATION"
    elif evidence.get("state")!="MATCHED_REVIEW_EVIDENCE":
        state="BLOCKED_REVIEW_EVIDENCE"
    elif not valid:
        state="BLOCKED_ORIGINAL_CATALOG_UNAVAILABLE"
    elif len(rows)!=1:
        state="BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED"
    else:
        state="AWAITING_INDEPENDENT_SIGNED_TRANSITION"
    out["state"]=state
    out["next_action"]={
        "NO_TRANSITION_REQUIRED":"CONTINUE_EXISTING_RELEASE_GATES",
        "BLOCKED_GUARD_OBSERVATION":"REVIEW_ORIGINAL_GUARD_FAILURES",
        "BLOCKED_REVIEW_EVIDENCE":"REFRESH_EXACT_COMPONENT_EVIDENCE",
        "BLOCKED_ORIGINAL_CATALOG_UNAVAILABLE":"CHECK_ORIGINAL_CATALOG",
        "BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED":"ORIGINAL_AUTHORITY_OPERATION_REVIEW",
        "AWAITING_INDEPENDENT_SIGNED_TRANSITION":"ORIGINAL_INDEPENDENT_TRANSITION_REVIEW",
    }[state]
    out["review_matches_selected_head"]=evidence.get("reviewed_development_head")==selected
    return out

def lifecycle_observe(p, head, selected):
    evidence={"state":"NOT_REQUIRED"}
    if p.get("state")=="PENDING_INDEPENDENT_BASELINE_REVIEW":
        try:
            raw=trusted_control(MANIFEST)
            need(digest(raw)==p["prior_manifest_sha256"],"manifest_changed")
            e=json.loads(trusted_control(REVIEW_ROOT/"bound-transition-evidence.json"))
            evidence=evidence_match(p,e,json.loads(raw),read,
                                    trusted_control(REVIEW_ROOT/"test-offline.php"))
            need(observe()==p,"guard_observation_generation_changed")
        except (ValueError,OSError,KeyError,TypeError,AttributeError,subprocess.SubprocessError):
            evidence={"state":"REVIEW_EVIDENCE_UNVERIFIED_OR_STALE"}
    try:
        catalog=original_catalog()
    except (ValueError,OSError,KeyError,TypeError,subprocess.SubprocessError):
        catalog=None
    result=lifecycle_state(p,evidence,catalog,head,selected)
    # A single contract covers all components, including those with no drift.
    # Missing or changed evidence remains visible instead of being inferred.
    try:
        raw=trusted_control(MANIFEST)
        need(digest(raw)==p["prior_manifest_sha256"],"manifest_changed")
        unified=component_evidence_inventory(p,json.loads(raw),read,evidence)
        need(observe()==p,"guard_observation_generation_changed")
        result["unified_component_evidence"]=unified
    except (ValueError,OSError,KeyError,TypeError,AttributeError,subprocess.SubprocessError):
        result["unified_component_evidence"]={"state":"UNIFIED_EVIDENCE_UNAVAILABLE",
            "review_only":True,"authorizing":False,"release_approved":False}
    return result

if __name__ == "__main__":
    print(json.dumps(safe_observe(), indent=2, sort_keys=True))
