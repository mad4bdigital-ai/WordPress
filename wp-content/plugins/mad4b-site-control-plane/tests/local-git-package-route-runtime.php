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
    public static $source='local_integration';public static $ref='fixture/main'; public static $observation=[]; public static $reader=true;
    public static function request(){return ['contract'=>'mad4b.release-source-request.v1','authorizing'=>false,'type'=>self::$source,'reference'=>self::$source==='local_integration'?self::$ref:''];}
    public static function can_read(){return self::$reader;}
    public static function dynamic_source_status(){return self::$observation;}
    public static function validate_selection($kind,$ref){return in_array($kind,['local_integration','github_master'],true)?['type'=>$kind,'reference'=>$ref]:false;}
}
class MAD4B_SCP_WordPress_Native_Opt_In { public static function enabled(){return true;} }
function wp_has_ability($name){return in_array($name,['mad4b/wp-native-build-plan','mad4b/control-plane-selected-head-plan'],true);}
$d=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging');
check($d['source']['kind']==='local_integration' && $d['source']['selection_valid'],'selected source not observed');
$v=$d['source_verification_providers'];
check(count($v)===3 && $v[0]['source_compatible'] && !$v[1]['source_compatible'],'verification provider catalog wrong');
check(!$v[0]['host_signature_required_for_observation'] && $v[2]['host_signature_required_for_observation'],'Host observation boundary wrong');
foreach($v as $entry) check(!$entry['runtime_availability_verified'] && !$entry['deployment_policy_evaluated'] && !$entry['execution_authorized'],'declaration elevated to live verification or authority');

check($d['build_providers'][0]['source_compatible'] && !$d['build_providers'][1]['source_compatible'],'local source incorrectly assigned to GitHub builder');
check($d['deployment_providers'][1]['enabled'] && !$d['deployment_providers'][1]['selected_local_package_binding_supported'],'opt-in confused with local package binding');
check(!$d['deployment_providers'][1]['execution_authorized'] && !$d['automatic_fallback_allowed'] && !$d['release_certified'],'unexpected deployment admission');
$rows=MAD4B_SCP_Package_Route_Resolver::inventory('staging', ['jetengine'=>[]]);
check(!isset($rows[0]['release_dimensions']) && isset($rows[1]['release_dimensions']),'projection scope wrong');
$original_route=MAD4B_SCP_Package_Route_Resolver::resolve('mad4b','staging',[]);
MAD4B_Release_Source_Admission::$source='github_master';
$d=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging');
check($d['build_providers'][1]['source_compatible'] && !$d['build_providers'][0]['source_compatible'],'source update not reflected');
check($d['source_verification_providers'][1]['source_compatible'] && !$d['source_verification_providers'][0]['source_compatible'],'GitHub verifier compatibility wrong');
check($d['source_verification_providers'][1]['cryptographic_attestation_required_for_verified_release'],'GitHub identity-only promoted to cryptographic verification');

check(!MAD4B_SCP_Package_Route_Resolver::release_dimensions('production')['deployment_providers'][1]['enabled'],'production native opt-in not denied');
MAD4B_Release_Source_Admission::$source='unknown';
check(!MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging')['source']['selection_valid'],'invalid source admitted');
check($original_route===MAD4B_SCP_Package_Route_Resolver::resolve('mad4b','staging',[]),'route not stable');
echo "PASS: separate source, build and deployment observation; no fallback or changed authority\n";

MAD4B_Release_Source_Admission::$source='local_integration';
$pin=str_repeat('a',40);$other=str_repeat('b',40);
MAD4B_Release_Source_Admission::$ref='fixture/main@'.$pin;
MAD4B_Release_Source_Admission::$observation=['state'=>'CURRENT_SOURCE_REPORT','current_head'=>$pin,'report_source_sha'=>$pin,'authorizing'=>false];
$d=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging');
$o=$d['source']['local_observation'];
check($o['selection_mode']==='pinned' && $o['requested_commit']===$pin && $o['report_matches_selection'],'matching pin not projected');
check(!$d['source']['immutable_source_verified'] && !$d['deployment_providers'][1]['execution_authorized'],'comparison elevated to authority');
MAD4B_Release_Source_Admission::$observation['current_head']=$other;
MAD4B_Release_Source_Admission::$observation['report_source_sha']=$other;
$o=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging')['source']['local_observation'];
check(!$o['report_matches_selection'] && $o['state']==='PINNED_COMPARISON_MISMATCH','wrong pin accepted');
MAD4B_Release_Source_Admission::$ref='fixture/main';
$o=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging')['source']['local_observation'];
check($o['selection_mode']==='latest' && $o['report_matches_selection'],'latest report not projected');
MAD4B_Release_Source_Admission::$observation['state']='SOURCE_PREFLIGHT_REFRESH_REQUIRED';
$o=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging')['source']['local_observation'];
check(!$o['report_matches_selection'],'stale report accepted');
MAD4B_Release_Source_Admission::$observation['state']='CURRENT_SOURCE_REPORT';
MAD4B_Release_Source_Admission::$observation['authorizing']=true;
$o=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging')['source']['local_observation'];
check(!$o['report_matches_selection'] && $o['comparison_commit']==='','authorizing data accepted');
MAD4B_Release_Source_Admission::$reader=false;
MAD4B_Release_Source_Admission::$observation['authorizing']=false;
$o=MAD4B_SCP_Package_Route_Resolver::release_dimensions('staging')['source']['local_observation'];
check(!$o['report_matches_selection'] && $o['comparison_commit']==='','reader permission bypassed');
echo "PASS: local source observation exact pin, latest, stale, mismatched, nonauthorizing and read permission\n";
