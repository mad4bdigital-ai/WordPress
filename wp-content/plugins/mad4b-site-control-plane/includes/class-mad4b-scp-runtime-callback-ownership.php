<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Explicit, read-only inventory of loaded definitions; never a callback timer. */
final class MAD4B_SCP_Runtime_Callback_Ownership {
    const CONTRACT = 'mad4b.runtime-callback-ownership.v1';

    private static function roots() {
        $out = array();
        foreach ( array( 'plugin' => defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : '',
            'mu' => defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : '' ) as $kind => $dir ) {
            $root = $dir ? realpath( $dir ) : false;
            if ( $root ) $out[] = array( $kind, rtrim( $root, DIRECTORY_SEPARATOR ) );
        }
        // Read the registered theme roots; do not invoke theme-root filters.
        $themes = $GLOBALS['wp_theme_directories'] ?? array();
        if ( ! is_array( $themes ) ) $themes = array();
        if ( defined( 'WP_CONTENT_DIR' ) ) $themes[] = WP_CONTENT_DIR . '/themes';
        foreach ( array_unique( array_filter( $themes, 'is_string' ) ) as $dir ) {
            $root = realpath( $dir );
            if ( $root ) $out[] = array( 'theme', rtrim( $root, DIRECTORY_SEPARATOR ) );
        }
        $root = realpath( ABSPATH );
        if ( $root ) $out[] = array( 'core', rtrim( $root, DIRECTORY_SEPARATOR ) );
        // Nested registered roots must win over broader roots.
        usort( $out, static function( $a, $b ) { return strlen( $b[1] ) <=> strlen( $a[1] ); } );
        return $out;
    }

    private static function owner( $file, array $roots ) {
        if ( ! is_string( $file ) || '' === $file ) return 'internal_or_unknown';
        $path = realpath( $file );
        if ( ! $path ) return 'unresolved';
        foreach ( $roots as list( $kind, $root ) ) {
            $prefix = $root . DIRECTORY_SEPARATOR;
            if ( 0 !== strpos( $path, $prefix ) ) continue;
            $rel = substr( $path, strlen( $prefix ) );
            if ( 'core' === $kind ) return preg_match( '~^(wp-includes|wp-admin)/~D', $rel ) ? 'core' : 'other_local';
            $slug = explode( DIRECTORY_SEPARATOR, $rel )[0];
            return preg_match( '/^[a-zA-Z0-9_.-]+$/D', $slug ) ? $kind . ':' . $slug : 'unresolved';
        }
        return 'external_or_symlink';
    }

    private static function loaded_type( $class ) {
        return is_string( $class ) && ( class_exists( $class, false ) ||
            interface_exists( $class, false ) || trait_exists( $class, false ) );
    }

    private static function reflect( $callback ) {
        try {
            if ( $callback instanceof Closure ) return new ReflectionFunction( $callback );
            if ( is_string( $callback ) ) {
                if ( false !== strpos( $callback, '::' ) ) {
                    list( $class, $method ) = explode( '::', $callback, 2 );
                    return self::loaded_type( $class ) ? new ReflectionMethod( $class, $method ) : null;
                }
                return function_exists( $callback ) ? new ReflectionFunction( $callback ) : null;
            }
            if ( is_array( $callback ) && count( $callback ) === 2 &&
                isset( $callback[0], $callback[1] ) && is_string( $callback[1] ) ) {
                if ( ! is_object( $callback[0] ) && ! self::loaded_type( $callback[0] ) ) return null;
                return new ReflectionMethod( $callback[0], $callback[1] );
            }
            if ( is_object( $callback ) ) return new ReflectionMethod( $callback, '__invoke' );
        } catch ( Throwable $ignored ) {}
        return null;
    }

    private static function add_owner( array &$owners, $owner ) {
        $owners[$owner] = ($owners[$owner] ?? 0) + 1;
    }

    private static function ordered( array $owners ) {
        ksort( $owners, SORT_STRING );
        arsort( $owners, SORT_NUMERIC );
        return $owners;
    }

    public static function inspect() {
        $roots = self::roots();
        $out = array( 'contract' => self::CONTRACT, 'state' => 'INVENTORY_ONLY',
            'context' => (defined('WP_CLI') && WP_CLI) ? 'wp_cli' : 'current_request',
            'read_only' => true, 'authority_granted' => false, 'mutation_performed' => false,
            'callback_invocation_performed' => false, 'autoload_requested' => false,
            'timing_attribution_available' => false, 'root_cause_proven' => false,
            'registered_callbacks_are_not_executed_callbacks' => true,
            'included_files_are_not_load_time_measurements' => true,
            'hooks' => array(), 'included_file_owners' => array() );
        if ( ! class_exists( 'MAD4B_SCP_Runtime_Phase_Diagnostics', false ) ||
            ! class_exists( 'WP_Hook', false ) ) {
            $out['state'] = 'INVENTORY_UNAVAILABLE';
            return $out;
        }
        foreach ( MAD4B_SCP_Runtime_Phase_Diagnostics::PHASES as $hook ) {
            $owners = array(); $total = 0; $unresolved = 0;
            $object = $GLOBALS['wp_filter'][$hook] ?? null;
            if ( $object instanceof WP_Hook ) {
                foreach ( $object->callbacks as $priority => $rows ) {
                    foreach ( $rows as $row ) {
                        $total++;
                        $r = self::reflect( $row['function'] ?? null );
                        $owner = $r ? self::owner( $r->getFileName(), $roots ) : 'unresolved';
                        if ( in_array( $owner, array('unresolved','internal_or_unknown','external_or_symlink','other_local'), true ) ) $unresolved++;
                        self::add_owner( $owners, $owner );
                    }
                }
            }
            $out['hooks'][$hook] = array( 'registered_count' => $total, 'unresolved_count' => $unresolved,
                'owners' => self::ordered( $owners ) );
        }
        $files = array();
        foreach ( get_included_files() as $file ) self::add_owner( $files, self::owner( $file, $roots ) );
        $out['included_file_owners'] = self::ordered( $files );
        return $out;
    }
}
