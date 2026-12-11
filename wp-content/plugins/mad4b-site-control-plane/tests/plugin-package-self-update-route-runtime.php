<?php
/** Hermetic guard: control-plane self updates may not enter third-party package plan. */
define( 'ABSPATH', __DIR__ . '/' );
class WP_Error {
    private $code;
    private $data;
    public function __construct( $code, $message, $data = null ) { $this->code = $code; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_data() { return $this->data; }
}
require_once __DIR__ . '/../includes/class-mad4b-scp-plugin-package.php';
$authority = new ReflectionMethod( 'MAD4B_SCP_Plugin_Package', 'authority' );
if ( PHP_VERSION_ID < 80100 ) $authority->setAccessible( true );
foreach ( array( 'mad4b', 'mad4b-site-control-plane', 'mad4b_site_control_plane' ) as $id ) {
    $result = $authority->invoke( null, $id, '' );
    if ( ! $result instanceof WP_Error || 'mad4b_control_plane_self_update_route_required' !== $result->get_error_code() ) {
        fwrite( STDERR, 'self-update incorrectly entered provider pipeline: ' . $id . PHP_EOL );
        exit( 1 );
    }
}
foreach ( array(
    'mad4b' => 'governed_control_plane_self_update',
    'mad4b-site-control-plane' => 'governed_control_plane_self_update',
    'missing-provider' => 'certified_provider_inventory',
) as $id => $expected_route ) {
    $result = $authority->invoke( null, $id, '' );
    $data = $result instanceof WP_Error ? $result->get_error_data() : null;
    if ( ! is_array( $data ) || ( $data['route'] ?? '' ) !== $expected_route
        || ( $data['production_allowed'] ?? true ) !== false
        || ( $data['auto_apply_allowed'] ?? true ) !== false
        || ( $data['mutation_performed'] ?? true ) !== false ) {
        fwrite( STDERR, 'non-authorizing route guidance invalid: ' . $id . PHP_EOL );
        exit( 1 );
    }
}
echo "plugin-package-self-update-route: PASS\n";

// The generic provider planner must redirect the explicitly selected official
// Control Plane route without starting download, installation or authorization.
define( 'MAD4B_SCP_RELEASE_SOURCE_PROVIDER', 'github' );
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim($v);}
class MAD4B_SCP_Site_Profile {
    public static $env='staging';
    public static function environment_resolution(){return array(
        'profile_environment_authoritative'=>true, 'wordpress_profile_mismatch'=>false,
        'effective_environment'=>self::$env );}
}
foreach (array('local','development','staging','production') as $env) {
    MAD4B_SCP_Site_Profile::$env=$env;
    $r=MAD4B_SCP_Plugin_Package::plan(array('provider_id'=>'mad4b-site-control-plane'));
    $d=$r instanceof WP_Error?$r->get_error_data():null;
    if (!$r instanceof WP_Error || $r->get_error_code()!=='mad4b_control_plane_self_update_route_required'
        || !is_array($d) || $d['plan_ability']!=='mad4b/control-plane-native-plan'
        || $d['route']!=='control_plane_official_release' || $d['eligible_to_plan']
        || $d['site_write_authorized'] || $d['mutation_performed']) {
        throw new RuntimeException('generic planner route mismatch '.$env);
    }
    echo 'PASS generic package planner redirects official route '.$env.PHP_EOL;
}
