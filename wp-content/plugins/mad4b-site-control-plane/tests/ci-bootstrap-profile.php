<?php
/** Opt-in CI timings; observe the existing bootstrap without changing its result. */
if ( PHP_SAPI !== 'cli' || ! defined( 'WP_CLI' ) || ! WP_CLI
    || getenv( 'GITHUB_ACTIONS' ) !== 'true'
    || getenv( 'MAD4B_CI_BOOTSTRAP_PROFILE' ) !== '1' ) return;

$mad4b_ci_started = microtime( true );
// Allocation and live usage differ; retain both. Count included files
// without retaining paths or request data. This is CI-only observation.
$mad4b_ci_memory = static function () {
    return array( 'memory_used_bytes' => memory_get_usage( false ),
        'memory_allocated_bytes' => memory_get_usage( true ),
        'memory_peak_allocated_bytes' => memory_get_peak_usage( true ),
        'included_files' => count( get_included_files() ) );
};
$mad4b_ci_initial_memory = $mad4b_ci_memory();
$mad4b_ci_http = array();
$mad4b_ci_emit = static function ( array $row ) {
    fwrite( STDERR, 'MAD4B_BOOTSTRAP_PROFILE ' . json_encode( $row, JSON_UNESCAPED_SLASHES ) . PHP_EOL );
};
foreach ( array( 'muplugins_loaded', 'plugins_loaded', 'after_setup_theme', 'init', 'wp_loaded', 'wp_abilities_api_init', 'mcp_adapter_init' ) as $mad4b_ci_hook ) {
    $mad4b_ci_phase = null;
    WP_CLI::add_wp_hook( $mad4b_ci_hook, static function () use ( &$mad4b_ci_phase, $mad4b_ci_memory ) {
        $mad4b_ci_phase = array( 'at' => microtime( true ), 'memory' => $mad4b_ci_memory() );
    }, PHP_INT_MIN, 0 );
    WP_CLI::add_wp_hook( $mad4b_ci_hook, static function () use ( &$mad4b_ci_phase, $mad4b_ci_hook, $mad4b_ci_started, $mad4b_ci_emit, $mad4b_ci_memory ) {
        if ( ! is_array( $mad4b_ci_phase ) ) return;
        $now = $mad4b_ci_memory();
        $mad4b_ci_emit( array( 'phase' => $mad4b_ci_hook,
            'phase_ms' => round( ( microtime( true ) - $mad4b_ci_phase['at'] ) * 1000, 2 ),
            'total_ms' => round( ( microtime( true ) - $mad4b_ci_started ) * 1000, 2 ),
            'memory_used_delta_bytes' => $now['memory_used_bytes'] - $mad4b_ci_phase['memory']['memory_used_bytes'],
            'memory_allocated_delta_bytes' => $now['memory_allocated_bytes'] - $mad4b_ci_phase['memory']['memory_allocated_bytes'],
            'included_files_delta' => $now['included_files'] - $mad4b_ci_phase['memory']['included_files'],
            'before' => $mad4b_ci_phase['memory'] ) + $now );
    }, PHP_INT_MAX, 0 );
    // Each hook gets its own reference rather than sharing the loop variable.
    unset( $mad4b_ci_phase );
}
WP_CLI::add_wp_hook( 'pre_http_request', static function ( $preempt, $args, $url ) use ( &$mad4b_ci_http ) {
    if ( count( $mad4b_ci_http ) < 32 ) $mad4b_ci_http[ hash( 'sha256', $url ) ] = microtime( true );
    return $preempt;
}, PHP_INT_MIN, 3 );
WP_CLI::add_wp_hook( 'http_api_debug', static function ( $response, $context, $class, $args, $url ) use ( &$mad4b_ci_http, $mad4b_ci_emit ) {
    $key = hash( 'sha256', $url );
    if ( ! isset( $mad4b_ci_http[ $key ] ) ) return;
    $mad4b_ci_emit( array( 'phase' => 'http', 'host' => parse_url( $url, PHP_URL_HOST ),
        'elapsed_ms' => round( ( microtime( true ) - $mad4b_ci_http[ $key ] ) * 1000, 2 ),
        'timeout_s' => isset( $args['timeout'] ) ? $args['timeout'] : null ) );
    unset( $mad4b_ci_http[ $key ] );
}, PHP_INT_MAX, 5 );
register_shutdown_function( static function () use ( $mad4b_ci_started, $mad4b_ci_emit, $mad4b_ci_memory, $mad4b_ci_initial_memory ) {
    global $wpdb;
    $mad4b_ci_emit( array( 'phase' => 'process_exit',
        'total_ms' => round( ( microtime( true ) - $mad4b_ci_started ) * 1000, 2 ),
        'db_queries' => isset( $wpdb->num_queries ) ? (int) $wpdb->num_queries : null,
        'initial_memory' => $mad4b_ci_initial_memory ) + $mad4b_ci_memory() );
} );
