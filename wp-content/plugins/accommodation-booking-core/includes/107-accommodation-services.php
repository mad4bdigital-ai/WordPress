<?php
/** Accommodation services classification: descriptive taxonomy is not a price catalog. */
if (!defined('ABSPATH')) return;
function abk_accommodation_services_catalog($unit_id){
 $nested=abk_nested_map();if(is_wp_error($nested))return $nested;
 $unit_id=absint($unit_id);
 if(get_post_type($unit_id)!=='units')return new WP_Error('stay_services_unit_invalid');
 $included=[];
 foreach(['amenities','board-type'] as $tax){
  $terms=wp_get_post_terms($unit_id,$tax);
  if(is_wp_error($terms))return $terms;
  foreach($terms as $term)$included[]=['taxonomy'=>$tax,'term_id'=>(int)$term->term_id,'label'=>$term->name,'classification'=>'descriptive_unpriced'];
 }
 $optional=abk_meta($unit_id,'unit_services');
 if($optional===''||$optional===null)$optional=[];
 if(!is_array($optional))return new WP_Error('stay_services_catalog_invalid');
 $verified=[];
 foreach($optional as $row){
  if(!is_array($row)||!preg_match('/^[a-z0-9_-]{2,60}$/',(string)($row[$nested['service_code']]??'')))return new WP_Error('stay_service_code_invalid');
  if(!class_exists('Shared_Extra_Unit_V1')||
     !in_array($row[$nested['service_basis']]??null,Shared_Extra_Unit_V1::BASES,true))
    return new WP_Error('stay_service_basis_invalid');
  if(!is_numeric($row[$nested['service_price']]??null)||(float)$row[$nested['service_price']]<0||!preg_match('/^[A-Z]{3}$/',(string)($row[$nested['service_currency']]??'')))return new WP_Error('stay_service_price_invalid');
  $termId=absint($row['unit_amenity_term_id']??0);
  if($termId){
   if(!class_exists('Shared_Property_Amenity_Offers')||
      !Shared_Property_Amenity_Offers::canonical_term($termId))
     return new WP_Error('stay_service_amenity_term_invalid');
  }
  $verified[]=['code'=>$row[$nested['service_code']],
   'amount'=>(float)$row[$nested['service_price']],
   'currency'=>$row[$nested['service_currency']],
   'basis'=>$row[$nested['service_basis']],
   'canonical_amenity_term_id'=>$termId?
      Shared_Property_Amenity_Offers::canonical_term($termId):0,
   'status'=>'catalog_only_not_added_to_quote'];
 }
 return ['unit_id'=>$unit_id,'descriptive'=>$included,'optional_services'=>$verified,'pricing_activation'=>false,'checkout_ready'=>false];
}
