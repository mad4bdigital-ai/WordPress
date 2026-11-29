<?php
if (!defined('ABSPATH')) exit;
/** Opt-in Firecrawl installation identity and HTTPS domain proof. No automatic remote grants. */
final class MAD4B_SCP_Firecrawl_Enrollment_Client {
 const OPTION='mad4b_firecrawl_installation_identity_v1';
 const PROOF='mad4b_firecrawl_proof_id';
 public static function boot() {
  add_action('init',[__CLASS__,'rewrite']);
  add_filter('query_vars',static function($vars){$vars[]=self::PROOF;return $vars;});
  add_action('template_redirect',[__CLASS__,'serve_proof'],0);
 }
 public static function rewrite() {
  add_rewrite_rule('^\.well-known/mad4b-enrollment/([A-Za-z0-9_-]{16,64})/?$', 'index.php?'.self::PROOF.'=$matches[1]','top');
 }
 public static function provision() {
  if (!current_user_can('manage_options')) return new WP_Error('firecrawl_admin_required');
  if (!function_exists('sodium_crypto_sign_keypair')) return new WP_Error('firecrawl_sodium_unavailable');
  $existing=get_option(self::OPTION,[]);
  if (is_array($existing) && !empty($existing['public_key']) && !empty($existing['secret_key'])) return $existing['public_key'];
  $pair=sodium_crypto_sign_keypair();
  $public=base64_encode(sodium_crypto_sign_publickey($pair));
  $secret=base64_encode(sodium_crypto_sign_secretkey($pair));
  update_option(self::OPTION,['public_key'=>$public,'secret_key'=>$secret,'enrollment_id'=>'','access_token'=>''],false);
  return $public;
 }
 public static function set_pending_proof($enrollment_id) {
  if (!current_user_can('manage_options')) return new WP_Error('firecrawl_admin_required');
  if (!is_string($enrollment_id) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$enrollment_id)) return new WP_Error('firecrawl_invalid_enrollment');
  $identity=get_option(self::OPTION,[]);
  if (!is_array($identity) || empty($identity['public_key'])) return new WP_Error('firecrawl_not_provisioned');
  $identity['enrollment_id']=$enrollment_id;
  update_option(self::OPTION,$identity,false);
  return true;
 }
 public static function proof_value($enrollment_id) {
  $identity=get_option(self::OPTION,[]);
  if (!is_array($identity) || !hash_equals((string)($identity['enrollment_id']??''),(string)$enrollment_id)) return null;
  $public=base64_decode((string)($identity['public_key']??''),true);
  if ($public===false || strlen($public)!==32) return null;
  return 'mad4b-site-control-v1:'.$enrollment_id.':'.hash('sha256',$public);
 }
 public static function serve_proof() {
  $id=get_query_var(self::PROOF,'');
  if (!$id) return;
  $proof=self::proof_value($id);
  if ($proof===null) {status_header(404);exit;}
  header('Content-Type: text/plain; charset=us-ascii');
  header('Cache-Control: no-store, max-age=0');
  header('X-Content-Type-Options: nosniff');
  echo $proof;
  exit;
 }
 /** Admin-initiated enrollment only. Provider URL is configured, never supplied by a public request. */
 public static function enroll($provider_origin) {
  if (!current_user_can('manage_options')) return new WP_Error('firecrawl_admin_required');
  if (!self::valid_provider_origin($provider_origin)) return new WP_Error('firecrawl_invalid_provider_origin');
  $public=self::provision();
  if (is_wp_error($public)) return $public;
  $started=self::post_provider($provider_origin,'/v1/consumer-enrollments',['public_key'=>$public]);
  if (is_wp_error($started)) return $started;
  $id=$started['id']??null;
  $challenge=$started['challenge']??null;
  if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$id) ||
      !is_string($challenge) || !preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$challenge))
   return new WP_Error('firecrawl_invalid_enrollment_response');
  $signature=self::sign_challenge('enroll',$id,$challenge);
  if (is_wp_error($signature)) return $signature;
  $proved=self::post_provider($provider_origin,'/v1/consumer-enrollments/'.$id.'/prove',['signature'=>$signature]);
  if (is_wp_error($proved)) return $proved;
  if (($proved['state']??'')!=='VERIFIED_PENDING_APPROVAL') return new WP_Error('firecrawl_proof_rejected');
  $pending=self::set_pending_proof($id);
  if (is_wp_error($pending)) return $pending;
  return ['enrollment_id'=>$id,'state'=>'VERIFIED_PENDING_APPROVAL','approval_required'=>true];
 }
 public static function valid_provider_origin($origin) {
  if (!is_string($origin) || strlen($origin)>253 || $origin!==trim($origin)) return false;
  $parts=wp_parse_url($origin);
  if (!is_array($parts) || ($parts['scheme']??'')!=='https' || empty($parts['host']) ||
      isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) ||
      isset($parts['query']) || isset($parts['fragment']) ||
      !in_array($parts['path']??'',['','/'],true)) return false;
  $host=strtolower($parts['host']);
  if ($host!==$parts['host'] || filter_var($host,FILTER_VALIDATE_IP) ||
      !preg_match('/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)) return false;
  return true;
 }
 private static function post_provider($origin,$path,$payload) {
  if (!self::valid_provider_origin($origin)) return new WP_Error('firecrawl_invalid_provider_origin');
  $response=wp_safe_remote_post(rtrim($origin,'/').$path,[
   'headers'=>['Content-Type'=>'application/json','Accept'=>'application/json'],
   'body'=>wp_json_encode($payload),'timeout'=>10,'redirection'=>0,
   'sslverify'=>true,'limit_response_size'=>4096,'reject_unsafe_urls'=>true]);
  if (is_wp_error($response)) return $response;
  $code=(int)wp_remote_retrieve_response_code($response);
  $json=json_decode((string)wp_remote_retrieve_body($response),true);
  if (!in_array($code,[200,202],true) || !is_array($json))
   return new WP_Error('firecrawl_provider_request_failed','', ['http_status'=>$code]);
  return $json;
 }
 public static function sign_challenge($purpose,$enrollment_id,$challenge) {
  if (!current_user_can('manage_options')) return new WP_Error('firecrawl_admin_required');
  $prefix=['enroll'=>'mad4b-enroll-v1:','claim'=>'mad4b-credential-claim-v1:'][$purpose]??null;
  if (!$prefix || !is_string($enrollment_id) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$enrollment_id)
   || !is_string($challenge) || !preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$challenge)) return new WP_Error('firecrawl_invalid_challenge');
  $identity=get_option(self::OPTION,[]);
  if (!is_array($identity) || empty($identity['secret_key'])) return new WP_Error('firecrawl_not_provisioned');
  $secret=base64_decode($identity['secret_key'],true);
  if ($secret===false || strlen($secret)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) return new WP_Error('firecrawl_invalid_key');
  return base64_encode(sodium_crypto_sign_detached($prefix.$enrollment_id.':'.$challenge,$secret));
 }
}
