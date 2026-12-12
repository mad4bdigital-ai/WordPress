<?php
/**
 * Disposable CI only. Process-level timing and aggregate query counts.
 * No SQL, arguments, credentials, authority state or application payloads.
 * Loaded explicitly through PHP's CLI auto_prepend_file, never by WordPress.
 */
( static function () {
    if ( PHP_SAPI !== 'cli' ) {
        return;
    }
    $args = isset( $_SERVER['argv'] ) && is_array( $_SERVER['argv'] ) ? $_SERVER['argv'] : array();
    $index = array_search( 'eval-file', $args, true );
    if ( false === $index || ! isset( $args[ $index + 1 ] ) ) {
        return;
    }
    $name = basename( (string) $args[ $index + 1 ] );
    if ( ! preg_match( '/\Aruntime-[a-z0-9-]+\.php\z/D', $name ) ) {
        return;
    }
    $phase = '';
    foreach ( array(
        'MAD4B_AUTHORITY_CONCURRENCY_MODE' => array( 'read', 'reconcile' ),
        'MAD4B_AUTHORITY_CONCURRENCY_PHASE' => array( 'capture', 'verify' ),
        'MAD4B_LIFECYCLE_PHASE' => array( 'capture', 'verify' ),
    ) as $key => $allowed ) {
        $value = getenv( $key );
        if ( in_array( $value, $allowed, true ) ) {
            $phase = $value;
            break;
        }
    }
    $started = hrtime( true );
    register_shutdown_function( static function () use ( $name, $phase, $started ) {
        $db = $GLOBALS['wpdb'] ?? null;
        $queries = is_object( $db ) && isset( $db->num_queries ) && is_int( $db->num_queries )
            ? $db->num_queries : null;
        $observation = array(
            'contract' => 'mad4b.ci-wpcli-runtime-observation.v1',
            'test' => $name,
            'phase' => $phase,
            'elapsed_ms' => round( ( hrtime( true ) - $started ) / 1000000, 3 ),
            'database_queries' => $queries,
            'peak_memory_bytes' => memory_get_peak_usage( true ),
            'scope' => 'process_until_shutdown_callback',
            'authorizing' => false,
        );
        // Observational output only; exit status and test assertions remain intact.
        fwrite( STDERR, 'MAD4B_CI_RUNTIME_OBSERVATION ' . json_encode( $observation ) . PHP_EOL );
    } );
} )();
