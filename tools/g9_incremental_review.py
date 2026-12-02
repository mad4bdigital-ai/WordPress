"""Automatic exact G9 drift review. Never changes historical evidence or admission."""
import collections
import hashlib
import json
from pathlib import Path
import re
import subprocess

BASE="wp-content/plugins/mad4b-site-control-plane"
DELIVERY="specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/g9-delivery.json"
WORKFLOW=".github/workflows/feature-007-spec-ci.yml"
MAX_HISTORY=128

def git(repo,*args):
    return subprocess.check_output(["git","-C",str(repo),*args],stderr=subprocess.DEVNULL,timeout=15)

def sha(raw):
    return hashlib.sha256(raw).hexdigest()

def blob(repo,commit,path,cache=None):
    raw=git(repo,"ls-tree","-z",commit,"--",path)
    match=re.fullmatch(rb"100(?:644|755) blob ([a-f0-9]{40})\t([^\x00]+)\x00",raw)
    if not match or match[2].decode()!=path:
        raise ValueError("G9_EXACT_BLOB_REQUIRED")
    oid=match[1].decode()
    if cache is not None and oid in cache:return cache[oid],oid
    data=git(repo,"cat-file","blob",oid)
    if not 20<len(data)<=2_000_000:
        raise ValueError("G9_BLOB_SIZE_INVALID")
    if hashlib.sha1(b"blob "+str(len(data)).encode()+b"\x00"+data).hexdigest()!=match[1].decode():
        raise ValueError("G9_BLOB_IDENTITY_MISMATCH")
    if cache is not None and len(cache)<MAX_HISTORY:cache[oid]=data
    return data,oid

def history_candidates(repo,commit,path,*,full=True):
    """Index reachable path versions, including discarded merge-side versions."""
    mode=("--full-history","-m") if full else ()
    raw=git(repo,"log",*mode,"--root","--format=%H",
            "--raw","--no-abbrev","--no-renames","--no-color",commit,"--",path)
    current=None
    candidates={}
    for line in raw.splitlines():
        if re.fullmatch(rb"[a-f0-9]{40}",line):
            current=line.decode()
        elif line.startswith(b":") and current is not None:
            match=re.fullmatch(rb":[0-7]{6} (100(?:644|755)) [a-f0-9]{40} ([a-f0-9]{40}) [AMT]\t([^\x00]+)",line)
            if match and match[3].decode()==path:
                candidates.setdefault(match[2].decode(),current)
    return candidates

class HistoricalObjectsUnavailable(RuntimeError):
    """Reachable history references objects not available locally."""

def candidate_sizes(repo,candidates,history_cache=None):
    """Reuse local object metadata without fetching every historical blob."""
    if not candidates:return {}
    history_cache={} if history_cache is None else history_cache
    key=("local-object-sizes",str(repo))
    if key not in history_cache:
        raw=git(repo,"cat-file","--batch-all-objects","--unordered",
                "--batch-check=%(objectname) %(objecttype) %(objectsize)")
        index={}
        for line in raw.splitlines():
            match=re.fullmatch(rb"([a-f0-9]{40}) blob ([0-9]+)",line)
            if match:index[match[1].decode()]=int(match[2])
        history_cache[key]=index
    index=history_cache[key]
    return {oid:index[oid] for oid in candidates if oid in index}

def baseline(repo,commit,path,record,cache,history_cache=None):
    # Try inexpensive simplified history, then reachable merge-side history.
    # Neither discovery mode admits a source without exact commit/path, mode,
    # object identity, archived byte count and SHA256 verification.
    size=record["bytes"]
    if type(size) is not int or not 20<size<=2_000_000:return None,None
    history_cache={} if history_cache is None else history_cache
    seen=set()
    missing_objects=set()
    for full in (False,True):
        key=(str(repo),commit,path,full)
        if key not in history_cache:
            candidates=history_candidates(repo,commit,path,full=full)
            sizes=candidate_sizes(repo,candidates,history_cache)
            history_cache[key]=(candidates,sizes)
        candidates,sizes=history_cache[key]
        missing_objects.update(set(candidates)-set(sizes))
        for oid,ancestor in candidates.items():
            if oid in seen or sizes.get(oid)!=size:continue
            seen.add(oid)
            try:
                old,observed_oid=blob(repo,ancestor,path,cache)
            except (ValueError,subprocess.CalledProcessError):
                continue
            if observed_oid==oid and (sha(old),len(old))==(record["sha256"],size):
                return ancestor,old
    if missing_objects:raise HistoricalObjectsUnavailable("Reachable blob metadata is not locally available")
    return None,None

def workflow_delta(before,after,tests):
    """Recognize only exact additive lint/test pairs; never admit a successor."""
    import difflib
    changes=list(difflib.SequenceMatcher(None,before.splitlines(),after.splitlines(),autojunk=False).get_opcodes())
    old=before.splitlines();new=after.splitlines();selected=[]
    for tag,i,j,k,l in changes:
        if tag=="equal":continue
        if tag!="insert":return "WORKFLOW_CONTROL_REVIEW_REQUIRED",[]
        lines=new[k:l]
        if len(lines)%2:return "WORKFLOW_CONTROL_REVIEW_REQUIRED",[]
        for offset in range(0,len(lines),2):
            m=re.fullmatch(rb'          php -l "\$PLUGIN/tests/([a-zA-Z0-9_-]+\.php)"',lines[offset])
            if not m or lines[offset+1]!=b'          php "$PLUGIN/tests/'+m[1]+b'"':
                return "WORKFLOW_CONTROL_REVIEW_REQUIRED",[]
            path=BASE+"/tests/"+m[1].decode()
            if path not in tests:return "WORKFLOW_CONTROL_REVIEW_REQUIRED",[]
            selected.append(path)
    return ("ADDITIVE_TEST_COMMANDS_REVIEW_REQUIRED",sorted(set(selected))) if selected else ("WORKFLOW_CONTROL_REVIEW_REQUIRED",[])

def review(repo,commit,*,family="g9",cache=None,history_cache=None):
    if not re.fullmatch("[a-f0-9]{40}",commit) or git(repo,"cat-file","-t",commit).strip()!=b"commit":
        raise ValueError("EXACT_G9_COMMIT_REQUIRED")
    if family not in ("g6","g8","g9"):
        raise ValueError("HISTORICAL_FAMILY_NOT_SUPPORTED")
    cache={} if cache is None else cache
    history_cache={} if history_cache is None else history_cache
    raw,_=blob(repo,commit,DELIVERY.replace("g9-delivery.json",family+"-delivery.json"),cache)
    doc=json.loads(raw)
    contract="mad4b.feature007-g9-delivery.v1" if family=="g9" else "mad4b.competitive-"+family+"-delivery.v1"
    if doc.get("contract")!=contract or doc.get("authorizing") is not False:
        raise ValueError("HISTORICAL_CONTRACT_REQUIRED")
    if family=="g9":
        records=doc["evidence_integrity"]
        declared=set(doc["code_paths"]+doc["test_paths"]+doc["spec_paths"]+[WORKFLOW,BASE+"/mad4b-site-control-plane.php"])
        test_paths=doc["test_paths"]
    else:
        records=[row for group in ("code_paths","test_paths","spec_paths","workflow_paths") for row in doc[group]]
        declared={r["path"] for r in records}
        test_paths=[r["path"] for r in doc["test_paths"]]
    paths=[x["path"] for x in records]
    if len(paths)>256 or len(set(paths))!=len(paths) or set(paths)!=declared:
        raise ValueError("G9_HISTORICAL_INVENTORY_DRIFT")
    tests=set(git(repo,"ls-tree","-r","--name-only",commit,"--",BASE+"/tests").decode().splitlines())
    g9_tests=sorted(x for x in test_paths if x.endswith((".php",".py")))
    rows=[]
    for record in records:
        path=record["path"]
        if (not re.fullmatch(r"[A-Za-z0-9_./-]+",path) or path.startswith("/") or ".." in Path(path).parts
            or not re.fullmatch("[a-f0-9]{64}",record["sha256"]) or type(record["bytes"]) is not int):
            raise ValueError("G9_HISTORICAL_RECORD_INVALID")
        row={"path":path,"historical_sha256":record["sha256"],"authorizing":False}
        try:
            data,oid=blob(repo,commit,path,cache)
        except (ValueError,OSError,subprocess.SubprocessError):
            rows.append(dict(row,state="SOURCE_UNAVAILABLE",regression_paths=g9_tests));continue
        row.update(current_sha256=sha(data),current_blob=oid)
        if (row["current_sha256"],len(data))==(record["sha256"],record["bytes"]):
            rows.append(dict(row,state="EXACT_MATCH",regression_paths=[]));continue
        try:
            old_commit,old=baseline(repo,commit,path,record,cache,history_cache)
        except (OSError,subprocess.SubprocessError,HistoricalObjectsUnavailable) as exc:
            rows.append(dict(row,state="HISTORICAL_LOOKUP_INCOMPLETE",
                             historical_commit=None,regression_paths=g9_tests,
                             observation_error=type(exc).__name__))
            continue
        state="HISTORICAL_BASELINE_UNAVAILABLE" if old is None else "SOURCE_DELTA_REVIEW_REQUIRED"
        regression=g9_tests
        if path==WORKFLOW and old is not None:
            state,extra=workflow_delta(old,data,tests)
            regression=sorted(set(g9_tests+extra))
        row.update(state=state,historical_commit=old_commit,regression_paths=regression)
        rows.append(row)
    counts=dict(collections.Counter(x["state"] for x in rows))
    result={"contract":"mad4b."+family+"-incremental-source-review.v1","source_commit_sha":commit,
            "historical_evidence_sha256":sha(raw),"counts":counts,"rows":rows,
            "regression_paths":sorted({p for r in rows for p in r["regression_paths"]}),
            "historical_evidence_modified":False,"original_gate_result_changed":False,
            "independent_review_required":any(r["state"]!="EXACT_MATCH" for r in rows),
            "release_certified":False,"authorizing":False}
    return result

def family_review(repo,commit):
    """Share exact Git blob reads across the existing delivery inventories."""
    cache={}
    history_cache={}
    results={}
    for family in ("g6","g8","g9"):
        try:
            results[family]=review(repo,commit,family=family,cache=cache,history_cache=history_cache)
        except (OSError,ValueError,KeyError,TypeError,subprocess.SubprocessError):
            results[family]={"state":"OBSERVATION_UNAVAILABLE","authorizing":False}
    return {"contract":"mad4b.historical-delivery-incremental-review.v1",
            "source_commit_sha":commit,"families":results,
            "distinct_cached_blobs":len(cache),"mandatory_gate_reuse_authorized":False,
            "release_certified":False,"authorizing":False}
