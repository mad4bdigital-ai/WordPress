#!/usr/bin/env python3
"""Company Management local-host native site-operations worker v1.

The WordPress Company Management plugin only queues exact registered targets.
The host worker independently discovers a live local WP container and verifies
UUID/origin/environment/host native binding using the effective PHP user, then
invokes only one of the original operation's fixed WP-CLI commands.
No OAuth bypass, host-secret export, arbitrary command input or 313 claim.
"""
from __future__ import annotations
import base64, fcntl, hashlib, importlib.util, json, os, pathlib, re, shlex, stat, subprocess, sys, time

ROOT=pathlib.Path('/opt/mad4b-company-provisioning/reports/company-site-operations-20261108')
CENTRAL_HINT='php-wkgtkzta35wkkgouwt6ruljc'
_CENTRAL_VERIFIED=None
CONTRACT='mad4b.company.site-operations.v1'
LOCK='/run/lock/mad4b-company-site-ops.lock'
OPERATIONS={'site.binding.inspect','site.readiness.run','site.presentation.inspect','site.runtime.inspect','site.content.inspect','site.authority.inspect','site.catalog.inspect'}
MAX_JOBS=5
RUN_PHP_USER='www-data'
EXPECTED_CENTRAL_ORIGIN='https://tours.dev.mad4b.com'
ROUTER=pathlib.Path('/opt/mad4b-company-transport/unified-execution-router-v1/router.py')
VPS_MCP=pathlib.Path('/opt/mad4b-company-transport/registry-remote-v1/mcp_stdio_client.py')
REMOTE_PHP="""$p=MAD4B_SCP_Site_Profile::status();echo wp_json_encode(["contract"=>"mad4b.company-site.remote-binding-readback.v1","site_uuid"=>(string)($p["site_uuid"]??""),"canonical_origin"=>untrailingslashit(home_url("/")),"environment"=>wp_get_environment_type(),"origin_match"=>(bool)($p["origin_match"]??false),"environment_match"=>(bool)($p["environment_match"]??false),"deployment_binding_match"=>(bool)($p["deployment_binding_match"]??false),"deployment_binding_configured"=>(bool)($p["deployment_binding_configured"]??false),"authority_ready"=>(bool)($p["authority_ready"]??false),"profile_revision"=>(int)($p["revision"]??0),"mutation_pending_audit"=>(bool)($p["mutation_pending_audit"]??false)]);"""

CONTENT_PHP='$p=MAD4B_SCP_Site_Profile::status();$brand=class_exists("MAD4B_SCP_Brand_Core_Control_Loop")?MAD4B_SCP_Brand_Core_Control_Loop::publication_preflight(["operation"=>"publish","post_type"=>"tours-and-activities"]):new WP_Error("brand_core_not_installed");$loop=class_exists("MAD4B_Source_Content_Loop_V1")?MAD4B_Source_Content_Loop_V1::status():null;$neutral=class_exists("MAD4B_SCP_Context_Authority")?MAD4B_SCP_Context_Authority::review_queue():null;$neutral_count=0;$neutral_approved=0;if(is_array($neutral))foreach((array)($neutral["items"]??[]) as $asset){if(str_starts_with((string)($asset["title"]??""),"MAD4B Demo")){$neutral_count++;if(($asset["review_status"]??"")==="approved" && !empty($asset["review_binding_exact"]))$neutral_approved++;}}$prov=class_exists("MAD4B_SCP_Live_Acceptance_Observer")?MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status():[];$state=["contract"=>"mad4b.company-site.content-readback.v1","site_uuid"=>(string)($p["site_uuid"]??""),"canonical_origin"=>untrailingslashit(home_url("/")),"environment"=>wp_get_environment_type(),"exact_site_binding"=>!empty($p["authority_ready"]),"source_loop_installed"=>is_array($loop),"source_loop_source_count"=>is_array($loop)?(int)($loop["count"]??0):0,"source_loop_reconciliation_required"=>is_array($loop)?!empty($loop["reconciliation_required"]):false,"source_loop_invalid_key_count"=>is_array($loop)?count((array)($loop["registry_inconsistencies"]??[])):0,"demo_mode"=>(string)($loop["default_authoring_brand_policy"]["mode"]??"site_brand_core"),"demo_source_scan_ready"=>!empty($loop["default_authoring_brand_policy"]["source_scan_ready"]),"brand_core_ready"=>is_array($brand)&&!empty($brand["ready"]),"brand_core_blocker"=>is_wp_error($brand)?$brand->get_error_code():"","neutral_asset_review_count"=>$neutral_count,"neutral_exact_approved"=>$neutral_approved,"provenance_ready"=>!empty($prov["runtime_manifest_match"])&&!empty($prov["manifest_valid"]),"provenance_mismatch_count"=>count((array)($prov["provenance_mismatch"]??[])),"remote_write_authorized"=>false,"review_tickets_issued"=>false];echo wp_json_encode($state,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);'

AUTHORITY_PHP="$p=MAD4B_SCP_Site_Profile::status();\n$providers=['agent'=>['MAD4B_SCP_Agent_Registry','counts'],'grant'=>['MAD4B_SCP_Agent_Grant_Lifecycle','status'],'gates'=>['MAD4B_SCP_Governed_Runtime_Gates','status'],'approval'=>['MAD4B_SCP_Approval_Tickets','get']];\n$seen=[];foreach($providers as $key=>$provider)$seen[$key]=is_callable($provider);\n$gate=is_callable(['MAD4B_SCP_Policy','mutation_gate_status'])?MAD4B_SCP_Policy::mutation_gate_status():[];\n// Observation only: the original native declaration and WP Ability registry\n// determine membership. Known scope comes from the original Hub boot and\n// delegation permission branches; unknown future names remain unclassified.\n$native_count=null;$scope=null;\nif(is_callable(['MAD4B_SCP_Delegation_Mode','native_write_abilities'])&&function_exists('wp_get_ability')){\n $declared=MAD4B_SCP_Delegation_Mode::native_write_abilities();\n $central=['mad4b/control-research-to-hub','mad4b/control-workflow-resume','mad4b/control-workflow-baseline','mad4b/hub-canonical-release','mad4b/hub-executor-configure','mad4b/hub-executor-select','mad4b/hub-executor-dispatch','mad4b/hub-executor-submit-keywords','mad4b/hub-jetengine-consumer-configure','mad4b/hub-jetengine-consumer-activate'];\n $site=['mad4b/content-job-create','mad4b/content-job-transition','mad4b/content-job-cancel','seo/update-meta','media/update-metadata','media/set-featured'];\n if(is_array($declared)){\n  $scope=['central'=>[0,0],'site'=>[0,0],'unknown'=>[0,0],'featured_drift'=>false];$names=[];$native_count=0;\n  foreach($declared as $name){if(!is_string($name)||isset($names[$name]))continue;$names[$name]=true;\n   $family=in_array($name,$central,true)?'central':(in_array($name,$site,true)?'site':'unknown');\n   $scope[$family][0]++;$ability=wp_get_ability($name);\n   if(is_object($ability)&&is_callable([$ability,'get_name'])&&$ability->get_name()===$name){$scope[$family][1]++;$native_count++;}\n  }\n  $featured=wp_get_ability('media/set-featured');$scope['featured_drift']=!isset($names['media/set-featured'])&&is_object($featured)&&is_callable([$featured,'get_name'])&&$featured->get_name()==='media/set-featured';\n }\n}\n$counts=null;\nif($seen['agent']&&is_callable(['MAD4B_SCP_Schema','is_ready'])&&MAD4B_SCP_Schema::is_ready()){\n try{$raw=MAD4B_SCP_Agent_Registry::counts();$keys=['enabled_agents','enabled_subjects','grants','wildcard_grants'];$safe=[];\n foreach($keys as $key){$v=$raw[$key]??null;if(!is_int($v)||$v<0||$v>1000000000){$safe=[];break;}$safe[$key]=$v;}\n if(count($safe)===4&&$safe['wildcard_grants']<=$safe['grants']&&empty($GLOBALS['wpdb']->last_error))$counts=$safe;\n }catch(Throwable $e){$counts=null;}\n}\n\necho wp_json_encode(['contract'=>'mad4b.company-site.authority-readback.v1','site_uuid'=>(string)($p['site_uuid']??''),'canonical_origin'=>untrailingslashit(home_url('/')),'environment'=>wp_get_environment_type(),'summary'=>$seen+['remote_write'=>is_bool($gate['effective']??null)?$gate['effective']:null,'native_count'=>$native_count,'registry_counts'=>$counts,'native_scope'=>$scope],'read_only'=>true,'authorization_conferred'=>false,'mutation_performed'=>false]);"

CATALOG_PHP="$p=MAD4B_SCP_Site_Profile::status();\n$families=[];$candidates=null;$operations=null;$alerts=['content'=>null,'configuration'=>null,'css'=>null,'readiness_event_held'=>null];\nif(!function_exists('wp_get_abilities'))throw new RuntimeException('wordpress_ability_registry_unavailable');\nforeach(wp_get_abilities() as $ability){\n if(!is_object($ability)||!is_callable([$ability,'get_name'])||!is_callable([$ability,'get_category'])||!is_callable([$ability,'get_meta']))throw new RuntimeException('ability_descriptor_unavailable');\n $name=$ability->get_name();$category=$ability->get_category();$meta=$ability->get_meta();\n if(!is_string($name)||!preg_match('#^[a-zA-Z0-9_.-]+/[a-zA-Z0-9_./-]+$#D',$name)||strlen($name)>160||!is_string($category)||!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$category))throw new RuntimeException('ability_descriptor_invalid');\n $readonly=$meta['annotations']['readonly']??null;\n $families[$category][$name]=is_bool($readonly)?$readonly:null;\n}\nksort($families);foreach($families as &$members)ksort($members);unset($members);\nif(is_callable(['MAD4B_SCP_Servers','chatgpt_full_catalog_candidates'])){\n $candidates=array_values(array_unique(MAD4B_SCP_Servers::chatgpt_full_catalog_candidates()));sort($candidates,SORT_STRING);\n}\nif(is_callable(['MAD4B_SCP_Remote_Operation_Parity','catalog'])){\n $operations=[];\n foreach(MAD4B_SCP_Remote_Operation_Parity::catalog() as $id=>$r){\n  $operations[$id]=[(string)($r['remote_ability']??''),(string)($r['provider']??''),($r['remote_registered']??null)===true,($r['remote_parity_ready']??null)===true];\n }\n ksort($operations);\n}\nif(is_callable(['MAD4B_SCP_Content_Readiness_Alerts','summary'])){\n $x=MAD4B_SCP_Content_Readiness_Alerts::summary();$alerts['content']=is_int($x['open']??null)?$x['open']:null;\n}\nif(is_callable(['MAD4B_Configuration_Jobs','summary'])){\n $x=MAD4B_Configuration_Jobs::summary();$alerts['configuration']=is_int($x['open']??null)?$x['open']:null;\n}\nif(is_callable(['MAD4B_Live_Render_Blocking_Monitor_V1','report'])){\n $x=MAD4B_Live_Render_Blocking_Monitor_V1::report();$css_stats=$x;\n if(($x['fresh']??null)===true&&($x['complete']??null)===true&&($x['site_uuid']??null)===($p['site_uuid']??null)&&is_array($x['issues']??null))$alerts['css']=count($x['issues']);\n}\n$event_stats=null;\nif(is_callable(['MAD4B_SCP_Readiness_Event_Automation','outbox_observation'])){\n $x=MAD4B_SCP_Readiness_Event_Automation::outbox_observation();\n if(is_array($x)&&($x['contract']??null)==='mad4b.readiness.event-observation.v1'&&($x['mutation_performed']??null)===false){\n  $event_stats=$x;\n }\n}elseif(is_callable(['MAD4B_SCP_Readiness_Event_Automation','stats'])&&class_exists('MAD4B_SCP_Readiness_PreActivation',false)&&class_exists('MAD4B_SCP_Readiness_Scopes',false)){\n $event_stats=MAD4B_SCP_Readiness_Event_Automation::stats();\n}\nif(($event_stats['schema_installed']??null)===true&&is_int($event_stats['event_outbox']['held']??null))$alerts['readiness_event_held']=$event_stats['event_outbox']['held'];\n$alert_sources=['content'=>null,'configuration'=>null];\nforeach(['content'=>['MAD4B_SCP_Content_Readiness_Alerts','status'],'configuration'=>['MAD4B_Configuration_Jobs','state']] as $kind=>$provider){\n $constant=$provider[0].'::STORE';\n if(!defined($constant)||!is_string(constant($constant)))continue;\n $rows=get_option(constant($constant),null);\n if(!is_array($rows)||count($rows)>10000)continue;\n $groups=[];$open=0;\n foreach($rows as $r){\n  if(!is_array($r)||($r[$provider[1]]??'')==='resolved')continue;\n  $key=$r['source']??'unknown';\n  if(!is_string($key)||!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$key))$key='unknown';\n  $groups[$key]=($groups[$key]??0)+1;$open++;\n }\n if($open!==$alerts[$kind]||count($groups)>100)continue;\n ksort($groups);$alert_sources[$kind]=$groups?:new stdClass();\n}\n// Preserve the native classification and its next-action vocabulary; do\n// not infer executable operations from an issue label or candidate family.\n$routing=null;\nif(defined('MAD4B_Configuration_Jobs::STORE')){\n $rows=get_option(MAD4B_Configuration_Jobs::STORE,null);\n if(is_array($rows)&&count($rows)<=10000){\n  $groups=[];$unclassified=0;$total=0;\n  foreach($rows as $r){\n   if(!is_array($r)||($r['state']??'')==='resolved')continue;\n   $total++;$route=$r['routing']??null;\n   $family=$route['family']??null;$next=$route['next_action']??null;\n   if(!is_array($route)||($route['contract']??null)!=='mad4b.job-classification-routing.v1'\n      ||($route['classification_only']??null)!==true||($route['auto_execute']??null)!==false\n      ||!is_string($family)||!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$family)\n      ||!is_string($next)||!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$next)){\n     $unclassified++;continue;\n   }\n   $groups[$family][$next]=($groups[$family][$next]??0)+1;\n  }\n  if($total===$alerts['configuration']&&count($groups)<=100){\n   ksort($groups);foreach($groups as &$g)ksort($g);unset($g);\n   $routing=['groups'=>$groups?:new stdClass(),'unclassified'=>$unclassified];\n  }\n }\n}\n// Native observation only: distinguish stale CSS evidence, provider\n// readiness observations and deliberately held event deliveries.\n$provider_observations=['adapter_states'=>null,'css_probe'=>null,'event_checks'=>null];\nif(is_callable(['MAD4B_SCP_MCP_Provider_Readiness_Matrix','matrix'])){\n try{\n  $m=MAD4B_SCP_MCP_Provider_Readiness_Matrix::matrix([]);\n  if(is_array($m)&&($m['contract']??null)==='mad4b.mcp-provider-readiness-matrix.v1'\n   &&($m['site_uuid']??null)===($p['site_uuid']??null)&&($m['environment']??null)===wp_get_environment_type()\n   &&($m['mutation_performed']??null)===false&&is_array($m['providers']??null)\n   &&count($m['providers'])<=96){\n   $states=[];$valid=true;\n   foreach($m['providers'] as $provider){\n    $state=$provider['native_mcp']['state']??null;\n    if(!is_string($state)||!preg_match('/^[A-Z0-9_]{1,80}$/D',$state)){$valid=false;break;}\n    $states[$state]=($states[$state]??0)+1;\n   }\n   if($valid){ksort($states);$provider_observations['adapter_states']=$states?:new stdClass();}\n  }\n }catch(Throwable $e){}\n}\nif(is_callable(['MAD4B_Live_Render_Blocking_Monitor_V1','report'])){\n $r=$css_stats??null;\n if(is_array($r)&&($r['site_uuid']??null)===($p['site_uuid']??null)&&is_bool($r['fresh']??null)&&is_bool($r['complete']??null)&&is_array($r['issues']??null)&&count($r['issues'])<=80)\n  $provider_observations['css_probe']=['fresh'=>$r['fresh'],'complete'=>$r['complete'],'observed_issues'=>count($r['issues'])];\n}\nif(is_array($event_stats)){\n // Reuse the observation, including absent schema and inactive capture.\n $cert=$event_stats['certification']??[];\n if(($event_stats['contract']??null)==='mad4b.readiness.event-observation.v1'){\n  $cert=['event_capture_schema'=>$event_stats['schema_installed']??null,'event_capture_hook_registered'=>$event_stats['event_capture_hook_registered']??null,\n   'external_mail_locked'=>$event_stats['external_mail_locked']??null];\n }\n if(is_array($cert)){\n  $checks=[];foreach($cert as $key=>$value)if(is_string($key)&&preg_match('/^[a-z0-9_]{1,80}$/D',$key)&&is_bool($value))$checks[$key]=$value;\n  if(count($checks)<=40){ksort($checks);$provider_observations['event_checks']=$checks?:new stdClass();}\n }\n}\n// Older company runtimes may have the original native registries without\n// the newer matrix/browser modules. Do not load dormant providers here.\n$native_observations=['adapter_registry'=>null,'css_runtime'=>null,'event_provider_loaded'=>class_exists('MAD4B_SCP_Readiness_Event_Automation',false)];\nif(class_exists('MAD4B_SCP_Adapter_Registry',false)&&is_callable(['MAD4B_SCP_Adapter_Registry','instance'])){\n try{\n  $registry=MAD4B_SCP_Adapter_Registry::instance();\n  $rows=is_callable([$registry,'all'])?$registry->all():null;\n  if(is_array($rows)&&count($rows)<=250){\n   $ids=[];$valid=true;\n   foreach($rows as $id=>$adapter){\n    if(!is_string($id)||!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$id)||!is_object($adapter)){$valid=false;break;}\n    $ids[]=$id;\n   }\n   if($valid){sort($ids,SORT_STRING);$native_observations['adapter_registry']=$ids;}\n  }\n }catch(Throwable $e){}\n}\nif(is_callable(['MAD4B_Predictive_CSS_Plan_V2','summary'])){\n try{\n  $m=MAD4B_Predictive_CSS_Plan_V2::summary();\n  if(is_array($m)&&is_bool($m['present']??null)&&is_array($m['routes']??null)&&count($m['routes'])<=32\n   &&is_string($m['release']??null)&&preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D',$m['release'])){\n   $epoch=null;\n   if(is_int($m['live_css_epoch']??null)&&is_int($m['manifest_css_epoch']??null))$epoch=$m['live_css_epoch']===$m['manifest_css_epoch'];\n   $states=[];$valid=true;\n   foreach($m['routes'] as $r){\n    $state=$r['status']??null;$gate=$r['performance_gate']??null;\n    if(!is_string($state)||!is_string($gate)||!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D',$state)||!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D',$gate)){$valid=false;break;}\n    $key=$state.'/'.$gate;$states[$key]=($states[$key]??0)+1;\n   }\n   if($valid){ksort($states);$native_observations['css_runtime']=['manifest_present'=>$m['present'],'release'=>$m['release'],'epoch_match'=>$epoch,'route_sample_count'=>count($m['routes']),'sample_states'=>$states?:new StdClass()];}\n  }\n }catch(Throwable $e){}\n}\necho wp_json_encode(['contract'=>'mad4b.company-site.catalog-readback.v1','site_uuid'=>(string)($p['site_uuid']??''),'canonical_origin'=>untrailingslashit(home_url('/')),'environment'=>wp_get_environment_type(),'snapshot'=>['families'=>$families?:new stdClass(),'candidates'=>$candidates,'operations'=>$operations===[]?new stdClass():$operations,'alerts'=>$alerts,'alert_sources'=>$alert_sources,'configuration_routing'=>$routing,'provider_observations'=>$provider_observations,'native_observations'=>$native_observations],'read_only'=>true,'authorization_conferred'=>false,'mutation_performed'=>false]);"

class Blocked(Exception):
    def __init__(self,reason):super().__init__(reason)

class Deferred(Exception):
    pass

def run(command, timeout=60):
    result=subprocess.run(command,text=True,capture_output=True,timeout=timeout,check=False)
    if result.returncode:
        err=(result.stderr+' '+result.stdout).strip()
        if 'STAGING_WPCLI_BUSY' in err or 'WPCLI_BUSY' in err or 'TOO_MANY_WPCLI' in err:
            raise Deferred('wpcli_slot_busy')
        raise Blocked('command_failed_'+str(result.returncode)+'_'+result.stderr.strip()[-140:])
    try:return json.loads(result.stdout)
    except (TypeError,ValueError) as exc:raise Blocked('command_json_invalid') from exc

def wp(container,argv,timeout=65):
    if not re.fullmatch(r'php-[a-z0-9]{12,40}',container):raise Blocked('unsafe_container_name')
    return run(['/usr/bin/docker','exec','-u',RUN_PHP_USER,container,
                'wp','--path=/var/www/html','--skip-themes',*argv],timeout)

def central_container():
    global _CENTRAL_VERIFIED
    if _CENTRAL_VERIFIED:return _CENTRAL_VERIFIED
    names=source_containers()
    names=([CENTRAL_HINT] if CENTRAL_HINT in names else [])+[n for n in names if n!=CENTRAL_HINT]
    verified=[]
    expr='''$ok=class_exists("MAD4B_Company_Portfolio_Manager_V1",false)&&MAD4B_Company_Portfolio_Manager_V1::staging();$p=class_exists("MAD4B_SCP_Site_Profile",false)?MAD4B_SCP_Site_Profile::status():[];echo wp_json_encode(["central"=>(bool)$ok,"origin"=>untrailingslashit(home_url("/")),"uuid"=>(string)($p["site_uuid"]??"")])."\n";'''
    for name in names:
        try:
            obj=wp(name,['eval',expr],65)
            if obj.get('central') is True and obj.get('origin')==EXPECTED_CENTRAL_ORIGIN:
                verified.append(name)
        except Deferred:raise
        except (Blocked,subprocess.TimeoutExpired):continue
    if len(verified)!=1:raise Blocked('central_native_host_scope_unavailable_or_ambiguous')
    _CENTRAL_VERIFIED=verified[0]
    return _CENTRAL_VERIFIED

def center(*argv,timeout=65):
    return wp(central_container(),['mad4b','company-site-ops',*argv],timeout)

def origin_proof(container):
    # This PHP is a fixed source-owned readback. No request string interpolated.
    expr='''$p=MAD4B_SCP_Site_Profile::status();$current=(string)untrailingslashit(home_url("/"));$record=(array)get_option(MAD4B_SCP_Site_Profile::OPTION,[]);echo wp_json_encode(["contract"=>"mad4b.company-site.binding-readback.v1","site_uuid"=>(string)($p["site_uuid"]??""),"canonical_origin"=>$current,"environment"=>(string)wp_get_environment_type(),"configured"=>(bool)($p["configured"]??false),"origin_match"=>(bool)($p["origin_match"]??false),"environment_match"=>(bool)($p["environment_match"]??false),"deployment_binding_match"=>(bool)($p["deployment_binding_match"]??false),"native_host_secret_available"=>(bool)($p["deployment_binding_configured"]??false),"authority_ready"=>(bool)($p["authority_ready"]??false),"site_profile_revision"=>(int)($p["revision"]??0),"record_digest_present"=>!empty($record["deployment_binding_digest"]),"binding_state"=>(string)($p["binding_state"]??"UNKNOWN"),"effective_process_user"=>function_exists("posix_geteuid")?(posix_getpwuid(posix_geteuid())["name"]??""):""])."\\n";'''
    return wp(container,['eval',expr],75)

def source_containers():
    r=subprocess.run(['/usr/bin/docker','ps','--format','{{.Names}}'],text=True,capture_output=True,timeout=12)
    if r.returncode:raise Blocked('docker_container_inventory_failed')
    # Enumerate every eligible running PHP container. Do not silently omit
    # a target or a duplicate identity due to inventory size or ordering.
    return sorted(set(n for n in r.stdout.splitlines() if re.fullmatch(r'php-[a-z0-9]{12,40}',n)))

def exact_container(row):
    target=(row['site_uuid'],row['canonical_origin'],row['environment'])
    found=[];candidate_errors=[]
    for name in source_containers():
        try:
            proof=origin_proof(name)
            if proof.get('contract')!='mad4b.company-site.binding-readback.v1':continue
            observed=(proof.get('site_uuid'),proof.get('canonical_origin'),proof.get('environment'))
            if observed==target:found.append((name,proof))
        except (Blocked,subprocess.TimeoutExpired) as exc:candidate_errors.append((name,type(exc).__name__))
    if len(found)!=1:raise Blocked('local_wpcli_target_'+('not_found' if not found else 'ambiguous'))
    name,proof=found[0]
    # Host identity is the runtime's own binding; never accept the central
    # inventory as authority to override this proof or generate credentials.
    if proof.get('effective_process_user')!=RUN_PHP_USER:
        raise Blocked('php_effective_user_mismatch')
    if not all(proof.get(k) is True for k in ('configured','origin_match','environment_match',
            'deployment_binding_match','native_host_secret_available','authority_ready')):
        raise Blocked('site_profile_binding_not_verified')
    return name,proof

def exact_request(row):
    if (row.get('contract')!=CONTRACT+'.request' or row.get('state')!='QUEUED'
        or row.get('operation') not in OPERATIONS):
        raise Blocked('invalid_request_contract_or_operation')
    if not re.fullmatch('[a-f0-9-]{36}',str(row.get('request_id',''))):raise Blocked('bad_request_id')
    for k in ('plan_sha256',):
        if not re.fullmatch('[a-f0-9]{64}',str(row.get(k,''))):raise Blocked('bad_plan_digest')
    current=center('plan','--company='+str(row['company_code']),
                   '--environment='+str(row['environment']),
                   '--operation='+str(row['operation']))
    if current.get('plan_sha256')!=row.get('plan_sha256') or any(
        current.get(k)!=row.get(k) for k in ('site_uuid','canonical_origin','environment')):
        raise Blocked('central_registered_target_changed')
    if time.time()>int(row.get('expires_epoch',0)):raise Blocked('request_expired')


def original_router():
    # Existing root-owned original router is the authority for remote host
    # binding and pre-dispatch route admission. Never introduce a second SSH
    # key registry, user, host name, root or transport policy in this worker.
    for path in (ROUTER,VPS_MCP):
        st=path.lstat()
        if not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
            raise Blocked('untrusted_original_vps_mcp_router')
    sys.path.insert(0,str(ROUTER.parent))
    spec=importlib.util.spec_from_file_location('mad4b_company_original_read_router',str(ROUTER))
    if spec is None or spec.loader is None:raise Blocked('original_router_not_loadable')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    return module


def remote_original_scope(row):
    original=original_router()
    target=row['company_code']+':'+row['environment']
    policy=original.load()
    scope=policy.get('targets',{}).get(target)
    if not isinstance(scope,dict) or any(scope.get(k)!=row.get(k) for k in
        ('site_uuid','canonical_origin','environment')):
        raise Blocked('remote_original_registered_target_scope_missing')
    if not original.registered_target(target,scope) or original.authority(target,scope)!='VERIFIED':
        raise Blocked('remote_original_host_operator_authority_missing')
    decision=original.plan(target,policy=policy,operation='wordpress.home.read')
    if decision.get('state')!='READY' or decision.get('selected_lane')!='cross_ssh_wpcli':
        raise Blocked('remote_original_crossssh_not_ready_'+str(decision.get('state','unknown')))
    provider=scope.get('providers',{}).get('cross_ssh_wpcli',{})
    route=provider.get('registered_target');root=provider.get('expected_root')
    if not isinstance(route,str) or not isinstance(root,str) or route.split(':')[-1]!=row['environment']:
        raise Blocked('remote_original_pin_missing')
    # Existing VPS MCP Client's signed Host Operator read verifies WordPress
    # target against the Central registry, without WordPress impersonation.
    cmd=[sys.executable,str(VPS_MCP),'--target',route,
        '--identity-mode','host_operator','--run','native-read']
    evidence=run(cmd,timeout=92)
    if (evidence.get('contract')!='mad4b.native-authorized-site-identity-read.v1'
        or evidence.get('state')!='EXACT_NATIVE_SITE_READ_VERIFIED'
        or evidence.get('target')!=route
        or evidence.get('company_id')!=row['company_code']
        or any(evidence.get(k)!=row.get(k) for k in ('site_uuid','environment','canonical_origin'))
        or evidence.get('host_operator_authority_verified') is not True
        or evidence.get('write_authorized') is not False
        or evidence.get('target_mutated') is not False):
        raise Blocked('vps_mcp_remote_native_identity_not_verified')
    registry=original.registry_module()
    if registry.TARGETS.get(route,{}).get('root')!=root:
        raise Blocked('vps_mcp_original_wp_root_changed')
    return registry,route,root,evidence


def remote_wpcli(registry,route,root,args,timeout=60):
    if not isinstance(args,list) or not args or any(not isinstance(x,str) for x in args):
        raise Blocked('remote_wpcli_args_invalid')
    # This function can only be called with fixed, code-owned read-only
    # arguments. Mutation is *never* admitted by this remote branch.
    if args!=['eval',REMOTE_PHP] and args!=['eval',CONTENT_PHP] and args!=['eval',AUTHORITY_PHP] and args!=['eval',CATALOG_PHP] and args!=['mad4b','presentation-browser-status'] and args!=['mad4b','readiness','plan'] and args!=['plugin','list','--format=json']:
        raise Blocked('remote_wpcli_not_readonly_allowlisted')
    command=shlex.join(['/usr/local/bin/wp','--path='+root,'--skip-themes',*args])
    try:
        result=registry.remote(route,command,timeout=timeout)
        return json.loads(result)
    except (OSError,RuntimeError,ValueError,subprocess.TimeoutExpired) as exc:
        raise Blocked('remote_original_readback_unavailable_'+type(exc).__name__) from exc


def authority_observation(row,state,remote=False):
    contract='mad4b.company-site.authority-readback.v1'
    if (not isinstance(state,dict) or state.get('contract')!=contract
        or any(state.get(k)!=row.get(k) for k in ('site_uuid','canonical_origin','environment'))
        or state.get('read_only') is not True or state.get('authorization_conferred') is not False
        or state.get('mutation_performed') is not False):
        raise Blocked('authority_readback_identity_unverified')
    summary=state.get('summary')
    keys=('agent','grant','gates','approval','remote_write','native_count')
    if (not isinstance(summary,dict) or not (set(keys)<=set(summary)<=set(keys)|{'registry_counts','native_scope'})
        or any(summary[k] is not None and type(summary[k]) is not bool for k in keys[:-1])
        or (summary['native_count'] is not None and (type(summary['native_count']) is not int or not 0<=summary['native_count']<=1000))):
        raise Blocked('authority_readback_shape_invalid')
    counts=summary.get('registry_counts')
    count_keys=('enabled_agents','enabled_subjects','grants','wildcard_grants')
    if counts is not None and (summary['agent'] is not True or not isinstance(counts,dict)
        or set(counts)!=set(count_keys) or any(type(counts[k]) is not int or not 0<=counts[k]<=1000000000 for k in count_keys)
        or counts['wildcard_grants']>counts['grants']):
        raise Blocked('authority_registry_counts_invalid')
    projected={k:summary[k] for k in keys}
    if 'registry_counts' in summary:projected['registry_counts']=None if counts is None else {k:counts[k] for k in count_keys}
    if 'native_scope' in summary:
        scope=summary['native_scope']
        if scope is not None:
            families=('central','site','unknown')
            if (not isinstance(scope,dict) or set(scope)!=set(families)|{'featured_drift'}
                or type(scope['featured_drift']) is not bool
                or any(not isinstance(scope[k],list) or len(scope[k])!=2
                    or any(type(v) is not int or not 0<=v<=1000 for v in scope[k])
                    or scope[k][1]>scope[k][0] for k in families)
                or sum(scope[k][0] for k in families)>1000
                or sum(scope[k][1] for k in families)!=summary['native_count']):
                raise Blocked('authority_native_scope_invalid')
            scope={k:scope[k] for k in (*families,'featured_drift')}
        projected['native_scope']=scope
    if remote:contract='mad4b.company-site.remote-authority-readback.v1'
    return 'COMPLETED',{'contract':contract,**{k:row[k] for k in ('site_uuid','canonical_origin','environment')},
        'summary':projected,'read_only':True,
        'authorization_conferred':False,'mutation_performed':False},contract


def catalog_observation(row,state,remote=False):
    contract='mad4b.company-site.catalog-readback.v1'
    if (not isinstance(state,dict) or state.get('contract')!=contract
        or any(state.get(k)!=row.get(k) for k in ('site_uuid','canonical_origin','environment'))
        or state.get('read_only') is not True or state.get('authorization_conferred') is not False
        or state.get('mutation_performed') is not False):
        raise Blocked('catalog_readback_identity_unverified')
    snapshot=state.get('snapshot')
    if not isinstance(snapshot,dict) or not ({'families','candidates','operations','alerts'}<=set(snapshot)<={'families','candidates','operations','alerts','alert_sources','configuration_routing','provider_observations','native_observations'}):
        raise Blocked('catalog_snapshot_invalid')
    families=snapshot['families'];candidates=snapshot['candidates'];operations=snapshot['operations'];alerts=snapshot['alerts']
    def token(v,n=160):return isinstance(v,str) and len(v)<=n and re.fullmatch(r'[a-zA-Z0-9_.-]+',v) is not None
    def ability(v):return isinstance(v,str) and len(v)<=160 and re.fullmatch(r'[a-zA-Z0-9_.-]+/[a-zA-Z0-9_./-]+',v) is not None
    seen=set()
    if not isinstance(families,dict) or len(families)>250:raise Blocked('catalog_families_invalid')
    for family,members in families.items():
        if not token(family,100) or not isinstance(members,dict) or not members:raise Blocked('catalog_family_invalid')
        for name,readonly in members.items():
            if not ability(name) or name in seen or (readonly is not None and type(readonly) is not bool):raise Blocked('catalog_member_invalid')
            seen.add(name)
    if len(seen)>2500:raise Blocked('catalog_member_limit')
    if candidates is not None and (not isinstance(candidates,list) or len(candidates)>2500 or any(not ability(v) for v in candidates) or len(set(candidates))!=len(candidates)):raise Blocked('catalog_candidates_invalid')
    if operations is not None:
        if not isinstance(operations,dict) or len(operations)>500:raise Blocked('catalog_operations_invalid')
        for oid,v in operations.items():
            if not token(oid) or not isinstance(v,list) or len(v)!=4 or (v[0]!='' and not ability(v[0])) or not token(v[1]) or type(v[2]) is not bool or type(v[3]) is not bool or (v[3] and not v[2]):raise Blocked('catalog_operation_invalid')
    if not isinstance(alerts,dict) or set(alerts)!={'content','configuration','css','readiness_event_held'} or any(v is not None and (type(v) is not int or not 0<=v<=1000000000) for v in alerts.values()):raise Blocked('catalog_alerts_invalid')
    if 'alert_sources' in snapshot:
        sources=snapshot['alert_sources']
        if not isinstance(sources,dict) or set(sources)!={'content','configuration'}:raise Blocked('catalog_alert_sources_invalid')
        for kind,groups in sources.items():
            if groups is not None and (not isinstance(groups,dict) or len(groups)>100
                or any(not token(k,100) or type(v) is not int or v<1 or v>10000 for k,v in groups.items())
                or sum(groups.values())!=alerts[kind]):raise Blocked('catalog_alert_source_counts_invalid')
    if snapshot.get('configuration_routing') is not None:
        routing=snapshot['configuration_routing']
        if not isinstance(routing,dict) or set(routing)!={'groups','unclassified'} or type(routing['unclassified']) is not int or not 0<=routing['unclassified']<=10000:
            raise Blocked('catalog_alert_routing_invalid')
        groups=routing['groups'];total=routing['unclassified']
        if not isinstance(groups,dict) or len(groups)>100:raise Blocked('catalog_alert_routing_invalid')
        for family,actions in groups.items():
            if not token(family,100) or not isinstance(actions,dict) or not actions or len(actions)>100:raise Blocked('catalog_alert_routing_invalid')
            for action,n in actions.items():
                if not token(action,100) or type(n) is not int or not 1<=n<=10000:raise Blocked('catalog_alert_routing_invalid')
                total+=n
        if total!=alerts['configuration']:raise Blocked('catalog_alert_routing_invalid')
    if 'provider_observations' in snapshot:
        observations=snapshot['provider_observations']
        if not isinstance(observations,dict) or set(observations)!={'adapter_states','css_probe','event_checks'}:raise Blocked('catalog_provider_observations_invalid')
        states=observations['adapter_states'];css=observations['css_probe'];checks=observations['event_checks']
        if states is not None and (not isinstance(states,dict) or len(states)>96 or any(not token(k,80) or type(v) is not int or not 1<=v<=96 for k,v in states.items()) or sum(states.values())>96):raise Blocked('catalog_provider_observations_invalid')
        if css is not None and (not isinstance(css,dict) or set(css)!={'fresh','complete','observed_issues'} or type(css['fresh']) is not bool or type(css['complete']) is not bool or type(css['observed_issues']) is not int or not 0<=css['observed_issues']<=80 or (css['fresh'] and css['complete'] and css['observed_issues']!=alerts['css'])):raise Blocked('catalog_provider_observations_invalid')
        if checks is not None and (not isinstance(checks,dict) or len(checks)>40 or any(not token(k,80) or type(v) is not bool for k,v in checks.items())):raise Blocked('catalog_provider_observations_invalid')
    if 'native_observations' in snapshot:
        obs=snapshot['native_observations']
        if not isinstance(obs,dict) or set(obs)!={'adapter_registry','css_runtime','event_provider_loaded'} or type(obs['event_provider_loaded']) is not bool:raise Blocked('catalog_native_observations_invalid')
        ids=obs['adapter_registry'];css=obs['css_runtime']
        if ids is not None and (not isinstance(ids,list) or len(ids)>250 or any(not token(v,100) for v in ids) or len(set(ids))!=len(ids)):raise Blocked('catalog_native_observations_invalid')
        if css is not None:
            if (not isinstance(css,dict) or set(css)!={'manifest_present','release','epoch_match','route_sample_count','sample_states'}
                or type(css['manifest_present']) is not bool or not token(css['release'],80)
                or (css['epoch_match'] is not None and type(css['epoch_match']) is not bool)
                or type(css['route_sample_count']) is not int or not 0<=css['route_sample_count']<=32
                or not isinstance(css['sample_states'],dict) or len(css['sample_states'])>32
                or any(not isinstance(k,str) or re.fullmatch(r'[a-zA-Z0-9_.-]{1,80}/[a-zA-Z0-9_.-]{1,80}',k) is None or type(v) is not int or not 1<=v<=32 for k,v in css['sample_states'].items())
                or sum(css['sample_states'].values())!=css['route_sample_count']):raise Blocked('catalog_native_observations_invalid')
    if len(json.dumps(snapshot,separators=(',',':'),ensure_ascii=True).encode())>80000:raise Blocked('catalog_snapshot_size_limit')
    if remote:contract='mad4b.company-site.remote-catalog-readback.v1'
    return 'COMPLETED',{'contract':contract,**{k:row[k] for k in ('site_uuid','canonical_origin','environment')},
        'snapshot':snapshot,'read_only':True,'authorization_conferred':False,'mutation_performed':False},contract


def remote_perform(row):
    registry,route,root,native=remote_original_scope(row)
    binding=remote_wpcli(registry,route,root,['eval',REMOTE_PHP])
    if (binding.get('contract')!='mad4b.company-site.remote-binding-readback.v1'
        or any(binding.get(k)!=row.get(k) for k in ('site_uuid','environment','canonical_origin'))):
        raise Blocked('remote_live_site_profile_identity_drift')
    trusted=(all(binding.get(k) is True for k in
             ('origin_match','environment_match','deployment_binding_match',
              'deployment_binding_configured','authority_ready'))
             and binding.get('mutation_pending_audit') is False)
    scope={'transport':'vps_client_mcp_pinned_cross_ssh','source':'original_enrolled_host_operator',
        'site_uuid':row['site_uuid'],'canonical_origin':row['canonical_origin'],
        'environment':row['environment'],'site_binding_verified':trusted,
        'wordpress_user_impersonated':False,'central_write_granted':False,
        'original_313_certified':False,'native_mcp_proof':native['state']}
    if row['operation']=='site.binding.inspect':
        return 'COMPLETED' if trusted else 'BLOCKED',{
            'contract':'mad4b.company-site.remote-binding-readback.v1',
            **scope,'binding':binding},'mad4b.company-site.remote-binding-readback.v1'
    if not trusted:
        if row['operation'] in ('site.authority.inspect','site.catalog.inspect'):raise Blocked('REMOTE_SITE_PROFILE_UNREADY')
        return 'BLOCKED',{'contract':'mad4b.company-site.remote-readiness-plan.v1',
            **scope,'reason':'REMOTE_SITE_PROFILE_UNREADY'},'mad4b.company-site.remote-readiness-plan.v1'
    if row['operation']=='site.catalog.inspect':
        return catalog_observation(row,remote_wpcli(registry,route,root,['eval',CATALOG_PHP],120),True)
    if row['operation']=='site.authority.inspect':
        return authority_observation(row,remote_wpcli(registry,route,root,['eval',AUTHORITY_PHP]),True)
    if row['operation']=='site.content.inspect':
        state=remote_wpcli(registry,route,root,['eval',CONTENT_PHP])
        if state.get('contract')!='mad4b.company-site.content-readback.v1' or any(
            state.get(k)!=row.get(k) for k in ('site_uuid','canonical_origin','environment')):
            raise Blocked('remote_content_readback_site_mismatch')
        state['contract']='mad4b.company-site.remote-content-readback.v1'
        state['transport']='vps_client_mcp_pinned_cross_ssh'
        return 'COMPLETED',state,'mad4b.company-site.remote-content-readback.v1'
    if row['operation']=='site.runtime.inspect':
        installed=remote_wpcli(registry,route,root,['plugin','list','--format=json'])
        if not isinstance(installed,list):raise Blocked('runtime_plugin_inventory_invalid')
        control=next((p for p in installed if p.get('name')=='mad4b-site-control-plane'),None)
        readiness=remote_wpcli(registry,route,root,['mad4b','readiness','plan'])
        if(readiness.get('contract')!='mad4b.cli-readiness.v1.plan'
            or readiness.get('site_uuid')!=row['site_uuid']
            or readiness.get('site_environment')!=row['environment']):
            raise Blocked('runtime_readiness_identity_unverified')
        return 'COMPLETED',{'contract':'mad4b.company-site.runtime-readback.v1',
            **scope,'control_plane_active':bool(control and control.get('status')=='active'),
            'readiness_eligible':readiness.get('eligible') is True,
            'readiness_due':readiness.get('due') is True,
            'readiness_blockers':readiness.get('blockers',[]),
            'read_only':True,'content_scanned':False,
            'presentation_audit_required':False},'mad4b.company-site.runtime-readback.v1'
    if row['operation']=='site.presentation.inspect':
        try:
            evidence=remote_wpcli(registry,route,root,['mad4b','presentation-browser-status'])
        except Blocked:
            evidence={'state':'REMOTE_PRESENTATION_AUDIT_READBACK_NOT_INSTALLED'}
        ok=(evidence.get('contract')=='mad4b.presentation-browser-evidence.v1'
            and evidence.get('site_host')==row['canonical_origin'].replace('https://','')
            and evidence.get('fresh') is True)
        return 'COMPLETED' if ok else 'BLOCKED',{
            'contract':'mad4b.company-site.remote-presentation-readback.v1',
            **scope,'presentation':evidence if ok else {'state':'READBACK_NOT_VERIFIED'},
            'readback_verified':ok},'mad4b.company-site.remote-presentation-readback.v1'
    if row['operation']=='site.readiness.run':
        # Source-owned, bounded Content Readiness ledger operation. Original
        # host scope must explicitly allow staging mutation; the local WP-CLI
        # plan remains the final site-authority gate. No arbitrary SSH write.
        try:plan=remote_wpcli(registry,route,root,['mad4b','readiness','plan'])
        except Blocked:plan={'eligible':False,'due':None,'blockers':['REMOTE_READINESS_PLAN_UNAVAILABLE']}
        if(plan.get('site_uuid') not in (None,row['site_uuid'])
           or plan.get('site_environment') not in (None,row['environment'])):
            raise Blocked('remote_readiness_site_scope_drift')
        if plan.get('eligible') is not True or plan.get('context',{}).get('local_operation_authorized') is not True:
            return 'BLOCKED',{'contract':'mad4b.company-site.remote-readiness-plan.v1',
                **scope,'eligible':False,'due':plan.get('due'),
                'site_policy_blockers':plan.get('blockers',[]),
                'reason':'REMOTE_SITE_POLICY_BLOCKED','remote_write_attempted':False},'mad4b.company-site.remote-readiness-plan.v1'
        if plan.get('due') is not True:
            return 'NOT_DUE',{'contract':'mad4b.company-site.remote-readiness-plan.v1',
                **scope,'eligible':True,'due':False,'reason':'NOT_DUE',
                'remote_write_attempted':False},'mad4b.company-site.remote-readiness-plan.v1'
        original=original_router()
        host=original.secure_json(original.OPERATOR)['scopes'].get(row['company_code']+':'+row['environment'],{})
        if(row['environment']!='staging' or host.get('allow_operator') is not True
            or host.get('allow_remote_shell') is not True or host.get('allow_mutation') is not True
            or host.get('site_uuid')!=row['site_uuid']
            or host.get('canonical_origin')!=row['canonical_origin']
            or host.get('expected_root')!=root
            or host.get('registry_binding')!=route):
            return 'BLOCKED',{'contract':'mad4b.company-site.remote-readiness-plan.v1',
                **scope,'eligible':True,'due':True,'reason':'HOST_WRITE_SCOPE_NOT_GRANTED',
                'remote_write_attempted':False},'mad4b.company-site.remote-readiness-plan.v1'
        expected=plan.get('plan_sha256')
        if(not isinstance(expected,str) or not re.fullmatch(r'[a-f0-9]{64}',expected)):
            raise Blocked('site_owned_readiness_plan_digest_invalid')
        # Preserve original WordPress CLI context: no --user impersonation,
        # no database manipulation, no deployment-binding/secret change.
        # Only an exact site-owned, plan-bound readiness.run command is admitted.
        fixed_command=shlex.join(['/usr/local/bin/wp','--path='+root,'--skip-themes',
            'mad4b','readiness','run','--expected-plan='+expected,
            '--confirm=RUN SCHEDULED READINESS SCAN'])
        try:
            source=json.loads(registry.remote(route,fixed_command,timeout=170))
        except (OSError,RuntimeError,ValueError,subprocess.TimeoutExpired) as exc:
            # Do not retry a possibly dispatched write automatically.
            raise Blocked('remote_site_owned_readiness_run_uncertain_'+type(exc).__name__) from exc
        if(source.get('contract')!='mad4b.cli-readiness.v1.run'
            or source.get('status')!='completed'
            or source.get('external_tasks_created') is not False
            or source.get('mcp_write_enabled') is not False
            or source.get('source_of_write')!='MAD4B_SCP_Content_Readiness_Alerts::run_scheduled'):
            raise Blocked('original_site_owned_readiness_result_invalid')
        return 'COMPLETED',{'contract':'mad4b.company-site.remote-readiness-run.v1',
            **scope,'status':'completed','due_before':True,
            'source_contract':source['contract'],
            'issue_registry_count':int(source.get('issue_registry_count',0)),
            'external_tasks_created':False,'remote_write_attempted':True,
            'remote_operation_authorized_by_site_policy':True,
            'original_305_grant_issued':False,
            'original_313_certified':False},'mad4b.company-site.remote-readiness-run.v1'
    raise Blocked('remote_operation_unsupported')


def perform(row):
    try:
        name,proof=exact_container(row)
    except Blocked as exc:
        if str(exc)!='local_wpcli_target_not_found':raise
        return remote_perform(row)
    op=row['operation']
    if op=='site.binding.inspect':
        return 'COMPLETED',proof,'mad4b.company-site.binding-readback.v1'
    if op=='site.catalog.inspect':
        return catalog_observation(row,wp(name,['eval',CATALOG_PHP],120))
    if op=='site.authority.inspect':
        return authority_observation(row,wp(name,['eval',AUTHORITY_PHP]))
    if op=='site.content.inspect':
        state=wp(name,['eval',CONTENT_PHP],75)
        if (state.get('contract')!='mad4b.company-site.content-readback.v1'
            or any(state.get(k)!=row.get(k) for k in ('site_uuid','canonical_origin','environment'))):
            raise Blocked('local_content_readback_site_mismatch')
        return 'COMPLETED',state,'mad4b.company-site.content-readback.v1'
    if op=='site.runtime.inspect':
        plugins=wp(name,['plugin','list','--format=json'])
        readiness=wp(name,['mad4b','readiness','plan'])
        if(not isinstance(plugins,list) or readiness.get('site_uuid')!=row['site_uuid']
           or readiness.get('site_environment')!=row['environment']):
            raise Blocked('local_runtime_readback_unverified')
        active=any(x.get('name')=='mad4b-site-control-plane' and x.get('status')=='active' for x in plugins)
        return 'COMPLETED',{'contract':'mad4b.company-site.runtime-readback.v1',
            'site_uuid':row['site_uuid'],'environment':row['environment'],
            'canonical_origin':row['canonical_origin'],'control_plane_active':active,
            'readiness_eligible':readiness.get('eligible') is True,
            'readiness_due':readiness.get('due') is True,
            'readiness_blockers':readiness.get('blockers',[]),
            'read_only':True,'content_scanned':False,
            'presentation_audit_required':False},'mad4b.company-site.runtime-readback.v1'
    if op=='site.presentation.inspect':
        result=wp(name,['mad4b','presentation-browser-status'])
        if (result.get('contract')!='mad4b.presentation-browser-evidence.v1'
            or result.get('site_host')!=row['canonical_origin'].replace('https://','')):
            raise Blocked('browser_readback_wrong_contract_or_host')
        return ('COMPLETED' if result.get('fresh') is True else 'BLOCKED'),result,'mad4b.presentation-browser-evidence.v1'
    if op=='site.readiness.run':
        plan=wp(name,['mad4b','readiness','plan'],70)
        context=plan.get('context',{})
        if (plan.get('contract')!='mad4b.cli-readiness.v1.plan'
            or plan.get('site_uuid')!=row['site_uuid']
            or context.get('canonical_origin')!=row['canonical_origin']
            or context.get('environment')!=row['environment']
            or context.get('local_operation_authorized') is not True
            or plan.get('eligible') is not True):
            return 'BLOCKED',{'contract':'mad4b.cli-readiness.v1.plan',
                              'blockers':plan.get('blockers',[]), 'eligible':False},'mad4b.cli-readiness.v1.plan'
        if plan.get('due') is not True:return 'NOT_DUE',{
            'contract':'mad4b.cli-readiness.v1.plan','due':False,
            'next_due':plan.get('due_at_utc'),'site_uuid':row['site_uuid']},'mad4b.cli-readiness.v1.plan'
        run_hash=plan.get('plan_sha256','')
        if not re.fullmatch('[a-f0-9]{64}',run_hash):raise Blocked('original_readiness_plan_hash_invalid')
        result=wp(name,['mad4b','readiness','run','--expected-plan='+run_hash,
            '--confirm=RUN SCHEDULED READINESS SCAN'],220)
        if (result.get('contract')!='mad4b.cli-readiness.v1.run'
            or result.get('external_tasks_created') is not False
            or result.get('status') not in ('completed','not_due')):
            raise Blocked('original_readiness_receipt_invalid')
        return ('COMPLETED' if result['status']=='completed' else 'NOT_DUE'),{
            'contract':result['contract'],'status':result['status'],
            'issue_registry_count':result.get('issue_registry_count'),
            'external_tasks_created':False,'site_uuid':row['site_uuid']},result['contract']
    raise Blocked('operation_unavailable')

def save_report(row,state,data,contract):
    canonical=json.dumps({'request_id':row['request_id'],'state':state,'contract':contract,
                          'result':data},sort_keys=True,ensure_ascii=False,separators=(',',':'))
    digest=hashlib.sha256(canonical.encode()).hexdigest()
    receipt={'contract':CONTRACT+'.host-receipt','at':time.time(),
             'request_id':row['request_id'],'plan_sha256':row['plan_sha256'],'company_code':row['company_code'],
             'environment':row['environment'],'site_uuid':row['site_uuid'],
             'operation':row['operation'],'state':state,'result_contract':contract,
             'result':data,'evidence_sha256':digest,'original_313_certified':False}
    directory=ROOT/'receipts';directory.mkdir(mode=0o700,exist_ok=True)
    path=directory/(row['request_id']+'.json')
    # Persist immutable evidence before issuing central receipt. Root-readable only.
    if path.is_file():
        previous=json.loads(path.read_text())
        if (previous.get('request_id')!=row['request_id']
            or previous.get('plan_sha256')!=row['plan_sha256']
            or previous.get('site_uuid')!=row['site_uuid']):
            raise Blocked('previous_receipt_target_mismatch')
        return previous['evidence_sha256']
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
    try:
        with os.fdopen(fd,'w') as f:json.dump(receipt,f,ensure_ascii=False,indent=2)
    except Exception:
        path.unlink(missing_ok=True);raise
    return digest

def advisory_diagnostic(row,state,data,contract):
    route='vps_client_mcp_cross_ssh' if (contract.startswith('mad4b.company-site.remote-') or data.get('transport')=='vps_client_mcp_pinned_cross_ssh') else (
        'unavailable' if state in ('NOT_LOCALLY_BOUND','FAILED') else 'local_wpcli')
    binding=(data.get('binding') or data) if isinstance(data,dict) else {}
    site_binding_verified=(
        bool(binding.get('deployment_binding_match') is True and binding.get('authority_ready') is True)
        if 'deployment_binding_match' in binding else None)
    fresh=(data.get('fresh') if isinstance(data.get('fresh'),bool) else
           data.get('presentation',{}).get('fresh') if isinstance(data.get('presentation'),dict) else None)
    blockers=data.get('site_policy_blockers',data.get('readiness_blockers',data.get('blockers',[])))
    if not isinstance(blockers,list):blockers=[]
    if state=='COMPLETED':
        finding=('CATALOG_INSPECTED' if row['operation']=='site.catalog.inspect' else
                 'AUTHORITY_INSPECTED' if row['operation']=='site.authority.inspect' else
                 'RUNTIME_INSPECTED' if row['operation'] in ('site.runtime.inspect','site.content.inspect') else
                 'BINDING_VERIFIED' if row['operation']=='site.binding.inspect' else
                 'PRESENTATION_VERIFIED' if row['operation']=='site.presentation.inspect' else
                 'READINESS_COMPLETED')
    elif state=='NOT_DUE':finding='READINESS_NOT_DUE'
    elif state=='NOT_LOCALLY_BOUND':finding='REMOTE_ROUTE_UNAVAILABLE'
    elif row['operation']=='site.presentation.inspect':finding='PRESENTATION_EVIDENCE_NOT_VERIFIED'
    elif row['operation']=='site.binding.inspect':finding='BINDING_UNVERIFIED'
    elif data.get('reason')=='ORIGINAL_305_SIGNED_REMOTE_WRITE_DISPATCH_REQUIRED':
        finding='ORIGINAL_SIGNED_REMOTE_WRITE_REQUIRED'
    elif data.get('reason') in ('REMOTE_SITE_POLICY_BLOCKED','REMOTE_SITE_PROFILE_UNREADY'):
        finding=data['reason']
    elif state=='FAILED':finding='EXECUTION_FAILED'
    elif state=='BLOCKED' and row['operation']=='site.readiness.run':
        finding='REMOTE_SITE_POLICY_BLOCKED'
    else:finding='STATUS_UNVERIFIED'
    result={'route':route,'finding':finding,'site_binding_verified':site_binding_verified,
            'presentation_fresh':fresh if isinstance(fresh,bool) else None,
            'policy_blockers_count':min(100,len(blockers))}
    if finding=='AUTHORITY_INSPECTED':result['authority_summary']=data['summary']
    if finding=='CATALOG_INSPECTED':result['catalog_snapshot']=data['snapshot']
    return result


def main():
    os.makedirs('/run/lock',exist_ok=True)
    with open(LOCK,'a') as file:
        try:fcntl.flock(file.fileno(),fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:print('ALREADY_RUNNING');return 0
        pending=center('pending')
        if pending.get('contract')!=CONTRACT+'.pending' or pending.get('authorized') is not True:
            raise Blocked('central_pending_authority_unavailable')
        print('COMPANY_SITE_PENDING='+str(pending.get('count',0)))
        failures=0
        for row in pending.get('items',[])[:MAX_JOBS]:
            try:
                exact_request(row)
                existing=ROOT/'receipts'/(row['request_id']+'.json')
                if existing.is_file():
                    prior=json.loads(existing.read_text())
                    if (prior.get('request_id')!=row['request_id']
                        or prior.get('site_uuid')!=row['site_uuid']
                        or prior.get('plan_sha256')!=row['plan_sha256']):
                        raise Blocked('existing_receipt_target_mismatch')
                    state=prior['state'];data=prior['result'];result_contract=prior['result_contract']
                else:
                    state,data,result_contract=perform(row)
            except Deferred:
                print('DEFERRED=wpcli_slot_busy; request retained for native retry')
                return 0
            except (Blocked,subprocess.TimeoutExpired,KeyError) as e:
                state='NOT_LOCALLY_BOUND' if str(e).startswith('local_wpcli_target_') else 'BLOCKED'
                result_contract='mad4b.company-site.runner-error.v1'
                data={'error_class':type(e).__name__,
                      'reason':str(e)[:170], 'secret_exposed':False}
                failures+=1
            try:
                digest=save_report(row,state,data,result_contract)
                diagnostic=advisory_diagnostic(row,state,data,result_contract)
                diagnostic_encoded=base64.b64encode(json.dumps(diagnostic,separators=(',',':')).encode()).decode()
                receipt=center('receipt','--request-id='+row['request_id'],
                  '--expected-plan='+row['plan_sha256'],'--state='+state,
                  '--evidence-sha='+digest,'--result-contract='+result_contract,
                  '--diagnostic-b64='+diagnostic_encoded)
                if receipt.get('request_id')!=row['request_id'] or receipt.get('state')!=state:
                    raise Blocked('central_receipt_not_committed')
                print('COMPANY_SITE_RECEIPT='+json.dumps({'request_id':row['request_id'],
                    'company_code':row['company_code'],'operation':row['operation'],
                    'state':state,'evidence_sha256':digest},separators=(',',':')))
            except Exception as exc:
                failures+=1
                print('RECEIPT_COMMIT_FAILED='+type(exc).__name__,file=sys.stderr)
        return 0 if failures==0 else 2

if __name__=='__main__':
    try:sys.exit(main())
    except Deferred as e:
        print('DEFERRED='+str(e));sys.exit(0)
    except Exception as e:
        print('COMPANY_SITE_OPERATOR_ERROR='+type(e).__name__+':'+str(e)[:170],file=sys.stderr)
        sys.exit(3)
