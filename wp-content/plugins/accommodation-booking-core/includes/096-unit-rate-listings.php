<?php
/** Read-only Unit Rate listing adapter: verified post metadata and rate provenance. */
if(!defined('ABSPATH'))return;
function abk_unit_rate_listing($unit_id,$property_id=0){
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 $unit_id=absint($unit_id);$property_id=absint($property_id);
 if(get_post_type($unit_id)!==$map['unit_post_type']||get_post_status($unit_id)!=='publish')return new WP_Error('unit_listing_invalid_unit');
 if($property_id && (get_post_type($property_id)!==$map['property_post_type']||get_post_status($property_id)!=='publish'))return new WP_Error('unit_listing_invalid_property');
 $meta=abk_meta_map();if(is_wp_error($meta))return $meta;
 $rates=get_posts(['post_type'=>$map['rate_post_type'],'post_status'=>'publish','numberposts'=>100,
  'orderby'=>'ID','order'=>'ASC','suppress_filters'=>true,
  'meta_query'=>[['key'=>$meta['related_unit'],'value'=>$unit_id,'compare'=>'=','type'=>'NUMERIC']]]);
 if(count($rates)===100)return new WP_Error('unit_listing_result_limit_reached');
 $items=[];
 foreach($rates as $rate){
  if(absint(abk_meta($rate->ID,'related_unit'))!==$unit_id)continue;
  $linked_property=absint(abk_meta($rate->ID,'related_property'));
  if(!$linked_property||($property_id&&$linked_property!==$property_id))continue;
  if(get_post_type($linked_property)!==$map['property_post_type']||get_post_status($linked_property)!=='publish')continue;
  global $wpdb;
  $table=$wpdb->prefix.$map['relation_table_suffix'];
  $relation=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$table` WHERE rel_id=%d AND parent_object_id=%d AND child_object_id=%d",(int)$map['relation_id'],$linked_property,$unit_id));
  if($relation!==1)continue;
  if(abk_meta($rate->ID,'rate_stop_sale'))continue;
  $basis=abk_meta($rate->ID,'price_unit');
  $allowed_bases=abk_effective_price_units($linked_property,$unit_id);
  if(is_wp_error($allowed_bases)||!in_array($basis,$allowed_bases,true))continue;
  $display=abk_price_display_from_rate($rate->ID);
  if(is_wp_error($display))continue;
  $min=abk_meta($rate->ID,'min_nights');$max=abk_meta($rate->ID,'max_nights');
  $board=abk_meta($rate->ID,'rate_board');
  $items[]=['min_nights'=>$min,'max_nights'=>$max,'board'=>$board,'rate_id'=>$rate->ID,'unit_id'=>$unit_id,'property_id'=>$linked_property,
   'title'=>get_the_title($rate),'display'=>$display,'start'=>abk_meta($rate->ID,'rate_start'),
   'end'=>abk_meta($rate->ID,'rate_end'),'status'=>'read_only_not_availability_certified'];
 }
 return $items;
}
/** Filter only already verified unit-rate results; invalid inputs fail closed. */
function abk_filter_unit_rate_items($items,$filters){
 if(!is_array($items)||!is_array($filters))return new WP_Error('unit_rate_filter_invalid');
 $basis=(string)($filters['price_unit']??'');
 $date=(string)($filters['stay_date']??'');
 $range_from=(string)($filters['stay_range_from']??'');$range_to=(string)($filters['stay_range_to']??'');
 $nights=(string)($filters['nights']??'');
 $adults=(string)($filters['adults']??'');
 $children=(string)($filters['children']??'');
 $board=(string)($filters['board']??'');
 if($basis!==''){
  $choices=abk_price_unit_choices();
  if(is_wp_error($choices)||!isset($choices['values'][$basis]))return new WP_Error('unit_rate_filter_basis_invalid');
 }
 if($date!=='' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!($dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date))||$dt->format('Y-m-d')!==$date))return new WP_Error('unit_rate_filter_date_invalid');
 if($range_from!==''||$range_to!==''){
  if($range_from===''||$range_to==='')return new WP_Error('unit_rate_range_invalid');
  foreach([$range_from,$range_to] as $value){
   $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
   if(!$dt||$dt->format('Y-m-d')!==$value)return new WP_Error('unit_rate_range_invalid');
  }
  if($range_from>$range_to)return new WP_Error('unit_rate_range_invalid');
 }
 if($nights!=='' && (filter_var($nights,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>365]])===false))return new WP_Error('unit_rate_filter_nights_invalid');
 foreach(['adults'=>$adults,'children'=>$children] as $name=>$value)if($value!==''&&filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$name==='adults'?1:0,'max_range'=>50]])===false)return new WP_Error('unit_rate_filter_occupancy_invalid');
 if($board!==''){
  if(!ctype_digit($board))return new WP_Error('unit_rate_filter_board_invalid');
  $term=get_term((int)$board,'board-type');
  if(!($term instanceof WP_Term))return new WP_Error('unit_rate_filter_board_invalid');
 }

 return array_values(array_filter($items,static function($item)use($basis,$date,$range_from,$range_to,$nights,$adults,$children,$board){
  $id=(int)$item['rate_id'];
  if($basis!==''&&abk_meta($id,'price_unit')!==$basis)return false;
  if($date!=='' && ($date<(string)$item['start']||$date>(string)$item['end']))return false;
  if($range_from!==''&&($range_from<(string)$item['start']||$range_to>(string)$item['end']))return false;
  if($nights!==''&&((int)$nights<(int)$item['min_nights']||(int)$nights>(int)$item['max_nights']))return false;
  if($adults!==''&&((int)abk_meta($id,'max_adults')<(int)$adults))return false;
  if($children!==''&&((int)abk_meta($id,'max_children')<(int)$children))return false;
  if($board!==''&&(string)abk_meta($id,'rate_board')!==$board)return false;

  return true;
 }));
}
/** HTML for already verified items; rendering is not request authorization. */
function abk_render_verified_unit_rate_items($items){
 if(!is_array($items))return '';
 $html='';
 $html.='<div class="abk-unit-rates" data-abk-read-only="true">';
 if(!$items)$html.='<p class="abk-unit-rates-empty">No matching verified rates.</p>';
 foreach($items as $item){
  $html.='<details class="abk-unit-rate"><summary><strong>'.esc_html($item['title']).'</strong> <span class="abk-unit-rate-price">'.esc_html($item['display']).'</span></summary>';
  $html.='<div class="abk-unit-rate-validity">'.abk_render_display_date($item['start']).' – '.abk_render_display_date($item['end']).'</div>';
  $html.='<dl class="abk-unit-rate-terms"><dt>Minimum nights</dt><dd>'.esc_html((string)$item['min_nights']).'</dd><dt>Maximum nights</dt><dd>'.esc_html((string)$item['max_nights']).'</dd></dl>';
  if($item['board']!==''){$term=get_term(absint($item['board']),'board-type');if($term instanceof WP_Term)$html.='<p class="abk-unit-rate-board">'.esc_html($term->name).'</p>';}
  $html.='<p class="abk-rate-notice">Indicative rate only. Availability and booking require verification.</p></details>';
 }
 return $html.'</div>';
}
add_shortcode('abk_unit_rates',static function($atts){
 if(function_exists('service_visible_in_current_page')&&!service_visible_in_current_page('properties'))return '';
 $a=shortcode_atts(['unit_id'=>0,'property_id'=>0,'price_unit'=>'','stay_date'=>'','stay_range_from'=>'','stay_range_to'=>'','nights'=>'','filter_form'=>'no','adults'=>'','children'=>'','board'=>''],is_array($atts)?$atts:[],'abk_unit_rates');
 $id=absint($a['unit_id']);if(!$id && get_post_type(get_the_ID())==='units')$id=get_the_ID();
 if($a['filter_form']==='yes'){
  foreach(['price_unit','stay_date','nights','adults','children','board'] as $field){
   $key='abk_'.$field;
   if(isset($_GET[$key])&&is_scalar($_GET[$key]))$a[$field]=sanitize_text_field(wp_unslash($_GET[$key]));
  }
 }
 $items=abk_unit_rate_listing($id,$a['property_id']);
 $items=is_wp_error($items)?$items:abk_filter_unit_rate_items($items,$a);
 if(is_wp_error($items))return '';
 if(!$items && $a['filter_form']!=='yes')return '';
 $html='';
 if($a['filter_form']==='yes'){
  $choices=abk_price_unit_choices();
  if(is_wp_error($choices))return '';
  $html.='<form class="abk-unit-rate-filters" method="get" aria-label="Filter unit rates" data-abk-unit="'.esc_attr((string)$id).'" data-abk-nonce="'.esc_attr(wp_create_nonce('abk_unit_rates_'.$id)).'">';
  $html.='<label>Price basis <select name="abk_price_unit"><option value="">All price units</option>';
  foreach($choices['values'] as $value=>$label)$html.='<option value="'.esc_attr($value).'"'.selected($a['price_unit'],$value,false).'>'.esc_html($label).'</option>';
  $html.='</select></label>';
  $html.='<label>Stay date <input type="date" name="abk_stay_date" value="'.esc_attr($a['stay_date']).'"></label>';
  $html.='<label>Nights <input type="number" name="abk_nights" min="1" max="365" value="'.esc_attr($a['nights']).'"></label>';
  $html.='<label>Adults <input type="number" name="abk_adults" min="1" max="50" value="'.esc_attr($a['adults']).'"></label>';
  $html.='<label>Children <input type="number" name="abk_children" min="0" max="50" value="'.esc_attr($a['children']).'"></label>';
  $terms=get_terms(['taxonomy'=>'board-type','hide_empty'=>false]);
  if(!is_wp_error($terms)&&$terms){
   $html.='<label>Meal plan <select name="abk_board"><option value="">All meal plans</option>';
   foreach($terms as $term)$html.='<option value="'.esc_attr((string)$term->term_id).'"'.selected((string)$a['board'],(string)$term->term_id,false).'>'.esc_html($term->name).'</option>';
   $html.='</select></label>';
  }
  if($id)$html.='<input type="hidden" name="abk_unit_id" value="'.esc_attr((string)$id).'">';
  $html.='<button type="submit">Apply filters</button></form>';
 }
 return $html.abk_render_verified_unit_rate_items($items);
});
