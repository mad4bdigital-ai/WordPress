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
