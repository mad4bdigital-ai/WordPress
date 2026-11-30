#!/usr/bin/env python3
"""Company Reconcile adapter for fresh signed 312 and historic original 313.

Never certifies a Job, never performs WP writes, never replaces generic
Lifecycle terminal receipts or old 327 inventory authority. Reads only
the independently scoped, root-owned native 312/313 observation report.
"""
from __future__ import annotations
import datetime as dt
import json
from pathlib import Path
import re
import stat

REPORT=Path("/opt/mad4b-company-provisioning/reports/original312-313-company-lifecycle-current.json")
INTENTS=("content.write","commerce.write","strategy.write","operations.write")
CODE=re.compile(r"^[a-z][a-z0-9-]{2,47}$")
UUID=re.compile(r"^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$")
JOB=re.compile(r"^[a-f0-9]{32}$")
MAX_FRESHNESS=600
EXTERNAL_ENROLLMENT=Path(
    "/opt/mad4b-company-provisioning/reports/company-native-external-enrollment-diagnostics-current.json")
EXTERNAL_MAX_FRESHNESS=3600
EXTERNAL_ACTIONS=frozenset((
    "RETRY_PINNED_CROSS_SSH_READ",
    "ORIGINAL_SIGNED_JOB_SCOPED_305_312_313_REQUIRED",
    "VERIFY_SIGNED_312_PER_OPERATION",
    "REVIEW_OFFICIAL_PLUGIN_ACTIVATION",
    "COMPANY_OWNER_PRINCIPAL_LINK_REQUIRED",
    "RESTORE_APPEND_ONLY_AUDIT",
    "USE_AUTHENTICATED_SITE_PROFILE_ADMIN_ACTION",
    "SIGN_CENTRAL_EXACT_SITE_IDENTITY_V4",
    "RECONCILE_NATIVE_SIGNED_SITE_IDENTITY",
    "ENROLL_ORIGINAL_REMOTE_SITE_IDENTITY",
    "ORIGINAL_SIGNED_REMOTE_328_HOST_PROOF_REQUIRED",
    "SIGNED_REMOTE_305_PROVIDER_AND_PAIR_REISSUE_REQUIRED",
    "VERIFY_ORIGINAL_305_GRANT_AND_TRANSPORT_HOST",
    "USE_ORIGINAL_AUTHORIZED_305_ENROLLMENT",
    "REAPPROVE_PRODUCTION_EXACT_SITE_OWNER_DELEGATION_BEFORE_305",
    "PROPOSE_ORIGINAL_PRODUCTION_ENVIRONMENT_DELEGATION",
    "APPROVE_AND_ACTIVATE_ORIGINAL_PRODUCTION_ENVIRONMENT_DELEGATION",
    "REVIEW_PRODUCTION_OWNER_DELEGATION_RIGHTS",
))
EXTERNAL_STATES=frozenset((
    "REMOTE_WPCLI_READ_NOT_VERIFIED",
    "CENTRAL_SSH_NATIVE_IDENTITY_AND_OWNER_VERIFIED_WRITE_GRANT_MISSING",
    "ORIGINAL_TRANSPORT_ACTIVE",
    "PRODUCTION_SITE_PROFILE_PLUGIN_NOT_ACTIVE",
    "PRODUCTION_SITE_PROFILE_MISSING_AND_MANAGER_NOT_BOUND",
    "PRODUCTION_SITE_PROFILE_AUDIT_NOT_READY",
    "PRODUCTION_SITE_PROFILE_OFFICIAL_SAVE_REQUIRED",
    "PRODUCTION_SITE_PROFILE_EXISTS_CENTRAL_SIGNED_BINDING_MISSING",
    "SITE_PROFILE_UUID_MISMATCH",
    "REMOTE_COMPANY_IDENTITY_NOT_BOUND",
    "ORIGINAL_305_PAIR_PENDING_REMOTE_HOST_VERIFICATION",
    "ORIGINAL_305_LOCAL_PAIR_INCOMPATIBLE_WITH_REMOTE_HOST",
    "ORIGINAL_305_HOST_BINDING_NOT_VERIFIED",
    "ORIGINAL_GRANT_OR_TRANSPORT_NOT_ENROLLED",
    "PRODUCTION_MANAGER_ASSIGNMENT_BOUND_TO_OTHER_SITE_UUID",
    "PRODUCTION_ENVIRONMENT_OWNER_DELEGATION_NOT_PROPOSED",
    "PRODUCTION_ENVIRONMENT_OWNER_DELEGATION_PENDING_ACTIVATION",
    "PRODUCTION_ENVIRONMENT_OWNER_RIGHTS_NOT_AUTHORIZED",
))

def remote_enrollment_projection(*,now=None,source=None):
    """Advisory SSH readback never supersedes original signed 328 or 312."""
    if now is None:now=dt.datetime.now(dt.timezone.utc)
    path=source or EXTERNAL_ENROLLMENT
    base={"contract":"mad4b.company-reconcile.remote-enrollment-advisory.v1",
          "state":"REMOTE_ENROLLMENT_NOT_OBSERVED",
          "fresh":False,"source_timestamp":None,"site_count":0,
          "sites":{},"no_transport_activation":True,
          "no_governed_write_inferred":True}
    if not path.exists():
        if path.is_symlink():
            raise RuntimeError("REMOTE_ENROLLMENT_SYMLINK_DENIED")
        return base
    metadata=path.lstat()
    if (path.is_symlink() or not stat.S_ISREG(metadata.st_mode)
        or metadata.st_uid!=0 or metadata.st_mode&0o022
        or not 128<=metadata.st_size<=90000):
        raise RuntimeError("REMOTE_ENROLLMENT_REPORT_UNTRUSTED")
    doc=json.loads(path.read_bytes())
    if (not isinstance(doc,dict)
        or doc.get("contract")!="mad4b.company-native-external-enrollment-doctor.v1"
        or doc.get("central_origin")!="https://tours.dev.mad4b.com"
        or doc.get("read_only") is not True
        or doc.get("no_new_site_profiles") is not True
        or doc.get("new_grants_issued")!=0
        or doc.get("transports_activated")!=0
        or doc.get("tenant_write_executed") is not False
        or doc.get("original_312_ready_inferred") is not False
        or doc.get("remote_ssh_authentication_is_not_original_328_proof") is not True):
        raise RuntimeError("REMOTE_ENROLLMENT_REPORT_CONTRACT_OR_AUTHORITY_DRIFT")
    try:
        time=dt.datetime.fromisoformat(
            doc["observed_utc"].replace("Z","+00:00"))
    except (KeyError,TypeError,AttributeError,ValueError) as exc:
        raise RuntimeError("REMOTE_ENROLLMENT_TIMESTAMP_INVALID") from exc
    if time.tzinfo is None:
        raise RuntimeError("REMOTE_ENROLLMENT_TIMESTAMP_INVALID")
    seconds=(now-time).total_seconds()
    if seconds < -60:
        raise RuntimeError("REMOTE_ENROLLMENT_EVIDENCE_FROM_FUTURE")
    fresh=0<=seconds<=EXTERNAL_MAX_FRESHNESS
    rows=doc.get("remote_sites")
    if (not isinstance(rows,list) or len(rows)>30
        or len(rows)!=doc.get("remote_site_count")):
        raise RuntimeError("REMOTE_ENROLLMENT_SITE_COUNT_INVALID")
    sites={}
    for row in rows:
        if not isinstance(row,dict):
            raise RuntimeError("REMOTE_ENROLLMENT_SITE_ROW_INVALID")
        company=row.get("company_code")
        env=row.get("environment")
        if (not isinstance(company,str) or not CODE.fullmatch(company)
            or env not in ("staging","production")
            or (company,env) in sites
            or row.get("state") not in EXTERNAL_STATES
            or row.get("next_action") not in EXTERNAL_ACTIONS
            or row.get("mutated") is not False):
            raise RuntimeError("REMOTE_ENROLLMENT_SITE_SCOPE_OR_ACTION_DRIFT")
        for ident in ("central_site_uuid","remote_site_uuid",
                      "remote_company_site_uuid","central_assignment_previous_site_uuid"):
            uuid=row.get(ident)
            if uuid is not None and (not isinstance(uuid,str)
                                     or not UUID.fullmatch(uuid)):
                raise RuntimeError("REMOTE_ENROLLMENT_SITE_UUID_INVALID")
        if (row.get("authenticated_pinned_ssh_read") is True
            and row.get("wordpress_origin_environment_verified") is not True):
            raise RuntimeError("REMOTE_ENROLLMENT_SSH_NOT_SITE_VERIFIED")
        if row.get("state")=="PRODUCTION_MANAGER_ASSIGNMENT_BOUND_TO_OTHER_SITE_UUID" and (
            env!="production"
            or row.get("central_owner_delegation_active") is not True
            or row.get("central_assignment_matches_target_site_uuid") is not False
            or row.get("central_assignment_previous_site_uuid") is None
            or row.get("central_assignment_previous_site_uuid")==row.get("central_site_uuid")
            or row.get("original_grant_present") is True
            or row.get("next_action")!="REAPPROVE_PRODUCTION_EXACT_SITE_OWNER_DELEGATION_BEFORE_305"):
            raise RuntimeError("REMOTE_ENROLLMENT_OWNER_ASSIGNMENT_SCOPE_INVALID")
        # Recognize the producer's exact negative-only state. Never treat it
        # as a write grant or accept the action with another state.
        readonly_missing = row.get("state") == "CENTRAL_SSH_NATIVE_IDENTITY_AND_OWNER_VERIFIED_WRITE_GRANT_MISSING"
        scoped_action = row.get("next_action") == "ORIGINAL_SIGNED_JOB_SCOPED_305_312_313_REQUIRED"
        if readonly_missing or scoped_action:
            if not (readonly_missing and scoped_action and env == "production"
                and row.get("original_grant_present") is False
                and row.get("authenticated_pinned_ssh_read") is True
                and row.get("wordpress_origin_environment_verified") is True
                and row.get("site_profile_audit_ready") is True
                and row.get("production_environment_assignment_state") == "active"
                and row.get("production_environment_owner_operations_authorized") is True
                and isinstance(row.get("central_site_uuid"),str)
                and row.get("central_site_uuid") == row.get("remote_site_uuid") == row.get("production_environment_assignment_uuid")):
                raise RuntimeError("REMOTE_ENROLLMENT_READONLY_IDENTITY_SCOPE_INVALID")
        env_state=row.get("production_environment_assignment_state")
        recognized={
          "PRODUCTION_ENVIRONMENT_OWNER_DELEGATION_NOT_PROPOSED":("not_assigned","PROPOSE_ORIGINAL_PRODUCTION_ENVIRONMENT_DELEGATION"),
          "PRODUCTION_ENVIRONMENT_OWNER_DELEGATION_PENDING_ACTIVATION":(None,"APPROVE_AND_ACTIVATE_ORIGINAL_PRODUCTION_ENVIRONMENT_DELEGATION"),
          "PRODUCTION_ENVIRONMENT_OWNER_RIGHTS_NOT_AUTHORIZED":("active","REVIEW_PRODUCTION_OWNER_DELEGATION_RIGHTS"),
        }
        if row.get("state") in recognized:
            expected_state,expected_action=recognized[row['state']]
            ok=(env=="production" and row.get("original_grant_present") is False
              and row.get("next_action")==expected_action
              and row.get("production_environment_owner_operations_authorized") is False)
            if row['state']=="PRODUCTION_ENVIRONMENT_OWNER_DELEGATION_PENDING_ACTIVATION":
                ok=ok and env_state in ("proposed","approved","suspended","revoked")
            else:
                ok=ok and env_state==expected_state
            if not ok:raise RuntimeError("REMOTE_ENROLLMENT_PRODUCTION_ENVIRONMENT_DELEGATION_INVALID")
        site=(company,env)
        sites[site]={
            "state":row["state"] if fresh else
                "STALE_EXTERNAL_ENROLLMENT_READBACK",
            "last_observed_state":row["state"],
            "next_action":row["next_action"] if fresh else
                "REFRESH_EXACT_PINNED_CROSS_SSH_DIAGNOSTIC",
            "ssh_authentication_verified_now":
                fresh and row.get("authenticated_pinned_ssh_read") is True,
            "central_site_uuid":row.get("central_site_uuid"),
            "remote_site_profile_uuid":row.get("remote_site_uuid"),
            "remote_company_site_uuid":row.get("remote_company_site_uuid"),
            "central_owner_delegation_active":
                row.get("central_owner_delegation_active") is True,
            "central_assignment_matches_target_site_uuid":
                row.get("central_assignment_matches_target_site_uuid") is True,
            "central_assignment_previous_site_uuid":
                row.get("central_assignment_previous_site_uuid"),
            "production_environment_assignment_state":row.get("production_environment_assignment_state"),
            "production_environment_assignment_uuid":row.get("production_environment_assignment_uuid"),
            "production_environment_assignment_revision":row.get("production_environment_assignment_revision"),
            "production_environment_owner_operations_authorized":row.get("production_environment_owner_operations_authorized") is True,
            "central_admin_exact_email_match":
                row.get("central_admin_has_exact_tenant_identity") is True,
            "signed_original_328_host_proof_claimed":False,
            "write_authorized_by_diagnostic":False,
        }
    return dict(base,
        state="FRESH_AUTHENTICATED_REMOTE_ENROLLMENT_DIAGNOSTIC" if fresh else
              "STALE_REMOTE_ENROLLMENT_DIAGNOSTIC",
        fresh=fresh,
        source_timestamp=doc["observed_utc"],
        site_count=len(sites),
        sites=sites)

def report_projection(*,now:dt.datetime|None=None,source:Path|None=None)->dict:
    if now is None:now=dt.datetime.now(dt.timezone.utc)
    path=source or REPORT
    base={
      "contract":"mad4b.company-reconcile.original312-313-scoped-projection.v1",
      "state":"ORIGINAL_SCOPED_312_313_NOT_OBSERVED",
      "fresh":False,"targets":[],"target_count":0,
      "current_ready_intents":0,
      "historical_original_313_jobs_observed":0,
      "new_jobs_created":False,"grants_created":False,
      "target_content_mutated":False,
      "generic_write_authorized":False,
    }
    if not path.exists():
        if path.is_symlink():
            raise RuntimeError("ORIGINAL_SCOPED_REPORT_SYMLINK_REFUSED")
        return base
    st=path.lstat()
    if (path.is_symlink() or not stat.S_ISREG(st.st_mode)
        or st.st_uid!=0 or st.st_mode&0o022
        or not 256<=st.st_size<=200000):
        raise RuntimeError("ORIGINAL_SCOPED_REPORT_FILE_UNTRUSTED")
    try:row=json.loads(path.read_bytes())
    except (ValueError,UnicodeDecodeError) as exc:
        raise RuntimeError("ORIGINAL_SCOPED_REPORT_JSON_INVALID") from exc
    if (not isinstance(row,dict)
        or row.get("contract")!="mad4b.original312-313.registry-lifecycle-coverage.v1"
        or row.get("registry_scope")!="tours-central:staging"
        or row.get("dry_run") is not False
        or row.get("new_grants_created")!=0
        or row.get("new_jobs_created")!=0
        or row.get("target_content_mutated") is not False
        or row.get("historic_313_never_grants_new_write") is not True):
        raise RuntimeError("ORIGINAL_SCOPED_REPORT_WRONG_CONTRACT_OR_AUTHORITY")
    try:
        time=dt.datetime.fromisoformat(row["observed_utc"].replace("Z","+00:00"))
    except (KeyError,TypeError,AttributeError,ValueError) as exc:
        raise RuntimeError("ORIGINAL_SCOPED_REPORT_TIME_INVALID") from exc
    if time.tzinfo is None:
        raise RuntimeError("ORIGINAL_SCOPED_REPORT_TIME_INVALID")
    age=(now-time).total_seconds()
    if age < -60:
        raise RuntimeError("ORIGINAL_SCOPED_REPORT_FROM_FUTURE")
    fresh=0<=age<=MAX_FRESHNESS
    targets=row.get("scopes")
    if (not isinstance(targets,list) or len(targets)>50
        or len(targets)!=row.get("target_count")):
        raise RuntimeError("ORIGINAL_SCOPED_REPORT_COUNT_DRIFT")
    remote=remote_enrollment_projection(now=now)
    out=[];seen=set();ready_count=0;history_count=0
    for target in targets:
        if not isinstance(target,dict):
            raise RuntimeError("ORIGINAL_SCOPED_TARGET_INVALID")
        company=target.get("company_code")
        env=target.get("environment")
        key=(company,env)
        if (not isinstance(company,str) or not CODE.fullmatch(company)
            or env not in ("staging","production") or key in seen
            or not isinstance(target.get("cycle"),dict)):
            raise RuntimeError("ORIGINAL_SCOPED_TARGET_DUPLICATE_OR_UNTRUSTED")
        seen.add(key)
        operations=target.get("operations")
        if not isinstance(operations,dict) or set(operations)!=set(INTENTS):
            raise RuntimeError("ORIGINAL_SCOPED_OPERATIONS_INCOMPLETE")
        projected={}
        for name in INTENTS:
            evidence=operations[name]
            if (not isinstance(evidence,dict)
                or evidence.get("general_write_authorized") is not False
                or evidence.get("execution_allowed_without_new_job") is not False):
                raise RuntimeError("ORIGINAL_SCOPED_GENERAL_WRITE_FORGERY_DENIED")
            old=evidence.get("historic_original_313_verified") is True
            job=evidence.get("last_original_313_job_id")
            contract=evidence.get("original_313_contract")
            if old and (
                not isinstance(job,str) or not JOB.fullmatch(job)
                or contract not in (
                  "mad4b.native-313-independent-host-proof.v5",
                  "mad4b.native-313-independent-host-proof.v6")
                or (name in ("content.write","commerce.write"))!=contract.endswith(".v6")
                or evidence.get("historic_313_status")!="ORIGINAL_EXACT_JOB_313_CERTIFIED"):
                raise RuntimeError("ORIGINAL_SCOPED_HISTORIC_313_PROOF_DRIFT")
            if not old and (job is not None or contract is not None):
                raise RuntimeError("ORIGINAL_SCOPED_UNSIGNED_HISTORIC_JOB_DENIED")
            epoch=evidence.get("heartbeat_epoch")
            seconds=now.timestamp()-epoch if type(epoch) is int else None
            current=(fresh
                and target["cycle"].get("state")=="SIGNED_FRESH_312"
                and evidence.get("current_312_ready") is True
                and evidence.get("preflight_state")==
                  "AUTHORITY_AND_EXECUTOR_READY_FOR_EXACT_JOB"
                and seconds is not None and -60<=seconds<=300)
            ready_count+=bool(current)
            history_count+=bool(old and fresh)
            projected[name]={
                "current_312_capability_ready":bool(current),
                "current_312_state":(
                    "FRESH_SIGNED_EXACT_SCOPE" if current else
                    "NOT_CURRENTLY_READY"),
                "last_historic_original_313_job":job if old else None,
                "historic_original_313_verified_in_source":old,
                "independent_313_contract":contract if old else None,
                "historic_evidence_reverified_by_this_projection":False,
                "new_job_authorized":False,
                "generic_write_authorized":False,
            }
        site_uuid=target.get("site_uuid")
        if site_uuid is not None and (
            not isinstance(site_uuid,str) or not UUID.fullmatch(site_uuid)):
            raise RuntimeError("ORIGINAL_SCOPED_SITE_IDENTITY_INVALID")
        external=remote["sites"].get(key)
        if external is not None:
            # An advisory report must not silently override signed Central
            # Site UUID/Company Registry. Report conflict as an error.
            if external.get("central_site_uuid")!=site_uuid:
                raise RuntimeError("REMOTE_ENROLLMENT_CENTRAL_UUID_REPORT_DRIFT")
            if (external.get("remote_site_profile_uuid") is not None
                and target["cycle"].get("state")=="SIGNED_FRESH_312"
                and external["remote_site_profile_uuid"]!=site_uuid):
                raise RuntimeError("REMOTE_ENROLLMENT_CROSS_SITE_PROOF_CONFLICT")
        out.append({
            "company_code":company,"environment":env,"site_uuid":site_uuid,
            "registry_eligibility":target.get("registry_eligibility"),
            "refresh_state":target["cycle"].get("state"),
            "remote_enrollment":external or {
                "state":"NOT_AN_EXTERNAL_SITE_OR_NOT_OBSERVED",
                "next_action":"NONE",
                "ssh_authentication_verified_now":False,
                "signed_original_328_host_proof_claimed":False,
                "write_authorized_by_diagnostic":False,
            },
            "operations":projected,
        })
    return dict(base,
        state="FRESH_ORIGINAL_SCOPED_312_313_EVIDENCE" if fresh else
              "ORIGINAL_SCOPED_312_313_SOURCE_STALE",
        fresh=fresh,
        evidence_observed_utc=row["observed_utc"],
        evidence_age_seconds=max(0,int(age)),
        source_report=str(path),
        target_count=len(out),targets=out,
        remote_enrollment_diagnostics={
            "contract":remote["contract"],"state":remote["state"],
            "fresh":remote["fresh"],"site_count":remote["site_count"],
            "source_timestamp":remote["source_timestamp"],
            "no_transport_activation":True,
            "no_governed_write_inferred":True,
        },
        current_ready_intents=ready_count,
        historical_original_313_jobs_observed=history_count,
        signed_313_history_never_grants_future_write=True,
        full_inventory_timestamp_unchanged=True,
    )

# Original 305→313 native Hostinger read history is observed from live Original
# WordPress options and the actual existing root-owned 313 host receipt.
# Neither a v29 report nor caller-supplied success booleans can certify it.
REMOTE_NATIVE_BINDINGS=Path(
    '/opt/mad4b-company-transport/native-operator-v1/target-runtime-bindings.v1.json')
REMOTE_NATIVE_RECEIPTS=Path(
    '/opt/mad4b-company-transport/native-313-independent/receipts')
REMOTE_NATIVE_RESERVATIONS=Path(
    '/opt/mad4b-company-transport/native-313-independent/reserved')
REMOTE_READ_CMD_SHA='c26f1d1237b2e16a6af9b11a6204b1098f8bd9eb66b1bd4b1eac69776b4ab472'


def _original_remote_live_source():
    """One bounded WP-CLI *read*, no new broker signing/dispatch."""
    import subprocess
    import sys
    sys.path.insert(0,'/opt/mad4b-company-transport')
    from central_wpcli_runtime import central_wp
    code=r'''$w=$GLOBALS['wpdb'];$p=MAD4B_Central_VPS_Broker_V1::JOB;
$names=$w->get_col($w->prepare("SELECT option_name FROM {$w->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 120",$w->esc_like($p).'%'));
$out=[];
foreach($names as $n){$j=get_option($n,false);
 if(!is_array($j)||($j['job_type']??'')!=='signed_remote_hostinger_wpcli')continue;
 $id=substr($n,strlen($p));if(!preg_match('/^[a-f0-9]{32}$/D',$id))continue;
 $claim=get_option(MAD4B_Central_VPS_Broker_V1::CLAIM.$id,false);
 $r=get_option(MAD4B_Broker_Remote_SSH_Receipt_V1::WPCLI_PREFIX.$id,false);
 $finish=get_option(MAD4B_Broker_Remote_SSH_Receipt_V1::WPCLI_FINISH_PREFIX.$id,false);
 $proof=get_option(MAD4B_Native_WPCLI_Receipt_Verifier_V1::PREFIX.$id,false);
 $company=(string)($j['company']??'');$env=(string)($j['environment']??'');
 $slot=get_option(MAD4B_Company_Native_WPCLI_Enrollment_V1::SLOT.$company.'_'.$env,false);
 $grant=is_array($slot)?get_option(MAD4B_Central_SSH_Command_Intake_V1::PREFIX.($slot['grant_id']??''),false):false;
 $transport=is_array($slot)?get_option(MAD4B_Central_SSH_Command_Intake_V1::TRANSPORT_PREFIX.($slot['transport_id']??''),false):false;
 $s=MAD4B_Company_Environment_Registry_V2::target($company,$env);
 $ok=is_array($grant)&&is_array($transport)&&MAD4B_Original_Remote_Hostinger_328_V1::active($transport,$grant);
 $out[]=['job_id'=>$id,'company'=>$company,'environment'=>$env,
  'site_uuid'=>$j['site_uuid']??null,'origin'=>$j['canonical_origin']??null,
  'job_grant_id'=>$j['grant_id']??null,'job_transport_id'=>$j['transport_id']??null,
  'broker_host'=>$j['broker_host_id']??null,'target_host'=>$j['target_host_id']??null,
  'type'=>$j['job_type']??null,'operation'=>$j['operation']??null,
  'command_sha256'=>$j['command_sha256']??null,'state'=>$j['state']??null,
  'executed'=>$j['executed']??null,'production_mutation'=>$j['production_mutation']??null,
  'claim_exists'=>is_array($claim),'claim_state'=>$claim['state']??null,
  'receipt_state'=>$r['state']??null,'readback_sha256'=>$r['readback_sha256']??null,
  'receipt_sha256'=>$r['native_receipt_sha256']??null,
  'readback_verified'=>$r['independent_host_readback_verified']??false,
  'executor_certified'=>$r['native_executor_certified']??false,
  'finish_signature_sha256'=>$finish['signed_sha256']??null,
  'independent_proof_contract'=>$proof['contract']??null,
  'independent_signature_present'=>is_array($proof)&&is_string($proof['signature']??null),
  'registered_site_uuid'=>$s['site_uuid']??null,
  'registered_origin'=>$s['canonical_origin']??null,
  'registered_grant_id'=>$grant['grant_id']??null,
  'registered_transport_id'=>$transport['transport_id']??null,
  'registered_grant_transport_id'=>$grant['transport_id']??null,
  'current_grant_host'=>$grant['target_host_id']??null,
  'current_original328_active'=>$ok];
 if(count($out)>=32)break;
}
echo 'ORIGINAL_REMOTE_CHAIN_READBACK='.wp_json_encode(['contract'=>'mad4b.original-native-remote-readback.v1','records'=>$out])."\n";'''
    try:
        p=subprocess.run(central_wp()+['eval',code],capture_output=True,
                         text=True,timeout=70,check=False)
    except (OSError,subprocess.TimeoutExpired) as exc:
        raise RuntimeError('ORIGINAL_REMOTE_CENTRAL_READ_UNAVAILABLE') from exc
    if p.returncode!=0:
        raise RuntimeError('ORIGINAL_REMOTE_CENTRAL_READ_DEFERRED')
    lines=[s.split('ORIGINAL_REMOTE_CHAIN_READBACK=',1)[1]
           for s in p.stdout.splitlines()
           if s.startswith('ORIGINAL_REMOTE_CHAIN_READBACK=')]
    if len(lines)!=1:
        raise RuntimeError('ORIGINAL_REMOTE_READBACK_CONTRACT_MISSING')
    try:
        value=json.loads(lines[0])
    except (ValueError,TypeError) as exc:
        raise RuntimeError('ORIGINAL_REMOTE_READBACK_JSON_INVALID') from exc
    if (value.get('contract')!='mad4b.original-native-remote-readback.v1'
        or not isinstance(value.get('records'),list)
        or len(value['records'])>32):
        raise RuntimeError('ORIGINAL_REMOTE_READBACK_CONTRACT_INVALID')
    return value['records']


def _root_only_regular(path:Path, *, maximum:int)->bytes:
    if path.is_symlink():
        raise RuntimeError('ORIGINAL_REMOTE_HOST_EVIDENCE_SYMLINK')
    st=path.lstat()
    if (not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or
        st.st_mode & 0o077 or not 1<=st.st_size<=maximum):
        raise RuntimeError('ORIGINAL_REMOTE_HOST_EVIDENCE_UNTRUSTED')
    return path.read_bytes()


def original_remote_signed_wpcli_projection(*,read_source=None,
        bindings:Path|None=None, receipts:Path|None=None,
        reservations:Path|None=None, now=None):
    """Read-only history cross-check; never confers future authority."""
    import hashlib
    if now is None:now=dt.datetime.now(dt.timezone.utc)
    base={'contract':'mad4b.company-reconcile.original-remote-signed-read.v1',
      'state':'ORIGINAL_REMOTE_SIGNED_READ_NOT_OBSERVED',
      'observed_utc':now.isoformat(),'targets':[], 'target_count':0,
      'historic_independent_reads_verified':0,'current_write_authorized':False,
      'publication_accepted':False,'full_clone_accepted':False,
      'read_only':True,'new_jobs_created':False,'new_grants_created':False,
      'site_mutated':False,'historical_read_never_grants_future_write':True}
    policy_path=bindings or REMOTE_NATIVE_BINDINGS
    try:
        policy=json.loads(_root_only_regular(policy_path,maximum=16000))
    except (FileNotFoundError,ValueError) as exc:
        raise RuntimeError('ORIGINAL_REMOTE_TARGET_POLICY_UNAVAILABLE') from exc
    if (policy.get('contract')!='mad4b.company-native-target-runtime-bindings.v1'
        or policy.get('host_id')!='srv2030908'
        or not isinstance(policy.get('targets'),dict)):
        raise RuntimeError('ORIGINAL_REMOTE_TARGET_POLICY_DRIFT')
    target_map=policy['targets']
    try:
        records=read_source() if read_source is not None else _original_remote_live_source()
    except RuntimeError as exc:
        return dict(base,state='ORIGINAL_REMOTE_SIGNED_READBACK_DEFERRED',
                    next_gap=str(exc))
    if not isinstance(records,list) or len(records)>32:
        raise RuntimeError('ORIGINAL_REMOTE_RECORDS_UNTRUSTED')
    receipt_root=receipts or REMOTE_NATIVE_RECEIPTS
    reserved_root=reservations or REMOTE_NATIVE_RESERVATIONS
    items=[];seen=set()
    for r in records:
        if not isinstance(r,dict):raise RuntimeError('ORIGINAL_REMOTE_RECORD_INVALID')
        job=r.get('job_id')
        scope=str(r.get('company',''))+':'+str(r.get('environment',''))
        if (not isinstance(job,str) or not JOB.fullmatch(job) or job in seen
            or not CODE.fullmatch(str(r.get('company','')))
            or r.get('environment') not in ('staging','production')):
            raise RuntimeError('ORIGINAL_REMOTE_DUPLICATE_OR_CROSS_SCOPE_RECORD')
        seen.add(job)
        binding=target_map.get(scope)
        if (not isinstance(binding,dict)
            or binding.get('transport_kind')!='hostinger_ssh_wpcli'
            or binding.get('site_uuid')!=r.get('site_uuid')
            or binding.get('canonical_origin')!=r.get('origin')
            or binding.get('target_host_id')!=r.get('target_host')):
            items.append({'company':r['company'],'environment':r['environment'],
                          'job_id':job,'state':'REMOTE_TARGET_REGISTRY_DRIFT',
                          'historic_313_independent_verified':False})
            continue
        # These are historic source-owned observations, not new 312 permits.
        claims=(r.get('registered_site_uuid')==r.get('site_uuid')
          and r.get('registered_origin')==r.get('origin')
          and isinstance(r.get('job_grant_id'),str)
          and JOB.fullmatch(r['job_grant_id']) is not None
          and isinstance(r.get('job_transport_id'),str)
          and JOB.fullmatch(r['job_transport_id']) is not None
          and r.get('job_grant_id')==r.get('registered_grant_id')
          and r.get('job_transport_id')==r.get('registered_transport_id')
          and r.get('job_transport_id')==r.get('registered_grant_transport_id')
          and r.get('current_grant_host')==r.get('target_host')
          and r.get('current_original328_active') is True
          and r.get('claim_exists') is True
          and r.get('claim_state')=='BROKER_CLAIMED_PENDING_INDEPENDENT_HOST_AUTHORITY'
          and r.get('broker_host')=='srv2030908'
          and r.get('type')=='signed_remote_hostinger_wpcli'
          and r.get('operation')=='company.remote.wpcli.full'
          and r.get('command_sha256')==REMOTE_READ_CMD_SHA
          and r.get('state')=='WPCLI_NATIVE_EXECUTION_READBACK_VERIFIED'
          and r.get('executed') is True and r.get('production_mutation') is False
          and r.get('receipt_state')=='WPCLI_NATIVE_EXECUTION_READBACK_VERIFIED'
          and r.get('executor_certified') is True
          and r.get('readback_verified') is True
          and r.get('independent_proof_contract')=='mad4b.native-313-independent-host-proof.v1'
          and r.get('independent_signature_present') is True
          and isinstance(r.get('finish_signature_sha256'),str)
          and HEX64.fullmatch(r['finish_signature_sha256']) is not None
          and isinstance(r.get('receipt_sha256'),str)
          and HEX64.fullmatch(r['receipt_sha256']) is not None
          and isinstance(r.get('readback_sha256'),str)
          and HEX64.fullmatch(r['readback_sha256']) is not None)
        verified=False
        if claims:
            try:
                host=_root_only_regular(receipt_root/(job+'.json'),maximum=10000)
                reservation=_root_only_regular(reserved_root/(job+'.reserved'),maximum=1024)
                receipt=json.loads(host)
                verified=(hashlib.sha256(host).hexdigest()==r['receipt_sha256']
                  and receipt.get('job_id')==job
                  and receipt.get('target_id')==r['target_host']
                  and receipt.get('company')==r['company']
                  and receipt.get('environment')==r['environment']
                  and receipt.get('site_uuid')==r['site_uuid']
                  and receipt.get('origin')==r['origin']
                  and receipt.get('grant_id')==r['job_grant_id']
                  and receipt.get('transport_id')==r['job_transport_id']
                  and receipt.get('command_sha256')==REMOTE_READ_CMD_SHA
                  and receipt.get('output_sha256')==r['readback_sha256']
                  and receipt.get('job_mutating') is False
                  and receipt.get('state')=='EXECUTED_PENDING_INDEPENDENT_READBACK'
                  and reservation.startswith(b'reserved-for-one-exact-original-312-job'))
            except (FileNotFoundError,ValueError,RuntimeError):
                verified=False
        items.append({'company':r['company'],'environment':r['environment'],
                      'site_uuid':r['site_uuid'],'job_id':job,
                      'state':('HISTORIC_SIGNED_REMOTE_READ_313_VERIFIED'
                               if verified else 'ORIGINAL_REMOTE_313_EVIDENCE_INCOMPLETE'),
                      'historic_313_independent_verified':bool(verified),
                      'host_receipt_sha256':r['receipt_sha256'] if verified else None,
                      'source_wordpress_record_read':True,
                      'new_job_authorized':False,'generic_write_authorized':False})
    count=sum(x['historic_313_independent_verified'] for x in items)
    return dict(base,state=('HISTORIC_REMOTE_313_READ_VERIFIED' if count
               else 'ORIGINAL_REMOTE_313_EVIDENCE_INCOMPLETE' if items
               else base['state']),targets=items,target_count=len(items),
               historic_independent_reads_verified=count)

# Additional HEX type restricted to the exact SHA-256 representation.
HEX64=re.compile(r'^[a-f0-9]{64}$')
