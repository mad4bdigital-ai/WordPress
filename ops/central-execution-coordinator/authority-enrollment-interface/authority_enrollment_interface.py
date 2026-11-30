#!/usr/bin/env python3
"""Private read-only V3 enrollment discovery and preparation; not an issuer."""
import argparse, base64, datetime, hashlib, importlib.util, json, os, re, stat, subprocess, sys, time
from pathlib import Path
CENTRAL=Path('/opt/mad4b-company-transport/host-authority-v142-single-owner-readiness-readonly/latest.json')
FLEET=Path('/opt/mad4b-company-provisioning/reports/company-original-authority-auto-recovery-current.json')
CHECKS=('complete_original313_history','fresh_signed_original313_predecessor','independent_owner_signer_enrolled','human_owner_stepup_registered','original305_exact_v3_approval_signed','original312_distinct_v3_enrollment')
SELECTOR=re.compile(r'[a-z][a-z0-9-]{2,63}:(staging|production)\Z')
MAX_AGE=1200
SOURCE=Path('/opt/mad4b-company-provisioning/worktrees/host-v129-approved-desired-ledger-20261121/ops/host-authority-v128')
RUNNER=Path('/opt/mad4b-company-transport/host-runner-readonly-toursdev-v129')
PINS={'live_current_source.py':'e6822a2e365584fcbb07ae2c2c1e379e361953a6cdc792a1d6f5934947a5fc8e','fleet_policy.py':'0d67895ffde24a21f86a77bbf78d45fc332b6e3f7dc0118342796dcbdc081884','persistent_enrollment.py':'6025860c4c05ef01034c0e731f58ec0f3b773c5318958bd190458b77e2155766'}

def original_reader():
    for name,pin in PINS.items():
        path=SOURCE/name; st=path.lstat()
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or hashlib.sha256(path.read_bytes()).hexdigest()!=pin:raise ValueError('ORIGINAL_READER_SOURCE_PIN_DRIFT')
    sys.path.insert(0,str(SOURCE))
    from live_current_source import verify_current_receipt
    from fleet_policy import SiteBinding
    return verify_current_receipt,SiteBinding

def verify_source(scope,row,profile,signed,summary,now,reader,binding_type):
    if scope!='mad4b-central:staging':return {'state':'EXACT_SCOPE_SIGNED_READER_NOT_AVAILABLE','source_signature_verified':False,'v3_registration_verified':False}
    bind=profile['live_current_binding']
    if profile.get('allowed_operations')!=['site.code.current.read'] or bind['company']+':'+bind['environment']!=scope or bind['site_uuid']!=row['site_uuid']:raise ValueError('ORIGINAL_READONLY_PROFILE_SCOPE_MISMATCH')
    key=base64.b64decode(profile['host_environment_receipt_signing_public_key_b64'],validate=True)
    binding=binding_type(company=bind['company'],environment=bind['environment'],site_uuid=bind['site_uuid'],host_id=bind['target_host_id'],ssh_principal='root@hostinger-primary',host_key_sha256=bind['host_key_sha256'],policy_sha256=bind['policy_sha256'])
    proof=reader(signed,binding,key,bind['origin'],now=now)
    if summary.get('contract')!='mad4b.host-v129.current-readonly-refresh.v1' or summary.get('snapshot_sha256')!=proof.snapshot_sha256 or summary.get('site_uuid')!=binding.site_uuid or summary.get('observed_epoch')!=proof.observed_epoch or summary.get('signer_public_key_sha256')!=hashlib.sha256(key).hexdigest() or summary.get('write_authorized') is not False:raise ValueError('ORIGINAL_SIGNED_SOURCE_SUMMARY_MISMATCH')
    return {'state':'SIGNED_CURRENT_SOURCE_VERIFIED__V3_ENROLLMENT_NOT_VERIFIED','source_signature_verified':True,'snapshot_sha256':proof.snapshot_sha256,'observed_epoch':proof.observed_epoch,'signed_file_count':len(proof.files),'v3_registration_verified':False}


ARCHIVE_SOURCE=Path('/opt/mad4b-company-transport/host-authority-v134-original313-readonly/readonly-original313-archive-census.py')
ARCHIVE_PIN='cb2d8b2794d5acc62f2bf83454e00e498f4f36b9312d7bc00e37629094c7a293'

def read_original_archive():
    st=ARCHIVE_SOURCE.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or hashlib.sha256(ARCHIVE_SOURCE.read_bytes()).hexdigest()!=ARCHIVE_PIN:raise ValueError('ORIGINAL313_ARCHIVE_READER_PIN_DRIFT')
    spec=importlib.util.spec_from_file_location('_original313_archive_reader',ARCHIVE_SOURCE);module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    return module.history_census(root=Path('/var/lib/mad4b/original-host-v2'),index_path=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled/index.json'))

def reconcile_history(scope,row,archive):
    if archive.get('contract')!='mad4b.original313.host-v134-private-archive-census.v1' or archive.get('write_authorized') is not False or archive.get('absence_of_target_v2_not_treated_as_revision_zero') is not True:raise ValueError('ORIGINAL313_ARCHIVE_CONTRACT_INVALID')
    chains=archive['v2_signed_archival_chains'];matches=[x for x in chains if x['scope']==scope]
    if len(matches)>1:raise ValueError('ORIGINAL313_DUPLICATE_SCOPE_HISTORY')
    observed=matches[0] if matches else None
    if observed and (observed.get('signature_chain')!='V2_LEDGER_313_CHECKPOINT_AND_FINAL_RECEIPT_VERIFIED' or type(observed.get('revision')) is not int or observed['revision']<1):raise ValueError('ORIGINAL313_ARCHIVE_CHAIN_INVALID')
    if observed and row.get('site_uuid') is not None and row['site_uuid']!=observed['site_uuid']:raise ValueError('ORIGINAL313_ARCHIVE_SCOPE_UUID_DRIFT')
    return {'state':'HISTORICAL_V2_CHAIN_VERIFIED' if observed else 'NO_MATCH_IN_VERIFIED_V2_ARCHIVE','historical_chain':observed,'archive_sha256':archive['root_archive_sha256'],'identity_currently_verified':False,'current_revision_established':False,'v3_predecessor_established':False,'v3_registration_verified':False,'next_step':'REQUIRE_INDEPENDENT_COMPLETE_CURRENT_PREDECESSOR','mutation_performed':False}

def read_private(path):
    with os.fdopen(os.open(path,os.O_RDONLY|os.O_NOFOLLOW),'r') as f:
        st=os.fstat(f.fileno())
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o077 or st.st_size>1048576:raise ValueError('UNTRUSTED_REPORT')
        row=json.load(f)
    if type(row) is not dict:raise ValueError('REPORT_SHAPE_INVALID')
    return row

def fresh(epoch,now):return type(epoch) is int and -5<=now-epoch<=MAX_AGE

def project(central,fleet,now):
    if central.get('contract')!='mad4b.original-host-v142.single-owner-readiness-readonly.v1' or central.get('company')!='mad4b-central' or central.get('environment')!='staging':raise ValueError('CENTRAL_REPORT_SCOPE_INVALID')
    if central.get('write_authorized') is not False or central.get('production_authorized') is not False:raise ValueError('CENTRAL_REPORT_REQUIRES_ORIGINAL_REVIEW')
    if type(central.get('checks')) is not dict or set(central['checks'])!=set(CHECKS) or any(type(v) is not bool for v in central['checks'].values()):raise ValueError('CENTRAL_CHECKS_INVALID')
    if type(fleet.get('targets')) is not dict or fleet.get('no_new_host_scope_issued') is not True or fleet.get('no_owner_impersonation') is not True:raise ValueError('FLEET_REPORT_INVALID')
    epoch=datetime.datetime.fromisoformat(fleet['observed_utc']);
    if epoch.tzinfo is None:raise ValueError('FLEET_TIMESTAMP_INVALID')
    c_fresh=fresh(central.get('observed_epoch'),now);f_fresh=fresh(int(epoch.timestamp()),now)
    rows={}
    for scope,r in fleet['targets'].items():
        if not SELECTOR.fullmatch(scope) or type(r) is not dict or type(r.get('state')) is not str or scope=='mad4b-central:staging':raise ValueError('FLEET_SCOPE_INVALID')
        rows[scope]={'scope':scope,'site_uuid':None,'observation_source':'fleet_recovery','observation_fresh':f_fresh,'reported_state':r['state'] if f_fresh else 'STALE_OBSERVATION','next_step':'OBTAIN_EXACT_SCOPE_ORIGINAL_V3_EVIDENCE','v3_registration_verified':False}
    rows['mad4b-central:staging']={'scope':'mad4b-central:staging','site_uuid':central['site_uuid'],'observation_source':'original_v142_readiness','observation_fresh':c_fresh,'reported_state':central['next_state'] if c_fresh else 'STALE_OBSERVATION','reported_checks':central['checks'] if c_fresh else {},'next_step':'INDEPENDENT_ORIGINAL_REGISTRAR_REVIEW' if c_fresh else 'REFRESH_ORIGINAL_REPORT','v3_registration_verified':False}
    return rows

def response(rows,operation,scope=None):
    result={'contract':'mad4b.authority-enrollment-advisory-interface.v1','operation':operation,'read_only':True,'unsigned':True,'approval_issued':False,'enrollment_issued':False,'write_authorized':False,'dispatch_attempted':False}
    if operation=='discover':result['scopes']=[rows[k] for k in sorted(rows)];return result
    if scope not in rows:raise ValueError('EXACT_SCOPE_NOT_OBSERVED')
    row=rows[scope];result['scope_status']=row
    if operation=='prepare':result['review_draft']={'scope':scope,'site_uuid':row['site_uuid'],'state':'REQUIRES_ORIGINAL_REGISTRAR','original_evidence_required':list(CHECKS),'not_valid_as_owner_intent':True,'not_valid_as_execution_plan':True}
    return result

DELEGATION_POLICY=Path('/opt/mad4b-company-provisioning/policies/company-central-delegated-recovery-v1.json')

def delegation_review(rows,scope,policy):
    if policy.get('contract')!='mad4b.company-central-delegated-recovery.v1' or policy.get('delegation_model')!='reuse_original_authorization_within_exact_bound_scope' or policy.get('may_issue_grants_from_this_policy') is not False or policy.get('may_approve_production_from_this_policy') is not False or policy.get('requester_chat_message_is_not_cryptographic_owner_proof') is not True:raise ValueError('ORIGINAL_DELEGATION_POLICY_REVIEW_REQUIRED')
    if scope not in rows:raise ValueError('EXACT_SCOPE_NOT_OBSERVED')
    row=rows[scope];company,environment=scope.split(':',1)
    draft={'contract':'mad4b.delegation-review-draft.v1','company':company,'environment':environment,'site_uuid':row['site_uuid'],'statement':'I request standing delegation to the registered principal for operations already authorized within this exact company and environment, until revoked by the original authority.','principal_binding':'REQUIRED_FROM_ORIGINAL_REGISTRAR','scope_binding':'EXACT_SITE_AND_OPERATIONS_REQUIRED','approval_mode':'ORIGINAL_OWNER_ENROLLMENT_ONCE_THEN_REUSE_IN_SCOPE','separate_production_review_required':environment=='production','observation_fresh':row['observation_fresh'],'policy_sha256':hashlib.sha256(json.dumps(policy,sort_keys=True,separators=(',',':')).encode()).hexdigest(),'review_only':True,'not_valid_as_owner_intent':True,'not_valid_as_execution_plan':True,'authorization_conferred':False}
    return {'contract':'mad4b.delegation-review-preview.v1','draft':draft,'draft_sha256':hashlib.sha256(json.dumps(draft,sort_keys=True,separators=(',',':')).encode()).hexdigest(),'write_authorized':False,'approval_issued':False,'enrollment_issued':False,'dispatch_attempted':False}

REGISTRAR_STATUS=Path('/opt/mad4b-company-transport/native-313-independent/original-v3-registrar-v1/root_intake.py')

def original_owner_status():
    # Existing original status endpoint only; no caller-selected executable or action.
    st=REGISTRAR_STATUS.lstat()
    if REGISTRAR_STATUS.resolve()!=REGISTRAR_STATUS or not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
        raise ValueError('ORIGINAL_REGISTRAR_STATUS_UNTRUSTED')
    try:
        result=subprocess.run([sys.executable,'-B',str(REGISTRAR_STATUS),'status'],capture_output=True,text=True,timeout=20,check=True)
    except subprocess.SubprocessError as exc:
        raise ValueError('ORIGINAL_REGISTRAR_STATUS_UNAVAILABLE') from exc
    return json.loads(result.stdout)

def original_bootstrap_preflight():
    # Fixed, read-only original operation; never invoke an issuer from discovery.
    st=REGISTRAR_STATUS.lstat()
    if REGISTRAR_STATUS.resolve()!=REGISTRAR_STATUS or not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
        raise ValueError('ORIGINAL_REGISTRAR_STATUS_UNTRUSTED')
    try:
        run=subprocess.run([sys.executable,'-B',str(REGISTRAR_STATUS),'bootstrap-preflight'],
                           capture_output=True,text=True,timeout=20,check=True)
        result=json.loads(run.stdout)
    except (subprocess.SubprocessError,ValueError) as exc:
        raise ValueError('ORIGINAL_BOOTSTRAP_PREFLIGHT_UNAVAILABLE') from exc
    if result.get('scope')!='mad4b-central:staging' or any(result.get(k) is not False for k in
        ('authorization_conferred','registration_written','job_dispatched')):
        raise ValueError('ORIGINAL_BOOTSTRAP_PREFLIGHT_UNTRUSTED')
    if result.get('state') not in ('SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED',
         'SIGNED_GENESIS_VERIFIED_NOT_REGISTERED','EXISTING_REGISTRATION_REVIEW'):
        raise ValueError('ORIGINAL_BOOTSTRAP_PREFLIGHT_STATE_INVALID')
    if result['state']=='SIGNED_GENESIS_VERIFIED_NOT_REGISTERED' and (result.get('signature_verified') is not True or not re.fullmatch('[a-f0-9]{64}',str(result.get('registration_sha256','')))):
        raise ValueError('ORIGINAL_BOOTSTRAP_SIGNATURE_EVIDENCE_INVALID')
    return result

def original_bootstrap_handoff():
    # Fixed original read surface; older installed registrar may not support it.
    st=REGISTRAR_STATUS.lstat()
    if REGISTRAR_STATUS.resolve()!=REGISTRAR_STATUS or not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
        raise ValueError('ORIGINAL_REGISTRAR_STATUS_UNTRUSTED')
    try:
        run=subprocess.run([sys.executable,'-B',str(REGISTRAR_STATUS),'bootstrap-handoff'],
                           capture_output=True,text=True,timeout=90,check=True)
        return json.loads(run.stdout)
    except (subprocess.SubprocessError,ValueError):
        return None

def project_bootstrap_handoff(options, handoff, preflight):
    # Advisory only. The original registrar and issuer remain authoritative.
    if handoff is None:
        options['bootstrap_handoff']={'state':'ORIGINAL_HANDOFF_READBACK_UNAVAILABLE',
            'issuer_receipt_verified':False,'authorization_conferred':False}
        return
    if (type(handoff) is not dict or handoff.get('contract')!='mad4b.original-v3.bootstrap-handoff-readback.v1'
        or handoff.get('scope')!=options['scope'] or handoff.get('site_uuid')!=options['site_uuid']
        or not re.fullmatch('[a-f0-9]{64}',str(handoff.get('binding_fingerprint','')))
        or any(handoff.get(k) is not False for k in ('local_request_is_owner_signature','issuer_receipt_verified',
            'issuer_delivery_performed','registration_written','authorization_conferred','job_dispatched','wordpress_changed'))
        or any(type(handoff.get(k)) is not bool for k in ('local_request_observed','signed_genesis_verified',
            'signed_intake_present','registration_active','repeat_local_request_required'))):
        raise ValueError('ORIGINAL_BOOTSTRAP_HANDOFF_INVALID')
    local=handoff['local_request_observed']
    if (local and not re.fullmatch('[a-f0-9]{64}',str(handoff.get('request_id','')))) or (not local and handoff.get('request_id') is not None):
        raise ValueError('ORIGINAL_BOOTSTRAP_REQUEST_ID_INVALID')
    active=handoff['registration_active'];signed=handoff['signed_genesis_verified']
    state=('EXISTING_REGISTRATION_REUSE_REQUIRED' if active else
           'SIGNED_GENESIS_VERIFIED_NOT_REGISTERED' if signed else
           'LOCAL_REQUEST_OBSERVED_ISSUER_RESPONSE_REQUIRED' if local else 'LOCAL_REQUEST_NOT_RECORDED')
    if (handoff.get('state')!=state or active!=(options['owner_state']=='OWNER_IDENTITY_VERIFIED')
        or signed!=(preflight['state']=='SIGNED_GENESIS_VERIFIED_NOT_REGISTERED')
        or (signed and not handoff['signed_intake_present'])
        or handoff['repeat_local_request_required']!=(not local and not active and not signed)):
        raise ValueError('ORIGINAL_BOOTSTRAP_OBSERVATION_DRIFT')
    options['bootstrap_handoff']=handoff
    for option in options['options']:
        if option['id']=='central_independent_bootstrap':
            option.update(handoff_state=state,local_request_observed=local,issuer_receipt_verified=False)
    if options['observation_fresh'] and local and not active and not signed:
        options['guidance'].update(next_action='QUALIFY_ORIGINAL_ISSUER_DELIVERY_CHANNEL',
            user_action_state='LOCAL_REQUEST_ALREADY_RECORDED',repeat_local_request_required=False)
    if options['observation_fresh'] and signed:
        options['guidance']['next_action']='REVIEW_VERIFIED_GENESIS_FOR_ORIGINAL_REGISTRATION'

def authority_mode_review():
    """Architecture review only; no mode selection or authorization side effects."""
    return {
        "contract":"mad4b.authority-mode-review.v1",
        "current_host_policy_unchanged":True,
        "modes":[
            {"id":"independent","state":"EXISTING_HOST_AUTHORITY"},
            {"id":"wordpress_native","state":"DESIGN_REVIEW_ONLY","existing_principal_model":"delegated_user","scope":"existing_native_wordpress_permissions"},
            {"id":"hybrid","state":"DESIGN_REVIEW_ONLY","existing_principal_model":"delegated_user","scope":"existing_native_wordpress_permissions_and_original_host_gates"}],
        "protected_host_operations_use_original_policy":True,
        "automatic_fallback":False,
        "activation_supported":False,
        "authorization_conferred":False,
        "dispatch_attempted":False}

def identity_options(rows,scope,registrar):
    """Describe existing proofs and possible recovery routes; never approve one."""
    if scope not in rows:raise ValueError('EXACT_SCOPE_NOT_OBSERVED')
    if registrar.get('contract')!='mad4b.original-v3.provider-registrar-status.v1' or registrar.get('scope')!='mad4b-central:staging':
        raise ValueError('ORIGINAL_REGISTRAR_STATUS_SCOPE_INVALID')
    if any(registrar.get(k) is not False for k in ('job_dispatched','tenant_grants_created','wordpress_changed')):
        raise ValueError('ORIGINAL_REGISTRAR_STATUS_NOT_READONLY')
    owner=registrar['global_owner']
    state=owner['state']
    if owner.get('authorization_conferred') is not False or state not in ('OWNER_NOT_REGISTERED','OWNER_IDENTITY_VERIFIED','OWNER_REVOKED'):
        raise ValueError('ORIGINAL_OWNER_STATUS_INVALID')
    if state=='OWNER_IDENTITY_VERIFIED' and not (owner.get('global_owner_uuid') and registrar.get('signed_registration_received') is True and registrar.get('role_provenance_verified') is True):
        raise ValueError('ORIGINAL_OWNER_REGISTRATION_NOT_VERIFIED')
    row=rows[scope]
    options=[
        {'id':'existing_owner_registration','purpose':'identity_continuity','state':'REVIEW_EXISTING_REGISTRATION' if state=='OWNER_IDENTITY_VERIFIED' else 'NOT_AVAILABLE','requires_new_owner_key':False,'requires_passkey':False,'requires_original_review':True},
        {'id':'encrypted_owner_device_ed25519','purpose':'independent_key_possession_and_registration_request','state':'LEGACY_PROTOCOL_NOT_ACTIVE_IN_REGISTRAR_CLI','recommended_for_bootstrap':False,'requires_new_owner_key':None,'requires_passkey':False,'requires_original_review':True,'possession_is_authorization':False},
        {'id':'wordpress_oauth_owner_intent','purpose':'exact_staging_owner_intent','state':'NOT_A_FOUNDATIONAL_REGISTRATION_PROVIDER','requires_passkey':False,'requires_original_review':True},
        {'id':'vps_mcp_registered_principal','purpose':'host_transport_and_bound_execution','state':'NOT_AN_INDEPENDENT_OWNER_PROOF','requires_passkey':False,'requires_original_review':True},
        {'id':'independent_administrative_recovery','purpose':'original_authority_review','state':'NO_RECOVERY_PROVIDER_VERIFIED','requires_original_review':True},
        {'id':'passkey','purpose':'optional_future_identity_provider','state':'NO_ENROLLED_PROVIDER_VERIFIED','requires_original_review':True},
        {'id':'central_independent_bootstrap','purpose':'foundational_administrative_registration','state':'ISSUER_NOT_VERIFIED_BY_THIS_INTERFACE','requires_original_review':True,'approval_receiver_verified':False,'authorization_conferred':False},
    ]
    next_step='REFRESH_EXACT_SCOPE_OBSERVATION' if not row['observation_fresh'] else ('REVIEW_EXISTING_OWNER_AND_EXACT_SITE_BINDING' if state=='OWNER_IDENTITY_VERIFIED' else 'INDEPENDENT_ORIGINAL_REGISTRAR_REVIEW')
    guidance={
        'request_user_approval_now':False,
        'approval_receiver_verified':False,
        'user_action_state':'NO_VERIFIED_USER_ACTION',
        'responsibility':'technical_operator',
        'next_action': 'REFRESH_EXACT_SCOPE_OBSERVATION' if not row['observation_fresh'] else (
            'VERIFY_EXISTING_OWNER_SITE_BINDING' if state=='OWNER_IDENTITY_VERIFIED' else (
            'REVIEW_INDEPENDENT_OWNER_RECOVERY' if state=='OWNER_REVOKED' else
            'QUALIFY_FOUNDATIONAL_ADMINISTRATIVE_ISSUER')),
        'read_only':True,'authorization_conferred':False}
    return {'contract':'mad4b.owner-identity-options-review.v1','scope':scope,'site_uuid':row['site_uuid'],'owner_state':state,'observation_fresh':row['observation_fresh'],'options':options,'guidance':guidance,'next_step':next_step,'automatic_weaker_fallback':False,'passkey_mandatory':False,'review_only':True,'authorization_conferred':False,'enrollment_issued':False,'dispatch_attempted':False}

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('operation',choices=['discover','status','prepare','verify','reconcile','delegation-plan','identity-options']);p.add_argument('--scope');a=p.parse_args()
    if (a.operation=='discover')!=(a.scope is None):p.error('exact scope required for status/prepare only')
    try:
        now=int(time.time());rows=project(read_private(CENTRAL),read_private(FLEET),now);result=response(rows,a.operation,a.scope)
        if a.operation=='verify':
            if a.scope!='mad4b-central:staging':result['evidence_verification']={'state':'EXACT_SCOPE_SIGNED_READER_NOT_AVAILABLE','source_signature_verified':False,'v3_registration_verified':False}
            else:
                reader,binding=original_reader()
                result['evidence_verification']=verify_source(a.scope,rows[a.scope],read_private(RUNNER/'profile.json'),read_private(RUNNER/'latest-signed-current.json'),read_private(RUNNER/'latest-summary.json'),now,reader,binding)
        if a.operation=='reconcile':result['history_reconciliation']=reconcile_history(a.scope,rows[a.scope],read_original_archive())
        if a.operation=='delegation-plan':result['delegation_review']=delegation_review(rows,a.scope,read_private(DELEGATION_POLICY))
        if a.operation=='identity-options':
            result['identity_options']=identity_options(rows,a.scope,original_owner_status())
            result['authority_mode_review']=authority_mode_review()
            if a.scope=='mad4b-central:staging':
                bootstrap=original_bootstrap_preflight()
                result['identity_options']['bootstrap_preflight']=bootstrap
                for option in result['identity_options']['options']:
                    if option['id']=='central_independent_bootstrap':
                        option['registrar_preflight_verified']=True
                        option['registrar_state']=bootstrap['state']
                if bootstrap['state']=='SIGNED_GENESIS_VERIFIED_NOT_REGISTERED':
                    result['identity_options']['guidance']['next_action']='REVIEW_VERIFIED_GENESIS_FOR_ORIGINAL_REGISTRATION'
                project_bootstrap_handoff(result['identity_options'],original_bootstrap_handoff(),bootstrap)
        print(json.dumps(result,sort_keys=True))
    except (ValueError,KeyError,OSError,TypeError) as e:p.exit(2,'ENROLLMENT_ADVISORY_HOLD: '+str(e)+'\n')
if __name__=='__main__':main()
