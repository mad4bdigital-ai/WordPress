"""Root-only live read adapter. No WordPress writes or privilege elevation."""
import json,subprocess,shlex,sys
from pathlib import Path
from registrar import need
from global_owner import UUID
from remote_intent import sha
T=Path('/opt/mad4b-company-transport')
def destination(target,site_uuid):
    need(UUID.fullmatch(site_uuid) and ':' in target,'EXACT_OWNER_SITE_REQUIRED')
    sys.path.insert(0,str(T/'dynamic-site-binding-v1'))
    import resolver
    resolver.enable_adaptive_timing()
    plan=resolver.plan(target,'site.code.atomic.install',site_uuid=site_uuid)
    need('destination' in plan,'OWNER_SITE_ROUTE_UNAVAILABLE')
    dest=plan['destination']
    need(dest['site_uuid']==site_uuid and dest['company_id']+':'+dest['environment']==target,
         'OWNER_SITE_SCOPE_MISMATCH')
    return dest

def observations(dest,subject):
    need(UUID.fullmatch(subject),'OWNER_ACCOUNT_SUBJECT_INVALID')
    sys.path.insert(0,str(T/'dynamic-site-binding-v1'))
    import resolver
    reg=resolver.registry()
    rows=[b for b in reg['site_bindings'] if b['binding_id']==dest['binding_id']]
    need(len(rows)==1,'OWNER_SITE_ROUTE_AMBIGUOUS')
    b=rows[0]
    need(all(b.get(k)==dest.get(k) for k in ('site_uuid','company_id','environment','provider','host_id','canonical_origin')),
         'OWNER_SITE_ROUTE_CHANGED')
    # Fixed metadata key, exact subject and exact observed site profile.
    php=('$s=get_option("mad4b_scp_site_profile_v2");'
         '$r=["origin"=>untrailingslashit(site_url()),"environment"=>wp_get_environment_type(),"site_uuid"=>$s["site_uuid"]??null,"accounts"=>[]];'
         '$ids=get_users(["fields"=>"ID","number"=>3,"meta_key"=>"mad4b_owner_account_subject_uuid","meta_value"=>"'+subject+'"]);'
         'foreach($ids as $id){$v=get_user_meta($id,"mad4b_owner_account_subject_uuid",false);'
         'if(count($v)!==1){WP_CLI::error("AMBIGUOUS_OWNER_ACCOUNT_MARKER");}'
         '$r["accounts"][]=["local_user_id"=>(int)$id,"account_subject_uuid"=>$v[0],"site_uuid"=>$r["site_uuid"]];}'
         'echo wp_json_encode($r);')
    if b['provider']=='docker_wpcli':
        cmd=['/usr/bin/docker','exec','-u','www-data',b['provider_locator'],
             '/usr/local/bin/wp','--path='+b['wp_root'],'--skip-plugins','--skip-themes','eval',php]
        raw=subprocess.run(cmd,capture_output=True,text=True,check=True,timeout=30).stdout
    elif b['provider']=='registry_ssh_wpcli':
        h=reg['host_registry'][b['host_id']]
        mod=resolver.remote_module(h['registry_module'])
        route=b['provider_locator']
        need(mod.TARGETS[route]['site_uuid']==dest['site_uuid'] and mod.guard(route)==b['wp_root'],
             'OWNER_SITE_SSH_SCOPE_CHANGED')
        raw=mod.remote(route,'/usr/local/bin/wp --path='+shlex.quote(b['wp_root'])+' --skip-plugins --skip-themes eval '+shlex.quote(php))
    else:raise ValueError('OWNER_SITE_READ_PROVIDER_UNAVAILABLE')
    result=json.loads(raw.strip().splitlines()[-1])
    need(result['origin']==dest['canonical_origin'] and result['environment']==dest['environment']
         and result['site_uuid']==dest['site_uuid'],'OWNER_LIVE_PROFILE_SCOPE_MISMATCH')
    return result['accounts']

def original_intent_readback(dest,receipt_sha):
    """Fixed original receipt query through exact registered read provider."""
    need(sha(receipt_sha),'OWNER_RECEIPT_DIGEST_INVALID')
    sys.path.insert(0,str(T/'dynamic-site-binding-v1'))
    import resolver
    reg=resolver.registry()
    rows=[b for b in reg['site_bindings'] if b['binding_id']==dest['binding_id']]
    need(len(rows)==1,'OWNER_SITE_ROUTE_AMBIGUOUS')
    b=rows[0]
    anchor={k:b.get(k) for k in ('company_id','site_id','environment','site_uuid',
        'canonical_origin','host_id','provider','provider_locator','wp_root')}
    anchor['actual_host']=resolver.actual_host_anchor(b,reg['host_registry'])
    need(resolver.sha(anchor)==dest['binding_fingerprint'],'OWNER_SITE_ROUTE_CHANGED')
    php=('if(!class_exists("MAD4B_SCP_Staging_Write_Owner_Intent")||'
         '!method_exists("MAD4B_SCP_Staging_Write_Owner_Intent","remote_intent_readback"))'
         '{echo wp_json_encode(["state"=>"ORIGINAL_RECEIPT_PROVIDER_NOT_REGISTERED"]);}'
         'else{echo wp_json_encode(MAD4B_SCP_Staging_Write_Owner_Intent::remote_intent_readback("'+receipt_sha+'"));}')
    if b['provider']=='docker_wpcli':
        cmd=['/usr/bin/docker','exec','-u','www-data',b['provider_locator'],
             '/usr/local/bin/wp','--path='+b['wp_root'],'--skip-themes','eval',php]
        raw=resolver.read_process(b['binding_id']+':original-intent-readback',cmd,38)
        need(raw.returncode==0,'ORIGINAL_RECEIPT_READBACK_UNAVAILABLE')
        raw=raw.stdout
    elif b['provider']=='registry_ssh_wpcli':
        mod=resolver.remote_module(reg['host_registry'][b['host_id']]['registry_module'])
        route=b['provider_locator']
        need(mod.TARGETS[route]['site_uuid']==dest['site_uuid'] and mod.guard(route)==b['wp_root'],
             'OWNER_SITE_SSH_SCOPE_CHANGED')
        raw=resolver.timed_read(b['binding_id']+':original-intent-readback',45,lambda timeout:
            mod.remote(route,'/usr/local/bin/wp --path='+shlex.quote(b['wp_root'])+' --skip-themes eval '+shlex.quote(php),timeout=timeout))
    else:raise ValueError('OWNER_SITE_READ_PROVIDER_UNAVAILABLE')
    return json.loads(raw.strip().splitlines()[-1])


def bootstrap_request_readback(dest):
    # Read only the original fixed option on the exact enrolled Central site.
    need(dest.get('company_id')=='tours-central' and dest.get('environment')=='staging'
         and dest.get('site_uuid')=='e5e64bca-ed62-48d2-b2b3-dff693cd702a'
         and dest.get('provider')=='docker_wpcli','BOOTSTRAP_READ_SCOPE_INVALID')
    sys.path.insert(0,str(T/'dynamic-site-binding-v1'))
    import resolver
    reg=resolver.registry()
    rows=[b for b in reg['site_bindings'] if b['binding_id']==dest['binding_id']]
    need(len(rows)==1,'OWNER_SITE_ROUTE_AMBIGUOUS')
    b=rows[0]
    anchor={k:b.get(k) for k in ('company_id','site_id','environment','site_uuid',
        'canonical_origin','host_id','provider','provider_locator','wp_root')}
    anchor['actual_host']=resolver.actual_host_anchor(b,reg['host_registry'])
    need(resolver.sha(anchor)==dest['binding_fingerprint']
         and all(b.get(k)==dest.get(k) for k in ('company_id','environment','site_uuid','canonical_origin','host_id','provider')),
         'OWNER_SITE_ROUTE_CHANGED')
    php=('$p=get_option("mad4b_scp_site_profile_v2",[]);'
         'echo wp_json_encode(["origin"=>untrailingslashit(home_url()),'
         '"environment"=>wp_get_environment_type(),"site_uuid"=>$p["site_uuid"]??null,'
         '"request"=>get_option("mad4b_central_owner_enrollment_request_v1",false)]);')
    cmd=['/usr/bin/docker','exec','-u','www-data',b['provider_locator'],
         '/usr/local/bin/wp','--path='+b['wp_root'],'--skip-plugins','--skip-themes','eval',php]
    raw=resolver.read_process(b['binding_id']+':bootstrap-request-readback',cmd,38)
    need(raw.returncode==0,'BOOTSTRAP_REQUEST_READBACK_UNAVAILABLE')
    return json.loads(raw.stdout.strip().splitlines()[-1])
