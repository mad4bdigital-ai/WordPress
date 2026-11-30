<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Tour Operator / DMC inventory gateway: read-only discovery and quote proposals.
 * Connector callbacks must be registered by trusted server code; no client URLs,
 * supplier credentials, publishing, checkout or booking mutations are accepted.
 */
function supplier_integrations(){
 $raw=apply_filters('booking_experience_supplier_integrations',[]);
 if(!is_array($raw))return new \WP_Error('supplier_registry_invalid');
 $suppliers=[];
 foreach($raw as $key=>$item){
  if(!is_array($item)||!isset($item['id'])||!is_string($item['id'])||
     !preg_match('/^[a-z][a-z0-9_-]{1,47}$/D',$item['id']))
   return new \WP_Error('supplier_registry_entry_invalid');
  $id=$item['id'];if(isset($suppliers[$id]))return new \WP_Error('supplier_registry_duplicate');
  $markets=$item['markets']??[];$categories=$item['categories']??[];
  if(!is_array($markets)||!is_array($categories)||count($markets)>100||count($categories)>20)
   return new \WP_Error('supplier_registry_scope_invalid');
  foreach($markets as $m)if(!is_string($m)||!preg_match('/^[A-Z]{2}$/D',$m))return new \WP_Error('supplier_market_invalid');
  foreach($categories as $c)if(!in_array($c,['tour','accommodation','transportation','activity','package'],true))return new \WP_Error('supplier_category_invalid');
  foreach(['catalog','quote'] as $fn)if(isset($item[$fn])&&!is_callable($item[$fn]))return new \WP_Error('supplier_callback_invalid');
  $suppliers[$id]=['id'=>$id,'name'=>sanitize_text_field((string)($item['name']??$id)),
   'active'=>($item['active']??false)===true,
   'marketing_authorized'=>($item['marketing_authorized']??false)===true,
   'markets'=>$markets,'categories'=>$categories,
   'catalog'=>$item['catalog']??null,'quote'=>$item['quote']??null];
 }
 return $suppliers;
}
function supplier_item_normalize($supplier,$row,$market,$language){
 if(!is_array($row)||!is_array($supplier))return null;
 $sku=(string)($row['supplier_product_id']??'');
 if(!preg_match('/^[A-Za-z0-9._:-]{1,96}$/D',$sku))return null;
 $type=(string)($row['product_type']??'');
 if(!in_array($type,['tour','accommodation','transportation','activity','package'],true)||
    !in_array($type,$supplier['categories'],true))return null;
 $title=sanitize_text_field((string)($row['title']??''));
 if($title===''||mb_strlen($title)>160)return null;
 $expires=(string)($row['content_expires_at']??'');
 if($expires!==''&&(strtotime($expires)===false||strtotime($expires)<=time()))return null;
 $licensed=($row['licensed_content']??false)===true;
 $approved=($row['marketing_approved']??false)===true;
 if(!$supplier['active']||!$supplier['marketing_authorized']||!$licensed||!$approved)return null;
 $reference=(string)($row['mapped_product_id']??'');
 $allowed=['tour'=>'tours-and-activities','accommodation'=>'properties',
  'transportation'=>'transportations','activity'=>'tours-and-activities'];
 $integration=null;
 if($reference!==''){
  if(!ctype_digit($reference)||!isset($allowed[$type])||
      get_post_type((int)$reference)!==$allowed[$type])return null;
  $integration=supplier_product_integration((int)$reference);
  if(is_wp_error($integration))return null;
 }
 return ['schema'=>'booking.supplier-listing.v1','supplier_id'=>$supplier['id'],
  'supplier_name'=>$supplier['name'],'supplier_product_id'=>$sku,
  'product_type'=>$type,'market'=>$market,'language'=>$language,
  'title'=>$title,'summary'=>mb_substr(sanitize_text_field((string)($row['summary']??'')),0,400),
  'mapped_product_id'=>$reference!==''?(int)$reference:null,
  'product_integration'=>$integration,
  'distribution_rights'=>'verified_by_connector','source_status'=>'externally_managed',
  'content_expires_at'=>$expires?:null,'pricing_status'=>'supplier_quote_required',
  'availability_status'=>'not_checked','checkout_ready'=>false];
}
function supplier_catalog_preview($market='EG',$language='en',$category='tour'){
 if(!is_string($market)||!preg_match('/^[A-Z]{2}$/D',$market)||
    !is_string($language)||!preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/D',$language)||
    !in_array($category,['tour','accommodation','transportation','activity','package'],true))
  return new \WP_Error('supplier_catalog_scope_invalid');
 $registry=supplier_integrations();if(is_wp_error($registry))return $registry;
 $items=[];$seen=[];$diagnostics=[];
 foreach($registry as $source){
  if(!$source['active']||!$source['marketing_authorized']||!in_array($market,$source['markets'],true)||
     !in_array($category,$source['categories'],true)||!$source['catalog'])continue;
  try{$rows=call_user_func($source['catalog'],['market'=>$market,'language'=>$language,'product_type'=>$category,'limit'=>15]);}
  catch(\Throwable $e){$diagnostics[$source['id']]='supplier_catalog_unavailable';continue;}
  if(is_wp_error($rows)||!is_array($rows)){$diagnostics[$source['id']]='supplier_catalog_invalid';continue;}
  foreach(array_slice($rows,0,15) as $row){
   $item=supplier_item_normalize($source,$row,$market,$language);
   if(!$item)continue;
   $identity=$source['id'].':'.$item['supplier_product_id'];
   if(isset($seen[$identity]))continue;
   $seen[$identity]=true;$items[]=$item;
  }
 }
 return ['schema'=>'booking.supplier-catalog.v1','market'=>$market,'language'=>$language,
  'product_type'=>$category,'items'=>array_slice($items,0,60),'diagnostics'=>$diagnostics,
  'currency_converted'=>false,'prices_approved'=>false,'checkout_ready'=>false];
}
function supplier_commercial_proposal($supplier_id,$sku,$date,$travelers,$rules=[],$market='EG'){
 if(!is_string($supplier_id)||!is_string($sku)||!preg_match('/^[A-Za-z0-9._:-]{1,96}$/D',$sku)||
   !is_string($date)||!transport_offer_date($date)||$date<wp_date('Y-m-d')||
   !is_array($travelers)||!is_array($rules)||!preg_match('/^[A-Z]{2}$/D',(string)$market))
  return new \WP_Error('supplier_quote_input_invalid');
 $adults=filter_var($travelers['adults']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]]);
 $children=filter_var($travelers['children']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>999]]);
 if($adults===false||$children===false)return new \WP_Error('supplier_traveler_count_invalid');
 $sources=supplier_integrations();if(is_wp_error($sources))return $sources;
 $source=$sources[$supplier_id]??null;
 if(!$source||!$source['active']||!$source['marketing_authorized']||!in_array($market,$source['markets'],true)||!$source['quote'])
  return new \WP_Error('supplier_quote_source_unavailable');
 $request=['supplier_product_id'=>$sku,'travel_date'=>$date,'adults'=>$adults,'children'=>$children,'market'=>$market];
 try{$quote=call_user_func($source['quote'],$request);}catch(\Throwable $e){return new \WP_Error('supplier_quote_unavailable');}
 if(is_wp_error($quote))return $quote;
 if(!is_array($quote)||($quote['supplier_product_id']??null)!==$sku||
   ($quote['travel_date']??null)!==$date||!isset($quote['currency'],$quote['purchase_cost']))
  return new \WP_Error('supplier_quote_identity_invalid');
 $expires=(string)($quote['expires_at']??'');
 if($expires!==''&&(strtotime($expires)===false||strtotime($expires)<=time()))return new \WP_Error('supplier_quote_expired');
 $currency=(string)$quote['currency'];$cost=$quote['purchase_cost'];
 if(!preg_match('/^[A-Z]{3}$/D',$currency)||!is_numeric($cost)||!is_finite((float)$cost)||
  (float)$cost<0||(float)$cost>1.0e9)return new \WP_Error('supplier_quote_cost_invalid');
 $receipt=['supplier_id'=>$supplier_id,'supplier_product_id'=>$sku,'travel_date'=>$date,
  'market'=>$market,'currency'=>$currency,'purchase_cost'=>(string)$cost,
  'supplier_quote_reference'=>sanitize_text_field((string)($quote['reference']??'')),
  'expires_at'=>$expires?:null,'travelers'=>$request];
 $hash=hash('sha256',wp_json_encode($receipt));
 $proposal=null;
 if($rules){
  $proposal=supplier_price_proposal(['supplier_sku'=>$sku,
   'product_type'=>'external_supplier','currency'=>$currency,'travel_date'=>$date,'cost'=>$cost],$rules);
  if(is_wp_error($proposal))return $proposal;
 }
 return ['schema'=>'booking.supplier-quote-proposal.v1','receipt'=>$receipt,'receipt_sha256'=>$hash,
  'repricing_engine'=>'supplier-pricing-adapter','commercial_proposal'=>$proposal,
  'status'=>$proposal?'pending_approval':'cost_received_awaiting_markup_policy',
  'currency_conversion'=>'not_performed','supplier_inventory'=>'unverified',
  'content_publishable'=>false,'price_approved'=>false,
  'booking_authorized'=>false,'checkout_ready'=>false];
}
/** Display licensed and explicitly approved supplier catalog entries, never sell quotes. */
add_shortcode('booking_supplier_catalog',static function($atts){
 $a=shortcode_atts(['market'=>'','language'=>'','type'=>'tour'],$atts);
 $market=$a['market']!==''?$a['market']:apply_filters('booking_experience_supplier_market','EG');
 $wpml=apply_filters('wpml_current_language',null);
 $language=$a['language']!==''?$a['language']:(is_string($wpml)&&$wpml!==''?$wpml:substr(get_locale(),0,2));
 $catalog=supplier_catalog_preview((string)$market,(string)$language,$a['type']);
 if(is_wp_error($catalog)||!$catalog['items'])return '';
 $html='<section class="booking-supplier-catalog" aria-label="'.esc_attr__('Partner travel experiences','woocommerce').'">';
 foreach($catalog['items'] as $item){
  $service=match($item['product_type']){'tour','activity','package'=>'tours',
   'accommodation'=>'properties','transportation'=>'transportations'};
  if(function_exists('service_visible_in_current_page')&&!service_visible_in_current_page($service))continue;
  $html.='<article class="booking-supplier-offer"><h3>'.esc_html($item['title']).'</h3>';
  $html.='<p>'.esc_html($item['summary']).'</p>';
  $local=absint($item['mapped_product_id']??0);
  $allowed=['tour'=>'tours-and-activities','accommodation'=>'properties',
   'transportation'=>'transportations'];
  $expected=$allowed[$item['product_type']]??null;
  $valid=$local&&$expected&&get_post_type($local)===$expected&&
   get_post_status($local)==='publish'&&get_post_field('post_password',$local)===''&&
   get_post_meta($local,'_booking_experience_qa_pricing_fixture',true)==='';
  if($valid&&function_exists('service_visibility_active')){
   $service=$item['product_type']==='tour'?'tours':
      ($item['product_type']==='accommodation'?'properties':'transportations');
   $valid=service_visibility_active($service);
  }
  if($valid)$html.='<p><a href="'.esc_url(get_permalink($local)).'">'.
   esc_html__('View experience details','woocommerce').'</a></p>';
  $html.='<p><small>'.esc_html__('Operated by','woocommerce').': '.esc_html($item['supplier_name']).'</small></p>';
  $html.='<small>'.esc_html__('Price and availability on request','woocommerce').'</small></article>';
 }
 return $html.'</section>';
});
/** Admin-only preview of supplier quotes. No write, cron, bookings or checkout endpoints. */
add_action('rest_api_init',static function(){
 register_rest_route('booking-experience/v1','/supplier-catalog-preview',[
  'methods'=>\WP_REST_Server::READABLE,
  'permission_callback'=>static fn()=>current_user_can('edit_posts'),
  'callback'=>static function($req){$result=supplier_catalog_preview((string)($req['market']??'EG'),
   (string)($req['language']??'en'),(string)($req['type']??'tour'));
   return is_wp_error($result)?new \WP_Error($result->get_error_code(),'Invalid supplier catalog',['status'=>422]):rest_ensure_response($result);}
 ]);
});
