<?php
if(!defined('ABSPATH'))return;
/** Price-unit source from the declared JetEngine field and its existing Glossary. */
function abk_price_unit_choices(){
 $map=abk_entity_map();$meta=abk_meta_map();if(is_wp_error($map))return $map;if(is_wp_error($meta))return $meta;
 if(!function_exists('jet_engine')||!isset(jet_engine()->cpt->data,jet_engine()->glossaries->data))return new WP_Error('price_unit_glossary_unavailable');
 $id=0;
 foreach((array)jet_engine()->cpt->data->get_items() as $item){
  if(($item['slug']??'')!==$map['rate_post_type'])continue;
  foreach((array)maybe_unserialize($item['meta_fields']??[]) as $field)
   if(($field['name']??'')===$meta['price_unit']&&($field['options_source']??'')==='glossary')$id=absint($field['glossary_id']??0);
 }
 if(!$id)return new WP_Error('price_unit_not_glossary_backed');
 foreach((array)jet_engine()->glossaries->data->get_items() as $gl){
  if(absint($gl['id']??0)!==$id)continue;
  $choices=[];
  foreach((array)maybe_unserialize($gl['meta_fields']??[]) as $row){
   $v=$row['value']??null;if(is_string($v)&&preg_match('/^[a-z0-9_]{2,40}$/',$v))$choices[$v]=(string)($row['label']??$v);
  }
  return $choices?['id'=>$id,'values'=>$choices]:new WP_Error('price_unit_glossary_empty');
 }
 return new WP_Error('price_unit_glossary_missing');
}
/** Optional explicit margin per unit, no silent override of stored selling prices. */
function abk_margin_preview($unit,$quantity,$supplier_unit_cost,$currency){
 $configuration=apply_filters('abk_margin_policy',[]);
 if(!is_array($configuration))return new WP_Error('margin_policy_invalid');
 $rule=$configuration[$unit]??$configuration['__default']??null;
 if($rule===null)return new WP_Error('margin_policy_not_configured');
 if(!is_array($rule)||!in_array($rule['type']??null,['percent','fixed'],true)
  ||!isset($rule['value'])||!is_numeric($rule['value'])||!is_finite((float)$rule['value'])||(float)$rule['value']<0
  ||!is_int($quantity)||$quantity<1||!is_numeric($supplier_unit_cost)||!is_finite((float)$supplier_unit_cost)||(float)$supplier_unit_cost<0
  ||!is_string($currency)||!preg_match('/^[A-Z]{3}$/',$currency))return new WP_Error('margin_policy_invalid');
 if(isset($rule['currency'])&&$rule['currency']!==$currency)return new WP_Error('margin_currency_mismatch');
 $cost=(float)$supplier_unit_cost*$quantity;
 $margin=$rule['type']==='percent'?$cost*(float)$rule['value']/100:(float)$rule['value']*$quantity;
 return ['unit'=>$unit,'quantity'=>$quantity,'supplier_cost'=>round($cost,2),'margin_type'=>$rule['type'],
  'margin_value'=>(float)$rule['value'],'margin_amount'=>round($margin,2),'selling_total'=>round($cost+$margin,2),
  'currency'=>$currency,'source'=>isset($configuration[$unit])?'unit_margin_policy':'default_margin_policy','checkout_ready'=>false];
}
