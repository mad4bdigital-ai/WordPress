#!/usr/bin/env python3
"""Source-separated MAD4B operation policy projection for all registered tenants.

Original Core WP resolver is the operation decision authority. Universal
Resolver's operations are legacy observer/SSH transport capabilities ONLY.
Original 305 is a separate native transport/grant signal. No writes or grants.
"""
import argparse,datetime,hashlib,json,os,pathlib,re,subprocess,sys,tempfile,fcntl
ROOT=pathlib.Path('/opt/mad4b-company-provisioning')
LEGACY=pathlib.Path('/opt/mad4b-company-transport/universal-runtime-v1/policy.json')
REPORT=ROOT/'reports/company-unified-operation-policy-current.json'
CMD_CORE=ROOT/'bin/company-original-core-channel-readback.py'
CODE=re.compile(r'^[a-z][a-z0-9-]{2,47}$')
UUID=re.compile(r'^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$',re.I)
OPERATIONS=('plugin.install','content.write')
WP=r'''
if(DB_NAME!=='etg_commerce_staging'||wp_get_environment_type()!=='staging'
 ||untrailingslashit(home_url('/'))!=='https://tours.dev.mad4b.com')
 WP_CLI::error('EXACT_ORIGINAL_CENTRAL_RUNTIME_REQUIRED');
if(!class_exists('MAD4B_Company_Environment_Registry_V2',false)
 ||!class_exists('MAD4B_Company_Execution_Resolver_V1',false))
 WP_CLI::error('ORIGINAL_OPERATION_RESOLVER_NOT_LOADED');
$rows=MAD4B_Company_Environment_Registry_V2::discover();
$out=[];
foreach($rows as $company=>$entry){
 if(!is_string($company)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company))
   WP_CLI::error('ORIGINAL_COMPANY_ID_INVALID');
 foreach((array)($entry['environments']??[]) as $env=>$site) {
  if(!in_array($env,['staging','production'],true)||!is_array($site))continue;
  $operations=[];
  foreach(['plugin.install','content.write'] as $op) {
   $p=MAD4B_Company_Execution_Resolver_V1::plan($company,$env,$op);
   if(!is_array($p))WP_CLI::error('ORIGINAL_RESOLVER_PLAN_NOT_OBJECT');
   $operations[$op]=[
    'state'=>$p['state']??null,'selected_channel'=>$p['selected_channel']??null,
    'execution_allowed'=>($p['execution_allowed']??false)===true,
    'remote_write_permitted'=>($p['remote_write_permitted']??false)===true,
    'readback_required'=>($p['readback_required']??false)===true,
    'site_uuid'=>$p['site_uuid']??null,
    'canonical_origin'=>$p['canonical_origin']??null,
    'blockers'=>$p['blockers']??[],
    'contract'=>$p['contract']??null,'company_id'=>$p['company_id']??null,
    'environment'=>$p['environment']??null,'intent'=>$p['intent']??null,
    'native_job_submission_ready'=>$p['native_job_submission_ready']??null,
    'selected_submission_channel'=>$p['selected_submission_channel']??null,
    'submission_blockers'=>$p['submission_blockers']??null,
    'execution_blockers'=>$p['execution_blockers']??null,
    'original_305_313_submission_is_execution_authority'=>$p['original_305_313_submission_is_execution_authority']??null];
  }
  $out[]=['company'=>$company,'environment'=>$env,
    'site_uuid'=>$site['site_uuid']??null,
    'canonical_origin'=>$site['canonical_origin']??null,
    'original_operations'=>$operations];
 }
}
echo wp_json_encode(['contract'=>'mad4b.original-operation-admission-projection.v1',
 'central_origin'=>untrailingslashit(home_url('/')),
 'target_count'=>count($out),'targets'=>$out,
 'grant_issued'=>false,'operation_executed'=>false,'production_mutated'=>false],
 JSON_UNESCAPED_SLASHES);
'''
def load_json(path):
    if not path.is_file() or path.is_symlink():raise RuntimeError('SOURCE_NOT_REGULAR_FILE')
    return json.loads(path.read_text())
def original_rows():
    p=subprocess.run(['docker','exec','-u','33:33','etg-commerce-staging-php',
      'php','-d','memory_limit=512M','/usr/local/bin/wp','eval',WP,
      '--path=/var/www/html','--skip-themes'],capture_output=True,text=True,timeout=115)
    if p.returncode:raise RuntimeError('ORIGINAL_OPERATION_PLAN_READ_FAILED:'+p.stderr[-180:])
    rows=[x for x in p.stdout.splitlines() if x.startswith('{')]
    if len(rows)!=1:raise RuntimeError('ORIGINAL_OPERATION_PLAN_JSON_NOT_EXACT')
    obj=json.loads(rows[0])
    if (obj.get('contract')!='mad4b.original-operation-admission-projection.v1'
        or obj.get('central_origin')!='https://tours.dev.mad4b.com'
        or obj.get('target_count')!=len(obj.get('targets',[]))
        or obj.get('grant_issued') is not False
        or obj.get('operation_executed') is not False
        or obj.get('production_mutated') is not False):
        raise RuntimeError('ORIGINAL_OPERATION_PLAN_CONTRACT_DRIFT')
    return obj
def original_305():
    p=subprocess.run([sys.executable,str(CMD_CORE)],capture_output=True,text=True,timeout=145)
    if p.returncode:raise RuntimeError('ORIGINAL_305_READ_FAILED:'+p.stderr[-150:])
    d=json.loads(p.stdout)
    if (d.get('contract')!='mad4b.original-core-channel-aggregate.v1'
        or d.get('target_count')!=len(d.get('targets',[]))
        or d.get('production_mutated') is not False
        or d.get('transport_or_grant_created') is not False):
        raise RuntimeError('ORIGINAL_305_CONTRACT_INVALID')
    return d
def classify_legacy(v):
    if v is None:return {'scope':'NOT_IN_LEGACY_TRANSPORT_REGISTRY',
       'transport_capabilities':[],'native_execution_granted_by_legacy':False}
    if not isinstance(v,dict) or not isinstance(v.get('operations'),list):
        raise RuntimeError('LEGACY_TRANSPORT_SCOPE_INVALID')
    ops=v['operations']
    if any(not isinstance(x,str) or not re.fullmatch('[a-z_]+:[a-z0-9_]+',x) for x in ops):
        raise RuntimeError('LEGACY_TRANSPORT_CAPABILITY_FORMAT_INVALID')
    if len(set(ops))!=len(ops):raise RuntimeError('LEGACY_DUPLICATE_TRANSPORT_CAPABILITY')
    if v.get('release_observer') and ops:
        raise RuntimeError('READ_ONLY_OBSERVER_CLAIMS_MUTATING_CAPABILITIES')
    kind=('READ_ONLY_RELEASE_OBSERVER' if v.get('release_observer') else
          'EXACT_LEGACY_TRANSPORT_CAPABILITIES' if ops else 'LEGACY_SCOPE_EMPTY')
    return {'scope':kind,'transport_capabilities':sorted(ops),
      'native_execution_granted_by_legacy':False}
def operation_decision(op,site,plan):
    if op not in OPERATIONS:raise RuntimeError('UNKNOWN_OPERATION')
    if not isinstance(plan,dict):raise RuntimeError('ORIGINAL_OPERATION_PLAN_INVALID')
    origin=site.get('canonical_origin');uuid=site.get('site_uuid')
    exact=(isinstance(uuid,str) and UUID.fullmatch(uuid) is not None
        and isinstance(origin,str) and origin.startswith('https://')
        and '/' not in origin[8:])
    if not exact:return {'state':'SITE_IDENTITY_PENDING',
       'authority_source':'ORIGINAL_COMPANY_CORE_OPERATION_RESOLVER',
       'eligible_for_native_wordpress_operation':False,
       'blockers':['site_identity_unverified']}
    if plan.get('execution_allowed') is True or plan.get('remote_write_permitted') is True:
        if plan.get('site_uuid')!=uuid or plan.get('canonical_origin')!=origin:
            raise RuntimeError('AUTHORIZING_ORIGINAL_OPERATION_SITE_SCOPE_MISMATCH')
    core_ready=(plan.get('state')=='READY_FOR_EXACT_NATIVE_WRITE'
       and plan.get('selected_channel')=='native_company_wordpress_write'
       and plan.get('execution_allowed') is True
       and plan.get('remote_write_permitted') is True
       and plan.get('readback_required') is True
       and plan.get('site_uuid')==uuid and plan.get('canonical_origin')==origin)
    # Preserve the original submission stage without granting execution.
    submission_ready=(plan.get('contract')=='mad4b.company.execution-plan.v1'
       and plan.get('company_id')==site.get('company')
       and plan.get('environment')==site.get('environment')
       and plan.get('intent')==op
       and plan.get('site_uuid')==uuid and plan.get('canonical_origin')==origin
       and plan.get('state')=='READY_FOR_EXACT_NATIVE_JOB_SUBMISSION'
       and plan.get('native_job_submission_ready') is True
       and plan.get('selected_submission_channel')=='original_native_wpcli_305_312_313'
       and plan.get('submission_blockers')==[]
       and plan.get('execution_allowed') is False
       and plan.get('remote_write_permitted') is False
       and plan.get('readback_required') is True
       and plan.get('original_305_313_submission_is_execution_authority') is False)
    return {'state':'ORIGINAL_OPERATION_PLAN_ELIGIBLE_FURTHER_WORDPRESS_ADMISSION' if core_ready
        else ('ORIGINAL_JOB_SUBMISSION_PREFLIGHT_READY' if submission_ready
              else 'ORIGINAL_OPERATION_AUTHORITY_PENDING'),
      'original_plan_state':plan.get('state'),
      'authority_source':'ORIGINAL_COMPANY_CORE_OPERATION_RESOLVER',
      'eligible_for_native_wordpress_operation':core_ready,
      'original_job_submission_preflight_ready':submission_ready,
      'submission_channel':plan['selected_submission_channel'] if submission_ready else None,
      'submission_is_execution_authority':False,
      'submission_blockers':plan['submission_blockers'] if isinstance(plan.get('submission_blockers'),list) else None,
      'execution_blockers':plan['execution_blockers'] if isinstance(plan.get('execution_blockers'),list) else None,
      'independent_operation_apply_verified':False,
      'blockers':plan.get('blockers',[]) if isinstance(plan.get('blockers'),list) else ['original_plan_blockers_invalid']}
def project(plans,grants,legacy):
    if plans.get('target_count')!=len(plans.get('targets',[])) or (grants is not None and grants.get('target_count')!=len(grants.get('targets',[]))):
        raise RuntimeError('TARGET_COUNT_INVALID')
    if legacy.get('contract')!='mad4b.universal-runtime-reconciler.v1':
        raise RuntimeError('LEGACY_TRANSPORT_POLICY_CONTRACT_INVALID')
    if legacy.get('authority_model')!='identity_proof_plus_capability_specific_provider_authority':
        raise RuntimeError('LEGACY_TRANSPORT_AUTHORITY_MODEL_INVALID')
    grantindex={}
    for item in grants['targets'] if grants is not None else []:
        key=item['company']+':'+item['environment']
        if key in grantindex:raise RuntimeError('ORIGINAL_305_DUPLICATE_SITE')
        grantindex[key]=item
    seen=set();out=[]
    for site in plans['targets']:
        company,env=site.get('company'),site.get('environment')
        if not isinstance(company,str) or not CODE.fullmatch(company) or env not in ('staging','production'):
            raise RuntimeError('ORIGINAL_OPERATION_SITE_KEY_INVALID')
        key=company+':'+env
        if key in seen:raise RuntimeError('ORIGINAL_OPERATION_DUPLICATE_SITE')
        seen.add(key)
        if grants is not None and key not in grantindex:raise RuntimeError('ORIGINAL_305_AND_RESOLVER_TARGET_MISMATCH')
        old=legacy.get('scopes',{}).get(key)
        if old is not None and (old.get('site_uuid')!=site.get('site_uuid')
          or old.get('canonical_origin')!=site.get('canonical_origin') or old.get('environment')!=env):
            raise RuntimeError('LEGACY_OBSERVER_AND_ORIGINAL_CORE_SITE_MISMATCH')
        g=grantindex.get(key,{})
        pair_count=g.get('original_matched_active_transport_grant_pairs',0)
        if not isinstance(pair_count,int) or isinstance(pair_count,bool) or pair_count<0:
            raise RuntimeError('ORIGINAL_ACTIVE_PAIR_COUNT_INVALID')
        ops=site.get('original_operations')
        if not isinstance(ops,dict) or set(ops)!=set(OPERATIONS):
            raise RuntimeError('ORIGINAL_OPERATION_SET_INVALID')
        out.append({'target':key,'site_uuid':site.get('site_uuid'),
          'canonical_origin':site.get('canonical_origin'),
          'identity_registered_by_original_305':g.get('site_identity_registered') is True if grants is not None else None,
          'original_305_observation_state':'OBSERVED' if grants is not None else 'UNAVAILABLE',
          'legacy_transport':classify_legacy(old),
          'original_305_native_ssh_active_pair_present':pair_count>0 if grants is not None else None,
          'original_305_native_ssh_pending_pair_count':g.get('original_matched_pending_transport_grant_pairs',0) if grants is not None else None,
          'operations':{op:operation_decision(op,site,ops[op]) for op in OPERATIONS},
          'legacy_operations_are_not_native_write_grants':True,
          'grant_or_job_issued_by_projection':False,
          'original_312_job_verified_by_projection':False,
          'original_313_receipt_verified_by_projection':False,
          'production_mutated':False})
    if grants is not None and seen!=set(grantindex):raise RuntimeError('ORIGINAL_305_AND_RESOLVER_CATALOG_DIFFER')
    return {'contract':'mad4b.unified-operation-policy-projection.v1',
      'status':'ORIGINAL_CORE_AND_LEGACY_TRANSPORT_SEMANTICS_SEPARATED',
      'original_authority':'live_mad4b_company_execution_resolver',
      'native_ssh_grant_authority':'original_core_305_transport_grant',
      'host_authority_required_globally':False,
      'operation_specific_admission_required':True,
      'standing_policy_changed':False,
      'original_305_observation_state':'OBSERVED' if grants is not None else 'UNAVAILABLE',
      'legacy_transport_authority':'transport_capabilities_only',
      'company_count':len({x['target'].split(':')[0] for x in out}),
      'target_count':len(out),'targets':sorted(out,key=lambda x:x['target']),
      'grants_created':False,'operations_executed':False,'production_mutated':False,
      'observed_utc':datetime.datetime.now(datetime.timezone.utc).isoformat()}
def selftest():
    site={'site_uuid':'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
      'canonical_origin':'https://staging.example.org'}
    plans={'target_count':1,'targets':[{'company':'sample','environment':'staging',
      **site,'original_operations':{op:{'state':'BLOCKED_MISSING_AUTHORITY',
      'execution_allowed':False,'remote_write_permitted':False,'blockers':['missing_owner']}
      for op in OPERATIONS}}]}
    grants={'target_count':1,'targets':[{'company':'sample','environment':'staging',
      'site_identity_registered':True,'original_matched_active_transport_grant_pairs':0}]}
    legacy={'contract':'mad4b.universal-runtime-reconciler.v1',
      'authority_model':'identity_proof_plus_capability_specific_provider_authority',
      'scopes':{'sample:staging':{**site,'environment':'staging','operations':[],
       'release_observer':'test_observer'}}}
    x=project(plans,grants,legacy)['targets'][0]
    assert x['legacy_transport']['scope']=='READ_ONLY_RELEASE_OBSERVER'
    assert x['operations']['plugin.install']['eligible_for_native_wordpress_operation'] is False
    n=2
    legacy['scopes']['sample:staging'].update({'operations':['remote_exec:site_root'],'release_observer':None})
    x=project(plans,grants,legacy)['targets'][0]
    assert x['legacy_transport']['scope']=='EXACT_LEGACY_TRANSPORT_CAPABILITIES'
    assert not x['operations']['plugin.install']['eligible_for_native_wordpress_operation']
    n+=2
    grants['targets'][0]['original_matched_active_transport_grant_pairs']=1
    x=project(plans,grants,legacy)['targets'][0]
    assert x['original_305_native_ssh_active_pair_present'] is True
    assert not x['operations']['content.write']['eligible_for_native_wordpress_operation']
    n+=2
    op=plans['targets'][0]['original_operations']['plugin.install']
    op.update({'state':'READY_FOR_EXACT_NATIVE_WRITE',
      'selected_channel':'native_company_wordpress_write','execution_allowed':True,
      'remote_write_permitted':True,'readback_required':True,**site})
    x=project(plans,grants,legacy)['targets'][0]
    assert x['operations']['plugin.install']['eligible_for_native_wordpress_operation'] is True
    assert x['operations']['plugin.install']['independent_operation_apply_verified'] is False
    n+=2
    op['site_uuid']='bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb'
    try:project(plans,grants,legacy)
    except RuntimeError as e:assert 'SCOPE_MISMATCH' in str(e)
    else:raise AssertionError('WRONG_SITE_WRITE_AUTHORITY_ACCEPTED')
    n+=1
    op['site_uuid']=site['site_uuid']
    legacy['scopes']['sample:staging']['release_observer']='test_observer'
    try:project(plans,grants,legacy)
    except RuntimeError as e:assert 'OBSERVER_CLAIMS' in str(e)
    else:raise AssertionError('READONLY_OBSERVER_WRITE_ACCEPTED')
    n+=1
    return {'state':'SELFTEST_PASS','tests':n,'original_grants_created':False}
def observe_policy():
    plans=original_rows()
    # Transport availability is advisory. A failed transport observation does
    # not erase exact independent WP plans or create any authority.
    # Malformed/inconsistent returned evidence still fails validation.
    try:
        grants=original_305()
    except (OSError,subprocess.TimeoutExpired) as exc:
        grants=None
    except RuntimeError as exc:
        if not str(exc).startswith('ORIGINAL_305_READ_FAILED:'):raise
        grants=None
    return project(plans,grants,load_json(LEGACY))

def main():
    ap=argparse.ArgumentParser();ap.add_argument('action',choices=['selftest','once'])
    args=ap.parse_args()
    if args.action=='selftest':print(json.dumps(selftest()));return
    with open('/run/lock/mad4b-unified-operation-policy.lock','a+') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        obj=observe_policy()
        REPORT.parent.mkdir(exist_ok=True,parents=True)
        fd,tmp=tempfile.mkstemp(prefix='.unified-operation-',dir=REPORT.parent)
        try:
            with os.fdopen(fd,'w') as f:
                json.dump(obj,f,indent=2);f.write('\n');f.flush();os.fsync(f.fileno())
            os.chmod(tmp,0o600);os.replace(tmp,REPORT)
        finally:
            if os.path.exists(tmp):os.unlink(tmp)
        print(json.dumps({'state':obj['status'],'company_count':obj['company_count'],
          'target_count':obj['target_count'],'source':'original_core_live',
          'legacy_operations_granted_native_write':False,
          'grants_created':False,'production_mutated':False,'report':str(REPORT)}))
if __name__=='__main__':
    try:main()
    except (ValueError,RuntimeError,KeyError,OSError,subprocess.SubprocessError,AssertionError) as e:
        print('UNIFIED_OPERATION_POLICY_FAIL_CLOSED:'+str(e)[:220],file=sys.stderr)
        sys.exit(2)
