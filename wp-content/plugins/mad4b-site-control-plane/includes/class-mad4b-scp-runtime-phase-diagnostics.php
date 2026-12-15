<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Permanent, opt-in web phase diagnostics. No access-control or dispatch changes. */
final class MAD4B_SCP_Runtime_Phase_Diagnostics {
    const CONTRACT = 'mad4b.runtime-phase-diagnostics.v1';
    const WINDOW = 'mad4b_scp_phase_capture_until';
    const PREFIX = 'mad4b_scp_phase_samples_';
    const POST_ACTION = 'mad4b_runtime_phase_capture';
    const PHASES = array( 'plugins_loaded', 'after_setup_theme', 'init', 'wp_loaded',
        'wp_abilities_api_init', 'mcp_adapter_init', 'rest_api_init' );
    const FAMILIES = array( 'mcp', 'oauth', 'rest_index', 'rest_core', 'wpml' );
    private static $family = '';
    private static $until = 0;
    private static $starts = array();
    private static $phases = array();
    private static $booted = false;
    private static $dispatch_request = null;
    private static $dispatch_start = null;
    private static $dispatch_ms = null;
    private static $authentication_start = null;
    private static $authentication_ms = null;

    public static function classify( $path, $route = '' ) {
        if ( ! is_string( $path ) || ! is_string( $route ) ) return '';
        $path = rtrim( $path, '/' );
        if ( '' === $route && in_array( $path, array( '/oauth/mcp/authorize', '/oauth/mcp/token', '/oauth/mcp/jwks',
            '/.well-known/oauth-authorization-server/oauth/mcp',
            '/.well-known/oauth-protected-resource/wp-json/mcp/mad4b-chatgpt' ), true ) ) return 'oauth';
        if ( '' === $route && preg_match( '~(?:^|/)wp-json(?:/(.*))?$~D', $path, $m ) )
            $route = '/' . ( $m[1] ?? '' );
        if ( '' !== $route ) {
            $route = '/' . trim( $route, '/' );
            if ( preg_match( '~^/mcp/mad4b-(chatgpt|read|content|write|admin|enrollment|developer|developer-breakglass|breakglass)$~D', $route ) ) return 'mcp';
            return array( '/' => 'rest_index', '/wp/v2/types/post' => 'rest_core',
                '/wp/v2/types' => 'rest_core', '/wpml/v1/rest/status' => 'wpml',
                '/mad4b/v1/oauth-protected-resource' => 'oauth' )[ $route ] ?? '';
        }
        return '';
    }

    public static function boot() {
        if ( self::$booted ) return;
        self::$booted = true;
        if ( PHP_SAPI === 'cli' || ( defined( 'WP_CLI' ) && WP_CLI ) ) return;
        try {
            $uri = $_SERVER['REQUEST_URI'] ?? '';
            if ( ! is_string( $uri ) ) return;
            self::$family = self::classify( parse_url( $uri, PHP_URL_PATH ), $_GET['rest_route'] ?? '' );
            if ( '' === self::$family ) return;
            self::$until = (int) get_option( self::WINDOW, 0 );
            if ( ! self::active( self::$until ) ) return;
            foreach ( self::PHASES as $hook ) {
                add_action( $hook, static function () use ( $hook ) {
                    self::$starts[ $hook ] = microtime( true );
                }, PHP_INT_MIN, 0 );
                add_action( $hook, static function () use ( $hook ) {
                    if ( isset( self::$starts[ $hook ] ) )
                        self::$phases[ $hook ] = self::ms( microtime( true ), self::$starts[ $hook ] );
                }, PHP_INT_MAX, 0 );
            }
            self::register_rest_observers();
            register_shutdown_function( array( __CLASS__, 'finish' ) );
        } catch ( Throwable $ignored ) {}
    }

    /** Measure native REST filters without changing their return values or invoking providers. */
    private static function register_rest_observers() {
        add_filter( 'rest_authentication_errors', array( __CLASS__, 'authentication_begin' ), PHP_INT_MIN, 1 );
        add_filter( 'rest_authentication_errors', array( __CLASS__, 'authentication_end' ), PHP_INT_MAX, 1 );
        add_filter( 'rest_pre_dispatch', array( __CLASS__, 'dispatch_begin' ), PHP_INT_MIN, 3 );
        add_filter( 'rest_post_dispatch', array( __CLASS__, 'dispatch_end' ), PHP_INT_MAX, 3 );
    }

    public static function authentication_begin( $result ) {
        if ( null === self::$authentication_start ) self::$authentication_start = microtime( true );
        return $result;
    }

    public static function authentication_end( $result ) {
        if ( null === self::$authentication_ms && null !== self::$authentication_start )
            self::$authentication_ms = self::ms( microtime( true ), self::$authentication_start );
        return $result;
    }

    public static function dispatch_begin( $result, $server, $request ) {
        if ( null === self::$dispatch_request && is_object( $request ) && method_exists( $request, 'get_route' )
            && self::$family === self::classify( '', $request->get_route() ) ) {
            self::$dispatch_request = $request;
            self::$dispatch_start = microtime( true );
        }
        return $result;
    }

    public static function dispatch_end( $result, $server, $request ) {
        if ( null === self::$dispatch_ms && null !== self::$dispatch_start && self::$dispatch_request === $request )
            self::$dispatch_ms = self::ms( microtime( true ), self::$dispatch_start );
        return $result;
    }

    private static function active( $until ) {
        return $until > time() && $until <= time() + 600;
    }

    private static function ms( $end, $start ) {
        return is_numeric( $end ) && is_numeric( $start ) && $end >= $start
            ? round( ( $end - $start ) * 1000, 2 ) : null;
    }

    public static function project( $row ) {
        if ( ! is_array( $row ) || ! in_array( $row['family'] ?? '', self::FAMILIES, true ) ) return array();
        $at = $row['at'] ?? 0;
        if ( ! is_int( $at ) || $at > time() || $at < time() - 7 * 86400 ) return array();
        $out = array( 'family' => $row['family'], 'at' => $at );
        $v = $row['version'] ?? '';
        $out['version'] = is_string( $v ) && preg_match( '/^\d+\.\d+\.\d+$/D', $v ) ? $v : '';
        $v = $row['http_status'] ?? null;
        $out['http_status'] = is_int( $v ) && $v >= 100 && $v <= 599 ? $v : null;
        foreach ( array( 'php_elapsed_ms', 'pre_plugin_ms', 'module_load_ms', 'hook_registration_ms',
            'db_queries', 'included_files', 'peak_memory_bytes', 'rest_authentication_ms', 'rest_dispatch_ms' ) as $k ) {
            $v = $row[$k] ?? null;
            $out[$k] = ( is_int( $v ) || is_float( $v ) ) && is_finite( (float) $v ) && $v >= 0 ? $v : null;
        }
        $out['phases_ms'] = array();
        $phase_input = is_array( $row['phases_ms'] ?? null ) ? $row['phases_ms'] : array();
        foreach ( self::PHASES as $hook ) {
            $v = $phase_input[$hook] ?? null;
            if ( ( is_int( $v ) || is_float( $v ) ) && is_finite( (float) $v ) && $v >= 0 )
                $out['phases_ms'][$hook] = $v;
        }
        return $out;
    }

    private static function rows( $family ) {
        $rows = get_option( self::PREFIX . $family, array() );
        $out = array();
        foreach ( is_array( $rows ) ? array_slice( $rows, -24 ) : array() as $row ) {
            $r = self::project( $row );
            if ( $r && $r['family'] === $family ) $out[] = $r;
        }
        usort( $out, static function ( $a, $b ) { return $a['at'] <=> $b['at']; } );
        return $out;
    }

    public static function finish() {
        try {
            if ( ! self::active( self::$until ) || (int) get_option( self::WINDOW, 0 ) !== self::$until ) return;
            if ( ! in_array( self::$family, self::FAMILIES, true ) ) return;
            $rows = self::rows( self::$family ); $last = end( $rows ); $now = time();
            if ( $last && $now - $last['at'] < 15 ) return;
            $start = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
            $b = defined( 'MAD4B_SCP_BOOT_START_AT' ) ? MAD4B_SCP_BOOT_START_AT : null;
            $m = defined( 'MAD4B_SCP_BOOT_MODULES_READY_AT' ) ? MAD4B_SCP_BOOT_MODULES_READY_AT : null;
            $h = defined( 'MAD4B_SCP_BOOT_HOOKS_READY_AT' ) ? MAD4B_SCP_BOOT_HOOKS_READY_AT : null;
            $row = self::project( array( 'family' => self::$family, 'at' => $now,
                'version' => MAD4B_SCP_VERSION, 'http_status' => http_response_code(),
                'php_elapsed_ms' => self::ms( microtime( true ), $start ),
                'pre_plugin_ms' => self::ms( $b, $start ), 'module_load_ms' => self::ms( $m, $b ),
                'hook_registration_ms' => self::ms( $h, $m ),
                'db_queries' => get_num_queries(), 'included_files' => count( get_included_files() ),
                'peak_memory_bytes' => memory_get_peak_usage( true ), 'phases_ms' => self::$phases,
                'rest_authentication_ms' => self::$authentication_ms, 'rest_dispatch_ms' => self::$dispatch_ms ) );
            if ( $row ) { $rows[] = $row; update_option( self::PREFIX . self::$family, array_slice( $rows, -24 ), false ); }
        } catch ( Throwable $ignored ) {}
    }

    public static function status() {
        $allowed = function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
        if ( ! $allowed && class_exists( 'MAD4B_SCP_Policy', false ) ) $allowed = true === MAD4B_SCP_Policy::can_read();
        if ( ! $allowed ) return array( 'available' => false );
        $until = (int) get_option( self::WINDOW, 0 );
        $samples = array(); foreach ( self::FAMILIES as $family ) $samples[$family] = self::rows( $family );
        return array( 'contract' => self::CONTRACT, 'available' => true, 'capture_active' => self::active( $until ),
            'capture_until' => $until, 'samples' => $samples, 'phase_timings_can_overlap' => true,
            'gateway_latency_included' => false, 'callback_attribution_available' => false,
            'root_cause_proven' => false, 'read_only' => true, 'authority_granted' => false );
    }

    public static function register_admin() {
        add_action( 'admin_post_' . self::POST_ACTION, array( __CLASS__, 'admin_capture' ) );
    }

    public static function admin_capture() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Administrator required.', '', array( 'response' => 403 ) );
        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) wp_die( 'POST required.', '', array( 'response' => 405 ) );
        check_admin_referer( self::POST_ACTION );
        $mode = $_POST['capture_mode'] ?? '';
        if ( ! in_array( $mode, array( 'start', 'stop' ), true ) ) wp_die( 'Invalid mode.', '', array( 'response' => 400 ) );
        update_option( self::WINDOW, 'start' === $mode ? time() + 600 : 0, false );
        wp_safe_redirect( admin_url( 'admin.php?page=mad4b-runtime-components&tab=diagnostics' ) );
        exit;
    }
}
