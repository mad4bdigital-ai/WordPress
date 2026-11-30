#!/usr/bin/env python3
"""MAD4B per-site original-authority recovery. Original issuers alone grant.
Never alters host scope, manager assignment, site identity, or WordPress roles.
"""
import datetime as dt, fcntl, json, os, pathlib, re, stat, subprocess, sys, tempfile, time
BASE=pathlib.Path('/opt/mad4b-company-provisioning')
HOST=pathlib.Path('/opt/mad4b-company-transport/native-operator-v1/host-authority.json')
ROUTER=pathlib.Path('/opt/mad4b-company-transport/unified-execution-router-v1/policy.json')
ISSUER='/opt/mad4b-company-transport/broker-v1/native-company-wpcli-enroll.py'
HOST_PROOF='/opt/mad4b-company-transport/broker-v1/company-native-host-proof.py'
READBACK=str(BASE/'bin/company-original-core-channel-readback.py')
REPORT=BASE/'reports/company-original-authority-auto-recovery-current.json'
STATE=BASE/'reports/company-original-authority-auto-recovery-attempts.json'
WP=['docker','exec','-u','33:33','php-wkgtkzta35wkkgouwt6ruljc','/usr/local/bin/wp','--path=/var/www/html','--skip-themes']
RE=re.compile(r'^[a-z][a-z0-9-]{2,47}:(staging|production)$')
CONTRACT='mad4b.original-authority-auto-recovery.v1'
def protected(path):
    if path.is_symlink() or not path.is_file():raise RuntimeError('ORIGINAL_POLICY_FILE_MISSING')
    st=path.stat()
    if st.st_uid!=0 or stat.S_IMODE(st.st_mode)&0o077:raise RuntimeError('ORIGINAL_HOST_POLICY_NOT_PROTECTED')
    return json.loads(path.read_text())
def cmd(args,timeout=80):
    p=subprocess.run(args,text=True,capture_output=True,timeout=timeout,check=False)
    if p.returncode:raise RuntimeError('ORIGINAL_COMMAND_DENIED:'+str(p.stderr)[-170:])
    rows=[json.loads(s) for s in p.stdout.splitlines() if s.startswith('{')]
    if len(rows)!=1 or not isinstance(rows[0],dict):raise RuntimeError('ORIGINAL_COMMAND_RESPONSE_UNCERTAIN')
    return rows[0]
def atomic(path,obj):
    fd,tmp=tempfile.mkstemp(prefix='.original-auto-',dir=path.parent)
    try:
        with os.fdopen(fd,'w') as f:
            os.fchmod(f.fileno(),0o600)
            json.dump(obj,f,sort_keys=True,indent=2);f.write('\n');f.flush();os.fsync(f.fileno())
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def scope_ok(k,scopes):
    scope=scopes.get(k)
    if not isinstance(scope,dict):return False
    return (scope.get('allow_operator') is True
            and scope.get('allow_mutation') is True
            and (not k.endswith(':production') or scope.get('allow_production_mutation') is True))
def classify(row,scopes):
    k=row['company']+':'+row['environment']
    if k=='tours-central:staging':return 'CENTRAL_HOST_PRINCIPAL_SEPARATE'
    if not row['site_identity_registered']:return 'NEEDS_ORIGINAL_SIGNED_SITE_PROFILE'
    if not scope_ok(k,scopes):return 'NEEDS_ORIGINAL_HOST_SCOPE'
    grants=row['original_persistent_full_wpcli_grants']
    pending=row['original_matched_pending_transport_grant_pairs']
    active=row['original_matched_active_transport_grant_pairs']
    if grants==0 and pending==0 and active==0:return 'ELIGIBLE_FOR_ORIGINAL_ISSUER_PREFLIGHT'
    if grants>0 and pending+active>0:return 'ORIGINAL_GRANT_EXISTS'
    return 'ORIGINAL_GRANT_PAIR_REVIEW'
def original_status(c,e):
    d=cmd(WP+['mad4b','company-native-wpcli','status','--company='+c,'--environment='+e],40)
    if d.get('contract')!='mad4b.company-native-wpcli-enrollment.v1':
        raise RuntimeError('ORIGINAL_GRANT_STATUS_INVALID')
    return d
def host_status(c,e):
    d=cmd(WP+['mad4b','company-native-host-proof','status','--company='+c,'--environment='+e],40)
    if d.get('contract')!='mad4b.company-native-host-proof.v1':
        raise RuntimeError('ORIGINAL_HOST_PROOF_STATUS_INVALID')
    return d
def verify_enrolled(c,e):
    d=original_status(c,e)
    if d.get('state')!='ORIGINAL_305_PERSISTENT_PAIR_ENROLLED' or d.get('company')!=c or d.get('environment')!=e:
        raise RuntimeError('ORIGINAL_305_INDEPENDENT_READBACK_NOT_VERIFIED')
    return d
def remote_principal_route(row,scopes,routes):
    """Observe the same remote identity model as the original issuer.

    No policy or grant is changed here. Existing local recovery and the
    separately scheduled cross-SSH refresh remain independent.
    """
    k=row['company']+':'+row['environment'];scope=scopes.get(k,{});route=routes.get(k,{})
    if not isinstance(scope,dict) or not isinstance(route,dict):raise RuntimeError('REMOTE_ROUTE_CONTRACT_INVALID')
    remote=(isinstance(scope.get('registry_binding'),str) and scope['registry_binding'].startswith('hosting-')) or route.get('read_only_hostinger_binding') is True or any('hostinger' in str(p).lower() for p in route.get('providers',[]))
    if not remote:return None
    result={'principal_model':'signed_host_principal_v2','legacy_issuer_fallback':False,'grant_created':False,'host_proof_renewed':False,'native_job_executed':False,'production_content_mutated':False,'authorization_conferred':False,'existing_grants_modified':False}
    if row.get('site_identity_registered') is not True:
        state='NEEDS_ORIGINAL_SIGNED_SITE_PROFILE'
    elif not route or route.get('read_only_hostinger_binding') is not True:
        state='REMOTE_HOST_V2_ROUTER_OR_READ_AUTHORITY_REQUIRED'
    elif (not scope or scope.get('site_uuid')!=route.get('site_uuid') or scope.get('canonical_origin')!=route.get('canonical_origin') or route.get('company_id')!=row['company'] or route.get('environment')!=row['environment']):
        state='EXACT_REMOTE_HOST_PRINCIPAL_ROUTER_POLICY_DRIFT'
    elif scope.get('allow_pinned_wpcli_read') is not True or any(scope.get(p) is not False for p in ('allow_operator','allow_mutation','allow_production_mutation','allow_sql','allow_remote_shell')):
        state='EXACT_REMOTE_HOST_PRINCIPAL_POLICY_REVIEW_REQUIRED'
    else:
        state='REMOTE_HOST_V2_SIGNED_ISSUER_ADMISSION_REQUIRED'
    return dict(result,state=state,next_original_transition='ORIGINAL_SIGNED_HOST_ANCHOR_AND_V2_305_328_312_313_ACCEPTANCE')
def recover(row,scopes,attempts,routes=None):
    c,e=row['company'],row['environment'];k=c+':'+e
    if routes is not None:
        remote=remote_principal_route(row,scopes,routes)
        if remote is not None:
            if k in attempts:remote.update(state='AMBIGUOUS_PREVIOUS_ISSUER_ATTEMPT_HOLD',next_original_transition='ORIGINAL_INDEPENDENT_ISSUER_READBACK_REQUIRED')
            return remote
    action=classify(row,scopes)
    item={'state':action,'grant_created':False,'host_proof_renewed':False,
          'native_job_executed':False,'production_content_mutated':False}
    # A pending issuer outcome is not cleared by seeing a later active pair.
    # Preserve the incident and allow read-only observations of that exact
    # pair; never submit another enrollment or host attestation in this path.
    if k in attempts:
        item.update(state='AMBIGUOUS_PREVIOUS_ISSUER_ATTEMPT_HOLD',next_original_transition='ORIGINAL_INDEPENDENT_ISSUER_READBACK_REQUIRED',pending_attempt_preserved=True,existing_pair_verified=False,existing_host_proof_current=False)
        if action=='ORIGINAL_GRANT_EXISTS':
            try:
                verify_enrolled(c,e);item['existing_pair_verified']=True
                if e=='production':
                    proof=host_status(c,e)
                    item['existing_host_proof_current']=proof.get('verified') is True and proof.get('state')=='HOST_PROOF_VERIFIED_NATIVE_EXECUTOR_PENDING'
            except (RuntimeError,ValueError,subprocess.TimeoutExpired,OSError) as err:
                item['observation_error']=str(err)[:165]
        return item
    if action=='ORIGINAL_GRANT_PAIR_REVIEW':
        # The original enrollment slot may belong to the superseded WordPress
        # installation. Classify it separately so the job broker requests an
        # independently signed `rotate`, not a retry of an obsolete grant.
        current=original_status(c,e)
        if current.get('state')=='DENIED' and current.get('reason')=='COMPANY_SITE_BINDING_DRIFT':
            item.update(state='ORIGINAL_SIGNED_NEW_SITE_ROTATION_REQUIRED',
                next_original_transition='SIGN_NEW_NATIVE_305_ROTATE_WITH_CURRENT_SITE_UUID',
                original_grant_reused=False,original_grant_revocation_required=True,
                grant_created=False)
        return item
    if action=='ELIGIBLE_FOR_ORIGINAL_ISSUER_PREFLIGHT':
        planned=cmd([sys.executable,ISSUER,'plan','--company',c,'--environment',e],65)
        if (planned.get('state')!='ORIGINAL_NATIVE_SIGNED_ENROLLMENT_ADMISSIBLE'
            or planned.get('company')!=c or planned.get('environment')!=e
            or planned.get('original_manager_delegation_verified') is not True
            or planned.get('pinned_ed25519_signer_verified') is not True):
            raise RuntimeError('ORIGINAL_ISSUER_PREFLIGHT_NOT_ADMISSIBLE')
        attempts[k]={'state':'ISSUER_ATTEMPT_PENDING_INDEPENDENT_READBACK',
                     'created_utc':dt.datetime.now(dt.timezone.utc).isoformat()}
        atomic(STATE,attempts)
        emitted=cmd([sys.executable,ISSUER,'enroll','--company',c,'--environment',e],70)
        verify_enrolled(c,e)
        attempts.pop(k,None);atomic(STATE,attempts)
        item.update(state='ORIGINAL_305_ENROLLMENT_VERIFIED',
                    grant_created=emitted.get('grant_issued') is True)
        return item
    if action!='ORIGINAL_GRANT_EXISTS':return item
    verify_enrolled(c,e)
    if c=='tours-central':return item
    if e=='staging':
        item['state']='ORIGINAL_STAGING_CROSS_SSH_REFRESH_SERVICE'
        return item
    # Production same-host: prefer already installed exact signed proof issuer.
    proof=host_status(c,e)
    if proof.get('verified') is True and proof.get('state')=='HOST_PROOF_VERIFIED_NATIVE_EXECUTOR_PENDING':
        item['state']='ORIGINAL_SIGNED_HOST_PROOF_CURRENT'
        return item
    if proof.get('state')!='DENIED' or proof.get('reason') not in (
       'HOST_PROOF_NOT_FOUND','HOST_PROOF_ORIGINAL_PAIR_NO_LONGER_ELIGIBLE'):
        raise RuntimeError('HOST_PROOF_ERROR_REQUIRES_REVIEW')
    planned=cmd([sys.executable,HOST_PROOF,'plan','--company',c,'--environment',e],75)
    if (planned.get('state')!='INDEPENDENT_HOST_SITE_PROOF_READY'
        or planned.get('company')!=c or planned.get('environment')!=e
        or planned.get('original_persistent_305_pair_verified') is not True):
        raise RuntimeError('ORIGINAL_HOST_PROOF_PLAN_NOT_ADMISSIBLE')
    # Persist an uncertainty marker before the existing admitted publisher
    # is invoked. A timeout or mismatched readback must not cause replay.
    attempts[k]={'state':'HOST_PROOF_ATTEMPT_PENDING_INDEPENDENT_READBACK','created_utc':dt.datetime.now(dt.timezone.utc).isoformat()}
    atomic(STATE,attempts)
    issued=cmd([sys.executable,HOST_PROOF,'attest','--company',c,'--environment',e],95)
    verified=host_status(c,e)
    if (issued.get('state')!='HOST_PROOF_VERIFIED_NATIVE_EXECUTOR_PENDING'
        or verified.get('state')!='HOST_PROOF_VERIFIED_NATIVE_EXECUTOR_PENDING'
        or verified.get('verified') is not True):
        raise RuntimeError('ORIGINAL_HOST_PROOF_INDEPENDENT_READBACK_UNCERTAIN')
    attempts.pop(k,None);atomic(STATE,attempts)
    item.update(state='ORIGINAL_SIGNED_HOST_PROOF_RENEWED',host_proof_renewed=True)
    return item
def loop():
    policy=protected(HOST)
    mandate=json.loads((BASE/'policies/company-central-delegated-recovery-v1.json').read_text())
    if (policy.get('contract')!='mad4b.native-vps-operator.v1'
        or policy.get('revoked') is not False
        or mandate.get('contract')!='mad4b.company-central-delegated-recovery.v1'
        or mandate.get('may_issue_grants_from_this_policy') is not False):
        raise RuntimeError('ORIGINAL_POLICY_OR_MANDATE_UNTRUSTED')
    router=protected(ROUTER)
    if router.get('contract')!='mad4b.unified-execution-router.policy.v1' or not isinstance(router.get('targets'),dict):raise RuntimeError('ORIGINAL_ROUTER_POLICY_UNTRUSTED')
    inventory=cmd([sys.executable,READBACK],100)
    if (inventory.get('contract')!='mad4b.original-core-channel-aggregate.v1'
        or inventory.get('production_mutated') is not False
        or inventory.get('transport_or_grant_created') is not False
        or inventory.get('target_count')!=len(inventory.get('targets',[]))):
        raise RuntimeError('ORIGINAL_CORE_CATALOG_UNTRUSTED')
    attempts=json.loads(STATE.read_text()) if STATE.is_file() else {}
    seen=set();results={}
    for row in inventory['targets']:
        k=str(row.get('company'))+':'+str(row.get('environment'))
        if not RE.fullmatch(k) or k in seen:raise RuntimeError('ORIGINAL_SCOPE_INVALID_OR_DUPLICATE')
        seen.add(k)
        try:results[k]=recover(row,policy['scopes'],attempts,router['targets'])
        except (RuntimeError,ValueError,subprocess.TimeoutExpired,OSError) as err:
            results[k]={'state':'ISOLATED_ORIGINAL_AUTHORITY_BLOCK','reason':str(err)[:165],
                        'grant_created':False,'host_proof_renewed':False,
                        'native_job_executed':False,'production_content_mutated':False}
    output={'contract':CONTRACT,'state':'AUTOMATIC_ORIGINAL_AUTHORITY_CYCLE_COMPLETE',
        'observed_utc':dt.datetime.now(dt.timezone.utc).isoformat(),
        'company_count':len({k.split(':')[0] for k in seen}),'target_count':len(results),
        'targets':results,'independent_wordpress_readback_required':True,
        'no_new_host_scope_issued':True,'no_owner_impersonation':True,
        'native_job_dispatched':False,'production_content_mutated':False}
    atomic(REPORT,output)
    return output
def selftest():
    c=lambda grant: {'company':'alpha-company','environment':'production',
      'site_identity_registered':True,'original_persistent_full_wpcli_grants':grant,
      'original_matched_pending_transport_grant_pairs':0,'original_matched_active_transport_grant_pairs':0}
    ok={'alpha-company:production':{'allow_operator':True,'allow_mutation':True,
                                     'allow_production_mutation':True}}
    assert classify(c(0),ok)=='ELIGIBLE_FOR_ORIGINAL_ISSUER_PREFLIGHT'
    assert classify(c(0),{})=='NEEDS_ORIGINAL_HOST_SCOPE'
    assert classify(c(1),ok)=='ORIGINAL_GRANT_PAIR_REVIEW'
    assert classify({**c(0),'site_identity_registered':False},ok)=='NEEDS_ORIGINAL_SIGNED_SITE_PROFILE'
    assert classify({**c(1),'original_matched_pending_transport_grant_pairs':0},ok)=='ORIGINAL_GRANT_PAIR_REVIEW'
    assert classify({**c(0),'original_matched_pending_transport_grant_pairs':1},ok)=='ORIGINAL_GRANT_PAIR_REVIEW'
    return {'state':'SELFTEST_PASS','checks':5,'grant_issued':False}
def main():
    if sys.argv[1:]==['selftest']:
        print(json.dumps(selftest()));return
    if sys.argv[1:]!=['run']:raise SystemExit('RUN_OR_SELFTEST_REQUIRED')
    if os.geteuid()!=0:raise RuntimeError('ROOT_ORIGINAL_OPERATOR_REQUIRED')
    REPORT.parent.mkdir(parents=True,exist_ok=True)
    with open('/run/lock/mad4b-original-authority-auto-recovery.lock','a+') as lk:
        fcntl.flock(lk,fcntl.LOCK_EX|fcntl.LOCK_NB)
        print(json.dumps(loop(),sort_keys=True))
if __name__=='__main__':main()
