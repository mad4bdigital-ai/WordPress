"""Select affected policy checks for independent reinspection."""
from graphlib import TopologicalSorter


def schedule(checks, dependencies, fingerprints, previous=None):
    names = [row['check'] for row in checks]
    known = set(names)
    if len(names) != len(known) or set(dependencies) - known:
        raise ValueError('INVALID_CHECK_REGISTRY')
    graph = {}
    for name in names:
        parents = dependencies.get(name, [])
        if not isinstance(parents, list) or set(parents) - known:
            raise ValueError('UNKNOWN_CHECK_DEPENDENCY')
        graph[name] = parents
    order = list(TopologicalSorter(graph).static_order())
    changed = set()
    for name in order:
        fingerprint = fingerprints.get(name)
        if previous is None or previous.get(name) != fingerprint:
            changed.add(name)
        if changed.intersection(graph[name]):
            changed.add(name)
    return [name for name in order if name in changed]


def native_dependency_closure(source, target, requested):
    """Order native-owner comparison tasks, not mutations.

    Inputs use semantic resource identities supplied by native collectors.
    Numeric IDs or a static PHP token alone are not an identity proof.
    """
    import re
    from graphlib import CycleError
    def index(rows):
        result = {}
        for row in rows:
            key = row.get("identity")
            if not isinstance(key,str) or not key or key in result:
                raise ValueError("NATIVE_RESOURCE_IDENTITY_INVALID")
            if not isinstance(row.get("owner"),str) or not row["owner"]:
                raise ValueError("NATIVE_OWNER_REQUIRED")
            if not isinstance(row.get("dependencies"),list) or any(not isinstance(x,str) for x in row["dependencies"]):
                raise ValueError("NATIVE_DEPENDENCIES_REQUIRED")
            if len(set(row["dependencies"])) != len(row["dependencies"]):
                raise ValueError("DUPLICATE_NATIVE_DEPENDENCY")
            if row.get("policy") not in ("native_projection","local_only","reference_only"):
                raise ValueError("NATIVE_POLICY_REQUIRED")
            if row.get("fingerprint") is not None and not re.fullmatch("[a-f0-9]{64}",row["fingerprint"]):
                raise ValueError("NATIVE_FINGERPRINT_INVALID")
            result[key]=row
        return result
    left,right=index(source),index(target)
    if not requested or len(set(requested))!=len(requested) or not set(requested)<=set(left):
        raise ValueError("REQUESTED_NATIVE_RESOURCE_INVALID")
    selected=set()
    pending=list(requested)
    while pending:
        key=pending.pop()
        if key in selected:continue
        selected.add(key)
        if key in left:pending.extend(left[key]["dependencies"])
    graph={k:sorted(left[k]["dependencies"]) if k in left else [] for k in sorted(selected)}
    try:order=list(TopologicalSorter(graph).static_order())
    except CycleError as exc:raise ValueError("NATIVE_DEPENDENCY_CYCLE") from exc
    results={}
    for key in order:
        a,b=left.get(key),right.get(key)
        parents=graph[key]
        if not a:state="SOURCE_DEPENDENCY_UNRESOLVED"
        elif any(results[x]["state"] not in ("VERIFIED_EQUAL","NATIVE_OWNER_REVIEW_REQUIRED","WAIT_FOR_DEPENDENCY_READBACK") for x in parents):
            state="BLOCKED_BY_DEPENDENCY"
        elif not b:state="TARGET_IDENTITY_UNRESOLVED"
        elif a["owner"]!=b["owner"] or a["policy"]!=b["policy"] or sorted(a["dependencies"])!=sorted(b["dependencies"]):
            state="NATIVE_CONTRACT_DRIFT"
        elif not a.get("fingerprint") or not b.get("fingerprint"):
            state="FINGERPRINT_UNRESOLVED"
        elif any(results[x]["state"]!="VERIFIED_EQUAL" for x in parents):
            state="WAIT_FOR_DEPENDENCY_READBACK"
        elif a["fingerprint"]==b["fingerprint"]:
            state="VERIFIED_EQUAL"
        elif a["policy"]!="native_projection":
            state="LOCAL_OR_REFERENCE_POLICY_REVIEW"
        else:state="NATIVE_OWNER_REVIEW_REQUIRED"
        results[key]={"identity":key,"owner":a["owner"] if a else None,
                      "dependencies":parents,"state":state,
                      "independent_readback_required":state!="VERIFIED_EQUAL",
                      "write_admitted":False}
    return {"contract":"mad4b.native-dependency-closure-plan.v1",
            "requested":list(requested),"order":order,"resources":[results[k] for k in order],
            "closure_verified":all(r["state"]=="VERIFIED_EQUAL" for r in results.values()),
            "authorizing":False,"mutation_performed":False}


def attach_native_dependency_plan(document, key, bundle):
    """Bind a separately collected, non-authorizing graph to a unified review."""
    from copy import deepcopy
    from compare import digest
    if (document.get("contract")!="mad4b.unified-resource-reconciliation-review.v1"
        or document.get("authorizing") is not False or document.get("mutation_performed") is not False
        or document.get("read_only") is not True):
        raise ValueError("UNIFIED_REVIEW_REQUIRED")
    body=dict(document);receipt=body.pop("review_sha256",None)
    if receipt!=digest(body):raise ValueError("UNIFIED_REVIEW_DIGEST_MISMATCH")
    if key not in body["environments"]:raise ValueError("UNKNOWN_TARGET")
    row=body["environments"][key]
    if (bundle.get("contract")!="mad4b.native-dependency-observation.v1"
        or bundle.get("source_commit")!=body["source_commit"]
        or bundle.get("source_identity")!=body["source_identity"]
        or bundle.get("target_identity")!=row["target"]
        or row["target"]==body["source_identity"]
        or bundle.get("read_only") is not True or bundle.get("authorizing") is not False
        or bundle.get("mutation_performed") is not False):
        raise ValueError("NATIVE_DEPENDENCY_OBSERVATION_SCOPE_MISMATCH")
    if "native_dependency_plan" in row:raise ValueError("DEPENDENCY_PLAN_ALREADY_ATTACHED")
    out=deepcopy(body)
    plan=native_dependency_closure(bundle["source_resources"],bundle["target_resources"],bundle["requested"])
    plan["observation_sha256"]=digest(bundle)
    plan["source_commit"]=body["source_commit"]
    plan["fresh_live_observation_proven"]=False
    out["environments"][key]["native_dependency_plan"]=plan
    return {**out,"review_sha256":digest(out)}
