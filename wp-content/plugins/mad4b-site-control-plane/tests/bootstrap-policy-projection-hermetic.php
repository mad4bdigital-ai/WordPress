<?php
// In-memory request inputs only. No WordPress database, network or grants.
define('ABSPATH', __DIR__);
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string)$value)); }
function get_option($key, $default = false) { return $default; }
class MAD4B_SCP_Site_Profile {
    public static $environment = 'staging';
    public static $enabled = false;
    public static function current_environment() { return self::$environment; }
    public static function current_origin() { return 'https://fixture.example'; }
    public static function current_host() { return 'fixture.example'; }
    public static function status() { return ['configured'=>true]; }
    public static function origin_enrolled() { return true; }
    public static function site_urls_match_enrollment() { return true; }
    public static function write_enabled() { return self::$enabled; }
    public static function site_uuid() { return 'fixture-site'; }
    public static function revision() { return 1; }
    public static function profile_digest() { return str_repeat('a',64); }
}
class MAD4B_SCP_Context_Authority {
    const AI_REVIEW_ABILITY = 'fixture/ai-review';
    const AI_REVIEW_CONTRACT = 'fixture.ai-review.v1';
    public static $calls = 0;
    public static function ai_review_catalog_eligible() { ++self::$calls; return true; }
}
class MAD4B_SCP_AI_Approval {
    const ABILITY = 'fixture/ai-approval';
    const DELEGATION_CONTRACT = 'fixture.ai-approval.v1';
    public static $calls = 0;
    public static $scope_calls = 0;
    public static $configured = false;
    public static function catalog_eligible() { ++self::$calls; return self::$configured; }
    public static function oauth_auto_all_delegation_active() { ++self::$scope_calls; return self::$configured; }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-authority.php';
function check($ok,$message) { if (!$ok) throw new RuntimeException($message); }
$c = MAD4B_SCP_Staging_Write_Authority::class;
$cases = 0;
foreach (['production','staging','development','local'] as $environment) {
    MAD4B_SCP_Site_Profile::$environment = $environment;
    foreach ([false,true] as $enabled) {
        MAD4B_SCP_Site_Profile::$enabled = $enabled;
        foreach ([false,true] as $configured) {
            MAD4B_SCP_AI_Approval::$configured = $configured;
            MAD4B_SCP_Context_Authority::$calls = MAD4B_SCP_AI_Approval::$calls = MAD4B_SCP_AI_Approval::$scope_calls = 0;
            $status = $c::bootstrap();
            $label = $environment.'/'.(int)$enabled.'/'.(int)$configured;
            check(MAD4B_SCP_Context_Authority::$calls===1 && MAD4B_SCP_AI_Approval::$calls===1, 'One policy observation: '.$label);
            check(MAD4B_SCP_AI_Approval::$scope_calls===($environment==='production'?0:1), 'Scope observation: '.$label);
            check($status['eligible']===$enabled && $status['ready']===false, 'No admission change: '.$label);
            if (!$enabled) check($status['blocker']==='site_profile_write_disabled', 'Disabled profile: '.$label);
            if ($enabled && $environment==='production') check($status['blocker']==='production_mutation_gate_disabled', 'Production gate: '.$label);
            $expected = $c::approval_policy_projection();
            foreach (['all_remote_writes_require_exact_approval','remote_write_approval_policy','remote_write_prior_approval_exceptions'] as $key)
                check($status[$key]===$expected[$key], 'Projection parity '.$key.': '.$label);
            // Each subsequent invocation must observe changed configuration.
            MAD4B_SCP_AI_Approval::$configured = !$configured;
            $next = $c::bootstrap();
            check(MAD4B_SCP_AI_Approval::$calls===3, 'Independent fresh observation: '.$label);
            $expected = $c::approval_policy_projection();
            check($next['remote_write_prior_approval_exceptions']===$expected['remote_write_prior_approval_exceptions'], 'Changed policy: '.$label);
            ++$cases;
        }
    }
}
echo "Bootstrap policy projection: PASS ($cases cases; observations 3 to 1)\n";
