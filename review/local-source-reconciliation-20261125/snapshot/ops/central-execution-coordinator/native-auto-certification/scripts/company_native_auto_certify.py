#!/usr/bin/env python3
"""Reconcile original Native write approvals automatically, without new authority.

Original 305 issues signed jobs and original 313 independently certifies.
This task discovers new original 313 evidence and triggers existing Reconcile.
It NEVER forges a signed 312/313 receipt or issues WordPress commands.
"""
from __future__ import annotations
import argparse,datetime as dt,fcntl,json,os,re,stat,subprocess,sys,tempfile,time
from contextlib import contextmanager,nullcontext
from pathlib import Path
PROJECT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(PROJECT/"src"))
sys.path.insert(0,str(PROJECT/"scripts"))
from reconcile.native_auto_certification import project
import check_company_native_write_bridge as original_bridge

REPORT=Path("/opt/mad4b-company-provisioning/reports/company-native-auto-certification-current.json")
MARKER=Path("/var/lib/mad4b-company-native-auto-cert/last-reconciled.json")
RECONCILE_UNIT="mad4b-company-native-contract-reconcile.service"
JOB_OBSERVER=(PROJECT/"scripts/php/observe_original_native_domain_jobs.php.inc")

def atomic_save(path, data):
    path.parent.mkdir(parents=True,exist_ok=True)
    fd,tmp=tempfile.mkstemp(prefix=".company-native-cert-",dir=path.parent)
    try:
        with os.fdopen(fd,"w") as out:
            os.fchmod(out.fileno(),0o600)
            json.dump(data,out,indent=2,sort_keys=True,ensure_ascii=False)
            out.write("\n");out.flush();os.fsync(out.fileno())
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)

def observe_jobs(company:str,environment:str):
    from central_wpcli_runtime import central_wp
    if (not re.fullmatch(r"[a-z][a-z0-9-]{2,47}",company)
        or environment not in ("production","staging")):
        raise RuntimeError("ORIGINAL_DOMAIN_TARGET_NAME_INVALID")
    # Fixed PHP source read only: no user-supplied command or API call.
    if JOB_OBSERVER.is_symlink() or not JOB_OBSERVER.is_file():
        raise RuntimeError("FIRST_PARTY_DOMAIN_JOB_OBSERVER_NOT_FOUND")
    source=JOB_OBSERVER.read_text()
    base=central_wp()
    # The native central selector returns the already enrolled Docker ID.
    cmd=base[:4]+["-e","MAD4B_NATIVE_AUTOCERT_COMPANY="+company,
                   "-e","MAD4B_NATIVE_AUTOCERT_ENV="+environment]+base[4:]
    p=subprocess.run(cmd+["eval",source],capture_output=True,text=True,
                     timeout=80,check=False)
    if p.returncode:
        raise RuntimeError("ORIGINAL_CENTRAL_SIGNED_DOMAIN_JOB_SCAN_DENIED")
    try:
        data=json.loads(p.stdout.strip().splitlines()[-1])
    except (ValueError,IndexError) as exc:
        raise RuntimeError("ORIGINAL_DOMAIN_JOB_SCAN_JSON_INVALID") from exc
    if (data.get("contract")!="mad4b.original-native-domain-job-observer.v1"
        or data.get("company")!=company
        or data.get("environment")!=environment
        or not isinstance(data.get("jobs"),dict)):
        raise RuntimeError("ORIGINAL_DOMAIN_JOB_SCAN_CONTRACT_INVALID")
    return data


CENTRAL_LOCK=Path('/run/lock/mad4b-central-wpcli-site.lock')
RECONCILE_REPORT=REPORT.parent/'company-native-contract-reconciliation-current.json'
class ObservationDeferred(RuntimeError):pass

def admit_optional():
    for args in (['/usr/bin/python3','/usr/local/libexec/mad4b-optional-work-admission.py'],
                 ['/usr/bin/python3','/opt/mad4b-company-provisioning/bin/wpcli-signed-priority.py','optional-admit']):
        try:r=subprocess.run(args,capture_output=True,text=True,timeout=20,check=False)
        except (OSError,subprocess.TimeoutExpired) as exc:raise ObservationDeferred('OPTIONAL_ADMISSION_UNAVAILABLE') from exc
        if r.returncode:raise ObservationDeferred('OPTIONAL_RESOURCE_OR_SIGNED_PRIORITY_DEFERRED')

@contextmanager
def admitted_observation(wait=55):
    admit_optional()
    fd=os.open(CENTRAL_LOCK,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW,0o600)
    try:
        st=os.fstat(fd)
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077:raise RuntimeError('ORIGINAL_CENTRAL_LOCK_UNTRUSTED')
        deadline=time.monotonic()+wait
        while True:
            try:fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB);break
            except BlockingIOError:
                if time.monotonic()>=deadline:raise ObservationDeferred('CENTRAL_WPCLI_SLOT_BUSY')
                time.sleep(0.3)
        admit_optional() # Recheck after acquisition, before any WordPress read.
        yield
    finally:os.close(fd)

def reconcile_readback(started):
    # A systemd condition skip or scheduler deferral may return zero.
    # Only a new exact original reconciliation report acknowledges the event.
    try:
        fd=os.open(RECONCILE_REPORT,os.O_RDONLY|os.O_NOFOLLOW)
        with os.fdopen(fd,'r') as f:
            st=os.fstat(f.fileno())
            if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or st.st_size>4*1024*1024:return False
            d=json.load(f)
        stamp=dt.datetime.fromisoformat(d['generated_utc']).timestamp()
        return (started<=stamp<=time.time()+5 and d.get('contract')=='mad4b.company-native-contract-auto-reconcile.v1'
                and d.get('status')=='ORIGINAL_SOURCE_POLICY_ACTIVE'
                and all(d.get(k) is False for k in ('native_jobs_dispatched','deployed_code_mutated','site_or_company_mutated','grants_or_transports_created')))
    except (OSError,ValueError,TypeError,KeyError):return False

def run(*,trigger_reconcile=True,read_bridge=original_bridge.run,observation_context=nullcontext,confirm_reconcile=None):
    if os.geteuid()!=0:
        raise RuntimeError("ORIGINAL_ROOT_AUTOMATION_REQUIRED")
    with observation_context():
        raw=read_bridge()
        if raw.get("contract")!="mad4b.company-native-original-provider-bridge-observation.v1":
            raise RuntimeError("ORIGINAL_BRIDGE_CONTRACT_INVALID")
        result={
            "contract":"mad4b.company-native-auto-certification-fleet.v1",
            "observed_utc":dt.datetime.now(dt.timezone.utc).isoformat(),
            "target_count":0,"targets":{},"accepted_scopes":[],
            "newly_certified_scopes":[],"reconcile_triggered":False,
            "original_executor_reused":True,
            "new_grants_created":False,"new_305_jobs_issued":False,
            "self_signed_312_or_313":False,"production_mutated":False
        }
        for key,data in sorted(raw.get("targets",{}).items()):
            job_readback=observe_jobs(data["company"],data["environment"])
            if (job_readback.get("site_uuid")!=data["site_uuid"]
               or job_readback.get("canonical_origin")!=data["canonical_origin"]):
                raise RuntimeError("ORIGINAL_DOMAIN_JOBS_COMPANY_SITE_DRIFT")
            projection=project(target_key=key,bridge=data,
                               operation_jobs=job_readback["jobs"],
                               observed_epoch=int(time.time()))
            result["targets"][key]=projection
            result["target_count"]+=1
            result["accepted_scopes"].extend(
                key+":"+intent for intent in projection["certified_intents"])
        old={}
        try:
            if MARKER.is_symlink():raise RuntimeError("CERTIFICATION_MARKER_SYMLINK_REJECTED")
            old=json.loads(MARKER.read_text())
        except FileNotFoundError:pass
        if not isinstance(old,dict):raise RuntimeError("CERTIFICATION_MARKER_INVALID")
        # A scope can receive multiple distinct signed Original 313 receipts;
        # never deduplicate by intent name alone or reuse a stale certificate.
        now={}
        for target_key,row in result["targets"].items():
            for intent,status in row["operations"].items():
                if not status["signed_original_313_write_verified"]:
                    continue
                proof=status.get("original_313_receipt_sha256")
                if not isinstance(proof,str) or not re.fullmatch(r"[a-f0-9]{64}",proof):
                    raise RuntimeError("ORIGINAL_INDEPENDENT_313_DIGEST_REQUIRED")
                now[target_key+":"+intent]=proof
        previous=old.get("receipt_sha256_by_scope",{})
        if not isinstance(previous,dict):
            raise RuntimeError("PREVIOUS_RECEIPT_INDEX_INVALID")
        newly=sorted(k for k,digest in now.items() if previous.get(k)!=digest)
        result["newly_certified_scopes"]=newly
        result["accepted_receipts_sha256_by_scope"]=now
        atomic_save(REPORT,result)
    if trigger_reconcile and newly:
        try:
            started=time.time()
            action=subprocess.run(
                ["/usr/bin/systemctl","start",RECONCILE_UNIT],
                capture_output=True,text=True,timeout=220,check=False)
            if action.returncode==0 and (confirm_reconcile is None or confirm_reconcile(started)):
                result["reconcile_triggered"]=True
                atomic_save(MARKER,{
                    "contract":"mad4b.company-native-auto-certification-progress.v1",
                    # Keep previously reconciled exact receipt identities for
                    # temporarily unobserved scopes. This is dedup history,
                    # NOT a current acceptance/authorization projection.
                    "last_accepted":sorted(now),
                    "receipt_sha256_by_scope":{**previous,**now},
                    "reconciled_epoch":int(time.time())})
            else:
                result["reconcile_state"]="EXISTING_NATIVE_RECONCILE_NOT_ACCEPTED"
        except (OSError,subprocess.TimeoutExpired):
            result["reconcile_state"]="EXISTING_NATIVE_RECONCILE_TIMEOUT"
    atomic_save(REPORT,result)
    return result

if __name__=="__main__":
    ap=argparse.ArgumentParser()
    ap.add_argument("--no-reconcile",action="store_true")
    ap.add_argument("--scheduled",action="store_true",help="Hold the shared WPCLI slot only for observation")
    ap.add_argument('--scheduled-parity',action='store_true',help='Run existing read-only parity check inside the same admission slot')
    args=ap.parse_args()
    try:
        if args.scheduled_parity:
            with admitted_observation(wait=5):
                check=subprocess.run([sys.executable,str(PROJECT/'scripts/check_dynamic313_registry_parity.py')],check=False,timeout=80)
            sys.exit(check.returncode)
        x=run(trigger_reconcile=not args.no_reconcile,observation_context=admitted_observation if args.scheduled else nullcontext,confirm_reconcile=reconcile_readback)
        print(json.dumps({"state":"AUTO_CERTIFICATION_OBSERVED",
          "target_count":x["target_count"],
          "states":{k:{s:v["state"] for s,v in r["operations"].items()}
                    for k,r in x["targets"].items()},
          "newly_certified_scopes":x["newly_certified_scopes"],
          "reconcile_triggered":x["reconcile_triggered"],
          "new_grants_created":False,"production_mutated":False,
          "report":str(REPORT)},sort_keys=True))
    except ObservationDeferred as e:
        print(json.dumps({'state':'AUTO_CERTIFICATION_DEFERRED','reason':str(e),'new_grants_created':False,'production_mutated':False}))
        sys.exit(0)
    except (RuntimeError,ValueError,TypeError,OSError,subprocess.TimeoutExpired) as e:
        msg=str(e)
        if not re.fullmatch(r"[A-Z][A-Z0-9_]{4,95}",msg):
            msg="ORIGINAL_NATIVE_AUTOCERT_READBACK_NOT_VERIFIED"
        print(json.dumps({"state":"AUTO_CERTIFICATION_HELD",
          "reason":msg,"new_grants_created":False,
          "production_mutated":False}))
        sys.exit(2)
