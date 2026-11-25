<?php
namespace BookingExperience;
if (!defined('ABSPATH')) return;
require_once __DIR__.'/transport-route-readiness-v1.php';
/** Source-owned nonfinancial extras; no global Term prices or orders. */
final class Transport_Extras_V1 {
 const META='_booking_experience_transport_extras_v1';
 const BASES=['per_booking','per_trip','per_day','per_vehicle','per_person',
  'per_leg','per_bag','per_stop','per_waiting_hour','per_use'];
 static function rows($rate){
  $rows=get_post_meta(absint($rate),self::META,true);
  return is_array($rows)?$rows:[];
 }
 static function valid($rows){
  if(!is_array($rows)||count($rows)>45)return new \WP_Error('transport_extras_catalog_invalid');
  $out=[];$seen=[];
  foreach($rows as $r){
   if(!is_array($r))return new \WP_Error('transport_extra_invalid');
   $code=$r['code']??null;$mode=$r['mode']??null;$basis=$r['basis']??null;
   $pay=$r['fulfillment']??'prebook';$max=$r['max_quantity']??1;
   if(!is_string($code)||!preg_match('/^[a-z][a-z0-9_-]{1,63}$/D',$code)||isset($seen[$code])||
      !in_array($mode,['included','paid','on_request'],true)||
      !in_array($basis,self::BASES,true)||!in_array($pay,['prebook','pay_at_provider'],true)||
      !is_int($max)||$max<1||$max>100)
    return new \WP_Error('transport_extra_schema_invalid');
   $seen[$code]=true;
   $amount=$r['amount']??null;$currency=strtoupper((string)($r['currency']??''));
   if($mode==='paid'&&(!is_numeric($amount)||!is_finite((float)$amount)||
      (float)$amount<=0||!preg_match('/^[A-Z]{3}$/D',$currency)))
    return new \WP_Error('transport_extra_tariff_invalid');
   if($mode==='included'&&$pay==='pay_at_provider')return new \WP_Error('transport_extra_included_settlement_invalid');
   $tid=absint($r['amenity_term_id']??0);
   if($tid&&!term_exists($tid,'amenities'))return new \WP_Error('transport_extra_amenity_not_found');
   $out[]=['code'=>$code,'label'=>sanitize_text_field((string)($r['label']??$code)),
     'mode'=>$mode,'basis'=>$basis,'fulfillment'=>$pay,'max_quantity'=>$max,
     'amount'=>$mode==='paid'?(float)$amount:null,'currency'=>$mode==='paid'?$currency:'',
     'amenity_term_id'=>$tid];
  }
  return $out;
 }
 static function quote_catalog($offers,$selection,$context,$currency){
  $offers=self::valid($offers);if(is_wp_error($offers))return $offers;
  if(!is_array($selection)||!array_is_list($selection)||count($selection)>30||
     !preg_match('/^[A-Z]{3}$/D',(string)$currency))
   return new \WP_Error('transport_extra_selection_invalid');
  $known=[];foreach($offers as $r)$known[$r['code']]=$r;
  $seen=[];$termSeen=[];$lines=[];$total=0;
  foreach($selection as $r){
   if(!is_array($r)||array_diff(array_keys($r),['code','quantity'])||
      !is_string($r['code']??null)||!is_int($r['quantity']??null)||
      $r['quantity']<1||$r['quantity']>100)return new \WP_Error('transport_extra_selection_invalid');
   $key=$r['code'];$quantity=$r['quantity'];
   if(isset($seen[$key])||!isset($known[$key]))return new \WP_Error('transport_extra_unavailable_or_duplicate');
   $seen[$key]=true;$offer=$known[$key];$term=$offer['amenity_term_id'];
   if($quantity>$offer['max_quantity'])return new \WP_Error('transport_extra_quantity_over_limit');
   if($term&&isset($termSeen[$term]))return new \WP_Error('transport_extra_duplicate_amenity');
   if($term)$termSeen[$term]=true;
   if($offer['mode']==='on_request')return new \WP_Error('transport_extra_supplier_quote_required');
   $line=['kind'=>'transport_extra','code'=>$key,'amount'=>0.0,'currency'=>$currency,
       'quantity'=>$quantity,'basis'=>$offer['basis'],'fulfillment'=>$offer['fulfillment']];
   if($offer['mode']==='included')$line['status']='included';
   elseif($offer['fulfillment']==='pay_at_provider'){
    $line['status']='pay_at_provider_not_precharged';
    $line['indicative_source_amount']=$offer['amount'];
    $line['source_currency']=$offer['currency'];
   }else{
    if(!class_exists('Shared_Extra_Unit_V1')||
       !method_exists('Shared_Extra_Unit_V1','quote_transport'))
      return new \WP_Error('transport_extra_calculator_missing');
    $q=\Shared_Extra_Unit_V1::quote_transport($offer['amount'],$offer['currency'],
       $currency,$offer['basis'],$context,$quantity);
    if(is_wp_error($q))return $q;
    $line['amount']=$q['amount'];$line['status']='nonbinding_preview';
    $line['price_receipt']=$q;$total=round($total+$q['amount'],2);
   }
   $lines[]=$line;
  }
  return ['provider'=>'transport_extras_v1','lines'=>$lines,'addon_total'=>$total,
    'currency'=>$currency,'tax_calculated'=>false,'supplier_verified'=>false,
    'age_tariffs_verified'=>false,'checkout_ready'=>false,'status'=>'preview_only'];
 }
 static function quote_rate($rate,$product,$selection,$quantities,$unit,$currency){
  if(get_post_type($rate)!=='transport-rates'||
     (int)get_post_meta($rate,'source_post_id',true)!==transport_rate_canonical_parent($product))
   return new \WP_Error('transport_extra_rate_binding_invalid');
  $rows=self::rows($rate);$offers=self::valid($rows);
  if(is_wp_error($offers))return $offers;
  foreach($offers as $offer)if($offer['amenity_term_id']&&
   !has_term($offer['amenity_term_id'],'amenities',$product))
   return new \WP_Error('transport_extra_unassigned_amenity');
  $ctx=['bookings'=>1,'trips'=>(int)($quantities['trips']??1),
    'days'=>(int)($quantities['days']??0),'vehicles'=>(int)($quantities['vehicles']??0),
    'persons'=>(int)($quantities['persons']??0),'legs'=>0];
  if(function_exists(__NAMESPACE__.'\\transport_itinerary_data')){
   $it=transport_itinerary_data($product);
   if(!is_wp_error($it)&&!empty($it['from'])&&!empty($it['to'])&&
     !empty($it['direction_consistent']))$ctx['legs']=1;
  }
  return self::quote_catalog($offers,$selection,$ctx,$currency);
 }
 const MARKET_META='_booking_experience_transport_market_rates_v1';
 static function market_rows($rate){
  $rows=get_post_meta(absint($rate),self::MARKET_META,true);
  return is_array($rows)?$rows:[];
 }
 static function validate_market($rows){
  if(!is_array($rows)||count($rows)>30)return new \WP_Error('transport_market_rules_invalid');
  $out=[];$seen=[];
  foreach($rows as $row){
   if(!is_array($row)||array_diff(array_keys($row),['profile_id','enabled','mode','amount','currency']))
    return new \WP_Error('transport_market_rule_shape_invalid');
   $profile=sanitize_key((string)($row['profile_id']??''));
   if(!$profile||isset($seen[$profile]))return new \WP_Error('transport_market_rule_duplicate');
   $seen[$profile]=true;
   $mode=$row['mode']??null;
   if(!in_array($mode,['inherit','fixed_unit'],true))return new \WP_Error('transport_market_rule_mode_invalid');
   $enabled=($row['enabled']??null)===true;
   $currency=strtoupper((string)($row['currency']??''));
   $amount=$row['amount']??null;
   if($mode==='fixed_unit'&&(!is_numeric($amount)||!is_finite((float)$amount)||
      (float)$amount<=0||!preg_match('/^[A-Z]{3}$/D',$currency)))
    return new \WP_Error('transport_market_rate_invalid');
   $out[]=['profile_id'=>$profile,'enabled'=>$enabled,'mode'=>$mode,
     'amount'=>$mode==='fixed_unit'?(float)$amount:null,
     'currency'=>$mode==='fixed_unit'?$currency:''];
  }
  return $out;
 }
 /** Called only after the central Market Profile approval checks. */
 static function market_override($previous,$params){
  if($previous!==null)return $previous;
  if(!is_array($params))return new \WP_Error('transport_market_context_invalid');
  $rate=absint($params['rate_id']??0);
  if(get_post_type($rate)!=='transport-rates'||get_post_status($rate)!=='publish')
   return null;
  $rows=self::validate_market(self::market_rows($rate));
  if(is_wp_error($rows))return $rows;
  $id=sanitize_key((string)($params['market_context']['profile_id']??''));
  $hits=array_values(array_filter($rows,static fn($r)=>$r['enabled']&&$r['profile_id']===$id));
  if(!$hits)return null;
  if(count($hits)!==1)return new \WP_Error('transport_market_ambiguous');
  $rule=$hits[0];$base=$params['base_amount']??null;
  $reference=$params['price_reference']??[];
  $units=$reference['quantity']??null;$unitPrice=$reference['unit_price']??null;
  if(!is_numeric($base)||!is_int($units)||$units<1||$units>999||
    !is_numeric($unitPrice)||abs(round((float)$unitPrice*$units,2)-(float)$base)>0.009)
   return new \WP_Error('transport_market_source_amount_invalid');
  $final=(float)$base;
  if($rule['mode']==='fixed_unit'){
   if(!function_exists('pricing_currency_convert'))
    return new \WP_Error('transport_market_fx_missing');
   $final=pricing_currency_convert($rule['amount']*$units,$rule['currency'],$params['currency']);
   if(!is_numeric($final)||!is_finite((float)$final)||(float)$final<=0)
    return new \WP_Error('transport_market_fx_unavailable');
  }
  $final=round((float)$final,2);
  return ['status'=>'approved_transport_market_preview','applied'=>true,
   'amount'=>$final,'checkout_ready'=>false,
   'receipt'=>['rate_id'=>$rate,'mode'=>$rule['mode'],
     'market_profile_id'=>$id,'market_revision'=>$params['market_context']['profile_revision']??null,
     'source_currency'=>$rule['currency'],'source_unit_amount'=>$rule['amount'],
     'unit_count'=>$units,'pricing_currency'=>$params['currency'],
     'converted_amount'=>$final,'status'=>'nonbinding_transport_market_preview']];
 }
 /** Form #6 preferences; validates against the source catalog, never prices. */
 static function review_selection($rate,$selection){
  if(get_post_type($rate)!=='transport-rates'||!is_array($selection)||
     !array_is_list($selection)||count($selection)>30)
   return new \WP_Error('transport_review_selection_invalid');
  $rules=self::valid(self::rows($rate));if(is_wp_error($rules))return $rules;
  $allowed=[];foreach($rules as $rule)$allowed[$rule['code']]=$rule;
  $seen=[];$accepted=[];
  foreach($selection as $row){
   if(!is_array($row)||array_diff(array_keys($row),['code','quantity'])||
      !is_string($row['code']??null)||!is_int($row['quantity']??null)||
      $row['quantity']<1||$row['quantity']>100)
    return new \WP_Error('transport_review_selection_invalid');
   $code=$row['code'];
   if(isset($seen[$code])||!isset($allowed[$code])||
      $row['quantity']>$allowed[$code]['max_quantity'])
    return new \WP_Error('transport_review_service_unavailable');
   $seen[$code]=true;
   $accepted[]=['code'=>$code,'quantity'=>$row['quantity'],
    'mode'=>$allowed[$code]['mode'],
    'status'=>'selected_for_supplier_review_no_financial_authority'];
  }
  return ['rate_id'=>(int)$rate,'selections'=>$accepted,
   'requires_supplier_review'=>!empty($accepted),
   'financially_verified'=>false,'checkout_ready'=>false];
 }
 /** Passenger counts and child-seat selection are validated before preview.
  * Manufacturer/age suitability is not certified here and remains supplier review.
  */
 static function passenger_review($product,$context,$extras){
  if($context===null||$context===[])
   return ['status'=>'not_provided','ages_verified'=>false,'supplier_fit_verified'=>false,
     'checkout_ready'=>false];
  if(!is_array($context)||array_diff(array_keys($context),
    ['adults','child_ages','infants','seat_count']))
   return new \WP_Error('transport_passenger_context_invalid');
  $adults=$context['adults']??null;$ages=$context['child_ages']??null;
  $infants=$context['infants']??0;
  if(!is_int($adults)||$adults<1||$adults>100||
     !is_int($infants)||$infants<0||$infants>30||
     !is_array($ages)||!array_is_list($ages)||count($ages)>30)
   return new \WP_Error('transport_passengers_invalid');
  foreach($ages as $age)if(!is_int($age)||$age<0||$age>17)
   return new \WP_Error('transport_child_age_invalid');
  $people=$adults+count($ages)+$infants;
  $limit=get_post_meta($product,'trans_no_passengers',true);
  if(is_numeric($limit)&&(int)$limit>0&&$people>(int)$limit)
   return new \WP_Error('transport_vehicle_capacity_exceeded');
  $selected=0;foreach($extras as $e)if(is_array($e)&&($e['code']??'')==='child_seat')
   $selected+=(int)($e['quantity']??0);
  if($selected>count($ages)+$infants)
   return new \WP_Error('transport_child_seats_exceed_children');
  $seat=$context['seat_count']??$selected;
  if(!is_int($seat)||$seat!==$selected)
   return new \WP_Error('transport_child_seat_selection_mismatch');
  return ['status'=>'passenger_counts_checked_supplier_suitability_unverified',
   'adults'=>$adults,'children'=>count($ages),'infants'=>$infants,
   'total_travelers'=>$people,'child_seats'=>$selected,
   'vehicle_capacity'=>(int)$limit,'supplier_fit_verified'=>false,
   'ages_verified'=>false,'checkout_ready'=>false];
 }
 static function register(){
  add_meta_box('etg-transport-extra-prices','Transport Extras — Rate-Owned',
   [self::class,'box'],'transport-rates','normal','default');
 }
 static function box($post){
  if(!current_user_can('edit_post',$post->ID))return;
  wp_nonce_field('etg_transport_extras_'.$post->ID,'etg_transport_extras_nonce');
  $rows=self::rows($post->ID);if(!$rows)$rows=[[]];
  echo '<p>Rate-specific tariffs only. Global Amenities stay descriptive. Missing price is not free.</p><div style="overflow:auto"><table class="widefat striped"><thead><tr>';
  foreach(['Code','Label','Mode','Amount','Currency','Basis','Max qty','Settlement','Amenity Term ID'] as $head)echo '<th>'.esc_html($head).'</th>';
  echo '</tr></thead><tbody>';
  foreach($rows as $i=>$r){
   echo '<tr>';
   foreach(['code','label','mode','amount','currency','basis','max_quantity','fulfillment','amenity_term_id'] as $field){
    $name='etg_transport_extras['.$i.']['.$field.']';$val=$r[$field]??'';
    $choices=match($field){
     'mode'=>['included','paid','on_request'],'basis'=>self::BASES,
     'fulfillment'=>['prebook','pay_at_provider'],default=>null};
    echo '<td>';
    if($choices){echo '<select name="'.esc_attr($name).'">';
      foreach($choices as $choice)echo '<option '.selected($val,$choice,false).' value="'.esc_attr($choice).'">'.esc_html($choice).'</option>';
      echo '</select>';
    }else echo '<input style="max-width:120px" name="'.esc_attr($name).'" value="'.esc_attr((string)$val).'">';
    echo '</td>';
   }
   echo '</tr>';
  }
  echo '</tbody></table></div>';
  echo '<p><button type="button" class="button" id="etg-add-transport-extra">Add another service</button></p>';
  echo '<script>(function(){let b=document.getElementById("etg-add-transport-extra");if(!b)return;let t=b.closest(".postbox").querySelector("table"),n=t.tBodies[0].rows.length;b.addEventListener("click",function(){if(n>=45)return;let tr=t.tBodies[0].rows[0].cloneNode(true);for(let el of tr.querySelectorAll("input,select")){el.name=el.name.replace(/\[\d+\]/,"["+n+"]");if(el.tagName==="SELECT")el.selectedIndex=0;else el.value="";}t.tBodies[0].appendChild(tr);n++;});})();</script>';
  echo '<p>All charges are nonbinding until supplier verification. Saving these rows invalidates the previous Rate approval hash.</p>';
 }
 static function market_box($post){
  if(!current_user_can('manage_woocommerce'))return;
  wp_nonce_field('transport_market_prices_'.$post->ID,'transport_market_prices_nonce');
  $rows=self::market_rows($post->ID);
  if(!$rows)$rows=[['profile_id'=>'','enabled'=>false,'mode'=>'fixed_unit','amount'=>'','currency'=>'EGP']];
  echo '<p>Prices are owned by this Rate, not global Market Profiles. An approved site-bound profile is REQUIRED for actual eligibility. Prices are preview only until supplier verification.</p>';
  echo '<div style="overflow:auto"><table class="widefat striped"><thead><tr>';
  foreach(['Profile ID','Enabled','Mode','Unit amount','Currency'] as $h)echo '<th>'.esc_html($h).'</th>';
  echo '</tr></thead><tbody>';
  foreach($rows as $i=>$row){
   $name='transport_market_prices['.$i.']';
   echo '<tr><td><input name="'.esc_attr($name.'[profile_id]').'" value="'.esc_attr($row['profile_id']??'').'" placeholder="qa-eg-en"></td>';
   echo '<td><input type="checkbox" value="1" name="'.esc_attr($name.'[enabled]').'" '.checked(!empty($row['enabled']),true,false).'></td>';
   echo '<td><select name="'.esc_attr($name.'[mode]').'">';
   foreach(['inherit','fixed_unit'] as $mode)echo '<option value="'.esc_attr($mode).'" '.selected($row['mode']??'fixed_unit',$mode,false).'>'.esc_html($mode).'</option>';
   echo '</select></td><td><input type="number" min="0" step="0.01" name="'.esc_attr($name.'[amount]').'" value="'.esc_attr((string)($row['amount']??'')).'"></td>';
   echo '<td><input maxlength="3" name="'.esc_attr($name.'[currency]').'" value="'.esc_attr($row['currency']??'').'"></td></tr>';
  }
  echo '</tbody></table></div><p>Market source is approved by MAD4B Control Plane. Do not enable an unapproved synthetic profile.</p>';
 }
 static function save_market($id){
  if(!current_user_can('manage_woocommerce')||
    !isset($_POST['transport_market_prices_nonce'])||
    !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['transport_market_prices_nonce'])),'transport_market_prices_'.$id)||
    wp_is_post_revision($id)||wp_is_post_autosave($id))return;
  $raw=wp_unslash($_POST['transport_market_prices']??[]);
  $rows=[];
  foreach((array)$raw as $row){
   if(!is_array($row)||trim((string)($row['profile_id']??''))==='')continue;
   $rows[]=['profile_id'=>sanitize_key($row['profile_id']),
     'enabled'=>!empty($row['enabled']),'mode'=>sanitize_key($row['mode']??'inherit'),
     'amount'=>$row['amount']??null,'currency'=>strtoupper(sanitize_text_field($row['currency']??''))];
  }
  $valid=self::validate_market($rows);
  if(is_wp_error($valid)){set_transient('transport_extras_err_'.get_current_user_id(),$valid->get_error_code(),60);return;}
  update_post_meta($id,self::MARKET_META,$valid);
 }
 static function save($id){
  if(!current_user_can('edit_post',$id)||!isset($_POST['etg_transport_extras_nonce'])||
    !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['etg_transport_extras_nonce'])),'etg_transport_extras_'.$id)||
    wp_is_post_revision($id)||wp_is_post_autosave($id))return;
  $raw=wp_unslash($_POST['etg_transport_extras']??[]);
  $rows=[];foreach((array)$raw as $r)if(is_array($r)&&trim((string)($r['code']??''))!=='')
   $rows[]=['code'=>sanitize_key($r['code']),'label'=>sanitize_text_field($r['label']??''),
   'mode'=>sanitize_key($r['mode']??''),'amount'=>$r['amount']??null,
   'currency'=>strtoupper(sanitize_text_field($r['currency']??'')),
   'basis'=>sanitize_key($r['basis']??''),'fulfillment'=>sanitize_key($r['fulfillment']??'prebook'),
   'max_quantity'=>(int)($r['max_quantity']??1),'amenity_term_id'=>absint($r['amenity_term_id']??0)];
  $valid=self::valid($rows);
  if(!is_wp_error($valid))update_post_meta($id,self::META,$valid);
  else set_transient('transport_extras_err_'.get_current_user_id(),$valid->get_error_code(),60);
 }
 static function notice(){
  $key='transport_extras_err_'.get_current_user_id();$err=get_transient($key);
  if($err){delete_transient($key);echo '<div class="notice notice-error"><p>'.esc_html($err).'</p></div>';}
 }
 static function boot(){
  if(wp_get_environment_type()!=='staging')return;
  add_filter('shared_product_market/transport_override',[self::class,'market_override'],20,2);
  add_action('add_meta_boxes_transport-rates',[self::class,'register'],25);
  add_action('add_meta_boxes_transport-rates',static function(){
   add_meta_box('etg-transport-market-rate','Transport Market Prices — Rate-Owned',
    [self::class,'market_box'],'transport-rates','normal','default');
  },26);
  add_action('save_post_transport-rates',[self::class,'save'],95);
  add_action('save_post_transport-rates',[self::class,'save_market'],96);
  add_action('admin_notices',[self::class,'notice']);
 }
}
Transport_Extras_V1::boot();
