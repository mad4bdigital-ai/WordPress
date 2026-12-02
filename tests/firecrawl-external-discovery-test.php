<?php
// Hermetic: no outbound HTTP, credentials, or WordPress writes.
define('ABSPATH', __DIR__);
define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
function add_action(...$args) {}
function wp_parse_url($url) { return parse_url($url); }
function current_user_can($cap) { return $cap === 'manage_options'; }
class MAD4B_SCP_Policy { public static function can_read() { return true; } }
class WP_Error { public function __construct(...$args) {} }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function is_wp_error($r) { return $r instanceof WP_Error; }
function wp_remote_get($url, $args) {
 if ($url !== 'https://provider.example.org/.well-known/mad4b-provider-capabilities' || $args['redirection'] !== 0 || $args['reject_unsafe_urls'] !== true) throw new Exception('unsafe discovery');
 return ['code'=>200,'body'=>json_encode(['contract'=>'mad4b.provider.capabilities.v1','enrollment_available'=>false])];
}
putenv('MAD4B_FIRECRAWL_PROVIDER_ENDPOINT=https://provider.example.org');
require __DIR__.'/../wp-content/plugins/mad4b-platform/modules/integrations/mad4b-research-firecrawl.php';
$r=MAD4B_Research_Firecrawl_Bridge::discovery();
foreach (['available'=>true,'enrollment_available'=>false,'registration_required'=>false,'credential_issued'=>false] as $key=>$expected) {
 if (!array_key_exists($key,$r) || $r[$key] !== $expected) { fwrite(STDERR,"$key FAIL\n");exit(1); }
 echo "$key PASS\n";
}
