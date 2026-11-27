#!/usr/bin/env python3
"""Publish exact observed WordPress target inventory to the central plan; never install."""
import importlib.util
import json
import subprocess
import sys
from pathlib import Path
from central_staging_container import resolve_container

SOURCE=Path('/opt/mad4b-company-provisioning/bin/company-plugin-target-readback.py')
spec=importlib.util.spec_from_file_location('scoped_wpcli_inventory',SOURCE)
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
if sys.argv[1:]==['--list-scopes']:
    print(json.dumps(module.observation_scopes(),sort_keys=True))
    raise SystemExit(0)
company,environment=module.scope_args()
record=module.inspect(company,environment)
if record.get('production_mutated') is not False or record.get('original_305_issued') is not False:
    raise SystemExit('READ_ONLY_INVENTORY_REQUIRED')
if record.get('target_identity_verified') is not True or record.get('coolify_runtime_verified') is not True:
    raise SystemExit('EXACT_TARGET_IDENTITY_NOT_VERIFIED')
data=json.dumps(record,sort_keys=True,separators=(',',':'))
code=r'''
if (untrailingslashit(home_url('/'))!=='https://tours.dev.mad4b.com')
    WP_CLI::error('CENTRAL_ORIGIN_MISMATCH');
$input=json_decode((string)getenv('MAD4B_PLUGIN_TARGET_READBACK'),true);
$plans=get_option('mad4b_company_plugin_sync_plan_v1',[]);
$company=$input['company']??null;$environment=$input['environment']??null;
if(!is_string($company)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)
 ||!in_array($environment,['production','staging'],true))
 WP_CLI::error('INVALID_COMPANY_ENVIRONMENT_SCOPE');
$key=$company.':'.$environment;
$plan=is_array($plans)?($plans[$key]??null):null;
$target=class_exists('MAD4B_Company_Environment_Registry_V2',false)
 ?MAD4B_Company_Environment_Registry_V2::target($company,$environment):null;
if (!is_array($input)||!is_array($plan)
 || ($input['contract']??null)!=='mad4b.company-plugin-target-readback.v1'
 || !is_array($target)
 || ($plan['contract']??null)!=='mad4b.company-plugin-sync-plan.v1'
 || ($plan['company']??null)!==$company || ($plan['environment']??null)!==$environment
 || ($target['company_id']??null)!==$company || ($target['environment']??null)!==$environment
 || !wp_is_uuid((string)($input['site_uuid']??''))
 || ($target['site_uuid']??null)!==($input['site_uuid']??null)
 || empty($input['canonical_origin'])
 || ($target['canonical_origin']??null)!==($input['canonical_origin']??null)
 || !is_string($plan['plan_hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$plan['plan_hash'])
 || ($input['site_uuid']??null)!==($plan['site_uuid']??null)
 || ($input['canonical_origin']??null)!==($plan['canonical_origin']??null)
 || !hash_equals((string)($plan['plan_hash']??''),(string)($input['plan_hash']??''))
 || ($input['target_identity_verified']??false)!==true
 || ($input['coolify_runtime_verified']??false)!==true
 || ($input['production_mutated']??true)!==false
 || ($input['original_305_issued']??true)!==false
 || !is_array($input['plugins']??null))
    WP_CLI::error('EXACT_READBACK_OR_PLAN_MISMATCH');
$want=array_column($plan['portable_plugins']??[],'slug');
$actual=array_column($input['plugins'],'slug');
sort($want,SORT_STRING);sort($actual,SORT_STRING);
if ($want!==$actual || count($actual)!==count(array_unique($actual)))
    WP_CLI::error('TARGET_PLUGIN_LIST_MISMATCH');
foreach($input['plugins'] as $plugin) {
 if(!is_array($plugin)||!is_bool($plugin['installed']??null)
   ||!is_bool($plugin['active']??null)
   ||!in_array($plugin['state']??'',['ACTIVE','INACTIVE','MISSING'],true)
   ||(($plugin['state']==='ACTIVE')!==($plugin['installed'] && $plugin['active']))
   ||($plugin['state']==='INACTIVE' && (!$plugin['installed'] || $plugin['active']))
   ||($plugin['state']==='MISSING' && $plugin['installed']))
    WP_CLI::error('TARGET_INVENTORY_INCONSISTENT');
}
$records=get_option('mad4b_company_plugin_target_inventory_readback_v1',[]);
if(!is_array($records))WP_CLI::error('READBACK_STORE_INVALID');
$records[$key]=[
 'contract'=>$input['contract'],'company'=>$input['company'],
 'environment'=>$input['environment'],'site_uuid'=>$input['site_uuid'],
 'canonical_origin'=>$input['canonical_origin'],'plan_hash'=>$input['plan_hash'],
 'native_principal_inventory'=>$input['native_principal_inventory']??null,
 'native_principal_observed_epoch'=>$input['native_principal_observed_epoch']??null,
 'plugins'=>$input['plugins'],'install_missing_count'=>$input['install_missing_count'],
 'activation_needed_count'=>$input['activation_needed_count'],
 'observed_at'=>gmdate('c'),'readback_kind'=>'LIVE_COOLIFY_WPCLI_OBSERVATION',
 'native_313_certified'=>false,'production_mutated'=>false
];
update_option('mad4b_company_plugin_target_inventory_readback_v1',$records,false);
$check=get_option('mad4b_company_plugin_target_inventory_readback_v1',[]);
if(($check[$key]['plan_hash']??null)!==$input['plan_hash']
 ||($check[$key]['site_uuid']??null)!==$input['site_uuid'])
 WP_CLI::error('READBACK_STORAGE_READ_AFTER_WRITE_FAILED');
echo wp_json_encode(['state'=>'SCOPED_TARGET_READBACK_PUBLISHED',
 'company'=>$company,'environment'=>$environment,'site_uuid'=>$input['site_uuid'],'plan_hash'=>$input['plan_hash'],
 'missing'=>$input['install_missing_count'],'inactive'=>$input['activation_needed_count'],
 'original_313_certified'=>false,'tenant_mutated'=>false]);
'''
args=['docker','exec','-u','33:33','-e','MAD4B_PLUGIN_TARGET_READBACK='+data,
 resolve_container(),'/usr/local/bin/wp','--path=/var/www/html',
 '--skip-themes','eval',code]
completed=subprocess.run(args,capture_output=True,text=True,timeout=55)
if completed.returncode:
    raise SystemExit('CENTRAL_WPCLI_READBACK_PUBLISH_FAILED:'+completed.stderr[-180:])
response=json.loads(completed.stdout.strip().splitlines()[-1])
if response.get('state')!='SCOPED_TARGET_READBACK_PUBLISHED':
    raise SystemExit('CENTRAL_READBACK_UNEXPECTED')
print(json.dumps(response,ensure_ascii=False,sort_keys=True))
