<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Minimal, pre-zero-touch service credential fence.
 * WordPress will otherwise skip the main MAD4B kernel for unrelated REST
 * requests, where authenticated subscriber credentials must still be denied.
 */
final class MAD4B_SCP_AI_Only_Early_Auth_Guard {
    const ROUTE = '/mad4b-local-ai/v1/context-review';
    const DOMAIN_ROUTE = '/mad4b-local-ai/v1/domain-review';
    const META = '_mad4b_ai_only_local_service_site';

    public static function authenticate( $error, $user, $item ) {
        if ( ! ( $error instanceof WP_Error ) || ! ( $user instanceof WP_User )
            || ! function_exists( 'wp_get_environment_type' ) ) return;
        if ( 0 !== strpos( (string) $user->user_login, 'mad4b_ai_local_' ) ) return;
        // Any managed credential must be restricted, even if profile settings
        // drift, the main plugin is not booted, or revocation was delayed.
        $db_cfg = function_exists('get_option') ? get_option('mad4b_scp_ai_review_cross_env_v1', array()) : array();
        $db_cross = is_array($db_cfg) && !empty($db_cfg['enabled']);
        $const_cross = defined('MAD4B_AI_REVIEW_CROSS_ENV_ENABLED')
            && constant('MAD4B_AI_REVIEW_CROSS_ENV_ENABLED') === true;
        $cross = $db_cross || $const_cross;
        $expected = '';
        if ($db_cross && !empty($db_cfg['site_uuid']) && is_string($db_cfg['site_uuid'])) {
            $expected = strtolower($db_cfg['site_uuid']);
        } elseif ($const_cross && defined('MAD4B_AI_REVIEW_SITE_UUID')) {
            $expected = strtolower((string)constant('MAD4B_AI_REVIEW_SITE_UUID'));
        } elseif (wp_get_environment_type()==='local' && defined('MAD4B_LOCAL_CLIENT_SITE_UUID')) {
            $expected = strtolower((string)constant('MAD4B_LOCAL_CLIENT_SITE_UUID'));
        }
        if (wp_get_environment_type()!=='local'
            && (!function_exists('is_ssl') || !is_ssl())) {
            $error->add('mad4b_ai_review_tls_required','Managed AI credentials require HTTPS.');
            return;
        }
        $actual = strtolower( (string) get_user_meta( (int) $user->ID, self::META, true ) );
        if ( '' === $expected || ! hash_equals( $expected, $actual ) ) {
            $error->add( 'mad4b_ai_only_service_site_denied', 'Managed local service is not site-bound.' );
            return;
        }
        $url = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
        $path = (string) wp_parse_url( $url, PHP_URL_PATH );
        $query = isset( $_GET['rest_route'] ) ? (string) $_GET['rest_route'] : '';
        $rest = '/' . trim( $query, '/' );
        // rest_route is only authoritative on the site's index route. A
        // crafted query must never turn a foreign /wp-json or wp-admin
        // request into an authenticated local review request.
        $home = function_exists( 'home_url' ) ? wp_parse_url( home_url( '/' ), PHP_URL_PATH ) : '/';
        $home_path = is_string( $home ) ? rtrim( '/' . trim( $home, '/' ), '/' ) : null;
        $query_path_ok = $query !== '' && null !== $home_path
            && ( rtrim( $path, '/' ) === $home_path || $path === $home_path . '/index.php' );
        // A conflicting rest_route query on a pretty permalink also denies
        // the managed service rather than relying on route precedence.
        $route = ( '/wp-json' . self::ROUTE === rtrim( $path, '/' )
                && ( $query === '' || $rest === self::ROUTE ) )
            || ( $query_path_ok && $rest === self::ROUTE );
        $domain = ( '/wp-json' . self::DOMAIN_ROUTE === rtrim( $path, '/' )
                && ( $query === '' || $rest === self::DOMAIN_ROUTE ) )
            || ( $query_path_ok && $rest === self::DOMAIN_ROUTE );
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD']??''));
        $accepted = ($route && in_array($method,array('POST','GET'),true))
            || ($domain && $method==='POST');
        if (!$accepted) {
            $error->add( 'mad4b_ai_only_service_route_denied',
                'Managed local AI review credentials cannot authenticate other WordPress routes.' );
        }
    }
    public static function boot() {
        add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'authenticate' ), 1, 3 );
    }
}
MAD4B_SCP_AI_Only_Early_Auth_Guard::boot();
