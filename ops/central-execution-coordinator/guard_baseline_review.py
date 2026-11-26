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

ORIGINAL_GUARD_UNIT=Path('/etc/systemd/system/mad4b-original-328-source-release.service')
ORIGINAL_GUARD_ROOT=Path('/opt/mad4b-company-provisioning/spec-kit/company-reconcile-orchestrator/scripts')
ORIGINAL_GUARD_REPORT=Path('/opt/mad4b-company-provisioning/reports/original-source-guard-matrix-current.json')
ORIGINAL_SOURCE_REVIEW=Path(__file__).resolve().parents[2]/'review/original-execution-source-20261124'
ORIGINAL_TRANSITION_CONTRACT='mad4b.original-source-guard-transition-review.v1'

def original_guard_declaration(path,raw):
    """Read supported literal declarations without importing guard scripts."""
    import ast
    tree=ast.parse(raw)
    values={}
    for node in tree.body:
        if not isinstance(node,ast.Assign) or len(node.targets)!=1:continue
        target=node.targets[0]
        key=target.id if isinstance(target,ast.Name) else (
            target.attr if isinstance(target,ast.Attribute) and isinstance(target.value,ast.Name)
            and target.value.id=='guard' else None)
        if key not in ('CORE','VETTED','EXPECTED_NEW'):continue
        need(key not in values,'duplicate_original_guard_declaration')
        v=node.value
        if key=='EXPECTED_NEW':
            need(isinstance(v,ast.Constant) and isinstance(v.value,str) and HEX.fullmatch(v.value),'invalid_original_guard_pin')
            values[key]=v.value
        else:
            if isinstance(v,ast.Call) and isinstance(v.func,ast.Name) and v.func.id=='Path' and len(v.args)==1 and not v.keywords:
                val=ast.literal_eval(v.args[0])
                need(isinstance(val,str),'invalid_original_guard_path')
                values[key]=Path(val)
            elif isinstance(v,ast.BinOp) and isinstance(v.op,ast.Div) and ast.unparse(v.left)=='Path(__file__).resolve().parents[1]':
                val=ast.literal_eval(v.right)
                need(isinstance(val,str) and not Path(val).is_absolute() and '..' not in Path(val).parts,'invalid_original_guard_relative_path')
                values[key]=path.parent.parent/val
            else:raise ValueError('unsupported_original_guard_path')
    need(set(values)=={'CORE','VETTED','EXPECTED_NEW'},'original_guard_declaration_incomplete')
    need(all(values[k].is_absolute() for k in ('CORE','VETTED')),'invalid_original_guard_absolute_path')
    return values

def original_guard_review_rows(matrix, declarations, archived):
    """Join independent observations and archived byte matches, never approvals."""
    need(matrix.get('contract')=='mad4b.original-guard-source-matrix.v1'
         and matrix.get('read_only') is True and matrix.get('source_release_apply_executed_by_observer') is False
         and matrix.get('no_grants_issued') is True and matrix.get('no_jobs_created') is True
         and matrix.get('wordpress_content_mutated') is False,'original_guard_matrix_invalid')
    rows=matrix['guards']
    need(isinstance(rows,list) and 0<len(rows)<=24 and len(rows)==matrix.get('guard_count')==len(declarations),
         'original_guard_count_mismatch')
    need([x['guard'] for x in rows]==[x['guard'] for x in declarations]
         and len(set(x['guard'] for x in rows))==len(rows),'original_guard_order_mismatch')
    out=[]
    for row,d in zip(rows,declarations):
        need(row.get('safe_observe_only') is True and row['state'] in ('PASS_ALREADY_CURRENT','DEFER','KNOWN_REGRESSION_REPAIR_AVAILABLE'),
             'original_guard_observation_invalid')
        need(all(isinstance(d.get(k),str) and HEX.fullmatch(d[k]) for k in ('guard_sha256','pinned_sha256','vetted_sha256','observed_sha256')),
             'original_guard_digest_invalid')
        need(d['pinned_sha256']==d['vetted_sha256'],'original_guard_vetted_pin_changed')
        same=d['pinned_sha256']==d['observed_sha256']
        need(same==(row['state']=='PASS_ALREADY_CURRENT'),'original_guard_verdict_bytes_mismatch')
        matches=[a for a in archived if a['live_sha256']==d['observed_sha256'] and a['pinned_sha256']==d['pinned_sha256']]
        need(len(matches)<=1,'ambiguous_original_guard_archive')
        matched=bool(matches)
        out.append({**d,'original_guard_state':row['state'],'original_guard_reason':row.get('reason'),
            'archive_byte_match':matched,'review_state':'PINNED_CURRENT_OBSERVED' if same else
            ('EXACT_ARCHIVE_MATCH_NEEDS_INDEPENDENT_TRANSITION' if matched else 'UNVERIFIED_SOURCE_REVIEW_REQUIRED'),
            'independent_transition_signature_verified':False,'release_approved':False,'authorizing':False})
    return out

def original_guard_transition_observe():
    """Read all effective main-unit guards; no apply, signing or pin update."""
    unit=trusted_control(ORIGINAL_GUARD_UNIT)
    # Bind effective drop-ins. Non-ExecStart settings do not replace the guard set.
    def dropin_observations():
        raw=subprocess.run(['systemctl','show',ORIGINAL_GUARD_UNIT.name,'-p','DropInPaths','--value'],
                           capture_output=True,text=True,timeout=10,check=True).stdout
        result=[]
        for name in raw.split():
            path=Path(name)
            data=trusted_control(path)
            need(not any(line.strip().startswith('ExecStart=') for line in data.decode().splitlines()),
                 'original_guard_execstart_override_requires_review')
            result.append({'path':name,'sha256':digest(data)})
        return result
    dropins=dropin_observations()
    paths=[]
    for line in unit.decode().splitlines():
        if not line.startswith('ExecStart='):continue
        m=re.fullmatch(r'ExecStart=/usr/bin/python3 (.+/guard_original_[a-z0-9_]+\.py) --apply',line)
        need(m is not None,'original_guard_unit_unknown_form')
        path=Path(m.group(1))
        need(path.parent==ORIGINAL_GUARD_ROOT,'original_guard_outside_root')
        paths.append(path)
    need(0<len(paths)<=24 and len(set(paths))==len(paths),'original_guard_unit_invalid')
    # Verify systemd's effective command paths as well as the stored main unit.
    effective=subprocess.run(['systemctl','show',ORIGINAL_GUARD_UNIT.name,'-p','ExecStart','--value'],
                            capture_output=True,text=True,timeout=10,check=True).stdout
    need(re.findall(r'argv\[\]=/usr/bin/python3 ([^ ;]+) --apply',effective)==[str(p) for p in paths],
         'original_guard_effective_unit_mismatch')
    raw_matrix=trusted_control(ORIGINAL_GUARD_REPORT)
    matrix=json.loads(raw_matrix)
    def declarations():
        result=[]
        for path in paths:
            raw=trusted_control(path);d=original_guard_declaration(path,raw)
            result.append({'guard':path.name,'guard_sha256':digest(raw),'pinned_sha256':d['EXPECTED_NEW'],
                           'vetted_sha256':digest(trusted_control(d['VETTED'])),'observed_sha256':digest(read(d['CORE']))})
        return result
    observed=declarations()
    archive_raw=trusted_control(ORIGINAL_SOURCE_REVIEW/'MANIFEST.json')
    manifest=json.loads(archive_raw)
    need(manifest.get('contract')=='mad4b.original-source-reconciliation-review.v1'
         and manifest.get('review_only') is True and manifest.get('release_authorized') is False
         and manifest.get('source_guard_modified') is False,'original_review_archive_invalid')
    archived=[]; archive_files=[]
    root=ORIGINAL_SOURCE_REVIEW.parents[1]
    for row in manifest['observed_sources']:
        need(row.get('native_guard_approval') is False,'original_review_archive_authority_invalid')
        for key in ('live','pinned'):
            path=root/row[key+'_review_path']
            need(path.is_relative_to(ORIGINAL_SOURCE_REVIEW) and digest(trusted_control(path))==row[key+'_sha256'],
                 'original_review_archive_changed')
            archive_files.append((path,row[key+'_sha256']))
        archived.append(row)
    rows=original_guard_review_rows(matrix,observed,archived)
    try:catalog=original_catalog()
    except (ValueError,OSError,TypeError,KeyError,subprocess.SubprocessError):catalog=None
    valid=isinstance(catalog,dict) and catalog.get('contract')=='mad4b.remote-owner-intent-catalog.v1' and catalog.get('authorization_conferred') is False and isinstance(catalog.get('operations'),list)
    advertised=valid and sum(isinstance(x,dict) and x.get('operation')==PROPOSED_OPERATION for x in catalog['operations'])==1
    need(observed==declarations() and raw_matrix==trusted_control(ORIGINAL_GUARD_REPORT)
         and unit==trusted_control(ORIGINAL_GUARD_UNIT) and dropins==dropin_observations()
         and archive_raw==trusted_control(ORIGINAL_SOURCE_REVIEW/'MANIFEST.json')
         and all(digest(trusted_control(path))==sha for path,sha in archive_files),
         'original_guard_review_generation_changed')
    body={'contract':ORIGINAL_TRANSITION_CONTRACT,'unit_sha256':digest(unit),'guard_matrix_sha256':digest(raw_matrix),
          'archive_manifest_sha256':digest(archive_raw),'dropins':dropins,'guards':rows,'guard_count':len(rows),
          'archive_match_count':sum(r['archive_byte_match'] for r in rows),
          'original_catalog_observed':valid,'original_catalog_sha256':digest(canonical(catalog)) if valid else None,
          'transition_operation_advertised':advertised,
          'state':'NO_TRANSITION_REQUIRED' if all(r['original_guard_state']=='PASS_ALREADY_CURRENT' for r in rows) else
          'AWAITING_INDEPENDENT_TRANSITION_REVIEW' if advertised else
          'BLOCKED_TRANSITION_OPERATION_NOT_ADVERTISED' if valid else 'BLOCKED_ORIGINAL_CATALOG_UNAVAILABLE',
          'independent_transition_signature_verified':False,'review_only':True,'authorizing':False,
          'baseline_changed':False,'release_approved':False,'mutation_performed':False}
    return {**body,'review_sha256':digest(canonical(body))}

if __name__ == "__main__":
    print(json.dumps(safe_observe(), indent=2, sort_keys=True))
