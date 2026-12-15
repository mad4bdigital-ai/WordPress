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


// Certified first-party transport is exact and server-owned. No authority is
// created by recognizing an asset URL; the caller schema stays unchanged.
function wp_parse_url($url,$part){return parse_url($url,$part);}
function wp_http_validate_url($url){return $url;}
$guard = new ReflectionMethod('MAD4B_SCP_Plugin_Package','certified_upstream_url_allowed');
if ( PHP_VERSION_ID < 80100 ) $guard->setAccessible(true);
$state = new ReflectionMethod('MAD4B_SCP_Plugin_Package','certified_upstream_release_state');
if ( PHP_VERSION_ID < 80100 ) $state->setAccessible(true);
foreach (array('sample-first-party','another-component') as $slug) {
    $source = str_repeat('a',40);
    $digest = str_repeat('b',64);
    $asset = 'mad4b-component-'.$slug.'-'.$source.'-'.$digest.'.zip';
    $url = 'https://github.com/mad4bdigital-ai/WordPress/releases/download/mad4b-site-control-plane-update-channel/'.$asset;
    $row = array('provider_id'=>$slug,'component'=>'','plugin_file'=>$slug.'/'.$slug.'.php',
        'archive'=>$asset,'archive_sha256'=>$digest,'archive_bytes'=>1234,'package_url'=>$url,
        'certification_authority'=>'first_party_master_release:'.$source);
    if (!$guard->invoke(null,$url,$row) || !$state->invoke(null,$row)['available'])
        throw new RuntimeException('exact certified first-party release rejected');
    if (!$guard->invoke(null,$url,array_replace($row,array('plugin_file'=>$slug.'/bootstrap.php'))))
        throw new RuntimeException('certified alternate bootstrap rejected');
    foreach (array(
        array('certification_authority'=>''),
        array('certification_authority'=>'first_party_master_release:'.str_repeat('c',40)),
        array('archive_sha256'=>str_repeat('d',64)),
        array('archive'=>'different.zip'),
        array('provider_id'=>'different-provider'),
        array('component'=>'unexpected'),
        array('plugin_file'=>'other/other.php'),
    ) as $patch) {
        $bad=array_replace($row,$patch);
        if ($guard->invoke(null,$url,$bad) || $state->invoke(null,$bad)['available'])
            throw new RuntimeException('mismatched certified identity accepted');
    }
    foreach (array($url.'?extra=1',$url.'#fragment',
        str_replace('https://','http://',$url),
        str_replace('github.com','github.com.example.invalid',$url),
        str_replace('mad4bdigital-ai/WordPress','other/WordPress',$url),
        str_replace('mad4b-site-control-plane-update-channel','other-release',$url)) as $bad_url) {
        if ($guard->invoke(null,$bad_url,$row))
            throw new RuntimeException('noncanonical first-party URL accepted');
    }
    if ($state->invoke(null,array_replace($row,array('archive_bytes'=>0)))['available'])
        throw new RuntimeException('missing certified size accepted');
    echo 'PASS exact first-party source and rejection matrix '.$slug.PHP_EOL;
}
if (!$guard->invoke(null,'https://github.com/WordPress/mcp-adapter/releases/download/v0.7.1/mcp-adapter.zip',array()))
    throw new RuntimeException('existing MCP Adapter lane regressed');
echo 'PASS existing MCP Adapter source'.PHP_EOL;
