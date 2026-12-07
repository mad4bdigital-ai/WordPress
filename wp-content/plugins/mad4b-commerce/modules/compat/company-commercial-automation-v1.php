<?php
defined('ABSPATH') || exit;
/** Central qualification queue: no commercial grants from editorial publication. */
final class MAD4B_Commerce_Commercial_Automation_V1 {
 const HOOK='mad4b_commerce_commercial_qualification_scan_v1';
 const META='_mad4b_commercial_approval_mode_v1';
 private static $decision_notice_token='';
 private static $decision_notice_post=0;
 public static function init():void {
  add_action('init',[self::class,'schedule']);
  add_action(self::HOOK,[self::class,'scan']);
  add_action('add_meta_boxes',[self::class,'box']);
  add_action('save_post',[self::class,'save'],10,2);
  add_filter('redirect_post_location',[self::class,'redirect_notice']);
  add_action('admin_notices',[self::class,'admin_notice']);
 }
 private static function record_notice(string $code,int $post_id):void {
  $token=wp_generate_password(32,false,false);
  $key='mad4b_commercial_notice_'.get_current_user_id().'_'.$post_id.'_'.$token;
  if(!set_transient($key,$code,120))return;
  self::$decision_notice_token=$token;
  self::$decision_notice_post=$post_id;
 }
 public static function redirect_notice(string $location):string {
  if(self::$decision_notice_token===''||self::$decision_notice_post<1)return $location;
  return add_query_arg([
   'mad4b_commercial_notice_token'=>self::$decision_notice_token,
   'mad4b_commercial_notice_post'=>self::$decision_notice_post,
  ],$location);
 }
 public static function admin_notice():void {
  if(!is_admin()||!current_user_can('commerce_manage_pricing'))return;
  $screen=function_exists('get_current_screen')?get_current_screen():null;
  if(!$screen||$screen->base!=='post'||!in_array($screen->post_type,['property-rates','tour-rates','transport-rates'],true))return;
  $token=isset($_GET['mad4b_commercial_notice_token'])?sanitize_text_field(wp_unslash($_GET['mad4b_commercial_notice_token'])):'';
  $post_id=isset($_GET['mad4b_commercial_notice_post'])?absint($_GET['mad4b_commercial_notice_post']):0;
  $current_id=isset($_GET['post'])?absint($_GET['post']):0;
  if(!preg_match('/^[a-zA-Z0-9]{32}$/D',$token)||$post_id<1||$current_id!==$post_id||!current_user_can('edit_post',$post_id))return;
  $key='mad4b_commercial_notice_'.get_current_user_id().'_'.$post_id.'_'.$token;
  $code=get_transient($key);
  if(!is_string($code)||$code==='')return;
  delete_transient($key);
  $messages=[
   'saved'=>'Commercial decision recorded with audit.',
   'reason_required'=>'Commercial decision not saved: enter a reason of 8–500 characters.',
   'invalid_selection'=>'Commercial decision not saved: invalid or stale selection.',
   'mad4b_decision_concurrent_change'=>'Commercial decision not saved: another update occurred. Reload and review.',
   'mad4b_decision_conflict'=>'Commercial decision not saved: approval mode changed. Reload and review.',
   'mad4b_decision_commit_uncertain'=>'Commercial decision outcome uncertain. Verify audit and rate state before retrying.',
   'mad4b_decision_rollback_uncertain'=>'Commercial decision rollback uncertain. Verify audit and rate state before retrying.',
   'mad4b_decision_transaction_failed'=>'Commercial decision not saved: transaction failed.',
   'mad4b_decision_transaction_unavailable'=>'Commercial decision not saved: database transaction unavailable.',
   'mad4b_decision_transaction_nested'=>'Commercial decision not saved: another database transaction is active. Retry after it completes.',
   'mad4b_decision_noop'=>'Commercial decision not saved: requested mode is already active.',
   'mad4b_decision_reason_invalid'=>'Commercial decision not saved: reason must be 8–500 characters.',
   'mad4b_pricing_permission_denied'=>'Commercial decision not saved: pricing management permission required.',
   'mad4b_rate_edit_denied'=>'Commercial decision not saved: rate edit permission required.',
   'mad4b_rate_not_found'=>'Commercial decision not saved: rate not found.',
   'mad4b_rate_status_ineligible'=>'Commercial decision not saved: rate is not an active draft or published record.',
  ];
  if(!isset($messages[$code])){
   if(!str_starts_with($code,'mad4b_'))return;
   $messages[$code]='Commercial decision not saved. Reload and review the rate and audit before retrying.';
  }
  echo '<div class="notice '.($code==='saved'?'notice-success':'notice-error').' is-dismissible"><p>'.esc_html($messages[$code]).'</p></div>';
 }
 public static function schedule():void {
  if(!wp_next_scheduled(self::HOOK))wp_schedule_event(time()+300,'hourly',self::HOOK);
 }
 public static function box():void {
  foreach(['property-rates','tour-rates','transport-rates'] as $type)
   add_meta_box('mad4b-commercial-approval','MAD4B Commercial Qualification',[self::class,'render'],$type,'side');
 }
 public static function render(WP_Post $post):void {
  wp_nonce_field('mad4b_commercial_mode_'.$post->ID,'mad4b_commercial_mode_nonce');
  $mode=get_post_meta($post->ID,self::META,true);
  if(!in_array($mode,['auto','approved','hold','rejected'],true))$mode='auto';
  echo '<label for="mad4b_commercial_mode">Approval mode</label><select name="mad4b_commercial_mode" id="mad4b_commercial_mode">';
  foreach(['auto','hold','rejected'] as $choice)
   echo '<option value="'.esc_attr($choice).'" '.selected($mode,$choice,false).'>'.esc_html(ucfirst($choice)).'</option>';
  if($mode==='approved')echo '<option value="approved" selected disabled>Approved (legacy; cannot grant here)</option>';
  echo '</select><input type="hidden" name="mad4b_commercial_expected_mode" value="'.esc_attr($mode).'">';
  echo '<p><label for="mad4b_commercial_reason">Decision reason (8–500 characters)</label><textarea id="mad4b_commercial_reason" name="mad4b_commercial_reason" rows="2" maxlength="500"></textarea></p>';
  if(class_exists('MAD4B_Commerce_Commercial_Qualification_V1',false)){
   $q=MAD4B_Commerce_Commercial_Qualification_V1::evaluate($post->ID);
   echo '<p>Sellable: '.($q['sellable']?'Yes':'No').'</p><p>Blockers: '.esc_html(implode(', ',$q['blockers'])).'</p>';
  }
 }
 public static function save(int $id,WP_Post $post):void {
  if(!in_array($post->post_type,['property-rates','tour-rates','transport-rates'],true))return;
  if(!isset($_POST['mad4b_commercial_mode_nonce']) ||
     !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_commercial_mode_nonce'])),'mad4b_commercial_mode_'.$id) ||
     !current_user_can('edit_post',$id) || (defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE))return;
  if(!current_user_can('commerce_manage_pricing'))return;
  $mode=isset($_POST['mad4b_commercial_mode'])?sanitize_key(wp_unslash($_POST['mad4b_commercial_mode'])):'';
  $expected=isset($_POST['mad4b_commercial_expected_mode'])?sanitize_key(wp_unslash($_POST['mad4b_commercial_expected_mode'])):'';
  if(!in_array($mode,['auto','hold','rejected'],true)){self::record_notice('invalid_selection',$id);return;}
  if(!in_array($expected,['auto','approved','hold','rejected'],true)){self::record_notice('invalid_selection',$id);return;}
  if($expected===$mode)return;
  $reason=isset($_POST['mad4b_commercial_reason'])?sanitize_textarea_field(wp_unslash($_POST['mad4b_commercial_reason'])):'';
  if(mb_strlen(trim($reason),'UTF-8')<8||mb_strlen($reason,'UTF-8')>500){self::record_notice('reason_required',$id);return;}
  if(!class_exists('MAD4B_Commerce_Commercial_Admin_REST_V1',false))return;
  $request=new WP_REST_Request('POST','/mad4b-commerce/v1/commercial/rates/'.$id.'/decision');
  $request->set_url_params(['id'=>$id]);
  $request->set_param('action',['auto'=>'reset_auto','hold'=>'hold','rejected'=>'reject'][$mode]);
  $request->set_param('expected_mode',$expected);
  $request->set_param('reason',$reason);
  $result=MAD4B_Commerce_Commercial_Admin_REST_V1::decision($request);
  self::record_notice(is_wp_error($result)?$result->get_error_code():'saved',$id);
  if(is_wp_error($result))error_log('MAD4B commercial admin decision rejected: '.$result->get_error_code());

 }
 public static function publication_gate(int $id):array {
  $q=MAD4B_Commerce_Commercial_Qualification_V1::evaluate($id);
  $blockers=[];
  $subjectId=null;
  if(!class_exists('MAD4B_Commerce_Commercial_Admin_REST_V1',false))
   $blockers[]='publication_subject_identity_unavailable';
  else {
   $subject=MAD4B_Commerce_Commercial_Admin_REST_V1::commercial_subject_identity($id);
   if(is_wp_error($subject))$blockers[]='publication_subject_unresolved';
   else {
    $subjectId=$subject['subject_id'];
    $identity=$subject['translation_identity'];
    if($identity['translation_provider']==='wpml'){
     $members=apply_filters('wpml_get_element_translations',null,
      $identity['translation_group_id'],'post_'.$subject['entity_type']);
     $modes=[];$seen=[];
     if(!is_array($members)||!$members)$blockers[]='publication_translation_group_unresolved';
     else foreach($members as $member){
      $memberId=is_object($member)?(int)($member->element_id??0):0;
      if($memberId<1||get_post_type($memberId)!==$subject['entity_type']){
       $blockers[]='publication_translation_member_invalid';continue;
      }
      $resolved=MAD4B_Commerce_Commercial_Admin_REST_V1::commercial_subject_identity($memberId);
      if(is_wp_error($resolved)||$resolved['subject_id']!==$subjectId){
       $blockers[]='publication_translation_member_unresolved';continue;
      }
      $seen[$memberId]=true;
      $mode=get_post_meta($memberId,self::META,true);
      if($mode==='')$mode='auto';
      if(!in_array($mode,['auto','approved','hold','rejected'],true))
       $blockers[]='publication_translation_mode_invalid';
      else $modes[$mode]=true;
     }
     if(!isset($seen[$id],$seen[$subject['canonical_post_id']]))
      $blockers[]='publication_translation_group_incomplete';
     if(count($modes)>1)$blockers[]='publication_translation_mode_conflict';
    }
   }
  }
  if(get_post_status($id)!=='draft')$blockers[]='not_a_draft';
  if(!$q['publish_candidate'])$blockers[]='candidate_not_admitted';
  $fingerprint=get_post_meta($id,'_shared_generated_rate_key',true);
  if(!is_string($fingerprint)||$fingerprint==='')$blockers[]='native_generator_identity_missing';
  if(!class_exists('Shared_Product_Rate_Generation',false))
   $blockers[]='native_generator_unavailable';
  else {
   $ready=Shared_Product_Rate_Generation::readiness($id);
   if(is_wp_error($ready))$blockers[]='native_readiness_error_'.$ready->get_error_code();
   else {
    foreach((array)($ready['blocking_conditions']??[]) as $reason)
     if($reason!=='rate_not_published')$blockers[]='native_'.$reason;
    foreach((array)($ready['review_notes']??[]) as $note)
     if(in_array($note,['supplier_cost_and_margin_policy_not_verified',
       'potential_rate_window_overlap_review_required',
       'supplier_cost_sell_price_proposal_pending_finance_review'],true))
      $blockers[]='native_'.$note;
   }
  }
  $policy=get_option('commerce_company_policy_registry_v1',[]);
  if(($policy['status']??'')!=='active')$blockers[]='commercial_policy_not_active';
  // A manual selection alone is not signed approval evidence.
  $receipt=get_post_meta($id,'_mad4b_commercial_publication_receipt_v1',true);
  if(!is_array($receipt)||($receipt['contract']??'')!=='mad4b.commerce.publication-approval.v1'
    ||($receipt['status']??'')!=='approved'
    ||(int)($receipt['rate_id']??0)!==$id
    ||($receipt['source_fingerprint']??'')!==$fingerprint)
   $blockers[]='publication_approval_receipt_missing_or_stale';
  return ['contract'=>'mad4b.commerce.publication-gate.v1','rate_id'=>$id,
   'commercial_subject_id'=>$subjectId,
   'authorized'=>empty($blockers),'blockers'=>array_values(array_unique($blockers))];
 }
 public static function scan():array {
  $out=['contract'=>'mad4b.commerce.commercial-automation.v1',
   'scanned'=>0,'draft_candidates'=>0,'published'=>0,'sellable'=>0,
   'blocked'=>0,'blocker_counts'=>[],'pages'=>0,'complete'=>false,
   'native_generator_available'=>class_exists('Shared_Product_Rate_Generation',false),
   'generated_drafts'=>0,'manual_drafts'=>0,'publication_authorized'=>false,'publication_gate_blockers'=>[]];
  if(!class_exists('MAD4B_Commerce_Commercial_Qualification_V1',false))return $out;
  // Stable keyset pagination; bounded pages prevent runaway cron workloads.
  $subjects=[];
  $subjectModes=[];
  $subjectRecords=[];
  $out['unique_commercial_subjects']=0;
  $out['unresolved_commercial_records']=0;
  $out['commercial_subject_identity_available']=class_exists('MAD4B_Commerce_Commercial_Admin_REST_V1',false);
  $before=PHP_INT_MAX;
  for($page=0;$page<50;$page++){
   global $wpdb;
   $ids=$wpdb->get_col($wpdb->prepare(
    "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('property-rates','tour-rates','transport-rates') AND post_status IN ('draft','publish') AND ID < %d ORDER BY ID DESC LIMIT 100",
    $before));
   if(!$ids){$out['complete']=true;break;}
   $out['pages']++;
   foreach($ids as $id){
    $before=min($before,(int)$id);
    $q=MAD4B_Commerce_Commercial_Qualification_V1::evaluate((int)$id);
    $out['scanned']++;
    if($out['commercial_subject_identity_available']){
     $subject=MAD4B_Commerce_Commercial_Admin_REST_V1::commercial_subject_identity((int)$id);
     if(is_wp_error($subject))$out['unresolved_commercial_records']++;
     else {
      $key=$subject['subject_id'];
      $subjects[$key]=true;
      $mode=get_post_meta((int)$id,self::META,true);
      if($mode==='')$mode='auto';
      if(!in_array($mode,['auto','approved','hold','rejected'],true))$mode='invalid';
      $subjectModes[$key][$mode]=($subjectModes[$key][$mode]??0)+1;
      $subjectRecords[$key][]=['rate_id'=>(int)$id,'mode'=>$mode,
       'language'=>$subject['translation_identity']['record_language']??null];
     }
    }else $out['unresolved_commercial_records']++;
    if($q['publish_candidate']){
     $out['draft_candidates']++;
     $gate=self::publication_gate((int)$id);
     foreach($gate['blockers'] as $reason)
      $out['publication_gate_blockers'][$reason]=($out['publication_gate_blockers'][$reason]??0)+1;
    }
    if(get_post_status((int)$id)==='draft'){
     $fingerprint=get_post_meta((int)$id,'_shared_generated_rate_key',true);
     if(is_string($fingerprint)&&$fingerprint!=='')$out['generated_drafts']++;
     else $out['manual_drafts']++;
    }
    if($q['sellable'])$out['sellable']++;else $out['blocked']++;
    foreach($q['blockers'] as $reason)
     $out['blocker_counts'][$reason]=($out['blocker_counts'][$reason]??0)+1;
   }
   if(count($ids)<100){$out['complete']=true;break;}
  }
  // No publication, pricing mutation, or checkout grants without a verified
  // native publishing authority and independently validated commercial policy.
  $out['unique_commercial_subjects']=count($subjects);
  $out['commercial_subject_state_conflicts']=0;
  $out['commercial_subject_invalid_modes']=0;
  $out['commercial_subject_conflict_details']=[];
  $out['commercial_subject_conflict_details_truncated']=false;
  foreach($subjectModes as $key=>$modes){
   if(count($modes)>1||isset($modes['invalid'])){
    if(count($out['commercial_subject_conflict_details'])<100)
     $out['commercial_subject_conflict_details'][]=['subject_id'=>$key,'modes'=>$modes,'records'=>array_slice($subjectRecords[$key],0,100),'records_truncated'=>count($subjectRecords[$key])>100];
    else $out['commercial_subject_conflict_details_truncated']=true;
   }
   if(count($modes)>1)$out['commercial_subject_state_conflicts']++;
   if(isset($modes['invalid']))$out['commercial_subject_invalid_modes']++;
  }
  $out['commercial_subject_counts_complete']=$out['complete']&&$out['commercial_subject_identity_available']&&$out['unresolved_commercial_records']===0;
  update_option('mad4b_commercial_qualification_scan_receipt_v1',$out,false);
  return $out;
 }

}
MAD4B_Commerce_Commercial_Automation_V1::init();
