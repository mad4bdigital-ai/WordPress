<?php
// Hermetic, no WordPress network or database access.
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function wp_parse_url($url) { return parse_url($url); }
function current_user_can($cap) { return $cap === 'manage_options'; }
class MAD4B_SCP_Policy { public static function can_read() { return true; } }
class WP_Error { public function __construct(...$args) {} }
function wp_remote_get(...$args) { throw new RuntimeException('No network expected for unconfigured site'); }
$source = file_get_contents(__DIR__ . '/../wp-content/plugins/mad4b-site-control-plane/includes/research-compat/mad4b-research-firecrawl.php');
$source = preg_replace('/^<\?php\s*/', '', $source);
eval($source);
$result = MAD4B_Research_Firecrawl_Bridge::status();
foreach (['configured'=>false,'healthy'=>false,'company_registration_required'=>false,'enrollment_state'=>'enrollment_required','enrollment_issuer_available'=>false] as $key=>$value) {
 if (!array_key_exists($key,$result) || $result[$key] !== $value) { fwrite(STDERR,"$key FAIL\n"); exit(1); }
 echo "$key PASS\n";
}
echo "FIRECRAWL_UNREGISTERED_STATUS: PASS\n";
