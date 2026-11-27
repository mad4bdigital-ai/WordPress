#!/usr/bin/env python3
"""Exact Coolify/WP-CLI plugin inventory readback; no target mutation or native grant."""
import importlib.util,json,re,subprocess,sys,time
from pathlib import Path
from central_staging_container import resolve_container
ROOT=Path('/opt/mad4b-company-transport/native-313-independent')
WP=['docker','exec','-u','33:33',resolve_container(),'/usr/local/bin/wp','--path=/var/www/html','--skip-themes']
CODE='''$p=get_option("mad4b_company_plugin_sync_plan_v1",[]);
$r=$p["wayfatours:production"]??[];
echo wp_json_encode(["contract"=>$r["contract"]??null,"company"=>$r["company"]??null,
"environment"=>$r["environment"]??null,"origin"=>$r["canonical_origin"]??null,
"site_uuid"=>$r["site_uuid"]??null,"plan_hash"=>$r["plan_hash"]??null,
"portable_plugins"=>array_column($r["portable_plugins"]??[],"slug")]);'''
SITE='''$p=MAD4B_SCP_Site_Profile::status();$a=get_option("active_plugins",[]);
$reader="MAD4B_Authority_Enrollment_Read_Interface";
$native=is_callable([$reader,"native_provider_inventory"])?$reader::native_provider_inventory():null;
echo wp_json_encode(["native_principal_inventory"=>$native,"native_principal_observed_epoch"=>time(),"origin"=>untrailingslashit(home_url("/")),"site_uuid"=>$p["site_uuid"]??null,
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

def inspect():
    plan=cli(WP+['eval',CODE])
    if not isinstance(plan,dict) or plan.get('contract')!='mad4b.company-plugin-sync-plan.v1' or plan.get('company')!='wayfatours' or plan.get('environment')!='production' or not re.fullmatch('[a-f0-9]{64}',plan.get('plan_hash') or ''):
        raise RuntimeError('CENTRAL_PLAN_IDENTITY_NOT_VERIFIED')
    spec=importlib.util.spec_from_file_location('coolify_runtime',ROOT/'coolify-php-runtime.py')
    mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
    container=mod.discover(plan['origin'],plan['site_uuid'])
    target=cli(['docker','exec','-u','33:33',container,'/usr/local/bin/wp','--path=/var/www/html','--skip-themes','eval',SITE],45)
    if any([target.get('origin')!=plan['origin'],target.get('site_uuid')!=plan['site_uuid'],target.get('environment')!='production']):raise RuntimeError('TARGET_SITE_PROFILE_MISMATCH')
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
      'company':'wayfatours','environment':'production','site_uuid':plan['site_uuid'],
      'canonical_origin':plan['origin'],'plan_hash':plan['plan_hash'],
      'coolify_runtime_verified':True,'target_identity_verified':True,
      'native_principal_inventory':target.get('native_principal_inventory'),'native_principal_observed_epoch':target.get('native_principal_observed_epoch'),
      'plugins':entries,'install_missing_count':sum(x['state']=='MISSING' for x in entries),
      'activation_needed_count':sum(x['state']=='INACTIVE' for x in entries),
      'production_mutated':False,'original_305_issued':False,'original_313_certified':False}

if __name__=='__main__':
    try:print(json.dumps(inspect(),ensure_ascii=False,sort_keys=True))
    except Exception as e:
        print(json.dumps({'state':'TARGET_READBACK_HOLD','reason':str(e),
              'production_mutated':False}));sys.exit(2)
