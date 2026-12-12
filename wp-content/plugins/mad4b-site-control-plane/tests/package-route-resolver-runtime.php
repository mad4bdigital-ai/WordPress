<?php
define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/../includes/class-mad4b-scp-package-route-resolver.php';
$providers = array( 'mcp_adapter' => array(), 'elementor' => array() );
$cases = array(
    array( 'mad4b', 'staging', 'control_plane_host_local_git', false ),
    array( 'mad4b-site-control-plane', 'staging', 'control_plane_host_local_git', false ),
    array( 'mcp_adapter', 'staging', 'certified_provider_package', true ),
    array( 'elementor', 'staging', 'certified_provider_package', true ),
    array( 'unknown', 'staging', 'none', false ),
    array( 'mad4b', 'production', 'control_plane_host_local_git', false ),
    array( 'mcp_adapter', 'production', 'certified_provider_package', false ),
    array( '', 'staging', 'none', false ),
);
foreach ( $cases as $case ) {
    $result = MAD4B_SCP_Package_Route_Resolver::resolve( $case[0], $case[1], $providers );
    if ( $result['route'] !== $case[2] || $result['eligible_to_plan'] !== $case[3]
        || $result['auto_apply_allowed'] !== false
        || $result['caller_supplied_package_allowed'] !== false
        || $result['mutation_performed'] !== false ) {
        fwrite( STDERR, 'route resolution failed: ' . json_encode( $case ) . PHP_EOL );
        exit( 1 );
    }
}
echo "package-route-resolver-runtime: PASS\n";

// Explicit official source already supported by Self Update. Route discovery
// must agree without opening the generic package installer or issuing grants.
define( 'MAD4B_SCP_RELEASE_SOURCE_PROVIDER', 'github' );
foreach ( array( 'local', 'development', 'staging', 'production', 'unknown' ) as $env ) {
    $r = MAD4B_SCP_Package_Route_Resolver::resolve( 'mad4b', $env, $providers );
    if ( $r['route'] !== 'control_plane_official_release'
        || $r['plan_ability'] !== 'mad4b/control-plane-native-plan'
        || $r['source_provider'] !== 'github_official_release'
        || $r['host_release_signed_required'] || $r['host_route_is_external']
        || $r['host_operation_id'] !== ''
        || $r['eligible_to_plan'] || $r['route_is_authority'] || $r['site_write_authorized']
        || $r['auto_apply_allowed'] || $r['github_fallback_automatic']
        || $r['caller_supplied_package_allowed'] || $r['mutation_performed']
        || ! in_array( 'dedicated_native_plan_required', $r['blockers'], true )
        || in_array( 'staging_required', $r['blockers'], true )
        || ( ( $env === 'unknown' ) !== in_array( 'environment_unverified', $r['blockers'], true ) ) ) {
        throw new RuntimeException( 'official route projection mismatch: ' . $env );
    }
    $third = MAD4B_SCP_Package_Route_Resolver::resolve( 'elementor', $env, $providers );
    if ( $third['eligible_to_plan'] !== ( $env === 'staging' ) )
        throw new RuntimeException( 'third-party policy changed: ' . $env );
    echo 'PASS official route guidance ' . $env . PHP_EOL;
}
