<?php
/**
 * Plugin Name: MAD4B Age Policy Integrity Auditor
 * Description: Read-only age-policy parity and Tour/Rate context diagnostics; never modifies rates, orders, or age policies.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Age_Policy_Integrity_V1',false)) {
final class MAD4B_Age_Policy_Integrity_V1 {
 public static function audit():array {
  $issues=[];$warnings=[];$counts=['configured_forms'=>0,'tours_checked'=>0,'rate_contexts_checked'=>0,'policies_ready'=>0,'rates_under_draft_tours'=>0];
  $push=static function($code,$detail=[])use(&$issues){if(count($issues)<80)$issues[]=array_merge(['code'=>$code],$detail);};
  $warn=static function($code,$detail=[])use(&$warnings){if(count($warnings)<80)$warnings[]=array_merge(['code'=>$code],$detail);};
  if(!class_exists('MAD4B_Age_Fluent_Policy')||!class_exists('MAD4B_Age_Fluent_Forms')){
   $push('age_registry_not_loaded');return ['status'=>'fail','site'=>home_url(),'counts'=>$counts,'issues'=>$issues];
  }
  foreach(MAD4B_Age_Fluent_Forms::forms() as $form=>$config){$resolved=MAD4B_Age_Fluent_Forms::config($form);
   if(!$resolved){$push('form_config_invalid',['form'=>(int)$form]);continue;}
   $counts['configured_forms']++;
  }
  $policy=get_option('mad4b_age_occupancy_policy_product_types_v1',[]);
  $tour=is_array($policy)?($policy['tour']??null):null;
  $collection=get_option('mad4b_age_collection_policy_v1',[]);
  if(!is_array($tour)||!is_array($collection))$push('tour_policy_missing');
  else {
   $bands=[];foreach((array)($tour['bands']??[]) as $band){if(is_array($band)&&is_string($band['id']??null))$bands[$band['id']]=[$band['min_age']??null,$band['max_age']??null];}
   foreach(['infant'=>'infants','child'=>'children'] as $id=>$kind){$expected=[$collection[$kind]['min']??null,$collection[$kind]['max']??null];if(($bands[$id]??null)!==$expected)$push('age_policy_collection_drift',['group'=>$id]);}
   if(!isset($bands['adult'])||($bands['adult'][0]??null)!==12||($bands['adult'][1]??null)!==120)$push('adult_band_contract_drift');
   if(($tour['age_reference']??null)!==($collection['age_reference']??null))$push('age_reference_drift');
   if(($tour['age_pricing_enabled']??null)!==false)$push('age_pricing_requires_separate_financial_authority');
  }
  global $wpdb;
  $dbHasWpml=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->prefix.'icl_translations'))===$wpdb->prefix.'icl_translations';
  if($dbHasWpml){
   $rows=$wpdb->get_results("SELECT p.ID,t.language_code FROM {$wpdb->posts} p INNER JOIN {$wpdb->prefix}icl_translations t ON t.element_id=p.ID AND t.element_type='post_tours-and-activities' WHERE p.post_type='tours-and-activities' AND p.post_status='publish' AND t.language_code IN ('en','es') ORDER BY p.ID",ARRAY_A);
  }else{
   $rows=array_map(static fn($id)=>['ID'=>$id,'language_code'=>'unknown'],get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish','fields'=>'ids','posts_per_page'=>-1,'suppress_filters'=>true]));
  }
  foreach((array)$rows as $row){$id=(int)$row['ID'];$locale=(string)$row['language_code'];$counts['tours_checked']++;
   $context=MAD4B_Age_Fluent_Policy::contract(['domain'=>'tour','product_id'=>$id]);
   if(is_wp_error($context)){$push('tour_policy_error',['tour'=>$id,'locale'=>$locale,'error'=>$context->get_error_code()]);continue;}
   $counts['policies_ready']++;
   if(empty($context['groups']['children'])||empty($context['groups']['infants']))$push('tour_missing_age_groups',['tour'=>$id,'locale'=>$locale]);
  }
  $rates=$wpdb->get_results("SELECT p.ID,pm.meta_value tour_id FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='related_tour_id' WHERE p.post_type='tour-rates' AND p.post_status='publish' ORDER BY p.ID",ARRAY_A);
  foreach((array)$rates as $rate){$id=(int)$rate['ID'];$tourId=absint($rate['tour_id']);
   if(get_post_type($tourId)==='tours-and-activities' && get_post_status($tourId)==='draft'){
    $counts['rates_under_draft_tours']++;
    $warn('published_rate_attached_to_draft_tour',['rate'=>$id,'tour'=>$tourId]);continue;
   }
   if(get_post_type($tourId)!=='tours-and-activities'||get_post_status($tourId)!=='publish'){
    $push('rate_foreign_or_unpublished_parent',['rate'=>$id]);continue;
   }
   $counts['rate_contexts_checked']++;
   $contract=MAD4B_Age_Fluent_Policy::contract(['domain'=>'tour','product_id'=>$tourId,'rate_id'=>$id]);
   if(is_wp_error($contract))$push('rate_age_policy_error',['rate'=>$id,'tour'=>$tourId,'error'=>$contract->get_error_code()]);
  }
  return ['contract'=>'mad4b.age-policy-integrity.v1','site'=>home_url(),'status'=>$issues?'needs_attention':'pass','counts'=>$counts,'issues'=>$issues,'issue_count'=>count($issues),'warnings'=>$warnings,'warning_count'=>count($warnings)];
 }
 public static function notice():void {
  if(!current_user_can('manage_options'))return;
  $types=get_option('mad4b_age_occupancy_policy_product_types_v1',[]);
  $collection=get_option('mad4b_age_collection_policy_v1',[]);
  if(!is_array($types)||!is_array($types['tour']??null)||!is_array($collection)){
   echo '<div class="notice notice-error"><p><strong>MAD4B Age Policy:</strong> Tour age policy missing. Run <code>wp mad4b age-integrity audit</code> before accepting age-scoped bookings.</p></div>';
  }
 }
 public static function boot():void {
  add_action('admin_notices',[__CLASS__,'notice'],20);
  add_action('rest_api_init',static function(){register_rest_route('mad4b/v1','/age-policy-integrity',['methods'=>'GET','callback'=>[__CLASS__,'audit'],'permission_callback'=>static fn()=>current_user_can('manage_options')]);});
  if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI'))WP_CLI::add_command('mad4b age-integrity',static function($args){if(($args[0]??'audit')!=='audit')WP_CLI::error('Read-only audit only');$out=self::audit();WP_CLI::line(wp_json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));if(($out['status']??'')!=='pass')WP_CLI::warning('Age policy integrity requires review');});
 }
}
MAD4B_Age_Policy_Integrity_V1::boot();
}
