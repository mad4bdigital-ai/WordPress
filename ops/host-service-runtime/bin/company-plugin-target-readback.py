#!/usr/bin/env python3
"""Exact Coolify/WP-CLI plugin inventory readback; no target mutation or native grant."""
import argparse,importlib.util,json,re,subprocess,sys,time
from pathlib import Path
from central_staging_container import resolve_container
ROOT=Path('/opt/mad4b-company-transport/native-313-independent')
def central_wp():
    return ['docker','exec','-u','33:33',resolve_container(),'/usr/local/bin/wp','--path=/var/www/html','--skip-themes']

def scope_args(argv=None):
    parser=argparse.ArgumentParser()
    parser.add_argument('--company')
    parser.add_argument('--environment')
    args=parser.parse_args(argv)
    if args.company is None and args.environment is None:
        # Preserve the original operator invocation during migration.
        return 'wayfatours','production'
    if not valid_scope(args.company,args.environment):
        parser.error('Explicit valid company and staging/production environment required')
    return args.company,args.environment

def valid_scope(company,environment):
    return isinstance(company,str) and re.fullmatch(r'[a-z][a-z0-9-]{2,47}',company) is not None and environment in ('staging','production')

def plan_code(company,environment):
    if not valid_scope(company,environment):
        raise RuntimeError('INVALID_COMPANY_ENVIRONMENT_SCOPE')
    return '$company='+json.dumps(company)+';$environment='+json.dumps(environment)+';'+CODE

CODE='''$p=get_option("mad4b_company_plugin_sync_plan_v1",[]);
$r=is_array($p)?($p[$company.":".$environment]??null):null;
$t=class_exists("MAD4B_Company_Environment_Registry_V2",false)?MAD4B_Company_Environment_Registry_V2::target($company,$environment):null;
if(!is_array($r)||!is_array($t)||($r["company"]??null)!==$company||($r["environment"]??null)!==$environment
||($t["company_id"]??null)!==$company||($t["environment"]??null)!==$environment
||!wp_is_uuid((string)($r["site_uuid"]??""))||($r["site_uuid"]??null)!==($t["site_uuid"]??null)
||empty($r["canonical_origin"])||($r["canonical_origin"]??null)!==($t["canonical_origin"]??null)){
echo wp_json_encode(["contract"=>null,"reason"=>"EXACT_REGISTRY_PLAN_MISMATCH"]);return;}
echo wp_json_encode(["contract"=>$r["contract"]??null,"company"=>$r["company"]??null,
"environment"=>$r["environment"]??null,"origin"=>$r["canonical_origin"]??null,
"site_uuid"=>$r["site_uuid"]??null,"plan_hash"=>$r["plan_hash"]??null,
"portable_plugins"=>array_column($r["portable_plugins"]??[],"slug")]);'''
SITE='''$p=MAD4B_SCP_Site_Profile::status();$a=get_option("active_plugins",[]);
$reader="MAD4B_Authority_Enrollment_Read_Interface";
$native=is_callable([$reader,"native_provider_inventory"])?$reader::native_provider_inventory():null;
$artifact="MAD4B_SCP_Provider_Installed_Artifact";
$solutions=is_callable([$artifact,"managed_solution_inventory"])?$artifact::managed_solution_inventory():null;
$compat=null;$engine="MAD4B_SCP_Provider_Compatibility_Certification";
try{
 if(is_callable([$engine,"inventory"])){
  $raw=$engine::inventory();
  if(is_array($raw)&&($raw["contract"]??null)==="mad4b.provider-compatibility-certification.v1"
   &&($raw["read_only"]??null)===true&&($raw["authorizing"]??null)===false
   &&($raw["observation_scope"]["state"]??null)==="EXACT_PROFILE_OBSERVED"
   &&is_array($raw["providers"]??null)&&count($raw["providers"])<=128
   &&($raw["provider_count"]??null)===count($raw["providers"])){
   $compat=array_intersect_key($raw,array_flip(["contract","read_only","authorizing","observation_scope","catalog_digest","provider_count","providers"]));
   foreach($compat["providers"] as $id=>$row){
    if(!is_array($row)){$compat=null;break;}
    $compat["providers"][$id]=array_intersect_key($row,array_flip(["provider_id","available","compatibility_state","exact_runtime_certified"]));
   }
  }
 }
}catch(Throwable $e){$compat=null;}
echo wp_json_encode(["provider_compatibility_inventory"=>$compat,"provider_compatibility_observed_epoch"=>$compat!==null?time():null,"managed_solution_inventory"=>$solutions,"managed_solution_observed_epoch"=>time(),"native_principal_inventory"=>$native,"native_principal_observed_epoch"=>time(),"origin"=>untrailingslashit(home_url("/")),"site_uuid"=>$p["site_uuid"]??null,
"environment"=>$p["environment"]??null,"configured"=>$p["configured"]??false,
"origin_match"=>$p["origin_match"]??false,"deployment_binding_match"=>$p["deployment_binding_match"]??false,
"environment_match"=>$p["environment_match"]??false,
"active_plugins"=>is_array($a)?array_values($a):[]]);'''

def cli(args, timeout=40):
    for attempt in range(3):
        p=subprocess.run(args,text=True,capture_output=True,timeout=timeout)
        if p.returncode==0:
            return json.loads(p.stdout.strip().splitlines()[-1])
        if p.returncode!=75 or 'STAGING_WPCLI_BUSY' not in p.stderr:
            raise RuntimeError('EXACT_WPCLI_READBACK_FAILED')
        if attempt<2:time.sleep(attempt+1)
    raise RuntimeError('CENTRAL_WPCLI_BUSY_DEFERRED_NO_STALE_READBACK')

DISCOVERY_CODE='''$out=[];
$p=get_option("mad4b_company_plugin_sync_plan_v1",[]);
if(!class_exists("MAD4B_Company_Environment_Registry_V2",false)||!is_array($p)){
echo wp_json_encode(["state"=>"CENTRAL_REGISTRY_UNAVAILABLE"]);return;}
foreach(MAD4B_Company_Environment_Registry_V2::discover() as $company=>$entry){
foreach(($entry["environments"]??[]) as $environment=>$t){
if(!in_array($environment,["production","staging"],true)||!is_array($t))continue;
$r=$p[$company.":".$environment]??null;
if(!is_array($r)||($r["contract"]??null)!=="mad4b.company-plugin-sync-plan.v1"
||($r["company"]??null)!==$company||($r["environment"]??null)!==$environment
||($t["company_id"]??null)!==$company||($t["environment"]??null)!==$environment
||!wp_is_uuid((string)($r["site_uuid"]??""))||($r["site_uuid"]??null)!==($t["site_uuid"]??null)
||empty($r["canonical_origin"])||($r["canonical_origin"]??null)!==($t["canonical_origin"]??null)
||!preg_match("/^[a-f0-9]{64}$/D",(string)($r["plan_hash"]??"")))continue;
$out[]=["company"=>$company,"environment"=>$environment,"site_uuid"=>$r["site_uuid"],"canonical_origin"=>$r["canonical_origin"]];
}}
echo wp_json_encode(["state"=>"CENTRAL_REGISTRY_PLAN_SCOPES","targets"=>$out]);'''

def runtime_provider():
    spec=importlib.util.spec_from_file_location('coolify_runtime',ROOT/'coolify-php-runtime.py')
    mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
    return mod

def observation_scopes():
    reply=cli(central_wp()+['eval',DISCOVERY_CODE])
    rows=reply.get('targets') if isinstance(reply,dict) and reply.get('state')=='CENTRAL_REGISTRY_PLAN_SCOPES' else None
    if not isinstance(rows,list) or len(rows)>40:
        raise RuntimeError('CENTRAL_OBSERVATION_SCOPE_DISCOVERY_UNAVAILABLE')
    provider=runtime_provider()
    seen=set();result=[]
    for row in rows:
        if not isinstance(row,dict) or not valid_scope(row.get('company'),row.get('environment')):
            raise RuntimeError('CENTRAL_OBSERVATION_SCOPE_INVALID')
        scope=(row['company'],row['environment'])
        if scope in seen:
            raise RuntimeError('DUPLICATE_CENTRAL_OBSERVATION_SCOPE')
        seen.add(scope)
        try:
            matched=provider.original_scope(row['canonical_origin'],row['site_uuid'])==scope
        except (RuntimeError,OSError,ValueError,KeyError):
            matched=False
        result.append({'company':scope[0],'environment':scope[1],
            'state':'HOST_BINDING_MATCHED' if matched else 'HOST_BINDING_NOT_OBSERVED'})
    return {'state':'SCOPED_OBSERVATION_DISCOVERY','targets':result,'read_only':True,'authorizing':False}

def inspect(company='wayfatours',environment='production'):
    code=plan_code(company,environment)
    plan=cli(central_wp()+['eval',code])
    if not isinstance(plan,dict) or plan.get('contract')!='mad4b.company-plugin-sync-plan.v1' or plan.get('company')!=company or plan.get('environment')!=environment or not re.fullmatch('[a-f0-9]{64}',plan.get('plan_hash') or ''):
        raise RuntimeError('CENTRAL_PLAN_IDENTITY_NOT_VERIFIED')
    container=runtime_provider().discover(plan['origin'],plan['site_uuid'])
    target=cli(['docker','exec','-u','33:33',container,'/usr/local/bin/wp','--path=/var/www/html','--skip-themes','eval',SITE],45)
    if any([target.get('origin')!=plan['origin'],target.get('site_uuid')!=plan['site_uuid'],target.get('environment')!=environment]):raise RuntimeError('TARGET_SITE_PROFILE_MISMATCH')
    for proof in ('configured','origin_match','deployment_binding_match','environment_match'):
        if target.get(proof) is not True:raise RuntimeError('SITE_PROFILE_'+proof.upper()+'_NOT_VERIFIED')
    names=plan.get('portable_plugins')
    if not isinstance(names,list) or len(names)>100 or any(not isinstance(n,str) or not re.fullmatch('mad4b-[a-z0-9_-]{3,64}',n) for n in names):raise RuntimeError('SOURCE_PLUGIN_LIST_INVALID')
    active=target.get('active_plugins')
    if not isinstance(active,list):raise RuntimeError('TARGET_ACTIVE_PLUGIN_OPTION_INVALID')
    entries=[]
    for slug in names:
        exists=subprocess.run(['docker','exec',container,'test','-d','/var/www/html/wp-content/plugins/'+slug],timeout=8).returncode==0
        enabled=any(isinstance(x,str) and x.startswith(slug+'/') for x in active)
        entries.append({'slug':slug,'installed':exists,'active':enabled,
            'state':'ACTIVE' if exists and enabled else 'INACTIVE' if exists else 'MISSING'})
    return {'contract':'mad4b.company-plugin-target-readback.v1',
      'company':company,'environment':environment,'site_uuid':plan['site_uuid'],
      'canonical_origin':plan['origin'],'plan_hash':plan['plan_hash'],
      'coolify_runtime_verified':True,'target_identity_verified':True,
      'provider_compatibility_inventory':target.get('provider_compatibility_inventory'),'provider_compatibility_observed_epoch':target.get('provider_compatibility_observed_epoch'),
      'managed_solution_inventory':target.get('managed_solution_inventory'),'managed_solution_observed_epoch':target.get('managed_solution_observed_epoch'),
      'native_principal_inventory':target.get('native_principal_inventory'),'native_principal_observed_epoch':target.get('native_principal_observed_epoch'),
      'plugins':entries,'install_missing_count':sum(x['state']=='MISSING' for x in entries),
      'activation_needed_count':sum(x['state']=='INACTIVE' for x in entries),
      'production_mutated':False,'original_305_issued':False,'original_313_certified':False}

if __name__=='__main__':
    try:print(json.dumps(inspect(*scope_args()),ensure_ascii=False,sort_keys=True))
    except Exception as e:
        print(json.dumps({'state':'TARGET_READBACK_HOLD','reason':str(e),
              'production_mutated':False}));sys.exit(2)
