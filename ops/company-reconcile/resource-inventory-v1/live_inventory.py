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

def reader_selection(identity, scope):
    # Reader availability is distinct from discovery, identity, and mutation.
    if not identity.get('site_uuid') or not identity.get('origin'):
        return 'REGISTERED_IDENTITY_INCOMPLETE'
    if identity['company']=='tours-central' and identity['environment']=='staging':
        return 'CENTRAL_SOURCE'
    if not isinstance(scope,dict):
        return 'EXACT_HOST_SCOPE_NOT_REGISTERED'
    if not scope.get('registry_binding'):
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

def collect(company, previous=None, *, environment='staging', source=None, registry=None):
    m, policy=host_reader()
    if not m.CNAME.fullmatch(company):
        raise ValueError('EXACT_HOST_SCOPE_REQUIRED')
    registry=registered_environments() if registry is None else registry
    identity=registry.get(company+':'+environment)
    if not isinstance(identity,dict) or identity.get('company')!=company or identity.get('environment')!=environment:
        raise ValueError('EXACT_REGISTERED_ENVIRONMENT_REQUIRED')
    scope=policy['scopes'].get(company+':'+environment)
    selected=reader_selection(identity,scope)
    if selected!='PINNED_STAGING_READ':
        raise ValueError(selected)
    php=(HERE/'inventory-read.php').read_text().removeprefix('<?php')
    target,_=m.remote_wordpress_read(scope,company,environment,php)
    if source is None:source=source_snapshot()
    completeness=json.loads((ROOT/'wp-content/plugins/mad4b-platform/legacy-mu-tree/company-start-reconcile/policy.json').read_text())
    return plan(source,target,completeness,identity['site_uuid'],identity['origin'],previous,expected_environment=environment)

def collect_fleet(staging_only=False):
    _, policy=host_reader()
    registry=registered_environments()
    reports,errors,coverage={},{},{}
    source=source_snapshot()
    for key, identity in sorted(registry.items()):
        if staging_only and identity.get('environment')!='staging':continue
        scope=policy['scopes'].get(key)
        state=reader_selection(identity,scope)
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
        if state!='PINNED_STAGING_READ':continue
        try:
            reports[key]=collect(identity['company'],environment=identity['environment'],source=source,registry=registry)
            coverage[key]['comparison_completed']=True
            coverage[key]['reader_state']='INVENTORY_COMPARED'
        except (ValueError,KeyError,RuntimeError,OSError,subprocess.SubprocessError) as exc:
            errors[key]=type(exc).__name__
            coverage[key]['reader_state']='READ_FAILED'
    unresolved=[k for k,v in coverage.items() if v['reader_state'] not in ('INVENTORY_COMPARED','SOURCE_VERIFIED')]
    return {'reports':reports,'errors':errors,'coverage':coverage,'unresolved_environments':unresolved,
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
    args=parser.parse_args()
    if args.all_remote_staging or args.all_environments:
        if args.previous_report:parser.error('--previous-report requires --company')
        result=collect_fleet(staging_only=args.all_remote_staging)
        ok=result['complete_environment_coverage']
    else:
        previous=json.loads(args.previous_report.read_text())['inventory_baseline'] if args.previous_report else None
        result=collect(args.company,previous,environment=args.environment)
        ok=True
    print(json.dumps(result,ensure_ascii=False,indent=2))
    raise SystemExit(0 if ok else 1)
