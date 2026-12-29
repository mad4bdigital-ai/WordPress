<?php
if (!defined('ABSPATH')) exit;
/** Read-only seasonal discovery; never edits legacy price data or takes payments. */
final class Travel_Tour_Rate_Display {
 public static function register() {
  register_taxonomy('season',['tours-and-activities','tour-rates'],['labels'=>['name'=>'Seasons','singular_name'=>'Season'],'hierarchical'=>true,'show_ui'=>true,'show_admin_column'=>true,'show_in_rest'=>true,'public'=>false,'rewrite'=>false]);
 }
 public static function language_ids($id) {
  $id=absint($id);$type=get_post_type($id);if(!$type)return [];
  $ids=[$id];$trid=apply_filters('wpml_element_trid',null,$id,'post_'.$type);
  if($trid){$translations=apply_filters('wpml_get_element_translations',[],$trid,'post_'.$type);foreach((array)$translations as $t)if(!empty($t->element_id))$ids[]=(int)$t->element_id;}
  return array_values(array_unique(array_filter($ids)));
 }
 public static function resolve($tour_id,$as_of=null) {
  global $wpdb;
  $tour_id=absint($tour_id); if(get_post_type($tour_id)!=='tours-and-activities')return new WP_Error('etg_not_a_tour','Invalid tour');
  $as_of=$as_of?:current_time('Y-m-d');$date=DateTimeImmutable::createFromFormat('!Y-m-d',$as_of);
  if(!$date||$date->format('Y-m-d')!==$as_of)return new WP_Error('etg_invalid_date','Invalid date');
  $ids=self::language_ids($tour_id);$placeholders=implode(',',array_fill(0,count($ids),'%s'));
  $sql="SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='related_tour_id' AND meta_value IN ($placeholders)";
  $candidate_ids=array_map('intval',$wpdb->get_col($wpdb->prepare($sql,...array_map('strval',$ids))));
  $candidates=[];$now=$date->getTimestamp();
  foreach($candidate_ids as $rate_id){
   if(get_post_type($rate_id)!=='tour-rates'||get_post_status($rate_id)!=='publish')continue;
   if((string)get_post_meta($rate_id,'stop_sale',true)==='1'||(string)get_post_meta($rate_id,'avilabile_status',true)==='0')continue;
   $start=(int)get_post_meta($rate_id,'tour_rate_start_date',true);$end=(int)get_post_meta($rate_id,'tour_rate_end_date',true);
   if(!$start||!$end||$start>$end||$end<$now)continue;
   $season_terms=wp_get_object_terms($rate_id,'season',['fields'=>'ids']);
   if(is_wp_error($season_terms)||count($season_terms)!==1)continue;
   $season=Travel_Season_Calendar::get_config((int)$season_terms[0]);
   if(is_wp_error($season)||is_wp_error(Travel_Season_Calendar::validate($season))||!in_array((string)$season['season_enabled'],['1','true','on'],true))continue;
   // The season must cover the rate's start and end dates; its recurring calendar does not extend supplier validity.
   $begin_ok=Travel_Season_Calendar::contains((int)$season_terms[0],gmdate('Y-m-d',$start));
   $end_ok=Travel_Season_Calendar::contains((int)$season_terms[0],gmdate('Y-m-d',$end));
   if($begin_ok!==true||$end_ok!==true)continue;
   $currency=(string)get_post_meta($rate_id,'base_currency',true);
   if(!preg_match('/^[A-Z]{3}$/D',$currency)||!array_key_exists($currency,get_woocommerce_currencies()))continue;
   $values=[];foreach(['single_price','double_price','triple_price'] as $field){$v=get_post_meta($rate_id,$field,true);if(is_numeric($v)&&is_finite((float)$v)&&(float)$v>0)$values[$field]=(float)$v;}
   if(!$values)continue;
   $lang=apply_filters('wpml_post_language_details',null,$rate_id);$code=is_array($lang)?($lang['language_code']??''):'';
   $candidates[]=['id'=>$rate_id,'start'=>$start,'end'=>$end,'currency'=>$currency,'price'=>min($values),'occupancy'=>array_search(min($values),$values,true),'lang'=>$code,'group'=>(string)(apply_filters('wpml_element_trid',null,$rate_id,'post_tour-rates')?:$rate_id)];
  }
  $status='current';$current=array_values(array_filter($candidates,static fn($r)=>$r['start']<=$now&&$r['end']>=$now));
  if(!$current){$status='upcoming';$starts=array_values(array_filter(array_column($candidates,'start'),static fn($v)=>$v>$now));$next=$starts?min($starts):null;$current=$next?array_values(array_filter($candidates,static fn($r)=>$r['start']===$next)):[];}
  $lang=apply_filters('wpml_current_language',null);$dedup=[];
  foreach($current as $r){$key=$r['group'];if(!isset($dedup[$key])||($r['lang']===$lang && $dedup[$key]['lang']!==$lang))$dedup[$key]=$r;}
  $current=array_values($dedup);
  $currency_groups=[];foreach($current as $r){$k=$r['currency'];if(!isset($currency_groups[$k])||$r['price']<$currency_groups[$k]['price'])$currency_groups[$k]=$r;}
  if($currency_groups)return ['source'=>'tour-rates','period'=>$status,'rates'=>$currency_groups,'cross_currency_comparison'=>false];
  // Any explicitly stopped public Tour Rate is a commercial suspension, not
  // merely a missing price source. Never bypass it with an old direct FROM.
  foreach($candidate_ids as $related_rate){
   if(get_post_type($related_rate)==='tour-rates'&&
      get_post_status($related_rate)==='publish'&&
      in_array(strtolower((string)get_post_meta($related_rate,'stop_sale',true)),['1','yes','true'],true))
    return new WP_Error('etg_rate_explicitly_stopped','Tour rate sale suspended');
  }
  // Draft/expired/nonmatching rates do not themselves become a valid quote.
  // Only the domain next_valid policy may authorize an indicative direct fallback.
  $policy=function_exists('shared_product_price_source_policy')
    ?shared_product_price_source_policy((string)get_post_meta($tour_id,'tour_mode',true))
    :['fallback'=>'strict'];
  if(is_wp_error($policy))return $policy;
  if(($policy['fallback']??'strict')!=='next_valid'&&$candidate_ids)
   return new WP_Error('etg_no_valid_tour_rate','No currently eligible Tour rate');
  $simple=get_post_meta($tour_id,'start_price',true);$curr=(string)get_post_meta($tour_id,'tour_base_currency',true);
  if(is_numeric($simple)&&(float)$simple>0&&preg_match('/^[A-Z]{3}$/D',$curr)&&array_key_exists($curr,get_woocommerce_currencies()))return ['source'=>'simple','period'=>'fallback','rates'=>[$curr=>['price'=>(float)$simple,'currency'=>$curr,'id'=>null]],'cross_currency_comparison'=>false];
  return new WP_Error('etg_price_unavailable','No valid rate or fallback');
 }
 public static function shortcode($atts) {
  $a=shortcode_atts(['tour_id'=>get_the_ID(),'date'=>''],$atts,'etg_dynamic_tour_price');$r=self::resolve($a['tour_id'],$a['date']?:null);
  if(is_wp_error($r))return '';
  $label=$r['period']==='upcoming'?__('Upcoming from','woocommerce'):__('From','woocommerce');
  $parts=[];foreach($r['rates'] as $currency=>$item){$parts[]='<span class="etg-price-prefix">'.esc_html($label).'</span> <strong class="etg-price-number">'.esc_html(number_format_i18n($item['price'],2)).'</strong> <span class="etg-price-code">'.esc_html($currency).'</span>';}
  return '<span class="etg-tour-price etg-price-native" data-price-source="'.esc_attr($r['source']).'" data-price-period="'.esc_attr($r['period']).'">'.implode(' / ',$parts).'</span>';
 }
}
// Register season before JetEngine Meta Boxes (init priority 10).
// Otherwise its admin term fields are skipped on both source and tenants.
add_action('init',['Travel_Tour_Rate_Display','register'],9);
add_shortcode('etg_dynamic_tour_price',['Travel_Tour_Rate_Display','shortcode']);

if (!class_exists('ETG_Tour_Rate_Display',false)) { class_alias(Travel_Tour_Rate_Display::class,'ETG_Tour_Rate_Display'); }
add_shortcode('travel_dynamic_tour_price',['Travel_Tour_Rate_Display','shortcode']);
