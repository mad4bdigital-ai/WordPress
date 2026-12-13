<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CLI', true );
define( 'MAD4B_SCP_MCP_CLI_REQUEST', true );

function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
class WP_Error { public function __construct(...$args) {} }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_get_environment_type() { return 'staging'; }

class WP_CLI {
	public static $commands = array();
	public static $lines = array();
	public static function add_command( $name, $callback ) { self::$commands[ $name ] = $callback; }
	public static function line( $line ) { self::$lines[] = $line; }
	public static function error( $message ) { throw new RuntimeException( $message ); }
}

final class MAD4B_SCP_Site_Profile {
	public static function status() { return array( 'configured' => true, 'environment' => 'staging' ); }
}
final class MAD4B_SCP_Schema {
	public static function status( $fresh = false ) { return array( 'ready' => true, 'fresh' => (bool) $fresh ); }
}
final class MAD4B_SCP_Live_Acceptance_Observer {
	public static $overrides = array();
	public static function build_provenance_status() {
		return array_replace( array(
			'manifest_present' => true,
			'manifest_valid' => true,
			'runtime_manifest_match' => true,
			'stale' => false,
			'provenance_mismatch' => array(),
			'source_commit_sha' => str_repeat( 'a', 40 ),
		), self::$overrides );
	}
}
$GLOBALS['wp_version'] = '7.1.2';

require dirname( __DIR__ ) . '/includes/class-mad4b-scp-cli.php';

$fail = static function ( $message ) {
	fwrite( STDERR, 'FAIL wp-cli-readonly-contract: ' . $message . PHP_EOL );
	exit( 1 );
};
$check = static function ( $condition, $message ) use ( $fail ) { if ( ! $condition ) $fail( $message ); };

$expected = array(
	'mad4b status',
	'mad4b diagnostics schema',
	'mad4b diagnostics runtime',
	'mad4b diagnostics write',
	'mad4b package verify',
	'mad4b provider reconcile-plan',
	'mad4b operations',
);
$actual = array_keys( WP_CLI::$commands );
sort( $expected );
sort( $actual );
$check( $expected === $actual, 'unexpected CLI command catalog: ' . json_encode( $actual ) );

foreach ( WP_CLI::$commands as $name => $callback ) {
	$before = count( WP_CLI::$lines );
	call_user_func( $callback, array(), array() );
	$check( count( WP_CLI::$lines ) === $before + 1, $name . ' did not emit exactly one machine response' );
	$row = json_decode( WP_CLI::$lines[ $before ], true );
	$check( is_array( $row ), $name . ' output is not JSON' );
	$check( 'mad4b.wp-cli.v1' === $row['cli_contract'], $name . ' lost CLI contract' );
	$check( false === $row['mutation_performed'], $name . ' reported mutation' );
	$check( false === $row['authorizing'], $name . ' became authorizing' );
}

$catalog = json_decode( end( WP_CLI::$lines ), true );
// The original core owns read-only commands; a separately governed scheduler
// owns one bounded mutation. Validate the declared operation against real registrations.
$check( true === $catalog['write_commands_available'], 'bounded scheduler declaration missing' );
$check( false === $catalog['mcp_governed_write_enabled_by_cli'], 'CLI widened remote write authority' );
$check( 'site-bound_content_readiness_scheduled_scan_only' === $catalog['write_scope'], 'CLI widened local mutation scope' );
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-cli-execution-context.php';
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-cli-readiness.php';
$registered=array_keys(WP_CLI::$commands);
$advertised=array();$writes=array();
foreach($catalog['commands'] as $entry) {
    $command=explode(' --',$entry['command'],2)[0];
    $advertised[]=$command;
    $check(isset(WP_CLI::$commands[$command]), 'advertised command lacks registered owner: '.$command);
    if($entry['readonly']===false) {
        $writes[]=$command;
        $check($entry['operation']==='content_readiness.scheduled_scan' && $entry['host_vps_only']===true
            && $entry['scope']==='site-bound_approved_local_schedule_only','unexpected mutation scope');
    }
}
$advertised[]='mad4b operations';sort($advertised);sort($registered);
$check($registered===$advertised,'registered and advertised command inventory differs');
$check($writes===['mad4b readiness run'],'unexpected CLI mutation inventory');
$check(WP_CLI::$commands['mad4b readiness run']===[MAD4B_SCP_CLI_Readiness::class,'run_command'],'wrong scheduler owner');
$check( false === $catalog['generic_shell_available'], 'CLI exposed generic shell' );
$check( false === $catalog['raw_sql_available'], 'CLI exposed raw SQL' );

$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-mad4b-scp-cli.php' );
foreach ( array(
	'wp_insert_post(',
	'wp_update_post(',
	'update_option(',
	'delete_option(',
	'$wpdb->insert',
	'$wpdb->update',
	'WP_CLI::runcommand',
	'shell_exec(',
	'exec(',
	'proc_open(',
	'passthru(',
	'system(',
	'eval(',
) as $forbidden ) {
	$check( false === strpos( $source, $forbidden ), 'CLI contains forbidden mutation/command primitive: ' . $forbidden );
}


$verify = static function ( $overrides ) {
    MAD4B_SCP_Live_Acceptance_Observer::$overrides = $overrides;
    call_user_func( WP_CLI::$commands['mad4b package verify'], array(), array() );
    return json_decode( end( WP_CLI::$lines ), true );
};
$good = $verify( array() );
$check( true === $good['verified'] && false === $good['authorizing']
    && false === $good['mutation_performed']
    && true === $good['external_release_root_required_for_release_authorization']
    && 'runtime_readback_only' === $good['verification_scope'],
    'canonical empty mismatch list must verify runtime only' );
foreach ( array(
    array( 'provenance_mismatch' => array( 'runtime_file_mismatch:example.php' ) ),
    array( 'provenance_mismatch' => false ),
    array( 'provenance_mismatch' => null ),
    array( 'provenance_mismatch' => '' ),
    array( 'provenance_mismatch' => '0' ),
    array( 'manifest_present' => false ),
    array( 'manifest_valid' => false ),
    array( 'runtime_manifest_match' => false ),
    array( 'stale' => true ),
) as $invalid ) {
    $row = $verify( $invalid );
    $check( false === $row['verified'] && false === $row['authorizing']
        && false === $row['mutation_performed'], 'invalid or mismatched evidence verified: ' . json_encode( $invalid ) );
}
MAD4B_SCP_Live_Acceptance_Observer::$overrides = array();

// CLI must forward only original selectors and preserve original plan truth.
class MAD4B_SCP_Policy { public static $allowed=false; public static function can_read(){return self::$allowed;} }
class MAD4B_SCP_Provider_Compatibility_Certification {
    public static $calls=0; public static $changed=false;
    public static function recertification_plan($input){
        self::$calls++;
        return ['read_only'=>true,'authorizing'=>false,'selector'=>$input,'reused_count'=>self::$changed?0:1,'steps'=>self::$changed?[['action'=>'run_behavioral_and_rollback_probe']]:[]];
    }
}
$invoke=static function($args){call_user_func(WP_CLI::$commands['mad4b provider reconcile-plan'],[],$args);return json_decode(end(WP_CLI::$lines),true);};
$check($invoke(['provider'=>'fixture'])['blocker']==='read_permission_required'&&MAD4B_SCP_Provider_Compatibility_Certification::$calls===0,'CLI provider plan must respect read policy');
MAD4B_SCP_Policy::$allowed=true;
$check($invoke(['provider'=>'fixture','force'=>true])['blocker']==='invalid_selector'&&MAD4B_SCP_Provider_Compatibility_Certification::$calls===0,'CLI provider plan refuses unsupported selectors');
$plan=$invoke(['provider'=>'fixture','capability'=>'meta.write','ability'=>'fixture/update']);
$check($plan['plan']['selector']===['provider_id'=>'fixture','capability_id'=>'meta.write','ability'=>'fixture/update']&&$plan['plan']['reused_count']===1&&$plan['plan']['steps']===[]&&!$plan['authorizing'],'CLI preserves eligible reuse without repeat probe');
MAD4B_SCP_Provider_Compatibility_Certification::$changed=true;
$plan=$invoke(['provider'=>'fixture']);
$check($plan['plan']['reused_count']===0&&$plan['plan']['steps'][0]['action']==='run_behavioral_and_rollback_probe'&&!$plan['mutation_performed'],'CLI preserves changed capability probe requirement');
echo "mad4b.wp-cli.readonly.v1: PASS\n";
