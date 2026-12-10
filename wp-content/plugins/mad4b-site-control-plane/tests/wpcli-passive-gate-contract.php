<?php
/**
 * Isolated read-only regression for the ARE-verified passive WP-CLI gate.
 * Does not bootstrap WordPress or connect to a database.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CLI', true );
class WP_CLI {
    public static $arguments = array();
    public static function get_runner() {
        return (object) array( 'arguments' => self::$arguments );
    }
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-wpcli-passive-gate.php';

function wpcli_gate_assert( $name, $args, $raw, $expected ) {
    $actual = MAD4B_SCP_WPCLI_Passive_Gate::matches( $args, $raw );
    if ( $actual !== $expected ) {
        fwrite( STDERR, 'FAIL ' . $name . PHP_EOL );
        exit( 1 );
    }
    WP_CLI::$arguments = $args;
    $_SERVER['argv'] = $raw;
    $runtime = MAD4B_SCP_WPCLI_Passive_Gate::allowed_request();
    if ( $runtime !== $expected ) {
        fwrite( STDERR, 'FAIL actual CLI classification: ' . $name . PHP_EOL );
        exit( 1 );
    }
}
$raw = array( 'wp', '--quiet', '--skip-themes' );
wpcli_gate_assert( 'option_get', array( 'option', 'get', 'home' ), array_merge( $raw, array( 'option', 'get', 'home' ) ), true );
wpcli_gate_assert( 'plugin_list', array( 'plugin', 'list', '--field=name' ), array_merge( $raw, array( 'plugin', 'list', '--field=name' ) ), true );
wpcli_gate_assert( 'theme_status', array( 'theme', 'status' ), array_merge( $raw, array( 'theme', 'status' ) ), true );
wpcli_gate_assert( 'core_version', array( 'core', 'version' ), array_merge( $raw, array( 'core', 'version' ) ), true );
wpcli_gate_assert( 'eval_is_full', array( 'eval', 'echo 1;' ), array( 'wp', 'eval', 'echo 1;' ), false );
wpcli_gate_assert( 'eval_file_is_full', array( 'eval-file', 'script.php' ), array( 'wp', 'eval-file', 'script.php' ), false );
wpcli_gate_assert( 'option_update_is_full', array( 'option', 'update', 'home', 'x' ), array( 'wp', 'option', 'update', 'home', 'x' ), false );
wpcli_gate_assert( 'plugin_activate_is_full', array( 'plugin', 'activate', 'x' ), array( 'wp', 'plugin', 'activate', 'x' ), false );
wpcli_gate_assert( 'plugin_install_is_full', array( 'plugin', 'install', 'x' ), array( 'wp', 'plugin', 'install', 'x' ), false );
wpcli_gate_assert( 'mad4b_command_is_full', array( 'mad4b', 'status' ), array( 'wp', 'mad4b', 'status' ), false );
wpcli_gate_assert( 'post_list_is_full', array( 'post', 'list' ), array( 'wp', 'post', 'list' ), false );
wpcli_gate_assert( 'require_flag_is_full', array( 'option', 'get', 'home' ), array( 'wp', '--require=custom.php', 'option', 'get', 'home' ), false );
wpcli_gate_assert( 'exec_flag_is_full', array( 'option', 'get', 'home' ), array( 'wp', '--exec=custom.php', 'option', 'get', 'home' ), false );
wpcli_gate_assert( 'context_flag_is_full', array( 'option', 'get', 'home' ), array( 'wp', '--context=admin', 'option', 'get', 'home' ), false );
wpcli_gate_assert( 'url_flag_is_full', array( 'option', 'get', 'home' ), array( 'wp', '--url=https://example.com', 'option', 'get', 'home' ), false );
wpcli_gate_assert( 'user_flag_is_full', array( 'option', 'get', 'home' ), array( 'wp', '--user=1', 'option', 'get', 'home' ), false );
wpcli_gate_assert( 'invalid_arguments_are_full', null, array( 'wp' ), false );

// The full-runtime read classification is distinct from the early exit.
// Native commands that require WordPress registration keep the full boot.
$matrix = array(
    array( array('post','list'), true ),
    array( array('post','get','12'), true ),
    array( array('term','list','category'), true ),
    array( array('term','get','category','12'), true ),
    array( array('post-type','list'), true ),
    array( array('taxonomy','get','category'), true ),
    array( array('user','list'), true ),
    array( array('user','get','7'), true ),
    array( array('post','meta','list','12'), true ),
    array( array('term','meta','get','12','fixture'), true ),
    array( array('user','meta','get','7','fixture'), true ),
    array( array('option','get','home'), true ),
    array( array('plugin','list'), true ),
    array( array('mad4b','authority','auto-plan'), true ),
    array( array('mad4b','authority','reviews'), true ),
    array( array('mad4b','authority','enrollment-status'), true ),
    array( array('mad4b','provider','reconnect-plan'), true ),
    array( array('mad4b','company-local-readback'), true ),
    array( array('mad4b','presentation-browser-status'), true ),
    array( array('post','update','12'), false ),
    array( array('term','delete','category','12'), false ),
    array( array('user','meta','update','7','fixture'), false ),
    array( array('post','meta','delete','12','fixture'), false ),
    array( array('mad4b','authority','reconcile-safe'), false ),
    array( array('mad4b','provider','reconnect-start'), false ),
    array( array('mad4b','presentation-browser-import'), false ),
    array( array('mad4b','presentation-audit'), false ),
    array( array('mad4b','readiness','run'), false ),
    array( array('eval','fixture'), false ),
    array( array('unknown','list'), false ),
    array( array('mad4b','status','unexpected'), false ),
);
foreach ($matrix as list($args,$expected)) {
    $raw=array_merge(array('wp','--user=7','--url=https://fixture.test'),$args);
    WP_CLI::$arguments=$args;
    $_SERVER['argv']=$raw;
    if ( MAD4B_SCP_WPCLI_Passive_Gate::full_boot_read_only_request() !== $expected
        || MAD4B_SCP_WPCLI_Passive_Gate::allowed_request() !== false ) {
        throw new RuntimeException('Full registration read classification failed: '.implode(' ',$args));
    }
    foreach (array('--require=fixture.php','--exec=fixture','--prompt') as $flag) {
        if (MAD4B_SCP_WPCLI_Passive_Gate::full_boot_read_only_matches($args,array_merge($raw,array($flag)))) {
            throw new RuntimeException('Script/prompt must retain prior lifecycle');
        }
    }
}
echo "Full boot maintenance separation: PASS (31 classifications + 93 script/prompt checks)\n";
$bootstrap = file_get_contents( dirname( __DIR__ ) . '/mad4b-site-control-plane.php' );
$deactivation = strpos( $bootstrap, "register_deactivation_hook( __FILE__" );
$guard = strpos( $bootstrap, "MAD4B_SCP_WPCLI_Passive_Gate::allowed_request()" );
$native = strpos( $bootstrap, 'Plain GET/HEAD views of WordPress' );
if ( false === $deactivation || false === $guard || false === $native
    || ! ( $deactivation < $guard && $guard < $native ) ) {
    fwrite( STDERR, "FAIL bootstrap order / lifecycle invariants\n" );
    exit( 1 );
}
echo "mad4b.wpcli-passive-gate.v1: PASS\n";
