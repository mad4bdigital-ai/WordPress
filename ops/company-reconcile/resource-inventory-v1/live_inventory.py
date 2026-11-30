"""Host-side read-only registered environment inventory using the existing pinned Cross-SSH reader.

Run from an exact reviewed source tree; never use a caller-provided PHP command,
SSH endpoint, target database name, or WordPress filesystem path.
"""
import argparse,importlib.util,json,os,re,subprocess
from pathlib import Path
from compare import plan
HERE=Path(__file__).resolve().parent
ROOT=HERE.parents[2]
CENTRAL=['docker','exec','-u','33:33','php-wkgtkzta35wkkgouwt6ruljc','wp','eval']
def central(php):
    raw=subprocess.check_output(CENTRAL+[php,'--path=/var/www/html','--skip-themes'],text=True,timeout=55)
    rows=[line for line in raw.splitlines() if line.startswith('{')]
    if len(rows)!=1:raise ValueError('CENTRAL_JSON_NOT_EXACT')
    return json.loads(rows[0])
def host_reader():
    reader=ROOT/'ops/company-readiness-workflow/cross-ssh-host-proof-v1/company-native-host-proof-cross-ssh.py'
    spec=importlib.util.spec_from_file_location('registered_cross_ssh_reader',reader)
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
    if os.geteuid()!=0:raise ValueError('EXACT_HOST_SCOPE_REQUIRED')
    policy=json.loads(m.root_file(m.POLICY,65536))
    if policy.get('contract')!='mad4b.native-vps-operator.v1' or policy.get('host_id')!='srv2030908' or policy.get('revoked') is not False:raise ValueError('HOST_POLICY_INVALID')
    return m, policy

def registered_environments():
    # The original central registry, not transport enrollment, defines the fleet.
    return central("""
$out=[];
foreach(MAD4B_Company_Environment_Registry_V2::discover() as $company=>$row){
 foreach($row['environments'] as $env=>$t){
  $out[$company.':'.$env]=['company'=>$company,'environment'=>$env,
   'origin'=>$t['canonical_origin']??null,'site_uuid'=>$t['site_uuid']??null];
 }
}
echo wp_json_encode((object)$out);
""")

def local_bindings(m):
    path=m.ROOT/'native-operator-v1/target-runtime-bindings.v1.json'
    data=json.loads(m.root_file(path,65536))
    if data.get('contract')!='mad4b.company-native-target-runtime-bindings.v1' or data.get('host_id')!='srv2030908':
        raise ValueError('ORIGINAL_LOCAL_RUNTIME_REGISTRY_INVALID')
    return data['targets']

def local_operator():
    path=ROOT/'ops/company-readiness-workflow/unified-operation-policy/company-site-operator/company-site-operator-v1.py'
    spec=importlib.util.spec_from_file_location('original_company_site_operator',path)
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
    return m

def local_resource_read(identity):
    return local_fixed_read(identity,(HERE/'inventory-read.php').read_text().removeprefix('<?php'))

def local_fixed_read(identity,php):
    # Use the original exact-container resolver and its native profile checks.
    # The inventory payload is source-owned and not accepted as caller input.
    m=local_operator()
    row={'site_uuid':identity['site_uuid'],'canonical_origin':identity['origin'],'environment':identity['environment']}
    try:
        container,before=m.exact_container(row)
    except (m.Blocked,m.Deferred) as exc:
        raise ValueError('ORIGINAL_LOCAL_RUNTIME_BINDING_UNAVAILABLE') from exc
    try:
        target=m.wp(container,['eval',php],75)
        after=m.origin_proof(container)
    except (m.Blocked,m.Deferred) as exc:
        raise ValueError('ORIGINAL_LOCAL_RESOURCE_READ_FAILED') from exc
    if before!=after:
        raise ValueError('LOCAL_PROFILE_CHANGED_DURING_RESOURCE_READ')
    return target

def reader_selection(identity, scope, local_binding=None):
    # Reader availability is distinct from discovery, identity, and mutation.
    if not identity.get('site_uuid') or not identity.get('origin'):
        return 'REGISTERED_IDENTITY_INCOMPLETE'
    if identity['company']=='tours-central' and identity['environment']=='staging':
        return 'CENTRAL_SOURCE'
    if not isinstance(scope,dict):
        return 'EXACT_HOST_SCOPE_NOT_REGISTERED'
    if not scope.get('registry_binding'):
        if (scope.get('allow_operator') is True and isinstance(local_binding,dict)
            and local_binding.get('site_uuid')==identity['site_uuid']
            and local_binding.get('canonical_origin')==identity['origin']
            and isinstance(local_binding.get('target_container'),str)
            and not local_binding.get('transport_kind')):
            return 'ORIGINAL_LOCAL_WPCLI_READ'
        return 'NATIVE_LOCAL_RESOURCE_READER_NOT_QUALIFIED'
    if identity['environment']!='staging':
        # The existing pinned reader explicitly admits staging only.
        # Do not use its staging registration on another environment.
        return 'NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED'
    if identity['site_uuid']!=scope.get('site_uuid') or identity['origin']!=scope.get('canonical_origin'):
        return 'CENTRAL_AND_HOST_SCOPE_MISMATCH'
    return 'PINNED_STAGING_READ'

def source_snapshot():
    php=(HERE/'inventory-read.php').read_text().removeprefix('<?php')
    return central(php)

def pinned_resource_available(identity,scope):
    if not isinstance(scope,dict) or scope.get('allow_pinned_wpcli_read') is not True:
        return False
    original=local_operator().original_router()
    if not callable(getattr(original,'resource_inventory_status',None)) or not callable(getattr(original,'resource_inventory',None)):
        return False
    key=identity['company']+':'+identity['environment']
    result=original.resource_inventory_status(key)
    return (isinstance(result,dict) and result.get('state')=='RESOURCE_OPERATION_ADMITTED'
            and result.get('operation')=='wordpress.resource.inventory.read'
            and result.get('target')==key and result.get('provider')=='hostinger_pinned_read'
            and result.get('authorizing') is False
            and result.get('site_uuid')==identity['site_uuid']
            and result.get('canonical_origin')==identity['origin']
            and result.get('environment')==identity['environment'])

def resource_reader_selection(identity,scope,local_binding=None):
    # Operation-specific discovery, not a grant. The generic reader selector
    # remains unchanged for provider-plan and database-session consumers.
    state=reader_selection(identity,scope,local_binding)
    if state=='NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED' and pinned_resource_available(identity,scope):
        return 'ORIGINAL_PINNED_RESOURCE_READ'
    return state

def collect(company, previous=None, *, environment='staging', source=None, registry=None):
    m, policy=host_reader()
    if not m.CNAME.fullmatch(company):
        raise ValueError('EXACT_HOST_SCOPE_REQUIRED')
    registry=registered_environments() if registry is None else registry
    identity=registry.get(company+':'+environment)
    if not isinstance(identity,dict) or identity.get('company')!=company or identity.get('environment')!=environment:
        raise ValueError('EXACT_REGISTERED_ENVIRONMENT_REQUIRED')
    scope=policy['scopes'].get(company+':'+environment)
    binding=local_bindings(m).get(company+':'+environment) if isinstance(scope,dict) and not scope.get('registry_binding') else None
    selected=resource_reader_selection(identity,scope,binding)
    if selected=='ORIGINAL_LOCAL_WPCLI_READ':
        target=local_resource_read(identity)
    elif selected=='PINNED_STAGING_READ':
        php=(HERE/'inventory-read.php').read_text().removeprefix('<?php')
        target,_=m.remote_wordpress_read(scope,company,environment,php)
    elif selected=='ORIGINAL_PINNED_RESOURCE_READ':
        original=local_operator().original_router()
        target=original.resource_inventory(company+':'+environment)
    else:
        raise ValueError(selected)
    if source is None:source=source_snapshot()
    completeness=json.loads((ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json').read_text())
    return plan(source,target,completeness,identity['site_uuid'],identity['origin'],previous,expected_environment=environment)

def original_pinned_identity_read(identity):
    """Observe the existing narrow read route, not a resource inventory grant."""
    original=local_operator().original_router()
    key=identity['company']+':'+identity['environment']
    policy=original.load()
    scope=policy.get('targets',{}).get(key)
    if not isinstance(scope,dict) or any(scope.get(k)!=v for k,v in (
        ('site_uuid',identity['site_uuid']),('canonical_origin',identity['origin']),
        ('environment',identity['environment']))):
        return {'state':'ORIGINAL_ROUTE_SCOPE_MISSING_OR_MISMATCHED','identity_verified':False}
    decision=original.plan(key,policy=policy,operation='wordpress.home.read')
    exact=(decision.get('contract')=='mad4b.unified-execution-router.v1'
           and decision.get('target')==key
           and decision.get('site_uuid')==identity['site_uuid']
           and decision.get('canonical_origin')==identity['origin']
           and decision.get('environment')==identity['environment']
           and decision.get('operation')=='wordpress.home.read'
           and decision.get('state')=='READY'
           and decision.get('selected_lane')=='hostinger_pinned_read'
           and decision.get('binding_evidence')=='ORIGINAL_SCOPE_PINNED_HOSTINGER_LIVE_WORDPRESS'
           and decision.get('production_mutation') is False
           and decision.get('effect_state')=='NOT_STARTED')
    return {'state':'PINNED_LIVE_IDENTITY_VERIFIED' if exact else 'PINNED_IDENTITY_NOT_VERIFIED',
            'identity_verified':exact,
            'operation':'wordpress.home.read',
            'allowed_read_operations':sorted(op for op in policy.get('allowed_read_operations',[]) if original.operation_allowed(policy,op)),
            'resource_inventory_authorized':False,'mutation_performed':False}

def collect_fleet(staging_only=False):
    m, policy=host_reader()
    registry=registered_environments()
    bindings=local_bindings(m)
    reports,errors,coverage={},{},{}
    source=source_snapshot()
    for key, identity in sorted(registry.items()):
        if staging_only and identity.get('environment')!='staging':continue
        scope=policy['scopes'].get(key)
        state=reader_selection(identity,scope,bindings.get(key))
        coverage[key]={**identity,'reader_state':state,'comparison_completed':False,'authorizing':False}
        if state=='CENTRAL_SOURCE':
            if (source.get('site_uuid')==identity.get('site_uuid') and
                source.get('origin')==identity.get('origin') and
                source.get('environment')==identity.get('environment') and source.get('enrolled') is True):
                coverage[key]['reader_state']='SOURCE_VERIFIED'
            else:
                coverage[key]['reader_state']='CENTRAL_SOURCE_IDENTITY_MISMATCH'
                errors[key]='CENTRAL_SOURCE_IDENTITY_MISMATCH'
            continue
        if state=='NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED' and scope.get('allow_pinned_wpcli_read') is True:
            try:
                state=resource_reader_selection(identity,scope,bindings.get(key))
                coverage[key]['reader_state']=state
            except (ValueError,RuntimeError,OSError,KeyError) as exc:
                coverage[key]['resource_admission_error']=type(exc).__name__
        if state=='NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED' and scope.get('allow_pinned_wpcli_read') is True:
            try:
                coverage[key]['identity_readback']=original_pinned_identity_read(identity)
            except Exception as exc:
                # Keep bounded identity observation failure separate from inventory coverage.
                coverage[key]['identity_readback']={'state':'ORIGINAL_PINNED_READ_UNAVAILABLE','identity_verified':False,'error_type':type(exc).__name__}
        if state not in ('PINNED_STAGING_READ','ORIGINAL_LOCAL_WPCLI_READ','ORIGINAL_PINNED_RESOURCE_READ'):continue
        try:
            reports[key]=collect(identity['company'],environment=identity['environment'],source=source,registry=registry)
            coverage[key]['comparison_completed']=True
            coverage[key]['reader']=state
            coverage[key]['reader_state']='INVENTORY_COMPARED'
        except (ValueError,KeyError,RuntimeError,OSError,subprocess.SubprocessError) as exc:
            errors[key]=type(exc).__name__
            coverage[key]['reader_state']='READ_FAILED'
    unresolved=[k for k,v in coverage.items() if v['reader_state'] not in ('INVENTORY_COMPARED','SOURCE_VERIFIED')]
    identity_verified=[k for k,v in coverage.items() if v['reader_state'] in ('INVENTORY_COMPARED','SOURCE_VERIFIED')
                       or v.get('identity_readback',{}).get('identity_verified') is True]
    return {'reports':reports,'errors':errors,'coverage':coverage,'unresolved_environments':unresolved,
            'identity_verified_environments':identity_verified,
            'complete_identity_coverage':bool(coverage) and len(identity_verified)==len(coverage),
            'complete_environment_coverage':bool(coverage) and not unresolved and not errors,
            'read_only':True,'mutation_performed':False,'authorizing':False}

def provider_plan_payload(provider, capability='', ability=''):
    # Only bounded identifiers can be interpolated into a fixed read callback.
    if not isinstance(provider,str) or not re.fullmatch(r'[a-z0-9_-]{1,64}',provider):
        raise ValueError('PROVIDER_SELECTOR_INVALID')
    if not isinstance(capability,str) or (capability and not re.fullmatch(r'[a-z0-9._-]{1,100}',capability)):
        raise ValueError('CAPABILITY_SELECTOR_INVALID')
    if not isinstance(ability,str) or (ability and not re.fullmatch(r'[A-Za-z0-9._/-]{1,160}',ability)):
        raise ValueError('ABILITY_SELECTOR_INVALID')
    selectors={'provider_id':provider,'capability_id':capability,'ability':ability}
    encoded=json.dumps(selectors,separators=(',',':'))
    return '''
if (!class_exists('MAD4B_SCP_Site_Profile') || !class_exists('MAD4B_SCP_Policy') ||
    MAD4B_SCP_Policy::can_read() !== true ||
    !is_callable(['MAD4B_SCP_Provider_Compatibility_Certification','recertification_plan']))
    WP_CLI::error('original provider read unavailable');
$plan=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(json_decode('''+"'"+encoded+"'"+''',true));
echo wp_json_encode(['site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),
    'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),
    'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),'plan'=>$plan]);
'''

def validate_provider_observation(identity, response, provider, capability='', ability=''):
    if not isinstance(response,dict) or response.get('enrolled') is not True or any(
        response.get(k)!=identity.get(k) for k in ('site_uuid','origin','environment')):
        raise ValueError('PROVIDER_OBSERVATION_IDENTITY_MISMATCH')
    plan=response.get('plan')
    if (not isinstance(plan,dict) or plan.get('contract')!='mad4b.provider-recertification-plan.v1'
        or plan.get('provider_id')!=provider or plan.get('read_only') is not True or plan.get('authorizing') is not False):
        raise ValueError('ORIGINAL_PROVIDER_PLAN_UNAVAILABLE')
    if (not isinstance(plan.get('technical_review_candidates'),dict) and plan.get('technical_review_candidates')!=[]
        or not isinstance(plan.get('selected_capability_ids'),list) or plan.get('selected_ability')!=ability
        or (capability and plan['selected_capability_ids']!=[capability])):
        raise ValueError('EXACT_PROVIDER_PLAN_UPGRADE_REQUIRED')
    return {'site_uuid':identity['site_uuid'],'environment':identity['environment'],'plan':plan}

def central_provider_groups(observations):
    raw=json.dumps(observations,separators=(',',':'))
    if len(raw.encode())>1048576:raise ValueError('PROVIDER_GROUP_INPUT_LIMIT')
    command=['docker','exec','-i','-u','33:33',CENTRAL[4],'wp','mad4b','company-provider-review-plan',
             '--path=/var/www/html','--skip-themes']
    raw_result=subprocess.check_output(command,input=raw,text=True,timeout=55)
    rows=[line for line in raw_result.splitlines() if line.startswith('{')]
    if len(rows)!=1:raise ValueError('CENTRAL_PROVIDER_GROUP_JSON_NOT_EXACT')
    result=json.loads(rows[0])
    if (result.get('contract')!='mad4b.company-reconcile.provider-review-groups.v1'
        or result.get('read_only') is not True or result.get('authorizing') is not False
        or result.get('mutation_performed') is not False or result.get('certification_reuse_authorized') is not False):
        raise ValueError('CENTRAL_PROVIDER_GROUP_CONTRACT_INVALID')
    return result

def collect_provider_fleet(provider, capability='', ability='', *, staging_only=False):
    php=provider_plan_payload(provider,capability,ability)
    m,policy=host_reader()
    registry=registered_environments()
    bindings=local_bindings(m)
    observations=[];coverage={}
    for key,identity in sorted(registry.items()):
        if staging_only and identity.get('environment')!='staging':continue
        scope=policy['scopes'].get(key)
        state=reader_selection(identity,scope,bindings.get(key))
        row=coverage[key]={**identity,'reader_state':state,'plan_observed':False}
        try:
            if state=='CENTRAL_SOURCE':response=central(php)
            elif state=='ORIGINAL_LOCAL_WPCLI_READ':response=local_fixed_read(identity,php)
            elif state=='PINNED_STAGING_READ':
                response,_=m.remote_wordpress_read(scope,identity['company'],identity['environment'],php)
            else:continue  # Inventory-only admission is not provider-plan admission.
            observations.append(validate_provider_observation(identity,response,provider,capability,ability))
            row.update(reader_state='PROVIDER_PLAN_OBSERVED',plan_observed=True)
        except (ValueError,KeyError,RuntimeError,OSError,subprocess.SubprocessError) as exc:
            row.update(reader_state='PROVIDER_PLAN_READ_UNRESOLVED',reason=str(exc) if isinstance(exc,ValueError) else type(exc).__name__)
    groups=None;group_error=None
    try:
        groups=central_provider_groups(observations)
    except (ValueError,KeyError,RuntimeError,OSError,subprocess.SubprocessError) as exc:
        group_error=str(exc) if isinstance(exc,ValueError) else type(exc).__name__
    unresolved=[key for key,row in coverage.items() if not row['plan_observed']]
    return {'contract':'mad4b.company-provider-fleet-observation.v1','coverage':coverage,
            'observed_count':len(observations),'unresolved_environments':unresolved,
            'grouping':groups,'grouping_error':group_error,
            'complete_environment_coverage':bool(coverage) and not unresolved,
            'complete_grouping':groups is not None and not groups.get('unresolved') and not unresolved and bool(coverage),
            'read_only':True,'authorizing':False,'mutation_performed':False}

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    selector=parser.add_mutually_exclusive_group(required=True)
    selector.add_argument('--company')
    selector.add_argument('--all-remote-staging',action='store_true')
    selector.add_argument('--all-environments',action='store_true')
    selector.add_argument('--provider-fleet',help='Read exact provider plans through enrolled original readers')
    parser.add_argument('--environment',default='staging')
    parser.add_argument('--capability',default='')
    parser.add_argument('--ability',default='')
    parser.add_argument('--staging-only',action='store_true')
    parser.add_argument('--previous-report',type=Path)
    parser.add_argument('--provider-review',action='store_true',help='Join existing Original native capability discovery; read only')
    args=parser.parse_args()
    if args.provider_fleet:
        if args.previous_report or args.provider_review:parser.error('provider fleet does not consume inventory reports')
        result=collect_provider_fleet(args.provider_fleet,args.capability,args.ability,staging_only=args.staging_only)
        print(json.dumps(result,ensure_ascii=False,indent=2))
        raise SystemExit(0 if result['complete_grouping'] else 1)
    if args.capability or args.ability or args.staging_only:parser.error('provider selectors require --provider-fleet')
    if args.all_remote_staging or args.all_environments:
        if args.previous_report:parser.error('--previous-report requires --company')
        result=collect_fleet(staging_only=args.all_remote_staging)
        ok=result['complete_environment_coverage']
    else:
        previous=json.loads(args.previous_report.read_text())['inventory_baseline'] if args.previous_report else None
        result=collect(args.company,previous,environment=args.environment)
        ok=True
    if args.provider_review:
        from provider_review import observe,project
        policy=json.loads((ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json').read_text())
        capabilities=observe(central,policy)
        if args.all_remote_staging or args.all_environments:
            for report in result['reports'].values():
                report['provider_review']=project(report,policy,capabilities)
        else:
            prior=json.loads(args.previous_report.read_text()).get('provider_review',{}).get('baseline') if args.previous_report else None
            result['provider_review']=project(result,policy,capabilities,prior)
    print(json.dumps(result,ensure_ascii=False,indent=2))
    raise SystemExit(0 if ok else 1)
