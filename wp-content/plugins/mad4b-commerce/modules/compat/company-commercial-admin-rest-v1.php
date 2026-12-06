<?php
defined('ABSPATH')||exit;
/** Administrative pilot, exposed through WP REST (and discoverable by REST-capable MCP). */
final class MAD4B_Commerce_Commercial_Admin_REST_V1 {
 const NS='mad4b-commerce/v1';
 const POLICY='commerce_company_policy_registry_v1';
 const PILOT='mad4b_commercial_policy_pilot_v1';
 public static function permission():bool {
  return current_user_can('commerce_manage_pricing');
 }
 public static function routes():void {
  register_rest_route(self::NS,'/commercial/capabilities',[
   'methods'=>'GET','callback'=>[self::class,'capabilities'],
   'permission_callback'=>[self::class,'permission']
  ]);
  register_rest_route(self::NS,'/commercial/pilot',[
   ['methods'=>'GET','callback'=>[self::class,'read'],'permission_callback'=>[self::class,'permission']],
   ['methods'=>'POST','callback'=>[self::class,'configure'],'permission_callback'=>[self::class,'permission']]
  ]);
  register_rest_route(self::NS,'/commercial/qualification/(?P<id>\d+)',[
   'methods'=>'GET','callback'=>[self::class,'qualification'],'permission_callback'=>[self::class,'permission']
  ]);
  register_rest_route(self::NS,'/commercial/rates/(?P<id>\d+)/decision',[
   'methods'=>'POST','callback'=>[self::class,'decision'],
   'permission_callback'=>[self::class,'permission']
  ]);
  register_rest_route(self::NS,'/commercial/audit',[
   'methods'=>'GET','callback'=>[self::class,'audit'],
   'permission_callback'=>[self::class,'permission']
  ]);
  register_rest_route(self::NS,'/commercial/scan',[
   'methods'=>'POST','callback'=>[self::class,'scan'],'permission_callback'=>[self::class,'permission']
  ]);
 }
 public static function capabilities():array {
  $routes=rest_get_server()->get_routes();
  $expected=[
   'company_policy_read'=>'/commerce-composition/v1/management/commerce-policy',
   'company_policy_validate'=>'/commerce-composition/v1/management/commerce-policy/validate',
   'company_policy_commands'=>'/commerce-composition/v1/management/commerce-policy/commands',
   'rate_plan'=>'/shared-product/v1/rate-plan',
   'commercial_quote_preflight'=>'/commerce-composition/v1/management/commercial-quote/preflight',
   'pilot'=>'/mad4b-commerce/v1/commercial/pilot',
   'qualification'=>'/mad4b-commerce/v1/commercial/qualification/(?P<id>\\d+)',
   'scan'=>'/mad4b-commerce/v1/commercial/scan'];
  $found=[];
  foreach($expected as $name=>$path)
   $found[$name]=['route'=>$path,'registered'=>isset($routes[$path])];
  return ['contract'=>'mad4b.commerce.commercial-capability-discovery.v1',
   'native_routes'=>$found,'pilot_mode'=>get_option(self::PILOT,[])['mode']??'unconfigured',
   'publication_enabled'=>false,'checkout_enabled'=>false];
 }
 public static function read():array {
  $policy=get_option(self::POLICY,[]);
  return ['contract'=>'mad4b.commerce.commercial-admin-pilot.v1',
   'policy_revision'=>(int)($policy['revision']??0),
   'policy_status'=>$policy['status']??'missing',
   'native_policy_owner'=>'commerce-composition/v1/management/commerce-policy',
   'pilot_is_policy_override'=>false,
   'policy_settings'=>$policy['rules'][0]['settings']??[],
   'pilot'=>get_option(self::PILOT,[]),
   'last_scan'=>get_option('mad4b_commercial_qualification_scan_receipt_v1',[])];
 }
 public static function configure(WP_REST_Request $request) {
  if(!self::permission())
   return new WP_Error('mad4b_pricing_permission_denied','Pricing management permission required',['status'=>403]);
  $current=get_option(self::POLICY,[]);
  $expected=$request->get_param('expected_policy_revision');
  if(!is_numeric($expected)||(int)$expected!==(int)($current['revision']??0))
   return new WP_Error('mad4b_policy_revision_conflict','Policy revision mismatch',['status'=>409]);
  $mode=$request->get_param('mode');
  if(!in_array($mode,['observe','draft'],true))
   return new WP_Error('mad4b_pilot_mode_invalid','Only observe/draft pilot modes are allowed',['status'=>400]);
  $scope=$request->get_param('scope');
  if(!is_array($scope)||!$scope||array_diff($scope,['property-rates','tour-rates','transport-rates']))
   return new WP_Error('mad4b_pilot_scope_invalid','Explicit native rate scope required',['status'=>400]);
  // Materialize the default row atomically before optimistic CAS. A missing
  // option is not an empty row: UPDATE alone cannot initialize first-time setup.
  global $wpdb;
  if(!is_object($wpdb)||empty($wpdb->options))
   return new WP_Error('mad4b_pilot_storage_unavailable','Pilot storage unavailable',['status'=>503]);
  $initialized=$wpdb->query($wpdb->prepare(
   "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s)",
   self::PILOT,maybe_serialize([]),'no'));
  if($initialized===false||$wpdb->last_error!=='')
   return new WP_Error('mad4b_pilot_storage_unavailable','Pilot storage initialization failed',['status'=>503]);
  wp_cache_delete(self::PILOT,'options');
  wp_cache_delete('alloptions','options');
  $pilotCurrent=get_option(self::PILOT,null);
  if(!is_array($pilotCurrent))
   return new WP_Error('mad4b_pilot_state_invalid','Pilot state is unavailable or invalid',['status'=>503]);
  $pilotExpected=$request->get_param('expected_pilot_updated_at');
  if(!empty($pilotCurrent['updated_at'])&&(!is_string($pilotExpected)||$pilotExpected!==$pilotCurrent['updated_at']))
   return new WP_Error('mad4b_pilot_concurrent_update','Pilot revision changed',['status'=>409]);
  $storedPilotRevision=$pilotCurrent['revision']??0;
  if(!is_int($storedPilotRevision)&&!(is_string($storedPilotRevision)&&preg_match('/^[0-9]+$/D',$storedPilotRevision)))
   return new WP_Error('mad4b_pilot_state_invalid','Pilot revision is invalid',['status'=>503]);
  $pilotRevision=(int)$storedPilotRevision;
  $pilotRevisionExpected=$request->get_param('expected_pilot_revision');
  if(!is_numeric($pilotRevisionExpected)||(int)$pilotRevisionExpected!==$pilotRevision)
   return new WP_Error('mad4b_pilot_revision_conflict','Pilot revision mismatch',['status'=>409]);
  $state=['contract'=>'mad4b.commerce.commercial-policy-pilot.v1',
   'mode'=>$mode,'scope'=>array_values(array_unique($scope)),
   'policy_revision'=>(int)$expected,'revision'=>$pilotRevision+1,'updated_at'=>gmdate('c'),
   'updated_by'=>get_current_user_id(),'publication_enabled'=>false,
   'checkout_enabled'=>false];
  $table=$wpdb->options;
  $oldSerialized=maybe_serialize($pilotCurrent);
  $newSerialized=maybe_serialize($state);
  $changed=$wpdb->query($wpdb->prepare(
   "UPDATE {$table} SET option_value=%s WHERE option_name=%s AND option_value=%s",
   $newSerialized,self::PILOT,$oldSerialized
  ));
  if($changed!==1)
   return new WP_Error('mad4b_pilot_atomic_conflict','Concurrent pilot update',['status'=>409]);
  wp_cache_delete(self::PILOT,'options');
  wp_cache_delete('alloptions','options');
  $readback=get_option(self::PILOT,[]);
  if(!is_array($readback)||($readback['revision']??null)!==$state['revision'])
   return new WP_Error('mad4b_pilot_readback_failed','Pilot update not verified',['status'=>503]);
  return $state;
 }
 public static function qualification(WP_REST_Request $request) {
  $id=(int)$request['id'];
  if(!in_array(get_post_type($id),['property-rates','tour-rates','transport-rates'],true))
   return new WP_Error('mad4b_rate_not_found','Unsupported rate',['status'=>404]);
  return ['qualification'=>MAD4B_Commerce_Commercial_Qualification_V1::evaluate($id),
   'publication_gate'=>MAD4B_Commerce_Commercial_Automation_V1::publication_gate($id)];
 }
 public static function audit(WP_REST_Request $request):array {
  $events=get_option('mad4b_commercial_admin_audit_v1',[]);
  if(!is_array($events))$events=[];
  $rate=absint($request->get_param('rate_id'));
  if($rate){
   $translationIds=[$rate=>true];
   $identity=self::translation_identity($rate);
   if(($identity['translation_provider']??'')==='wpml'
    &&!empty($identity['translation_group_id'])
    &&!empty($identity['canonical_post_id'])){
    $type=get_post_type($rate);
    $members=apply_filters('wpml_get_element_translations',null,
     (int)$identity['translation_group_id'],'post_'.$type);
    if(is_array($members)){
     foreach($members as $member){
      if(!is_object($member)||!isset($member->element_id))continue;
      $memberId=(int)$member->element_id;
      if($memberId>0&&get_post_type($memberId)===$type)
       $translationIds[$memberId]=true;
     }
    }
   }
   $events=array_values(array_filter($events,static function($e)use($translationIds){
    return is_array($e)&&isset($translationIds[(int)($e['rate_id']??0)]);
   }));
  }
  $limit=max(1,min(100,absint($request->get_param('limit')?:50)));
  return ['contract'=>'mad4b.commerce.commercial-admin-audit.v1',
   'events'=>array_slice($events,-$limit),'limit'=>$limit];
 }
 public static function append_audit(array $event):bool {
  global $wpdb;
  $key='mad4b_commercial_admin_audit_v1';
  $table=$wpdb->options;
  if(get_option($key,null)===null)add_option($key,[], '',false);
  for($attempt=0;$attempt<5;$attempt++){
   wp_cache_delete($key,'options');
   wp_cache_delete('alloptions','options');
   $current=get_option($key,null);
   if(!is_array($current))return false;
   $next=array_slice(array_merge($current,[$event]),-200);
   $changed=$wpdb->query($wpdb->prepare(
    "UPDATE {$table} SET option_value=%s WHERE option_name=%s AND option_value=%s",
    maybe_serialize($next),$key,maybe_serialize($current)));
   if($changed===1){
    wp_cache_delete($key,'options');
    wp_cache_delete('alloptions','options');
    return true;
   }
  }
  return false;
 }
 /**
  * Read-only WPML identity evidence. Never use a translated post ID as
  * authorization to mutate another language's commercial record.
  */
 public static function translation_identity(int $postId):array {
  $identity=['source_post_id'=>$postId,'translation_provider'=>'none',
   'translation_group_id'=>null,'source_language'=>null,'record_language'=>null,'original_language'=>null,'canonical_post_id'=>$postId];
  $type=get_post_type($postId);
  if(!is_string($type)||$type==='')return $identity;
  $hasTrid=has_filter('wpml_element_trid')!==false;
  $hasDetails=has_filter('wpml_element_language_details')!==false;
  $hasGroup=has_filter('wpml_get_element_translations')!==false;
  if(!$hasTrid&&!$hasDetails&&!$hasGroup)return $identity;
  if(apply_filters('wpml_is_translated_post_type',null,$type)===false)return $identity;
  // An incomplete translation provider must not create a second subject.
  $identity['translation_provider']='wpml';
  $identity['canonical_post_id']=null;
  if(!$hasTrid||!$hasDetails||!$hasGroup)return $identity;
  $elementType='post_'.$type;
  $trid=apply_filters('wpml_element_trid',null,$postId,$elementType);
  $details=apply_filters('wpml_element_language_details',null,
   ['element_id'=>$postId,'element_type'=>$elementType]);
  if(!is_numeric($trid)||(int)$trid<1||!is_object($details)
   ||!isset($details->language_code))return $identity;
  $identity['translation_provider']='wpml';
  $identity['translation_group_id']=(int)$trid;
  $identity['source_language']=(string)$details->language_code;
  $identity['record_language']=$identity['source_language'];
  // WPML source_language_code is empty for the original translation.
  // Resolve the source via the translation group, not the current locale.
  $translations=apply_filters('wpml_get_element_translations',null,
   (int)$trid,$elementType);
  $sourceIds=[];$sourceLanguages=[];$memberVerified=false;
  if(is_array($translations)){
   foreach($translations as $translation){
    if(!is_object($translation)||!isset($translation->element_id))continue;
    $memberId=(int)$translation->element_id;
    if($memberId<1||get_post_type($memberId)!==$type)continue;
    if($memberId===$postId)$memberVerified=true;
    if(!empty($translation->original)){
     $sourceIds[$memberId]=true;
     $sourceLanguages[$memberId]=isset($translation->language_code)?(string)$translation->language_code:null;
    }
   }
  }
  // A group must contain this post and exactly one verified original.
  // Otherwise do not expose a canonical identity or cross-language audit.
  $identity['canonical_post_id']=($memberVerified&&count($sourceIds)===1)
   ?(int)array_key_first($sourceIds):null;
  if($identity['canonical_post_id']!==null)
   $identity['original_language']=$sourceLanguages[$identity['canonical_post_id']]??null;
  return $identity;
 }
 /** Site-local subject reference; not a cross-site business identifier or write grant. */
 public static function commercial_subject_identity(int $postId){
  $type=get_post_type($postId);
  if(!is_string($type)||$type==='')return new WP_Error('mad4b_commercial_subject_missing','Commercial subject unavailable.');
  $identity=self::translation_identity($postId);
  $canonical=$identity['canonical_post_id']??null;
  if(!is_int($canonical)||$canonical<1||get_post_type($canonical)!==$type)
   return new WP_Error('mad4b_commercial_subject_unresolved','Canonical commercial subject unresolved.');
  return ['contract'=>'mad4b.commercial.subject.v1','scope'=>'site_local',
   'entity_type'=>$type,'canonical_post_id'=>$canonical,
   'subject_id'=>'post:'.$type.':'.$canonical,
   'translation_identity'=>$identity];
 }
 public static function decision(WP_REST_Request $request) {
  if(!self::permission())
   return new WP_Error('mad4b_pricing_permission_denied','Pricing management permission required',['status'=>403]);
  $id=(int)$request['id'];
  if(!in_array(get_post_type($id),['property-rates','tour-rates','transport-rates'],true))
   return new WP_Error('mad4b_rate_not_found','Unsupported rate',['status'=>404]);
  if(!current_user_can('edit_post',$id))
   return new WP_Error('mad4b_rate_edit_denied','Rate edit permission required',['status'=>403]);
  if(!in_array(get_post_status($id),['draft','publish'],true))
   return new WP_Error('mad4b_rate_status_ineligible','Only active draft or published rates may receive decisions',['status'=>409]);
  $action=$request->get_param('action');
  if(!in_array($action,['hold','reject','reset_auto'],true))
   return new WP_Error('mad4b_decision_invalid','Only hold/reject/reset_auto supported',['status'=>400]);
  $expected=$request->get_param('expected_mode');
  $stored=get_post_meta($id,'_mad4b_commercial_approval_mode_v1',true);
  $before=in_array($stored,['auto','approved','hold','rejected'],true)?$stored:'auto';
  if(!is_string($expected)||$expected!==$before)
   return new WP_Error('mad4b_decision_conflict','Approval mode changed',['status'=>409]);
  $after=['hold'=>'hold','reject'=>'rejected','reset_auto'=>'auto'][$action];
  if($after===$before)
   return new WP_Error('mad4b_decision_noop','Decision already has requested state',['status'=>409]);
  $reason=$request->get_param('reason');
  if(!is_string($reason))
   return new WP_Error('mad4b_decision_reason_invalid','Reason must be 8-500 characters',['status'=>400]);
  $reason=trim(sanitize_textarea_field($reason));
  if(mb_strlen($reason,'UTF-8')<8||mb_strlen($reason,'UTF-8')>500)
   return new WP_Error('mad4b_decision_reason_invalid','Reason must be 8-500 characters',['status'=>400]);
  // Commit decision, receipt invalidation and audit as one InnoDB transaction.
  global $wpdb;
  $meta='_mad4b_commercial_approval_mode_v1';
  $auditKey='mad4b_commercial_admin_audit_v1';
  $subject=self::commercial_subject_identity($id);
  if(is_wp_error($subject))return $subject;
  $event=['event_id'=>wp_generate_uuid4(),'rate_id'=>$id,'before'=>$before,'after'=>$after,
   'reason'=>$reason,'actor'=>get_current_user_id(),
   'timestamp'=>gmdate('c'),
   'translation_identity'=>$subject['translation_identity'],
   'commercial_subject_id'=>$subject['subject_id'],
   'commercial_subject_scope'=>$subject['scope']];
  // START TRANSACTION implicitly commits an existing MySQL transaction.
  // Never take ownership of a transaction started by another caller.
  $transactionActive=$wpdb->get_var('SELECT @@in_transaction');
  if($wpdb->last_error!==''||$transactionActive===null)
   return new WP_Error('mad4b_decision_transaction_unavailable','Database transaction state unavailable',['status'=>503]);
  if((int)$transactionActive!==0)
   return new WP_Error('mad4b_decision_transaction_nested','Existing database transaction must complete first',['status'=>409]);
  if($wpdb->query('START TRANSACTION')===false)
   return new WP_Error('mad4b_decision_transaction_unavailable','Database transaction unavailable',['status'=>503]);
  $committed=false;
  try {
   // Lock the parent post first, including when the approval meta does not yet exist.
   $parent=$wpdb->get_row($wpdb->prepare(
    "SELECT ID,post_type,post_status FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE",$id),ARRAY_A);
   if($wpdb->last_error!=='')throw new RuntimeException('parent_lock_failed');
   if(!$parent||(int)$parent['ID']!==$id)throw new RuntimeException('rate_missing');
   if(!in_array($parent['post_type'],['property-rates','tour-rates','transport-rates'],true)
     ||!in_array($parent['post_status'],['draft','publish'],true))
    throw new RuntimeException('rate_status_changed');
   $rows=$wpdb->get_results($wpdb->prepare(
    "SELECT meta_id,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",
    $id,$meta),ARRAY_A);
   if($wpdb->last_error!=='')throw new RuntimeException('mode_lock_failed');
   if(count($rows)>1)throw new RuntimeException('duplicate_mode_meta');
   $actual=$rows?(string)$rows[0]['meta_value']:'';
   $actualMode=in_array($actual,['auto','approved','hold','rejected'],true)?$actual:'auto';
   if($actualMode!==$expected)throw new RuntimeException('concurrent_change');
   if($actual!==$after){
    if($rows){
     $ok=$wpdb->update($wpdb->postmeta,['meta_value'=>$after],
      ['meta_id'=>(int)$rows[0]['meta_id']],['%s'],['%d']);
    }else{
     $ok=$wpdb->insert($wpdb->postmeta,
      ['post_id'=>$id,'meta_key'=>$meta,'meta_value'=>$after],['%d','%s','%s']);
    }
    if($ok!==1)throw new RuntimeException('mode_write_failed');
   }
   $deleted=$wpdb->delete($wpdb->postmeta,
    ['post_id'=>$id,'meta_key'=>'_mad4b_commercial_publication_receipt_v1'],['%d','%s']);
   if($deleted===false)throw new RuntimeException('receipt_invalidation_failed');
   $auditInit=$wpdb->query($wpdb->prepare(
    "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s)",
    $auditKey,maybe_serialize([]),'no'));
   if($auditInit===false)throw new RuntimeException('audit_initialization_failed');
   $currentSerialized=$wpdb->get_var($wpdb->prepare(
    "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",$auditKey));
   if($wpdb->last_error!=='')throw new RuntimeException('audit_lock_failed');
   if(!is_string($currentSerialized))throw new RuntimeException('audit_row_missing');
   $events=maybe_unserialize($currentSerialized);
   if(!is_array($events))throw new RuntimeException('audit_row_invalid');
   $events=array_slice(array_merge($events,[$event]),-200);
   $auditWrite=$wpdb->update($wpdb->options,
    ['option_value'=>maybe_serialize($events)],['option_name'=>$auditKey],['%s'],['%s']);
   if($auditWrite!==1)throw new RuntimeException('audit_write_failed');
   if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit_unverified');
   $committed=true;
  }catch(Throwable $error){
   $rollbackVerified=true;
   if(!$committed && $error->getMessage()!=='commit_unverified')
    $rollbackVerified=$wpdb->query('ROLLBACK')!==false;
   clean_post_cache($id);
   wp_cache_delete($id,'post_meta');
   wp_cache_delete($auditKey,'options');
   wp_cache_delete('alloptions','options');
   $code=$error->getMessage();
   // A failed COMMIT acknowledgement is not proof that the transaction failed.
   // Reconcile using this request's unique audit event and the persisted mode.
   // Do not retry a potentially committed mutation.
   if($code==='commit_unverified'){
    $persistedMode=$wpdb->get_var($wpdb->prepare(
     "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id DESC LIMIT 1",
     $id,$meta));
    $serialized=$wpdb->get_var($wpdb->prepare(
     "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$auditKey));
    $persistedEvents=is_string($serialized)?maybe_unserialize($serialized):null;
    $eventFound=false;
    if(is_array($persistedEvents)){
     foreach($persistedEvents as $persistedEvent){
      if(is_array($persistedEvent)&&($persistedEvent['event_id']??null)===$event['event_id']){
       $eventFound=true;
       break;
      }
     }
    }
    if($wpdb->last_error===''&&$eventFound&&$persistedMode===$after){
     return ['contract'=>'mad4b.commerce.commercial-admin-decision.v1',
      'event'=>$event,'commit_reconciled'=>true,
      'publication_authorized'=>false,'checkout_authorized'=>false,
      'qualification'=>MAD4B_Commerce_Commercial_Qualification_V1::evaluate($id)];
    }
   }
   if(!$rollbackVerified)$code='rollback_unverified';
   $conflict=in_array($code,['concurrent_change','duplicate_mode_meta','rate_status_changed'],true);
   return new WP_Error($conflict?'mad4b_decision_concurrent_change':
    ($code==='commit_unverified'?'mad4b_decision_commit_uncertain':
     ($code==='rollback_unverified'?'mad4b_decision_rollback_uncertain':'mad4b_decision_transaction_failed')),
    $code==='commit_unverified'?'Decision commit outcome uncertain; reconcile before retry':
    ($code==='rollback_unverified'?'Decision rollback outcome uncertain; reconcile before retry':
     'Decision transaction rolled back: '.$code),['status'=>$conflict?409:503]);
  }
  clean_post_cache($id);
  wp_cache_delete($id,'post_meta');
  wp_cache_delete($auditKey,'options');
  wp_cache_delete('alloptions','options');
  return ['contract'=>'mad4b.commerce.commercial-admin-decision.v1',
   'event'=>$event,'publication_authorized'=>false,'checkout_authorized'=>false,
   'qualification'=>MAD4B_Commerce_Commercial_Qualification_V1::evaluate($id)];
 }
 public static function scan():array {
  return MAD4B_Commerce_Commercial_Automation_V1::scan();
 }
}
add_action('rest_api_init',[MAD4B_Commerce_Commercial_Admin_REST_V1::class,'routes']);
