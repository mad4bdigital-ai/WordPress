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

class MAD4B_Release_Source_Admission {
    public static $source='local_integration';
    public static function request(){return ['contract'=>'mad4b.release-source-request.v1','authorizing'=>false,'type'=>self::$source,'reference'=>self::$source==='local_integration'?'fixture/main':''];}
    public static function validate_selection($kind,$ref){return in_array($kind,['local_integration','github_master'],true)?['type'=>$kind,'reference'=>$ref]:false;}
}
class MAD4B_SCP_WordPress_Native_Opt_In { public static function enabled(){return true;} }
function wp_has_ability($name){return in_array($name,['mad4b/wp-native-build-plan','mad4b/control-plane-selected-head-plan'],true);}
$d=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging');
check($d['source']['kind']==='local_integration' && $d['source']['selection_valid'],'selected source not observed');
check($d['build_providers'][0]['source_compatible'] && !$d['build_providers'][1]['source_compatible'],'local source incorrectly assigned to GitHub builder');
check($d['deployment_providers'][1]['enabled'] && !$d['deployment_providers'][1]['selected_local_package_binding_supported'],'opt-in confused with local package binding');
check(!$d['deployment_providers'][1]['execution_authorized'] && !$d['automatic_fallback_allowed'] && !$d['release_certified'],'unexpected deployment admission');
$rows=MAD4B_SCP_Package_Route_Resolver::inventory('staging', ['jetengine'=>[]]);
check(!isset($rows[0]['release_dimensions']) && isset($rows[1]['release_dimensions']),'projection scope wrong');
$original_route=MAD4B_SCP_Package_Route_Resolver::resolve('mad4b','staging',[]);
MAD4B_Release_Source_Admission::$source='github_master';
$d=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging');
check($d['build_providers'][1]['source_compatible'] && !$d['build_providers'][0]['source_compatible'],'source update not reflected');
check(!MAD4B_SCP_Package_Route_Resolver::release_dimensions('production')['deployment_providers'][1]['enabled'],'production native opt-in not denied');
MAD4B_Release_Source_Admission::$source='unknown';
check(!MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging')['source']['selection_valid'],'invalid source admitted');
check($original_route===MAD4B_SCP_Package_Route_Resolver::resolve('mad4b','staging',[]),'route not stable');
echo "PASS: separate source, build and deployment observation; no fallback or changed authority\n";
