<?php
/** The legacy selected-head MCP abilities must route locally, never call GitHub. */
define( 'ABSPATH', __DIR__ );
function sanitize_text_field( $v ) { return (string) $v; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_get_environment_type() { return 'staging'; }
function wp_safe_remote_get() { throw new Exception( 'UNEXPECTED_GITHUB_NETWORK_CALL' ); }
class MAD4B_SCP_Site_Profile {
    public static function wordpress_environment_explicit() { return true; }
    public static function status() { return array( 'deployment_binding_configured' => true, 'same_origin_clone_protection' => true ); }
}
class WP_Error {
    private $name;
    public function __construct( $name, $message ) { $this->name = $name; }
    public function get_error_code() { return $this->name; }
}
function check( $yes, $message ) { if ( ! $yes ) { fwrite( STDERR, $message . "\n" ); exit( 1 ); } }
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-selected-head-update.php';
$plan = MAD4B_SCP_Selected_Head_Update::plan( array( 'reason' => 'Route approved local source' ) );
check( is_array( $plan ) && 'control_plane_host_local_git' === $plan['route'], 'selected-head not forwarded to Host' );
check( 'host_pinned_local_git' === $plan['source_provider'], 'remote source still selected' );
check( $plan['plan_ability']==='' && $plan['host_operation_id']==='host.source.release' && $plan['host_route_is_external'], 'unregistered WordPress ability advertised' );
check( $plan['github_fallback_automatic'] === false && !$plan['remote_git_required'], 'GitHub fallback enabled' );
check( $plan['eligible'] === false && $plan['authorizing'] === false, 'read route wrongly elevated' );
check( isset( $plan['plan_sha256'] ) && strlen( $plan['plan_sha256'] ) === 64, 'plan digest missing' );
check( in_array( 'independent_host_signed_release_required', $plan['blockers'], true ), 'independent signer not required' );
check( $plan['host_release_evidence']['provider_readiness']==='PROVIDER_READBACK_UNAVAILABLE', 'missing provider must remain unknown' );
check( $plan['blockers_are_external_requirements']===true, 'requirements not distinguished from observation' );
if (true) { class MAD4B_Original_Native_Operation_Providers_V1 {
    public static $ready=false;
    public static function legacy_admitted($op,$scope,$format) {
        if ($op!=='host.source.release'||$scope!=='host'||$format!=='host.source.ref.v1') throw new Exception('wrong operation');
        return self::$ready;
    }
}
class MAD4B_SCP_Original305_Incident_Review {
    public static function operational_health(){return ['code'=>'ORIGINAL305_HISTORICAL_HOLD'];}
}
}
$unready=MAD4B_SCP_Selected_Head_Update::plan(['reason'=>'fixture']);
check($unready['host_release_evidence']['provider_readiness']==='SIGNED_PROVIDER_NOT_ADMITTED','negative provider readback missing');
check($unready['host_release_evidence']['incident_observation']==='ORIGINAL305_HISTORICAL_HOLD','incident observation missing');
MAD4B_Original_Native_Operation_Providers_V1::$ready=true;
$ready=MAD4B_SCP_Selected_Head_Update::plan(['reason'=>'fixture']);
check($ready['host_release_evidence']['provider_readiness']==='SIGNED_PROVIDER_READY','positive provider readback missing');
foreach (['exact_site_owner_authorization','independent_host_signed_release','original312_313_host_handoff'] as $key)
    check($ready['host_release_evidence'][$key]==='NOT_EVALUATED_EXTERNAL_PLAN_REQUIRED','provider readiness promoted to exact evidence');
check(!$ready['eligible']&&!$ready['current_host_release_certified']&&!$ready['authorizing'],'provider readiness granted release authority');
check($ready['blockers']===$unready['blockers'],'original requirements changed');
$denied = MAD4B_SCP_Selected_Head_Update::can_apply();
check( $denied instanceof WP_Error && 'mad4b_selected_head_local_host_original_authority_required' === $denied->get_error_code(), 'direct apply was not denied' );
$denied_apply = MAD4B_SCP_Selected_Head_Update::apply( array() );
check( $denied_apply instanceof WP_Error, 'direct selected-head apply was accepted' );
$legacy = MAD4B_SCP_Selected_Head_Update::plan( array( 'reason' => 'Do not accept GH selector',
    'candidate_source' => array( 'repository' => 'mad4bdigital-ai/WordPress', 'type' => 'branch', 'reference' => 'master' ) ) );
check( in_array( 'legacy_github_source_selector_disabled', $legacy['blockers'], true ), 'legacy source selector accepted' );
echo "PASS: selected-head plans route through local Host source with independent-signature blocker; direct apply denied; no GitHub access\n";
