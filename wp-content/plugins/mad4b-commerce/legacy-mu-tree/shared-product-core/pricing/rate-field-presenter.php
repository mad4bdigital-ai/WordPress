<?php
/** Render legacy listing field via audience-aware core quote resolution. */
if (!defined('ABSPATH')) return;
function pricing_rate_field_html($id,$field,$role='current'){
 if(!preg_match('/^(egyptians_)?(single|double|triple)_(sale_)?price$/D',$field,$m)||!in_array($role,['current','sale','previous'],true))return '';
 $audience=$m[1]==='egyptians_'?'egyptians':'general';
 $quote=pricing_audience_quote($id,$audience,$m[2]);
 if(($quote['status']??null)!=='available')return '';
 if(empty($quote['rate_id']))$quote['rate_id']=(int)$id;
 // Preserve legacy Elementor's mutually exclusive regular/sale/strikethrough positions.
 if($role==='current'&&$quote['discounted'])return '';
 if(($role==='sale'||$role==='previous')&&!$quote['discounted'])return '';
 $markup=pricing_audience_display($quote,$role==='previous'?'regular':($role==='current'?'regular':'sale'));
 if($markup==='')return '';
 $base_amt=$role==='sale'?($quote['sale']??$quote['final']??$quote['regular']??''):($quote['regular']??$quote['final']??'');$base_cur=is_string($quote['currency']??null)?$quote['currency']:'';$disp_cur=function_exists('pricing_display_currency')?pricing_display_currency():$base_cur;if(is_numeric($base_amt)&&function_exists('pricing_currency_convert')&&function_exists('pricing_apply_charm_if_enabled')){$cv=pricing_currency_convert((float)$base_amt,$quote['source_currency']??$base_cur,$disp_cur);if($cv!==null){$base_amt=pricing_apply_charm_if_enabled($cv,$disp_cur,(int)$id);$base_cur=$disp_cur;}}$attrs=' data-mad4b-hotel-delta-target="1" data-pricing-role="tour_rate_price" data-mad4b-occupancy="'.esc_attr($m[2]).'"'.(is_numeric($base_amt)?' data-mad4b-base-amount="'.esc_attr((string)(float)$base_amt).'"':'').($base_cur!==''?' data-mad4b-currency="'.esc_attr($base_cur).'"':'');return $role==='previous'?'<del class="pricing-previous">'.$markup.'</del>':'<span class="pricing-field-amount"'.$attrs.'>'.$markup.'</span>';
}
add_shortcode('pricing_rate_field',static function($args){$a=shortcode_atts(['field'=>'','role'=>'current','rate_id'=>0],$args);return pricing_rate_field_html(absint($a['rate_id'])?:get_the_ID(),sanitize_key($a['field']),sanitize_key($a['role']));});
