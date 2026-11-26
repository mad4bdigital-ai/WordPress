"""Host-side read-only registered environment inventory using the existing pinned Cross-SSH reader.

Run from an exact reviewed source tree; never use a caller-provided PHP command,
SSH endpoint, target database name, or WordPress filesystem path.
"""
import argparse,importlib.util,json,os,subprocess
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
    # Use the original exact-container resolver and its native profile checks.
    # The inventory payload is source-owned and not accepted as caller input.
    m=local_operator()
    row={'site_uuid':identity['site_uuid'],'canonical_origin':identity['origin'],'environment':identity['environment']}
    try:
        container,before=m.exact_container(row)
    except (m.Blocked,m.Deferred) as exc:
        raise ValueError('ORIGINAL_LOCAL_RUNTIME_BINDING_UNAVAILABLE') from exc
    php=(HERE/'inventory-read.php').read_text().removeprefix('<?php')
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
    selected=reader_selection(identity,scope,binding)
    if selected=='ORIGINAL_LOCAL_WPCLI_READ':
        target=local_resource_read(identity)
    elif selected=='PINNED_STAGING_READ':
        php=(HERE/'inventory-read.php').read_text().removeprefix('<?php')
        target,_=m.remote_wordpress_read(scope,company,environment,php)
    elif selected=='NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED' and pinned_resource_available(identity,scope):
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
                if pinned_resource_available(identity,scope):
                    state='ORIGINAL_PINNED_RESOURCE_READ'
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

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    selector=parser.add_mutually_exclusive_group(required=True)
    selector.add_argument('--company')
    selector.add_argument('--all-remote-staging',action='store_true')
    selector.add_argument('--all-environments',action='store_true')
    parser.add_argument('--environment',default='staging')
    parser.add_argument('--previous-report',type=Path)
    parser.add_argument('--provider-review',action='store_true',help='Join existing Original native capability discovery; read only')
    args=parser.parse_args()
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
