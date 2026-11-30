#!/usr/bin/env python3
"""Publish exact observed WordPress target inventory to the central plan; never install."""
import importlib.util
import json
import subprocess
import sys
import stat
import time
from pathlib import Path
from central_staging_container import resolve_container

SOURCE=Path('/opt/mad4b-company-provisioning/bin/company-plugin-target-readback.py')
# Declarative interface for passive mixed-version discovery. Not an authority.
READBACK_INTERFACE_V1=('scoped_readback','scope_discovery','external_observations')

def load_target_reader():
    spec=importlib.util.spec_from_file_location('scoped_wpcli_inventory',SOURCE)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def external_observations(path=Path('/opt/mad4b-company-provisioning/reports/company-native-external-enrollment-diagnostics-current.json')):
    st=path.lstat()
    if path.is_symlink() or not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or not 128<=st.st_size<=90000:
        raise RuntimeError('UNTRUSTED_EXTERNAL_OBSERVATION_REPORT')
    doc=json.loads(path.read_bytes())
    if (doc.get('contract')!='mad4b.company-native-external-enrollment-doctor.v1'
        or doc.get('central_origin')!='https://tours.dev.mad4b.com'
        or doc.get('read_only') is not True or doc.get('tenant_write_executed') is not False
        or doc.get('new_grants_issued')!=0 or doc.get('transports_activated')!=0):
        raise RuntimeError('EXTERNAL_OBSERVATION_CONTRACT_MISMATCH')
    rows=doc.get('remote_sites')
    if not isinstance(rows,list) or len(rows)>30 or len(rows)!=doc.get('remote_site_count'):
        raise RuntimeError('EXTERNAL_OBSERVATION_COUNT_MISMATCH')
    observations=[];seen=set();providers=[];provider_seen=set()
    for row in rows:
        compat=row.get('provider_compatibility_observation')
        if compat is not None:
            key=(row.get('company_code'),row.get('environment'))
            if (not isinstance(compat,dict) or key in provider_seen
                or compat.get('contract')!='mad4b.external-provider-compatibility-observation.v1'
                or compat.get('company')!=key[0] or compat.get('environment')!=key[1]
                or compat.get('site_uuid')!=row.get('central_site_uuid')
                or compat.get('site_uuid')!=row.get('remote_site_uuid')
                or compat.get('canonical_origin')!=row.get('canonical_origin')
                or row.get('authenticated_pinned_ssh_read') is not True
                or row.get('wordpress_origin_environment_verified') is not True
                or row.get('mutated') is not False
                or compat.get('transport')!='pinned_ssh_wpcli'
                or compat.get('read_only') is not True or compat.get('authorizing') is not False):
                raise RuntimeError('EXTERNAL_PROVIDER_OBSERVATION_SCOPE_MISMATCH')
            provider_seen.add(key)
            epoch=compat.get('observed_epoch')
            if type(epoch) is int and 0<=time.time()-epoch<=3600:
                providers.append(compat)
        obs=row.get('native_principal_observation')
        if obs is None:continue
        key=(row.get('company_code'),row.get('environment'))
        epoch=obs.get('observed_epoch')
        if (key in seen or obs.get('company')!=key[0] or obs.get('environment')!=key[1]
            or obs.get('site_uuid')!=row.get('central_site_uuid') or obs.get('site_uuid')!=row.get('remote_site_uuid')
            or obs.get('canonical_origin')!=row.get('canonical_origin')
            or row.get('authenticated_pinned_ssh_read') is not True
            or row.get('wordpress_origin_environment_verified') is not True or row.get('mutated') is not False):
            raise RuntimeError('EXTERNAL_OBSERVATION_SCOPE_MISMATCH')
        seen.add(key)
        if type(epoch) is int and 0<=time.time()-epoch<=3600:
            observations.append(obs)
    result={'contract':'mad4b.external-native-principal-observations.v1','observations':observations}
    if providers:result['provider_observations']=providers
    return result

def select_observation(argv, *, load_reader=load_target_reader, read_external=external_observations):
    # External SSH observations already carry exact site evidence and do not
    # need the Coolify plugin reader. Keep their release dependencies separate.
    if argv==['--publish-external-observations']:
        return 'external',read_external()
    module=load_reader()
    if argv==['--list-scopes']:
        if not callable(getattr(module,'observation_scopes',None)):
            raise RuntimeError('SCOPED_TARGET_READER_VERSION_UNSUPPORTED')
        return 'discovery',module.observation_scopes()
    if not all(callable(getattr(module,name,None)) for name in ('scope_args','inspect')):
        raise RuntimeError('SCOPED_TARGET_READER_VERSION_UNSUPPORTED')
    company,environment=module.scope_args(argv)
    record=module.inspect(company,environment)
    if record.get('production_mutated') is not False or record.get('original_305_issued') is not False:
        raise RuntimeError('READ_ONLY_INVENTORY_REQUIRED')
    if record.get('target_identity_verified') is not True or record.get('coolify_runtime_verified') is not True:
        raise RuntimeError('EXACT_TARGET_IDENTITY_NOT_VERIFIED')
    return 'local',record

code=r'''
if (untrailingslashit(home_url('/'))!=='https://tours.dev.mad4b.com')
    WP_CLI::error('CENTRAL_ORIGIN_MISMATCH');
$input=json_decode((string)getenv('MAD4B_PLUGIN_TARGET_READBACK'),true);
if(($input['contract']??null)==='mad4b.external-native-principal-observations.v1'){
 $list=$input['observations']??null;
 $providerList=$input['provider_observations']??[];
 $store='mad4b_company_plugin_target_inventory_readback_v1';
 $records=get_option($store,[]);
 if(!is_array($list)||!array_is_list($list)||count($list)>30||!is_array($records)
  ||!is_array($providerList)||!array_is_list($providerList)||count($providerList)>30)
  WP_CLI::error('INVALID_EXTERNAL_OBSERVATION_BATCH');
 $seen=[];$accepted=0;
 foreach($list as $o){
  $c=$o['company']??null;$e=$o['environment']??null;$i=$o['inventory']??null;
  if(!is_string($c)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$c)||!in_array($e,['staging','production'],true))
   WP_CLI::error('INVALID_EXTERNAL_OBSERVATION_SCOPE');
  $key=$c.':'.$e;
  $t=class_exists('MAD4B_Company_Environment_Registry_V2',false)?MAD4B_Company_Environment_Registry_V2::target($c,$e):null;
  if(isset($seen[$key])||!is_array($t)||($t['company_id']??null)!==$c||($t['environment']??null)!==$e
   ||!wp_is_uuid((string)($o['site_uuid']??''))||($t['site_uuid']??null)!==$o['site_uuid']
   ||empty($o['canonical_origin'])||($t['canonical_origin']??null)!==$o['canonical_origin']
   ||($o['contract']??null)!=='mad4b.native-principal-runtime-observation.v1'
   ||($o['transport']??null)!=='pinned_ssh_wpcli'||($o['read_only']??null)!==true||($o['authorizing']??null)!==false
   ||!is_int($o['observed_epoch']??null)||$o['observed_epoch']>time()||time()-$o['observed_epoch']>3600
   ||!is_array($i)||($i['contract']??null)!=='mad4b.native-wordpress-principal-inventory.v1'
   ||($i['scope']??null)!=='local_wordpress_only'||($i['execution_ready']??null)!==false||($i['authorization_conferred']??null)!==false)
   WP_CLI::error('EXTERNAL_OBSERVATION_IDENTITY_OR_CONTRACT_MISMATCH');
  foreach(['registered_abilities','unobserved_abilities'] as $k){
   if(!is_array($i[$k]??null)||!array_is_list($i[$k])||count($i[$k])>1000)WP_CLI::error('INVALID_EXTERNAL_INVENTORY');
   foreach($i[$k] as $name)if(!is_string($name)||!preg_match('~^[a-z0-9_-]+/[a-z0-9_-]+$~D',$name))WP_CLI::error('INVALID_EXTERNAL_INVENTORY');
  }
  $seen[$key]=true;
  $previous=$records[$key]['external_native_principal_observation']??null;
  if(is_array($previous)&&($previous['site_uuid']??null)===$o['site_uuid']
    &&($previous['canonical_origin']??null)===$o['canonical_origin']
    &&($previous['observed_epoch']??0)>=$o['observed_epoch'])continue;
  if(!isset($records[$key]))$records[$key]=[];
  if(!is_array($records[$key]))WP_CLI::error('INVALID_SCOPE_RECORD');
  $records[$key]['external_native_principal_observation']=$o;$accepted++;
 }
 $providerAccepted=0;$providerSeen=[];
 foreach($providerList as $o){
  $c=$o['company']??null;$e=$o['environment']??null;
  if(!is_string($c)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$c)||!in_array($e,['staging','production'],true))
   WP_CLI::error('INVALID_EXTERNAL_PROVIDER_SCOPE');
  $key=$c.':'.$e;
  $t=class_exists('MAD4B_Company_Environment_Registry_V2',false)?MAD4B_Company_Environment_Registry_V2::target($c,$e):null;
  if(isset($providerSeen[$key])||!is_array($t)||($t['company_id']??null)!==$c||($t['environment']??null)!==$e
   ||!wp_is_uuid((string)($o['site_uuid']??''))||($t['site_uuid']??null)!==$o['site_uuid']
   ||empty($o['canonical_origin'])||($t['canonical_origin']??null)!==$o['canonical_origin']
   ||($o['contract']??null)!=='mad4b.external-provider-compatibility-observation.v1'
   ||($o['transport']??null)!=='pinned_ssh_wpcli'||($o['read_only']??null)!==true||($o['authorizing']??null)!==false
   ||!is_int($o['observed_epoch']??null)||$o['observed_epoch']>time()||time()-$o['observed_epoch']>3600)
   WP_CLI::error('EXTERNAL_PROVIDER_OBSERVATION_IDENTITY_MISMATCH');
  $providerSeen[$key]=true;
  $reader='MAD4B_Company_Reconcile_Operation_Readiness_V1';$i=$o['inventory']??null;
  if(!is_callable([$reader,'provider_evidence_projection'])||!is_array($i)||strlen(wp_json_encode($i))>65536)continue;
  $projection=$reader::provider_evidence_projection($t,$i);
  if(($projection['state']??null)!=='EXACT_TARGET_PROVIDER_INVENTORY_OBSERVED')continue;
  $i=array_intersect_key($i,array_flip(['contract','read_only','authorizing','observation_scope','catalog_digest','provider_count','providers']));
  $i['observation_scope']=array_intersect_key($i['observation_scope'],array_flip(['contract','state','environment','site_uuid','canonical_origin','profile_digest','read_only','authorizing','central_identity_verified','mutation_performed']));
  foreach($i['providers'] as $id=>$row)$i['providers'][$id]=array_intersect_key($row,array_flip(['provider_id','available','compatibility_state','exact_runtime_certified']));
  $o=array_intersect_key($o,array_flip(['contract','company','environment','site_uuid','canonical_origin','transport','observed_epoch','read_only','authorizing','inventory']));
  $o['inventory']=$i;
  $previous=$records[$key]['external_provider_compatibility_observation']??null;
  if(is_array($previous)&&($previous['site_uuid']??null)===$o['site_uuid']
   &&($previous['canonical_origin']??null)===$o['canonical_origin']
   &&($previous['observed_epoch']??0)>=$o['observed_epoch'])continue;
  if(!isset($records[$key]))$records[$key]=[];
  if(!is_array($records[$key]))WP_CLI::error('INVALID_SCOPE_RECORD');
  $records[$key]['external_provider_compatibility_observation']=$o;$providerAccepted++;
 }
 if($accepted||$providerAccepted){
  update_option($store,$records,false);
  if(get_option($store,[])!==$records)WP_CLI::error('EXTERNAL_OBSERVATION_READBACK_FAILED');
 }
 echo wp_json_encode(['state'=>'EXTERNAL_OBSERVATIONS_PUBLISHED','accepted'=>$accepted,'provider_accepted'=>$providerAccepted,'tenant_mutated'=>false,'authorizing'=>false]);
 return;
}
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
// Optional inventory from the same exact target readback. Older targets
// publish null, never a fabricated acceptance or carried-over observation.
$solutions=$input['managed_solution_inventory']??null;
$solution_epoch=$input['managed_solution_observed_epoch']??null;
if($solutions!==null){
 if(!is_array($solutions)||($solutions['contract']??null)!=='mad4b.managed-solution-runtime-inventory.v1'
   ||($solutions['read_only']??null)!==true||($solutions['authorizing']??null)!==false
   ||($solutions['runtime_acceptance_verified']??null)!==false||($solutions['mutation_performed']??null)!==false
   ||!in_array($solutions['state']??null,['catalog_unavailable','local_runtime_observed'],true)
   ||!is_array($solutions['solutions']??null)||!array_is_list($solutions['solutions'])||count($solutions['solutions'])>100
   ||!is_int($solution_epoch)||$solution_epoch>time()||time()-$solution_epoch>3600)
   WP_CLI::error('MANAGED_SOLUTION_OBSERVATION_INVALID');
 if($solutions['state']==='local_runtime_observed'&&(!is_string($solutions['catalog_sha256']??null)
   ||!preg_match('/^[a-f0-9]{64}$/D',$solutions['catalog_sha256'])))
   WP_CLI::error('MANAGED_SOLUTION_OBSERVATION_INVALID');
 if($solutions['state']==='catalog_unavailable'&&($solutions['solutions']||($solutions['catalog_sha256']??null)!==null))
   WP_CLI::error('MANAGED_SOLUTION_OBSERVATION_INVALID');
 $seen=[];
 foreach($solutions['solutions'] as $row){
  if(!is_array($row)||!is_string($row['solution_id']??null)||strlen($row['solution_id'])>100
   ||!preg_match('/^[a-z0-9]+[.][a-z0-9-]+$/D',$row['solution_id'])||isset($seen[$row['solution_id']])
   ||!is_int($row['revision']??null)||$row['revision']<1
   ||!is_string($row['provider']??null)||!preg_match('/^[a-z0-9-]{1,64}$/D',$row['provider'])
   ||!is_bool($row['provider_active_bound']??null)||!is_string($row['installed_version']??null)
   ||strlen($row['installed_version'])>80||!is_string($row['main_file_sha256']??null)
   ||!is_array($row['files']??null)||count($row['files'])>200
   ||!array_key_exists('native_hook_registered',$row)||!in_array($row['native_hook_registered'],[null,false,true],true)
   ||($row['runtime_acceptance_verified']??null)!==false)
   WP_CLI::error('MANAGED_SOLUTION_OBSERVATION_INVALID');
  if($row['provider_active_bound']&&(!preg_match('/^[A-Za-z0-9.+_-]{1,80}$/D',$row['installed_version'])
   ||!preg_match('/^[a-f0-9]{64}$/D',$row['main_file_sha256'])))
   WP_CLI::error('MANAGED_SOLUTION_OBSERVATION_INVALID');
  foreach($row['files'] as $file=>$hash){
   if(!is_string($file)||strlen($file)>512||!preg_match('#^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$#D',$file)||str_contains($file,'..')
     ||($hash!==null&&(!$row['provider_active_bound']||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))))
    WP_CLI::error('MANAGED_SOLUTION_OBSERVATION_INVALID');
  }
  $seen[$row['solution_id']]=true;
 }
}
// Optional bounded observation. An older target or missing verified profile
// digest is unknown, never a stale carry-forward or a blocker for plugin inventory.
$compat=$input['provider_compatibility_inventory']??null;
$compat_epoch=$input['provider_compatibility_observed_epoch']??null;
if($compat!==null){
 $reader='MAD4B_Company_Reconcile_Operation_Readiness_V1';
 if(!is_callable([$reader,'provider_evidence_projection'])||!is_int($compat_epoch)
    ||$compat_epoch>time()||time()-$compat_epoch>3600||!is_array($compat)
    ||strlen(wp_json_encode($compat))>65536){$compat=null;}
 else{
  $projection=$reader::provider_evidence_projection($target,$compat);
  if(($projection['state']??null)!=='EXACT_TARGET_PROVIDER_INVENTORY_OBSERVED')$compat=null;
  else{
   $compat=array_intersect_key($compat,array_flip(['contract','read_only','authorizing','observation_scope','catalog_digest','provider_count','providers']));
   $compat['observation_scope']=array_intersect_key($compat['observation_scope'],array_flip(['contract','state','environment','site_uuid','canonical_origin','profile_digest','read_only','authorizing','central_identity_verified','mutation_performed']));
   foreach($compat['providers'] as $id=>$row)$compat['providers'][$id]=array_intersect_key($row,array_flip(['provider_id','available','compatibility_state','exact_runtime_certified']));
  }
 }
}
$records=get_option('mad4b_company_plugin_target_inventory_readback_v1',[]);
if(!is_array($records))WP_CLI::error('READBACK_STORE_INVALID');
$external_observation=$records[$key]['external_native_principal_observation']??null;
$external_provider=$records[$key]['external_provider_compatibility_observation']??null;
$records[$key]=[
 'contract'=>$input['contract'],'company'=>$input['company'],
 'environment'=>$input['environment'],'site_uuid'=>$input['site_uuid'],
 'canonical_origin'=>$input['canonical_origin'],'plan_hash'=>$input['plan_hash'],
 'provider_compatibility_inventory'=>$compat,'provider_compatibility_observed_epoch'=>$compat!==null?$compat_epoch:null,
 'managed_solution_inventory'=>$solutions,'managed_solution_observed_epoch'=>$solutions!==null?$solution_epoch:null,
 'native_principal_inventory'=>$input['native_principal_inventory']??null,
 'native_principal_observed_epoch'=>$input['native_principal_observed_epoch']??null,
 'plugins'=>$input['plugins'],'install_missing_count'=>$input['install_missing_count'],
 'activation_needed_count'=>$input['activation_needed_count'],
 'observed_at'=>gmdate('c'),'readback_kind'=>'LIVE_COOLIFY_WPCLI_OBSERVATION',
 'native_313_certified'=>false,'production_mutated'=>false
];
if(is_array($external_observation))$records[$key]['external_native_principal_observation']=$external_observation;
if(is_array($external_provider))$records[$key]['external_provider_compatibility_observation']=$external_provider;
update_option('mad4b_company_plugin_target_inventory_readback_v1',$records,false);
$check=get_option('mad4b_company_plugin_target_inventory_readback_v1',[]);
if(($check[$key]['plan_hash']??null)!==$input['plan_hash']
 ||($check[$key]['site_uuid']??null)!==$input['site_uuid']
 ||($check[$key]['provider_compatibility_inventory']??null)!==$compat
 ||($check[$key]['provider_compatibility_observed_epoch']??null)!==($compat!==null?$compat_epoch:null))
 WP_CLI::error('READBACK_STORAGE_READ_AFTER_WRITE_FAILED');
echo wp_json_encode(['state'=>'SCOPED_TARGET_READBACK_PUBLISHED',
 'company'=>$company,'environment'=>$environment,'site_uuid'=>$input['site_uuid'],'plan_hash'=>$input['plan_hash'],
 'missing'=>$input['install_missing_count'],'inactive'=>$input['activation_needed_count'],
 'original_313_certified'=>false,'tenant_mutated'=>false]);
'''
def main(argv=None):
    mode,record=select_observation(sys.argv[1:] if argv is None else argv)
    if mode=='discovery':
        print(json.dumps(record,sort_keys=True))
        return
    external=mode=='external'
    data=json.dumps(record,sort_keys=True,separators=(',',':'))
    args=['docker','exec','-u','33:33','-e','MAD4B_PLUGIN_TARGET_READBACK='+data,
     resolve_container(),'/usr/local/bin/wp','--path=/var/www/html',
     '--skip-themes','eval',code]
    completed=subprocess.run(args,capture_output=True,text=True,timeout=55)
    if completed.returncode:
        raise SystemExit('CENTRAL_WPCLI_READBACK_PUBLISH_FAILED:'+completed.stderr[-180:])
    response=json.loads(completed.stdout.strip().splitlines()[-1])
    if response.get('state')!=('EXTERNAL_OBSERVATIONS_PUBLISHED' if external else 'SCOPED_TARGET_READBACK_PUBLISHED'):
        raise SystemExit('CENTRAL_READBACK_UNEXPECTED')
    print(json.dumps(response,ensure_ascii=False,sort_keys=True))

if __name__=='__main__':
    main()
