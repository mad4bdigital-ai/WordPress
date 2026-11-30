<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/**
 * Neutral compatibility boundary for JetEngine CPT <-> WooCommerce product mapping.
 * Never registers a second WooCommerce product or enables unsupported CPTs.
 * CPT Woo Integration remains the sole bridge for product identity/data store.
 */
function supplier_product_integration($id,$public_only=true){
 $id=absint($id);
 $type=get_post_type($id);
 $known=['tour'=>'tours-and-activities','accommodation'=>'properties',
  'transportation'=>'transportations','activity'=>'tours-and-activities'];
 if(!$id||!in_array($type,array_values($known),true))
  return new \WP_Error('supplier_product_type_not_supported');
 $post=get_post($id);
 if(!$post||!in_array($post->post_status,['publish','draft','pending','private'],true)||
  get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')
  return new \WP_Error('supplier_product_invalid');
 if($public_only&&($post->post_status!=='publish'||$post->post_password!==''))
  return new \WP_Error('supplier_product_not_public');
 $supported=function_exists(__NAMESPACE__.'\\booking_experience_cpt_supported')&&
  booking_experience_cpt_supported($type);
 $product=$supported&&function_exists('wc_get_product')?wc_get_product($id):false;
 if($supported&&(!$product||!$product instanceof \WC_Product))
  return new \WP_Error('supplier_cpt_woo_mapping_incomplete');
 // CPTWoo knows how to expose the product to WooCommerce. Its raw price is
 // not an approved booking price; Rate Engines & source arbitration own that.
 $pricing_owner=match($type){
  'tours-and-activities'=>'tour-rates',
  'properties'=>'property-rates',
  'transportations'=>'transport-rates'
 };
 return ['post_id'=>$id,'post_type'=>$type,'cpt_woo_integrated'=>(bool)$supported,
  'wc_readable'=>(bool)$product,'wc_product_id'=>$product?$product->get_id():null,
  'pricing_owner'=>$pricing_owner,'pricing_authority'=>'domain_rate_engine',
  'product_data_authority'=>'jetengine_cpt',
  'import_owner'=>'wp_all_import_or_governed_connector',
  'content_status'=>$public_only?'published_local_cpt':'import_staging_cpt',
  'availability_confirmed'=>false,'price_approved'=>false,
  'checkout_ready'=>false];
}
/**
 * Price proposal adapter: downstream code only sees neutral contracts.
 * A legacy implementation remains optional and is not an authority to publish.
 */
function supplier_price_proposal($input,$rules){
 if(!is_array($input)||!is_array($rules))return new \WP_Error('supplier_markup_payload_invalid');
 // A registry-owned provider may eventually replace this implementation.
 $callback=apply_filters('booking_experience_supplier_pricing_callback',null);
 if($callback!==null&&!is_callable($callback))return new \WP_Error('supplier_pricing_provider_invalid');
 if($callback===null)return new \WP_Error('supplier_pricing_provider_missing');
 try{$result=call_user_func($callback,$input,$rules);}
 catch(\Throwable $e){return new \WP_Error('supplier_price_proposal_unavailable');}
 if(is_wp_error($result))return new \WP_Error('supplier_markup_policy_rejected');
 if(!is_array($result)||($result['status']??'')!=='pending_approval'||
  ($result['published']??true)!==false||
  !is_numeric($result['proposed_sell_price']??null)||
  !is_finite((float)$result['proposed_sell_price']))
  return new \WP_Error('supplier_markup_contract_invalid');
 return $result;
}
/**
 * Explicit-only WPAI stage analyzer. Call from importer configuration or a
 * governed import worker; NO automatic postmeta/price publishing side effect.
 * WP All Import hook `pmxi_saved_post` can invoke this function in an opt-in flow.
 */
function supplier_import_preflight($post_id,$supplier_id,$supplier_sku,$payload=[]){
 $id=absint($post_id);
 $mapping=supplier_product_integration($id,false);
 if(is_wp_error($mapping))return $mapping;
 if(!is_string($supplier_id)||!preg_match('/^[a-z][a-z0-9_-]{1,47}$/D',$supplier_id)||
  !is_string($supplier_sku)||!preg_match('/^[A-Za-z0-9._:-]{1,96}$/D',$supplier_sku)||
  !is_array($payload))return new \WP_Error('supplier_import_identity_invalid');
 $price=array_key_exists('purchase_cost',$payload)?$payload['purchase_cost']:null;
 $currency=$payload['currency']??null;
 $costValid=$price!==null&&is_numeric($price)&&is_finite((float)$price)&&(float)$price>=0&&
  is_string($currency)&&preg_match('/^[A-Z]{3}$/D',$currency);
 return ['schema'=>'booking.supplier-import-preflight.v1','post_id'=>$id,
  'supplier_id'=>$supplier_id,'supplier_product_id'=>$supplier_sku,
  'product_integration'=>$mapping,
  'price_input_valid'=>$costValid,'markup_policy_required'=>true,
  'import_mode'=>'stage_for_review','review_required'=>true,
  'publication_authorized'=>false,'price_approved'=>false,
  'checkout_ready'=>false];
}
