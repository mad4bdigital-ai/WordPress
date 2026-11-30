<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Optional, read-only external quote connectors. No fare import may approve a CPT rate. */
function transport_offer_date($day){
 if(!is_string($day)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day))return false;
 return checkdate((int)substr($day,5,2),(int)substr($day,8,2),(int)substr($day,0,4));
}
function transport_offer_normalize($quote,$provider,$day){
 if(!is_array($quote)||!is_string($provider)||$provider==='')return null;
 $currency=strtoupper((string)($quote['currency']??''));
 $value=$quote['total_amount']??null;
 if(!preg_match('/^[A-Z]{3}$/D',$currency)||!is_numeric($value)||
  !is_finite((float)$value)||(float)$value<=0||(float)$value>1.0e9)return null;
 $expires=(string)($quote['expires_at']??'');
 if($expires!=='' && strtotime($expires)!==false && strtotime($expires)<=time())return null;
 $ref=(string)($quote['reference']??'');
 if(strlen($ref)>96||!preg_match('/^[a-zA-Z0-9_:-]*$/D',$ref))return null;
 return ['provider'=>sanitize_key($provider),'reference'=>$ref,
  'currency'=>$currency,'total_amount'=>round((float)$value,2),
  'departure_date'=>$day,'expires_at'=>$expires?:null,
  'status'=>'external_indicative_only','requires_provider_reprice'=>true,
  'availability_confirmed'=>false,'checkout_ready'=>false];
}
function transport_air_iata($id){
 $post=transport_itinerary_station($id);
 if(!$post)return null;
 $code=strtoupper(trim((string)get_post_meta($post['id'],'station_iata_code',true)));
 if($code==='')$code=strtoupper($post['code']);
 return preg_match('/^[A-Z]{3}$/D',$code)?$code:null;
}
function transport_amadeus_enabled(){
 return in_array(strtolower((string)getenv('BOOKING_AIR_AMADEUS_ENABLED')),['true','1','yes'],true)
  &&getenv('BOOKING_AIR_AMADEUS_CLIENT_ID')&&getenv('BOOKING_AIR_AMADEUS_CLIENT_SECRET');
}
function transport_amadeus_offers($transport_id,$day,$adults=1){
 if(!transport_amadeus_enabled())return new \WP_Error('air_provider_not_configured');
 $data=transport_itinerary_data($transport_id);
 if(is_wp_error($data)||$data['mode']!=='air')return new \WP_Error('air_product_invalid');
 if(!transport_offer_date($day)||$day<wp_date('Y-m-d'))return new \WP_Error('flight_search_date_invalid');
 $adults=filter_var($adults,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>9]]);
 if(!$adults)return new \WP_Error('flight_search_travelers_invalid');
 $origin=transport_air_iata(get_post_meta($transport_id,'trans_from_station_id',true));
 $destination=transport_air_iata(get_post_meta($transport_id,'trans_to_station_id',true));
 if(!$origin||!$destination||$origin===$destination)return new \WP_Error('flight_iata_codes_missing');
 $env=(string)getenv('BOOKING_AIR_AMADEUS_MODE');$host=$env==='production'?'https://api.amadeus.com':'https://test.api.amadeus.com';
 $cacheKey='be_air_'.md5(implode(':',[$host,$origin,$destination,$day,$adults]));
 $cached=get_transient($cacheKey);if(is_array($cached))return $cached;
 $credentials=['client_id'=>(string)getenv('BOOKING_AIR_AMADEUS_CLIENT_ID'),
  'client_secret'=>(string)getenv('BOOKING_AIR_AMADEUS_CLIENT_SECRET'),
  'grant_type'=>'client_credentials'];
 $token=wp_remote_post($host.'/v1/security/oauth2/token',['timeout'=>12,'redirection'=>0,
  'headers'=>['Content-Type'=>'application/x-www-form-urlencoded'],
  'body'=>http_build_query($credentials,'','&',PHP_QUERY_RFC3986)]);
 if(is_wp_error($token))return new \WP_Error('air_provider_auth_unavailable');
 if(wp_remote_retrieve_response_code($token)!==200)return new \WP_Error('air_provider_auth_rejected');
 $body=json_decode(wp_remote_retrieve_body($token),true);
 if(!is_array($body)||!is_string($body['access_token']??null)||$body['access_token']==='')return new \WP_Error('air_provider_auth_invalid');
 $url=add_query_arg(['originLocationCode'=>$origin,'destinationLocationCode'=>$destination,
  'departureDate'=>$day,'adults'=>$adults,'max'=>5],$host.'/v2/shopping/flight-offers');
 $res=wp_remote_get($url,['timeout'=>14,'redirection'=>0,'headers'=>['Authorization'=>'Bearer '.$body['access_token'],'Accept'=>'application/json']]);
 if(is_wp_error($res))return new \WP_Error('air_provider_search_unavailable');
 if(wp_remote_retrieve_response_code($res)!==200)return new \WP_Error('air_provider_search_rejected');
 $result=json_decode(wp_remote_retrieve_body($res),true);
 if(!is_array($result)||!isset($result['data'])||!is_array($result['data']))return new \WP_Error('air_provider_response_invalid');
 $offers=[];
 foreach(array_slice($result['data'],0,5) as $offer){
  if(!is_array($offer))continue;
  $price=$offer['price']??[];$segments=$offer['itineraries'][0]['segments']??[];
  $f=$segments[0]??[];$last=$segments?end($segments):[];
  // Require matching requested journey; no foreign route is accepted.
  if(($f['departure']['iataCode']??'')!==$origin||($last['arrival']['iataCode']??'')!==$destination)continue;
  $quote=transport_offer_normalize(['total_amount'=>$price['grandTotal']??$price['total']??null,
   'currency'=>$price['currency']??'','reference'=>$offer['id']??''], 'amadeus',$day);
  if($quote){$quote['operating_carrier']=sanitize_text_field((string)($f['operating']['carrierCode']??$f['carrierCode']??''));
   $quote['segments']=count($segments);$offers[]=$quote;}
 }
 set_transient($cacheKey,$offers,5*MINUTE_IN_SECONDS);
 return $offers;
}
/** Contract for authorized rail aggregators or partner feeds, never screen-scrape booking pages. */
function transport_external_offer_catalog($transport_id,$date,$adults=1){
 $data=transport_itinerary_data($transport_id);
 if(is_wp_error($data))return $data;
 if(!transport_offer_date($date)||$date<wp_date('Y-m-d'))return new \WP_Error('transport_offer_date_invalid');
 $raw=[];$provider='partner';
 if($data['mode']==='air'){
  $provider='amadeus';$raw=transport_amadeus_offers($transport_id,$date,$adults);
  if(is_wp_error($raw)&&$raw->get_error_code()==='air_provider_not_configured')$raw=[];
 }else{
  // Registered partner integration must check its own credentials/license.
  $raw=apply_filters('booking_experience_rail_external_quotes',[],$transport_id,$date,$adults);
 }
 if(is_wp_error($raw))return $raw;
 if(!is_array($raw))return new \WP_Error('transport_provider_contract_invalid');
 $offers=[];
 foreach(array_slice($raw,0,12) as $quote){
  if(!is_array($quote))continue;
  if(($quote['status']??'')==='external_indicative_only'&&$data['mode']==='air')$offers[]=$quote;
  else{$norm=transport_offer_normalize($quote,$provider,$date);if($norm)$offers[]=$norm;}
 }
 return ['transport_id'=>$transport_id,'mode'=>$data['mode'],'travel_date'=>$date,
  'offers'=>$offers,'status'=>$offers?'indicative_offers':'on_request',
  'provider_ready'=>$data['mode']==='air'?transport_amadeus_enabled():has_filter('booking_experience_rail_external_quotes'),
  'checkout_ready'=>false,'pricing_owner'=>'transport-rates'];
}
add_action('rest_api_init',static function(){
 register_rest_route('booking-experience/v1','/transport-external-offers',[
  'methods'=>\WP_REST_Server::READABLE,
  'permission_callback'=>static fn()=>current_user_can('edit_posts'),
  'args'=>['transport_id'=>['required'=>true,'type'=>'integer','minimum'=>1],
   'date'=>['required'=>true,'type'=>'string','pattern'=>'^\\d{4}-\\d{2}-\\d{2}$'],
   'adults'=>['type'=>'integer','default'=>1,'minimum'=>1,'maximum'=>9]],
  'callback'=>static function($request){$answer=transport_external_offer_catalog((int)$request['transport_id'],(string)$request['date'],(int)$request['adults']);
   if(is_wp_error($answer))return new \WP_Error($answer->get_error_code(),'Offer search not available',['status'=>422]);
   return rest_ensure_response($answer);}
 ]);
});
