<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/class-travel-storage-keys.php';
/** Season selection materializes real finite timestamps for existing JetSmartFilters. */
final class Travel_Rate_Period_Mode {
 public static function init(){add_action('save_post_tour-rates',[__CLASS__,'on_save'],100,3);add_action('set_object_terms',[__CLASS__,'on_term_change'],100,6);}
 public static function derive($season_id,$year){
  $year=(int)$year;if($year<2020||$year>2100)return new WP_Error('etg_invalid_season_year','Invalid season start year');
  $cfg=Travel_Season_Calendar::get_config($season_id);if(is_wp_error($cfg))return $cfg;
  $valid=Travel_Season_Calendar::validate($cfg);if(is_wp_error($valid))return $valid;
  if(!in_array((string)$cfg['season_enabled'],['1','true','on'],true))return new WP_Error('etg_season_disabled','Season disabled');
  $m1=(int)$cfg['season_start_month'];$d1=(int)$cfg['season_start_day'];$m2=(int)$cfg['season_end_month'];$d2=(int)$cfg['season_end_day'];
  $y2=$year+(in_array((string)$cfg['season_cross_year'],['1','true','on'],true)?1:0);
  if(!checkdate($m1,$d1,$year)||!checkdate($m2,$d2,$y2))return new WP_Error('etg_season_calendar_invalid','Invalid dates for the selected year');
  $start=gmmktime(0,0,0,$m1,$d1,$year);$end=gmmktime(0,0,0,$m2,$d2,$y2);
  if($end<$start)return new WP_Error('etg_season_range_invalid','End before start');
  return ['start'=>$start,'end'=>$end,'year'=>$year,'season_id'=>$cfg['canonical_term_id']];
 }
 public static function synchronize($id){
  if(get_post_type($id)!=='tour-rates')return new WP_Error('etg_wrong_type','Not a tour rate');
  if(get_post_meta($id,Travel_Storage_Keys::PERIOD_MODE,true)!=='season')return ['status'=>'manual_unchanged'];
  $year=get_post_meta($id,Travel_Storage_Keys::SEASON_YEAR,true);$terms=wp_get_object_terms($id,'season',['fields'=>'ids']);
  if(is_wp_error($terms)||count($terms)!==1)return new WP_Error('etg_season_ambiguous','One season term required');
  $period=self::derive((int)$terms[0],$year);if(is_wp_error($period))return $period;
  foreach(['tour_rate_start_date'=>$period['start'],'tour_rate_end_date'=>$period['end']] as $key=>$value){
   $expected=(string)$value;
   if((string)get_post_meta($id,$key,true)!==$expected){
    update_post_meta($id,$key,$expected);
    if((string)get_post_meta($id,$key,true)!==$expected)return new WP_Error('etg_season_period_write_failed','Failed to materialize season date');
   }
  }
  update_post_meta($id,Travel_Storage_Keys::PERIOD_GENERATED_AT,gmdate('Y-m-d H:i:s'));
  return ['status'=>'materialized']+$period;
 }
 public static function on_term_change($id,$terms,$tt_ids,$taxonomy,$append,$old_tt_ids){
  if($taxonomy==='season' && get_post_type($id)==='tour-rates' && get_post_meta($id,Travel_Storage_Keys::PERIOD_MODE,true)==='season'){
   $result=self::synchronize($id);
   if(is_wp_error($result))update_post_meta($id,Travel_Storage_Keys::PERIOD_ERROR,$result->get_error_code());else delete_post_meta($id,Travel_Storage_Keys::PERIOD_ERROR);
  }
 }
 public static function on_save($id,$post,$update){
  if(wp_is_post_revision($id)||wp_is_post_autosave($id))return;
  $out=self::synchronize($id);
  if(is_wp_error($out))update_post_meta($id,Travel_Storage_Keys::PERIOD_ERROR,$out->get_error_code());else delete_post_meta($id,Travel_Storage_Keys::PERIOD_ERROR);
 }
}
add_action('init',['Travel_Rate_Period_Mode','init'],30);

if (!class_exists('ETG_Rate_Period_Mode',false)) { class_alias(Travel_Rate_Period_Mode::class,'ETG_Rate_Period_Mode'); }
