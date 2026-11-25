<?php
/** Pure routing contract: local Host source cannot imply write authority. */
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-package-route-resolver.php';
function check( $yes, $message ) { if ( ! $yes ) { fwrite( STDERR, $message . "\n" ); exit( 1 ); } }
$local = MAD4B_SCP_Package_Route_Resolver::resolve( 'mad4b-site-control-plane', 'staging', array() );
check( 'control_plane_host_local_git' === $local['route'], 'local route not selected' );
check( '' === $local['plan_ability'] && 'host.source.release' === $local['host_operation_id'] && $local['host_route_is_external'], 'external Host operation incorrectly exposed as WP ability' );
check( 'host_pinned_local_git' === $local['source_provider'], 'wrong pinned source' );
check( ! $local['remote_git_required'] && ! $local['github_fallback_automatic'], 'unexpected remote Git reliance' );
check( ! $local['eligible_to_plan'] && ! $local['site_write_authorized'], 'route incorrectly grants permission' );
check( in_array( 'independent_host_signed_release_required', $local['blockers'], true ), 'signed release not required' );
check( ! $local['caller_supplied_package_allowed'] && ! $local['auto_apply_allowed'], 'arbitrary or automatic install allowed' );
$production = MAD4B_SCP_Package_Route_Resolver::resolve( 'mad4b', 'production', array() );
check( ! $production['eligible_to_plan'] && in_array( 'staging_required', $production['blockers'], true ), 'production route not blocked' );
$provider = MAD4B_SCP_Package_Route_Resolver::resolve( 'jetengine', 'staging', array( 'jetengine' => array() ) );
check( 'certified_provider_package' === $provider['route'] && $provider['eligible_to_plan'], 'provider flow regressed' );
$unknown = MAD4B_SCP_Package_Route_Resolver::resolve( 'unknown-addon', 'staging', array() );
check( 'none' === $unknown['route'] && ! $unknown['eligible_to_plan'], 'unknown provider admitted' );
$empty = MAD4B_SCP_Package_Route_Resolver::resolve( '', 'staging', array() );
check( in_array( 'target_required', $empty['blockers'], true ), 'empty target allowed' );
echo "PASS: local-first route, Host signing gate, no automatic or caller package, Production denial, JetEngine compatibility\n";
