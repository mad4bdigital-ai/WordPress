<?php
/**
 * Extensible signed read-only resource context.
 *
 * Providers own type policies, source relations and allowed resources.
 * No per-site IDs, prefixes, page conditions, or commercial mutation.
 */
namespace BookingContext;
if (!defined('ABSPATH')) return;

/** Each provider: callable(array $selection): array|WP_Error. */
function providers() {
 $registered = [];
 $registered = apply_filters('booking_context_providers', $registered);
 if (!is_array($registered)) return [];
 return array_filter($registered, 'is_callable');
}

function canonical_selection($value) {
 if (!is_array($value) || count($value)>30) return new \WP_Error('context_selection_invalid');
 $out = [];
 foreach ($value as $key=>$item) {
  if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$key)) return new \WP_Error('context_selection_key_invalid');
  if (!(is_string($item)||is_int($item)||is_bool($item))) return new \WP_Error('context_selection_value_invalid');
  if (is_string($item) && strlen($item)>200) return new \WP_Error('context_selection_value_length');
  $out[$key]=$item;
 }
 ksort($out,SORT_STRING);
 return $out;
}

function resolve($provider, $selection) {
 if (!is_string($provider) || !preg_match('/^[a-z][a-z0-9_-]{1,63}$/D',$provider))return new \WP_Error('context_provider_invalid');
 $registered=providers();
 if(!isset($registered[$provider]))return new \WP_Error('context_provider_unknown');
 $selection=canonical_selection($selection);
 if(is_wp_error($selection))return $selection;
 $result=call_user_func($registered[$provider],$selection);
 if(is_wp_error($result))return $result;
 if(!is_array($result)||!isset($result['selection'],$result['resource_type'],$result['resource_ids']) ||
   !is_array($result['resource_ids'])||!is_string($result['resource_type'])||
   !preg_match('/^[a-z][a-z0-9_-]{1,63}$/D',$result['resource_type']) ||
   count($result['resource_ids'])>500) return new \WP_Error('context_provider_response_invalid');
 $selection=canonical_selection($result['selection']);
 if(is_wp_error($selection))return $selection;
 $ids=[];
 foreach($result['resource_ids'] as $id) {
  if(!is_numeric($id)||!ctype_digit((string)$id)|| (int)$id<1)return new \WP_Error('context_resource_invalid');
  $ids[(int)$id]=(int)$id;
 }
 $result['resource_ids']=array_values($ids);
 $result['selection']=$selection;
 $result['provider']=$provider;
 return $result;
}

function encode($claims) {
 $data=wp_json_encode($claims,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 if(!is_string($data))return new \WP_Error('context_encoding_failed');
 $value=rtrim(strtr(base64_encode($data),'+/','-_'),'=');
 return 'v1.'.$value.'.'.hash_hmac('sha256','v1.'.$value,wp_salt('auth'));
}

function issue($provider,$selection){
 $resolved=resolve($provider,$selection);
 if(is_wp_error($resolved))return $resolved;
 $ttl=(int)apply_filters('booking_context_token_lifetime',600,$provider,$resolved);
 $ttl=max(30,min(3600,$ttl));
 $now=time();
 $claims=[
  'version'=>1,'use'=>'read_only_filter','provider'=>$provider,
  'selection'=>$resolved['selection'],'resource_type'=>$resolved['resource_type'],
  'issued'=>$now,'expires'=>$now+$ttl,
  'language'=>(string)apply_filters('wpml_current_language',get_locale()),
 ];
 $signed=encode($claims);
 if(is_wp_error($signed))return $signed;
 return [
  'token'=>$signed,'expires_in'=>$ttl,'provider'=>$provider,
  'resources'=>$resolved['resource_ids'],'resource_type'=>$resolved['resource_type'],
  'selection'=>$resolved['selection']
 ];
}

function verify($token) {
 if(!is_string($token)||strlen($token)>4096||
   !preg_match('/^v1\.([A-Za-z0-9_-]{10,3800})\.([0-9a-f]{64})$/D',$token,$parts))return new \WP_Error('context_token_format_invalid');
 $expected=hash_hmac('sha256','v1.'.$parts[1],wp_salt('auth'));
 if(!hash_equals($expected,$parts[2]))return new \WP_Error('context_token_signature_invalid');
 $encoded=strtr($parts[1],'-_','+/');
 $json=base64_decode($encoded,true);
 if($json===false)return new \WP_Error('context_token_encoding_invalid');
 $claims=json_decode($json,true);
 if(!is_array($claims)||($claims['version']??null)!==1||
   ($claims['use']??'')!=='read_only_filter'||
   !is_int($claims['issued']??null)||!is_int($claims['expires']??null)||
   $claims['issued']>time()+30||$claims['expires']<time()||
   $claims['expires']<=$claims['issued']||$claims['expires']>$claims['issued']+3600||
   ($claims['language']??null)!==(string)apply_filters('wpml_current_language',get_locale()))
  return new \WP_Error('context_token_claims_invalid');
 $resolved=resolve($claims['provider']??null,$claims['selection']??null);
 if(is_wp_error($resolved))return $resolved;
 if($resolved['selection']!==$claims['selection'] ||
    $resolved['resource_type']!==($claims['resource_type']??null))
  return new \WP_Error('context_token_identity_changed');
 return $resolved;
}
