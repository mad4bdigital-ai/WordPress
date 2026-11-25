<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;

/**
 * Generic WooCommerce/CPT product market-price preview. This is not the Tour
 * booking engine: Tours must pass travel-date/Rate/season/Group validations.
 */
function market_product_preview($id){
 $id=(int)$id;
 if(!$id||!function_exists('wc_get_product')||!function_exists('shared_product_market_price_apply'))
  return new \WP_Error('market_product_preview_unavailable');
 $type=get_post_type($id);
 if(in_array($type,['tour-rates','tours-and-activities'],true))
  return new \WP_Error('market_product_tour_requires_booking_configuration');
 $supported=($type==='product')||
  (function_exists('booking_experience_cpt_supported')&&booking_experience_cpt_supported($type));
 if(!$supported)return new \WP_Error('market_product_not_woo_integrated');
 if(get_post_status($id)!=='publish')return new \WP_Error('market_product_not_published');
 $product=wc_get_product($id);
 if(!$product instanceof \WC_Product)return new \WP_Error('market_product_woo_mapping_unavailable');
 $price=$product->get_price();
 if(!is_scalar($price)||!is_numeric($price)||!is_finite((float)$price)||(float)$price<=0)
   return new \WP_Error('market_product_price_not_configured');
 $currency=get_woocommerce_currency();
 if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))
  return new \WP_Error('market_product_currency_invalid');
 $price=round((float)$price,2);
 $adjusted=shared_product_market_price_apply($id,null,$price,$currency);
 if(is_wp_error($adjusted))return $adjusted;
 $preset=pricing_preset_apply($id,null,$adjusted['amount'],$currency,
  ['legacy_receipts'=>['market_pricing'=>$adjusted['receipt']??null]]);
 if(is_wp_error($preset))return $preset;
 return ['product_id'=>$id,'post_type'=>$type,'currency'=>$currency,'original_price'=>$price,
  'preview_price'=>$preset['amount'],'market_status'=>$adjusted['status'],
  'market_rule_receipt'=>$adjusted['receipt']??null,
  'preset_status'=>$preset['status'],'preset_receipts'=>$preset['receipts'],
  'status'=>'preview_only_no_cart_or_checkout_authority'];
}
