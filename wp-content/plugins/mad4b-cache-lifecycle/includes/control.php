<?php
defined('ABSPATH')||exit;
final class MAD4B_Cache_Lifecycle_Control_V1 {
 const HOOK='mad4b_cache_lifecycle_verify_pending_v1';
 public static function boot(){
  add_filter('cron_schedules',static function($s){$s['mad4b_cache_five_minutes']=['interval'=>300,'display'=>'MAD4B cache verification'];return $s;});
  // Actual Query Builder mutation events feed the existing durable observer.
  // Ignore hook payloads; only the authoritative registry snapshot is trusted.
  foreach(['jet-engine/query-builder/after-query-update','jet-engine/query-builder/after-query-delete'] as $hook)
   add_action($hook,[MAD4B_Query_Definition_Observer_V1::class,'request_native_observation'],100,0);
  // Both the native and historical MU Governor already own the update hook.
  // Give deletion the same conservative immediate generation fence, without
  // replacing an existing delete owner or loading a second Governor.
  add_action('plugins_loaded',[__CLASS__,'bind_query_delete_generation'],8,0);
  add_filter('rest_request_after_callbacks',[__CLASS__,'observe_query_rest_delete'],100,3);
  // Same existing schedule; first delivery is separate from HTTP verification.
  add_action(self::HOOK,[MAD4B_Query_Definition_Observer_V1::class,'observe'],4);
  add_action(self::HOOK,[MAD4B_Query_Definition_Epochs_V1::class,'run'],4);
  add_action(self::HOOK,[MAD4B_Query_Definition_Delivery_V1::class,'run'],4);
  add_action(self::HOOK,[MAD4B_Cache_Lifecycle_V1::class,'recover_ready_delivery'],5);
  add_action(self::HOOK,[__CLASS__,'drain']);
  add_action('init',[__CLASS__,'native_web_cdn_refresh'],30);
  add_action('admin_init',[__CLASS__,'ensure_dependency_schema']);
  add_action('init',[MAD4B_Cache_Lifecycle_V1::class,'deliver_page_dependency_web'],31);
  add_action('init',static function(){if(!wp_next_scheduled(self::HOOK))wp_schedule_event(time()+120,'mad4b_cache_five_minutes',self::HOOK);});
  add_filter('mad4b_scp_dynamic_provider_manifests',[__CLASS__,'manifest'],25);
  add_action('admin_menu',[__CLASS__,'menu'],45);
  add_action('wp_abilities_api_categories_init',static function(){if(function_exists('wp_register_ability_category'))wp_register_ability_category('mad4b-cache',['label'=>'MAD4B Cache','description'=>'Cache lifecycle status and verification receipts']);});
  add_action('wp_abilities_api_init',[__CLASS__,'abilities'],30);
  add_action('rest_api_init',static function(){register_rest_route('mad4b/v1','/cache-lifecycle/status',['methods'=>'GET','permission_callback'=>static fn()=>current_user_can('manage_options'),'callback'=>static function(){$r=new WP_REST_Response(self::status());$r->header('Cache-Control','private, no-store');return $r;}]);});
  if(defined('WP_CLI')&&WP_CLI){
   WP_CLI::add_command('mad4b cache-lifecycle pricing-acceptance',static function(){if(wp_get_environment_type()!=='staging')WP_CLI::error('STAGING_REQUIRED');require dirname(__DIR__).'/pricing-cache-acceptance.php';});
   WP_CLI::add_command('mad4b cache-lifecycle status',static function(){WP_CLI::line(wp_json_encode(self::status()));});
   WP_CLI::add_command('mad4b cache-lifecycle drain',static function($args,$assoc){
    $budget=filter_var($assoc['budget-seconds']??120,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($budget===false)WP_CLI::error('INVALID_VERIFICATION_BUDGET');
    WP_CLI::line(wp_json_encode(self::drain_operator($budget)));
   },['synopsis'=>[['type'=>'assoc','name'=>'budget-seconds','optional'=>true,'description'=>'Wall time available to this explicit verifier; defaults to 120 seconds.']]]);
   WP_CLI::add_command('mad4b cache-lifecycle recover-objects',static function(){
    $result=self::recover_objects_for_operator();
    if(($result['state']??null)==='OPERATOR_CONTEXT_REQUIRED')WP_CLI::error('OPERATOR_CONTEXT_REQUIRED');
    WP_CLI::line(wp_json_encode($result));
   });
   WP_CLI::add_command('mad4b cache-lifecycle configure',static function(){WP_CLI::line(wp_json_encode(self::activate()));});
  }
 }


 /** Observe the native endpoint without changing its response or permissions.
  * The provider response alone is not evidence of a successful deletion. */
 public static function observe_query_rest_delete($response,$handler,$request){
  if($request->get_method()!=='DELETE'||!preg_match('~^/jet-engine/v2/delete-query/[0-9]+$~D',$request->get_route())||is_wp_error($response))return $response;
  $callback=$handler['callback']??null;
  if(!is_array($callback)||!is_object($callback[0]??null)||!is_a($callback[0],'Jet_Engine\Query_Builder\Rest\Delete_Query')||($callback[1]??null)!=='callback')return $response;
  $result=rest_ensure_response($response);
  if(is_wp_error($result)||$result->get_status()>=300)return $response;
  $data=$result->get_data();
  if(!is_array($data)||($data['success']??false)!==true)return $response;
  MAD4B_Query_Definition_Observer_V1::request_native_observation();
  return $response;
 }

 public static function bind_query_delete_generation():void {
  $callback='mad4b_render_query_invalidate';
  $update='jet-engine/query-builder/after-query-update';
  $delete='jet-engine/query-builder/after-query-delete';
  if(function_exists($callback)&&has_action($update,$callback)!==false&&has_action($delete,$callback)===false)
   add_action($delete,$callback,40,0);
 }

 public static function request_native_cdn_refresh($reason){
  if($reason!=='policy_migration')return ['state'=>'INVALID_REASON'];
  $last=get_option('mad4b_cache_lifecycle_cdn_refresh_v1',[]);
  if(($last['created']??0)>time()-HOUR_IN_SECONDS)return ['state'=>'COOLDOWN_OR_PENDING'];
  $job=['id'=>wp_generate_uuid4(),'state'=>'PENDING_WEB_DELIVERY','created'=>time(),'reason'=>'policy_migration','attempts'=>0];
  update_option('mad4b_cache_lifecycle_cdn_refresh_v1',$job,false);return ['state'=>'QUEUED_NATIVE_HOSTINGER_CDN_REFRESH'];
 }
 public static function native_web_cdn_refresh(){
  // Hostinger's platform eligibility is evaluated by its own native code in a
  // real web request. CLI never fabricates H_PLATFORM or any provider identity.
  if(empty($_SERVER['H_PLATFORM'])||(defined('WP_CLI')&&WP_CLI))return;
  $key='mad4b_cache_lifecycle_cdn_refresh_v1';$job=get_option($key,[]);
  if(($job['state']??'')!=='PENDING_WEB_DELIVERY'||($job['attempts']??0)!==0)return;
  global $wp_filter;$hook=$wp_filter['litespeed_purged_all']??null;$callback=null;
  if(is_object($hook))foreach($hook->callbacks as $callbacks)foreach($callbacks as $item){$cb=$item['function']??null;
   if(is_array($cb)&&isset($cb[0],$cb[1])&&is_object($cb[0])&&is_a($cb[0],'Hostinger\\Cdn\\LiteSpeedHooks')&&$cb[1]==='purge_cdn_cache')$callback=$cb;
  }
  if(!$callback)return;
  if(!add_option('mad4b_cache_lifecycle_cdn_refresh_lock_v1',time(),'','no'))return;
  try{$job['attempts']=1;$job['state']='NATIVE_CALL_STARTED';update_option($key,$job,false);
   call_user_func($callback);$job['state']='NATIVE_CALL_DELIVERED_VERIFICATION_REQUIRED';$job['delivered_utc']=gmdate('c');update_option($key,$job,false);
  }catch(Throwable $e){$job['state']='NATIVE_CALL_FAILED';update_option($key,$job,false);}
  finally{delete_option('mad4b_cache_lifecycle_cdn_refresh_lock_v1');}
 }
 public static function abilities(){
  if(!function_exists('wp_register_ability'))return;
  foreach(['mad4b/cache-lifecycle-status'=>[__CLASS__,'status'],'mad4b/cache-lifecycle-fleet'=>[__CLASS__,'fleet']] as $name=>$callback){
   if(function_exists('wp_has_ability')&&wp_has_ability($name))continue;
   wp_register_ability($name,['label'=>str_replace('-',' ',substr($name,6)),'description'=>'Read-only cache lifecycle status. A receipt reports exactly the observed origin and environment.',
    'category'=>'mad4b-cache','permission_callback'=>static fn()=>current_user_can('manage_options'),'execute_callback'=>static fn($input=[])=>call_user_func($callback),
    'input_schema'=>['type'=>'object','properties'=>[],'additionalProperties'=>false],
    'output_schema'=>['type'=>'object','additionalProperties'=>true],
    'meta'=>['show_in_rest'=>false,'mcp'=>['public'=>false,'surface'=>'read','type'=>'tool'],'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]]);
  }
 }
 public static function fleet(){
  $rows=get_option('mad4b_cache_lifecycle_fleet_v1',[]);$now=time();
  foreach($rows as &$row){$when=strtotime($row['observed_utc']??'');$row['stale']=!$when||$now-$when>5400;if($row['stale'])$row['state']='STALE';}unset($row);
  return ['contract'=>'mad4b.cache-lifecycle-fleet.v1','companies'=>array_values($rows)];
 }
 public static function ingest_fleet($rows){
  if(!class_exists('MAD4B_Company_Environment_Registry_V2',false)||!is_array($rows)||count($rows)>500)return new WP_Error('CACHE_FLEET_INVALID');
  $registry=MAD4B_Company_Environment_Registry_V2::discover();$validated=[];
  foreach($rows as $row){
   if(!is_array($row))return new WP_Error('CACHE_FLEET_ROW_INVALID');$company=$row['company_id']??'';$environment=$row['environment']??'';
   $target=$registry[$company]['environments'][$environment]??null;
   if(!is_array($target)||($row['origin']??'')!==($target['canonical_origin']??'')||!in_array($environment,['staging','production'],true)
    ||!in_array($row['state']??'', ['PASS','FAILED','UNKNOWN'],true)||!is_string($row['observed_utc']??null)||!strtotime($row['observed_utc']))return new WP_Error('CACHE_FLEET_SCOPE_MISMATCH');
   foreach(['freshness','isolation'] as $field)if(!in_array($row[$field]??'', ['PASS','FAILED','UNKNOWN'],true))return new WP_Error('CACHE_FLEET_PROOF_INVALID');
   $validated[$company.':'.$environment]=['company_id'=>$company,'environment'=>$environment,'origin'=>$row['origin'],'state'=>$row['state'],'freshness'=>$row['freshness'],'isolation'=>$row['isolation'],
    'observed_utc'=>$row['observed_utc'],'evidence_kind'=>'INDEPENDENT_SSH_HTTP_READBACK','registered_site_uuid'=>$target['site_uuid']??null,'financial_calculation_tested'=>false,'native_execution_receipt'=>false];
  }
  update_option('mad4b_cache_lifecycle_fleet_v1',$validated,false);return ['state'=>'INGESTED','count'=>count($validated)];
 }
 public static function manifest($items){
  if(!is_array($items))$items=[];$items[]=['provider_id'=>'cache_lifecycle','existing_registry_identity'=>'cache_lifecycle','implementation_version'=>MAD4B_Cache_Lifecycle_V1::VERSION,
   'supports'=>['cache_lifecycle_status','cache_targeted_invalidation','cache_freshness_verification','cache_private_context_policy'],
   'side_effects'=>[['effect_scope'=>'company_site','ownership'=>'provider','reversibility'=>'reversible','compensation_support'=>'manual','externality'=>'local']],
   'soft_elapsed_budget_ms'=>120000,'enforceable_deadline_supported'=>false];return $items;
 }
 public static function private_rule_lines(): ?array {
  $path=dirname(__DIR__).'/config/private-cache.htaccess';
  if(!is_file($path)||is_link($path)||!is_readable($path))return null;
  $block=file_get_contents($path);
  if(!is_string($block)||$block==='')return null;
  $lines=explode("\n",trim($block));
  if(array_shift($lines)!=='# BEGIN MAD4B PRIVATE CACHE CONTEXT'||array_pop($lines)!=='# END MAD4B PRIVATE CACHE CONTEXT'||!$lines)return null;
  return $lines;
 }
 /** Install/upgrade the existing native schema through its own owner. */
 public static function ensure_dependency_schema():array {
  if(!current_user_can('manage_options'))return ['state'=>'OPERATOR_CONTEXT_REQUIRED'];
  if(!is_callable(['MAD4B_Page_Dependency_Cache','ready'])||!is_callable(['MAD4B_Page_Dependency_Cache','install']))return ['state'=>'OWNER_UNAVAILABLE'];
  if(MAD4B_Page_Dependency_Cache::ready())return ['state'=>'READY'];
  $r=MAD4B_Page_Dependency_Cache::install();
  return ['state'=>!empty($r['installed'])&&MAD4B_Page_Dependency_Cache::ready()?'READY':'INSTALL_FAILED'];
 }
 public static function activate(){
  $before=get_option('mad4b_cache_lifecycle_configuration_v1',[]);
  $path=ABSPATH.'.htaccess';$result=['version'=>'1.1.1','enabled'=>true,'provider_changed'=>false,'private_rules'=>'SERVER_ADAPTER_REQUIRED'];
  if(is_file($path)&&!is_link($path)&&is_writable($path)){
   require_once ABSPATH.'wp-admin/includes/misc.php';
   $lines=self::private_rule_lines();
   $result['private_rules']=$lines===null?'CONFIG_MISSING_OR_INVALID':(insert_with_markers($path,'MAD4B PRIVATE CACHE CONTEXT',$lines)?'INSTALLED':'INSTALL_FAILED');
  }
  $result['page_dependency_schema']=self::ensure_dependency_schema();
  update_option('mad4b_cache_lifecycle_configuration_v1',$result,false);
  if(($before['version']??'')!=='1.1.1'&&class_exists('Hostinger\\Cdn\\LiteSpeedHooks'))self::request_native_cdn_refresh('policy_migration');
  return $result;
 }
 /** Independent HTTP evidence is scoped to one response, not an entire release. */
 public static function classify_http(int $code,string $expected,string $observed,
   string $control,bool $expect_absent=false): string {
  if($code===0)return 'TRANSPORT_RETRY';
  if($expect_absent&&in_array($code,[404,410],true))return 'VERIFIED';
  if($code===200&&$observed!==''&&hash_equals($expected,$observed))
    return 'VERIFIED';
  if($code===200&&$observed==='' &&
    preg_match('/(?:^|[, ])private(?:[, ]|$)/i',$control) &&
    preg_match('/(?:^|[, ])no-store(?:[, ]|$)/i',$control))
    return 'OBSERVED_NOT_CACHEABLE';
  return 'VERIFY_FAILED';
 }

 /** Fair, read-only selection. Repeated failures back off instead of starving new revisions. */
 public static function select_due(array $rows,int $now,?int $limit=null): array {
  $eligible=[];
  foreach($rows as $key=>$row){
   if(!is_array($row)||($row['delivery_state']??null)==='READY'||!in_array(($row['state']??''),['PENDING_INVALIDATION','VERIFY_FAILED','TRANSPORT_RETRY','OBSERVED_NOT_CACHEABLE'],true))continue;
   if(in_array(($row['state']??''),['VERIFY_FAILED','TRANSPORT_RETRY','OBSERVED_NOT_CACHEABLE'],true)
      && (int)($row['retry_after']??0)>$now)continue;
   $eligible[]=['key'=>$key,'row'=>$row,
      'checked'=>(int)($row['checked']??0),'updated'=>(int)($row['updated']??0)];
  }
  usort($eligible,static fn($a,$b)=>[$a['checked'],$a['updated'],(string)$a['key']]
      <=>[$b['checked'],$b['updated'],(string)$b['key']]);
  $out=[];
  foreach($limit===null?$eligible:array_slice($eligible,0,max(0,$limit)) as $item)
   $out[$item['key']]=$item['row'];
  return $out;
 }
 public static function recover_objects_for_operator():array {
  if(!current_user_can('manage_options'))return ['state'=>'OPERATOR_CONTEXT_REQUIRED','mutation_performed'=>false];
  return MAD4B_Cache_Lifecycle_V1::recover_object_intents();
 }
 /** Report the loaded implementation, not merely the installed package. */
 public static function page_dependency_owner():array {
  $canonical=realpath(__DIR__.'/page-dependency-cache.php');
  $loaded=class_exists('MAD4B_Page_Dependency_Cache',false)?(new ReflectionClass('MAD4B_Page_Dependency_Cache'))->getFileName():false;
  $actual=is_string($loaded)?realpath($loaded):false;
  $legacy=defined('WPMU_PLUGIN_DIR')?realpath(WPMU_PLUGIN_DIR.'/mad4b-page-dependency-cache.php'):false;
  $state=!$actual?'not_loaded':($canonical&&$actual===$canonical?'native':($legacy&&$actual===$legacy?'legacy_mu':'external'));
  $same=null;
  if($actual&&$canonical&&is_readable($actual)&&is_readable($canonical)){
   $a=hash_file('sha256',$actual);$b=hash_file('sha256',$canonical);
   if(is_string($a)&&is_string($b))$same=hash_equals($a,$b);
  }
  // A witnessed cache transition is separate from the socket's acknowledgement.
  // Bind operator evidence to this exact implementation and the canonical route.
  $proof=function_exists('get_option')?get_option('mad4b_page_dependency_native_qualification_v1',[]):[];
  $proof=is_array($proof)?$proof:[];
  $verified=$state==='native' && $same===true && !$legacy &&
   ($proof['contract']??null)==='mad4b.page-dependency.native-qualification.v1' &&
   ($proof['source_sha256']??null)===hash_file('sha256',$canonical) &&
   ($proof['route']??null)==='/tours-and-activities/' &&
   ($proof['observed_sequence']??null)===['HIT','MISS','HIT'] &&
   ($proof['generation_acknowledged']??null)===true &&
   ($proof['http_statuses']??null)===[200,200,200] &&
   is_int($proof['observed_at']??null) && $proof['observed_at']>0;
  return ['state'=>$state,'source_matches_native'=>$same,'legacy_file_present'=>(bool)$legacy,
   'functional_parity_verified'=>$verified,'retirement_authorized'=>$verified,
   'qualification_evidence'=>$verified?['contract'=>$proof['contract'],
    'route'=>$proof['route'],'observed_at'=>$proof['observed_at']]:null];
 }
 public static function status(){
  $rows=get_option(MAD4B_Cache_Lifecycle_V1::OPTION,[]);$pending=0;$failed=0;$transport_retry=0;$historical_transport_failed=0;$verified=0;$not_cacheable=0;$oldest=0;$now=time();$delivery=['ready'=>0,'entered_unconfirmed'=>0,'hook_returned'=>0,'uncertain'=>0,'legacy_unknown'=>0];
  $object_pending=0;$object_observations=0;
  foreach($rows as $key=>$r){
   if(is_string($key)&&str_starts_with($key,'object-delivery:')){++$object_observations;continue;}
   if(is_string($key)&&str_starts_with($key,'object:')){++$object_pending;continue;}
   $state=$r['state']??'';
   $d=['READY'=>'ready','ENTERED'=>'entered_unconfirmed','HOOK_RETURNED'=>'hook_returned','UNCERTAIN'=>'uncertain'][$r['delivery_state']??'']??'legacy_unknown';++$delivery[$d];
   if($state==='VERIFIED')++$verified;
   elseif($state==='VERIFY_FAILED'){++$failed;if(($r['proof']['http']??null)===0)++$historical_transport_failed;}
   elseif($state==='TRANSPORT_RETRY'){++$transport_retry;++$pending;}
   elseif($state==='OBSERVED_NOT_CACHEABLE')++$not_cacheable;
   else ++$pending;
   if($state!=='VERIFIED')$oldest=max($oldest,$now-(int)($r['updated']??$now));
  }
  return ['contract'=>'mad4b.cache-lifecycle-status.v1','version'=>MAD4B_Cache_Lifecycle_V1::VERSION,'enabled'=>true,'home'=>get_option('home'),'environment'=>wp_get_environment_type(),
   'edge_html_policy'=>get_option('mad4b_cache_lifecycle_edge_isolation_verified_v1',false)===true?'verified_public':'private_until_isolation_verified','object_cache_active'=>wp_using_ext_object_cache(),'native_purge_available'=>(bool)has_action('litespeed_purge_url'),
   'configuration'=>get_option('mad4b_cache_lifecycle_configuration_v1',[]),'pending'=>$pending,'verified'=>$verified,'failed'=>$failed,
   'observed_not_cacheable'=>$not_cacheable,'transport_retry'=>$transport_retry,'historical_transport_failed'=>$historical_transport_failed,'total_routes'=>count($rows)-$object_pending-$object_observations,'object_cache_pending'=>$object_pending,'object_delivery_observations'=>$object_observations,'oldest_unverified_seconds'=>$oldest,'verification_scope'=>'http_route_revision_only','full_lifecycle_accepted'=>false,'delivery_observation'=>$delivery,
   'object_recovery'=>MAD4B_Cache_Lifecycle_V1::object_recovery_status(),
   'page_dependency_owner'=>self::page_dependency_owner(),
   'native_cdn_refresh'=>get_option('mad4b_cache_lifecycle_cdn_refresh_v1',null),'party_price_acceptance'=>get_option('mad4b_cache_lifecycle_party_acceptance_v1',null),'last_run'=>get_option('mad4b_cache_lifecycle_last_run_v1',null)];
 }
 private static function ack($key,$revision,$state,$proof){
  return MAD4B_Cache_Lifecycle_V1::mutate_route_ledger(static function(array $rows)use($key,$revision,$state,$proof){
   if(($rows[$key]['revision']??'')!==$revision||($rows[$key]['delivery_state']??null)==='READY')return null;
   $now=time();$failures=in_array($state,['VERIFY_FAILED','TRANSPORT_RETRY'],true)?min(10,1+(int)($rows[$key]['failure_count']??0)):0;
   $rows[$key]['state']=$state;$rows[$key]['proof']=$proof;$rows[$key]['checked']=$now;
   $rows[$key]['failure_count']=$failures;
   $rows[$key]['retry_after']=in_array($state,['VERIFY_FAILED','TRANSPORT_RETRY'],true)
      ?$now+min(3600,300*(2**min(3,$failures-1))):
       ($state==='OBSERVED_NOT_CACHEABLE'?$now+6*HOUR_IN_SECONDS:0);
   return $rows;
  });
 }
 /** Adapt only to observed transport failures; the remaining wall budget is binding. */
 public static function verification_timeout(array $row,int $base,int $cap,int $remaining):int {
  if($remaining<=0)return 0;
  $transport=($row['state']??null)==='TRANSPORT_RETRY'||($row['proof']['http']??null)===0;
  $prior=max($base,(int)($row['proof']['timeout_seconds']??$base));
  $requested=$transport?max($base,min($cap,$prior*2)):$base;
  return min($cap,$remaining,$requested);
 }
 /** Use observed successful HTTP latency, not failed timeout samples, for new routes.
  * Recompute from the current ledger; exclude stale receipts and private/object records. */
 public static function verification_baseline(array $rows,int $now,bool $operator):int {
  $samples=[];
  foreach($rows as $key=>$row){
   if(!is_array($row)||str_starts_with((string)$key,'object:')||str_starts_with((string)$key,'object-delivery:'))continue;
   if(($row['state']??null)!=='VERIFIED'||(int)($row['checked']??0)<$now-86400)continue;
   $proof=$row['proof']??[];$ms=$proof['elapsed_ms']??null;
   if((int)($proof['http']??0)!==200||!is_numeric($ms)||!is_finite((float)$ms)||(float)$ms<=0)continue;
   $samples[]=(float)$ms;
  }
  if(!$samples)return $operator?15:3;
  sort($samples,SORT_NUMERIC);
  return max(1,(int)ceil($samples[(int)floor((count($samples)-1)*0.5)]/1000*1.5)+1);
 }
 /** Resource-aware wall budget. Cron reserves capacity for other native hooks;
  * CLI can supply its own finite execution window. No fixed route-count cap. */
 public static function verification_budget(bool $operator,int $phpLimit,int $cronLease,float $elapsed,int $operatorBudget=120):int {
  $elapsed=max(0.0,$elapsed);
  if($operator&&$phpLimit<=0)return max(0,$operatorBudget);
  $available=$phpLimit>0?max(0.0,$phpLimit-$elapsed):max(0.0,$cronLease-$elapsed);
  if($operator)return (int)floor(min(max(0,$operatorBudget),$available));
  $available=min($available,max(0.0,$cronLease-$elapsed));
  return max(0,(int)floor($available*0.60));
 }
 /** Do not spend a shorter timeout on a known slow route. A deferred route
  * retains its original receipt/backoff and is eligible for an explicit
  * worker with a larger time window. */
 public static function planned_verification_timeout(array $row,int $baseline,int $remaining):int {
  if($remaining<1)return 0;
  $proof=is_array($row['proof']??null)?$row['proof']:[];
  $prior=max(0,(int)($proof['timeout_seconds']??0));
  $ms=$proof['elapsed_ms']??null;
  $observed=is_numeric($ms)&&is_finite((float)$ms)&&(float)$ms>0?max(1,(int)ceil((float)$ms/1000*1.5)+1):0;
  $retry=($row['state']??null)==='TRANSPORT_RETRY'||($proof['http']??null)===0;
  $base=$observed>0&&!$retry?$observed:max(1,$baseline);
  if($retry)$base=max($base,$observed,$prior+1);
  if($remaining<$base)return 0;
  $requested=$retry?max($base,min($remaining,$prior*2.0)):$base;
  return (int)min($remaining,$requested);
 }
 public static function drain(){return self::drain_with_budget(false);}
 public static function drain_operator(int $budget=120){
  if(!defined('WP_CLI')||!WP_CLI)return ['state'=>'OPERATOR_CONTEXT_REQUIRED','purge_reissued'=>false];
  return self::drain_with_budget(true,$budget);
 }
 private static function drain_with_budget(bool $operator,int $operatorBudget=120){
  // DB advisory lock is site-scoped and is released even on exceptions.
  if(MAD4B_Cache_Lifecycle_V1::ledger_connection(false)===null)return ['state'=>'LEDGER_UNAVAILABLE','purge_reissued'=>false];
  global $wpdb;$lock='mad4b_cache_'.substr(hash('sha256',ABSPATH),0,24);
  if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!=='1')return ['state'=>'BUSY'];
  $out=['contract'=>'mad4b.cache-lifecycle-drain.v1','run_id'=>wp_generate_uuid4(),'checked'=>0,'verified'=>0,'failed'=>0,'transport_retry'=>0,'observed_not_cacheable'=>0,'stale_revision_skipped'=>0,'observed_utc'=>gmdate('c'),'verification_scope'=>'http_route_revision_only','purge_reissued'=>false];
  try{
   $rows=MAD4B_Cache_Lifecycle_V1::read_route_ledger();
   if($rows===null)return ['state'=>'LEDGER_UNAVAILABLE','purge_reissued'=>false];
   // Budget starts after lock/read and accounts for all earlier bootstrap
   // and Cron hooks. The advisory verifier leaves capacity for business hooks.
   $started=microtime(true);
   $elapsed=max(0.0,$started-(float)($_SERVER['REQUEST_TIME_FLOAT']??$started));
   $phpLimit=max(0,(int)ini_get('max_execution_time'));
   $cronLease=defined('WP_CRON_LOCK_TIMEOUT')?max(0,(int)WP_CRON_LOCK_TIMEOUT):60;
   $max_wall_s=self::verification_budget($operator,$phpLimit,$cronLease,$elapsed,$operatorBudget);
   $pending=self::select_due($rows,time());
   $baseline=self::verification_baseline($rows,time(),$operator);
   $out['verification_budget']=['max_routes'=>count($pending),'due_routes'=>count($pending),
     'route_count_policy'=>'all_due_within_budget','per_request_timeout_seconds'=>$baseline,
     'timeout_cap_seconds'=>max(0,$max_wall_s-2),
     'baseline_timeout_seconds'=>$baseline,'max_wall_seconds'=>$max_wall_s,
     'php_limit_seconds'=>$phpLimit,'cron_lock_seconds'=>$cronLease,
     'bootstrap_elapsed_seconds'=>round($elapsed,3),'execution_context'=>$operator?'operator_cli':'cron'];
   $out['timeout_budget_deferred']=0;
   $out['invalid_route_skipped']=0;
   // First delivery is persisted and claimed outside this verification pass.
   // The verification timer must not issue another purge: failed or old
   // revisions can remain in the ledger for days. Repeating that action
   // would advance Nginx FastCGI generations on EVERY five-minute retry,
   // produce cold MISSes for mobile/desktop and starve new revisions.
   // Read-only verification with fair selection, CAS acknowledgement and
   // bounded failure backoff remain active below.
   foreach($pending as $key=>$row){
    // If transport timeout exceeds its configured deadline, defer the rest
    // without altering original cache invalidation or unverified receipts.
    $remaining=(int)floor($max_wall_s-(microtime(true)-$started)-2);
    if($remaining<1)break;
    $timeout=self::planned_verification_timeout($row,$baseline,$remaining);
    if($timeout<1){++$out['timeout_budget_deferred'];continue;}
    $url=$row['url']??'';if(!MAD4B_Cache_Lifecycle_V1::safe_url($url)){++$out['invalid_route_skipped'];continue;}++$out['checked'];
    $request_started=microtime(true);
    $response=wp_remote_get($url,['timeout'=>$timeout,
      'redirection'=>0,'limit_response_size'=>1024,
      'user-agent'=>'MAD4B-Cache-Lifecycle/1.0']);
    $code=is_wp_error($response)?0:wp_remote_retrieve_response_code($response);
    $revision=is_wp_error($response)?'':(string)wp_remote_retrieve_header($response,'x-mad4b-content-revision');
    $control=is_wp_error($response)?'':(string)wp_remote_retrieve_header($response,'cache-control');
    // A confirmed private/no-store response with no revision is NOT proof
    // that a public route was invalidated. Keep it separate and recheck later.
    $state=self::classify_http($code,(string)$row['revision'],$revision,
      $control,!empty($row['expect_absent']));
    $ok=$state==='VERIFIED';
    $not_cacheable=$state==='OBSERVED_NOT_CACHEABLE';
    $proof=['http'=>$code,'revision_match'=>$ok,'observed_revision'=>$revision,
      'cache_control'=>$control,'timeout_seconds'=>$timeout,'elapsed_ms'=>round((microtime(true)-$request_started)*1000,1),
      'transport_error_code'=>is_wp_error($response)?$response->get_error_code():null,'noncacheable_observation'=>(bool)$not_cacheable,
      'verification_scope'=>$not_cacheable?'single_private_http_response':'http_revision_matching',
      'cdn'=>is_wp_error($response)?null:wp_remote_retrieve_header($response,'x-hcdn-cache-status'),'observed_utc'=>gmdate('c')];
    if(self::ack($key,$row['revision'],$state,$proof))
      ++$out[$ok?'verified':($not_cacheable?'observed_not_cacheable':($state==='TRANSPORT_RETRY'?'transport_retry':'failed'))];
    else ++$out['stale_revision_skipped'];
   }
   $out['duration_ms']=round((microtime(true)-$started)*1000,1);
   $out['budget_deferred']=max(0,count($pending)-$out['checked']-$out['invalid_route_skipped']);
   $remaining=MAD4B_Cache_Lifecycle_V1::read_route_ledger();
   $out['remaining_unverified']=is_array($remaining)?count(array_filter($remaining,
     static fn($r,$k)=>!str_starts_with((string)$k,'object-delivery:')&&($r['state']??'')!=='VERIFIED',ARRAY_FILTER_USE_BOTH)):null;
   $out['state']=$remaining===null?'LEDGER_UNAVAILABLE':(($out['failed']||$out['transport_retry'])?'RETRY_PENDING':
      ($out['stale_revision_skipped']?'RECONCILE_REVISION_CHANGED':
      ($out['remaining_unverified']?'PARTIAL_BACKLOG':'PASS')));
   update_option('mad4b_cache_lifecycle_last_run_v1',$out,false);
  }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
  return $out;
 }
 public static function menu(){
  $parent=class_exists('MAD4B_Company_Portfolio_Manager_V1')?'mad4b-company-brand-readiness':'tools.php';
  add_submenu_page($parent,'Cache Lifecycle','Cache Lifecycle','manage_options','mad4b-cache-lifecycle',[__CLASS__,'render']);
 }
 public static function render(){
  if(!current_user_can('manage_options'))return;echo '<div class="wrap"><h1>Cache Lifecycle</h1><p>Content changes → targeted invalidation → public revision verification. The existing cache provider is preserved.</p><h2>This company</h2><pre>'.esc_html(wp_json_encode(self::status(),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)).'</pre>';
  $fleet=get_option('mad4b_cache_lifecycle_fleet_v1',[]);
  if($fleet){echo '<h2>Company results</h2><table class="widefat striped"><thead><tr><th>Company</th><th>Environment</th><th>State</th><th>Freshness</th><th>Context isolation</th><th>Observed</th></tr></thead><tbody>';
   foreach($fleet as $row){echo '<tr>';foreach(['company_id','environment','state','freshness','isolation','observed_utc'] as $key)echo '<td>'.esc_html((string)($row[$key]??'UNKNOWN')).'</td>';echo '</tr>';}echo '</tbody></table>';
  }echo '</div>';
 }
}
