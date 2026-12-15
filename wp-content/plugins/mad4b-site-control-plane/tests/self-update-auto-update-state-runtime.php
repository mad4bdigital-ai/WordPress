<?php
define( 'ABSPATH', __DIR__ . '/' );
define( 'MAD4B_SCP_FILE', __DIR__ . '/mad4b-site-control-plane/mad4b-site-control-plane.php' );

$GLOBALS['mad4b_auto_global'] = true;
$GLOBALS['mad4b_auto_selected'] = array();
$GLOBALS['mad4b_auto_transient'] = (object) array();
$GLOBALS['mad4b_auto_forced'] = null;
$GLOBALS['mad4b_effective_environment'] = 'staging';
$GLOBALS['mad4b_profile_write_allowed'] = true;
$GLOBALS['mad4b_profile_verified'] = true;

function sanitize_key( $key ) {
	$key = strtolower( (string) $key );
	return preg_replace( '/[^a-z0-9_\-]/', '', $key );
}
function plugin_basename( $file ) {
	unset( $file );
	return 'mad4b-site-control-plane/mad4b-site-control-plane.php';
}
function wp_normalize_path( $path ) { return str_replace( '\\', '/', (string) $path ); }
function trailingslashit( $path ) { return rtrim( (string) $path, '/\\' ) . '/'; }
function wp_is_auto_update_enabled_for_type( $type ) {
	return 'plugin' === $type && (bool) $GLOBALS['mad4b_auto_global'];
}
function get_site_option( $name, $default = false ) {
	if ( 'auto_update_plugins' === $name ) return $GLOBALS['mad4b_auto_selected'];
	return $default;
}
function get_site_transient( $name ) {
	return 'update_plugins' === $name ? $GLOBALS['mad4b_auto_transient'] : false;
}
function wp_is_auto_update_forced_for_item( $type, $update, $item ) {
	unset( $update, $item );
	return 'plugin' === $type ? $GLOBALS['mad4b_auto_forced'] : null;
}
function apply_filters( $hook, $value ) {
	unset( $hook );
	return $value;
}
final class MAD4B_SCP_Site_Profile {
    public static function status() {
        return array(
            'authority_ready' => (bool) $GLOBALS['mad4b_profile_verified'],
            'site_uuid' => 'a3a7cc36-db7e-4a14-8456-b41857def05c',
        );
    }
    public static function origin_enrolled() { return (bool) $GLOBALS['mad4b_profile_verified']; }
    public static function site_urls_match_enrollment() { return (bool) $GLOBALS['mad4b_profile_verified']; }
    public static function managed_runtime_enabled() { return (bool) $GLOBALS['mad4b_profile_verified']; }
    public static function write_enabled() { return (bool) $GLOBALS['mad4b_profile_write_allowed']; }
	public static function environment_resolution() {
		return array(
			'contract' => 'mad4b.site-profile-environment-resolution.v1',
			'wordpress_environment' => 'production',
			'profile_environment' => $GLOBALS['mad4b_effective_environment'],
			'exact_profile_bound' => true,
			'effective_environment' => $GLOBALS['mad4b_effective_environment'],
			'effective_source' => 'exact_site_profile',
			'suggested_environment' => $GLOBALS['mad4b_effective_environment'],
			'wordpress_profile_mismatch' => 'production' !== $GLOBALS['mad4b_effective_environment'],
			'hostname_hint_used_for_authority' => false,
		);
	}
	public static function environment_allowed( $environments, $feature = '' ) {
		return in_array( $GLOBALS['mad4b_effective_environment'], (array) $environments, true )
			&& ( 'write' !== $feature || ! empty( $GLOBALS['mad4b_profile_write_allowed'] ) );
	}
}

require dirname( __DIR__ ) . '/includes/class-mad4b-scp-self-update.php';

$observe = new ReflectionMethod( 'MAD4B_SCP_Self_Update', 'wordpress_auto_update_state' );
if ( PHP_VERSION_ID < 80100 ) $observe->setAccessible( true );
$plugin = 'mad4b-site-control-plane/mad4b-site-control-plane.php';

// Selected + WordPress-recognized metadata = enabled even when there is no
// current update offer (no_update bucket).
$GLOBALS['mad4b_auto_selected'] = array( $plugin );
$GLOBALS['mad4b_auto_transient'] = (object) array(
	'no_update' => array( $plugin => (object) array( 'plugin' => $plugin, 'new_version' => '0.4.0-rc.83' ) ),
);
$state = $observe->invoke( null );
if ( empty( $state['effective_enabled'] ) || empty( $state['update_metadata_supported'] ) || ! empty( $state['current_update_offer_present'] ) ) {
	fwrite( STDERR, "selected WordPress auto-update state was not observed correctly\n" );
	exit( 1 );
}

// A stale/manual option entry is not enough when WordPress has no update
// metadata for the plugin.
$GLOBALS['mad4b_auto_transient'] = (object) array();
$state = $observe->invoke( null );
if ( ! empty( $state['effective_enabled'] ) || ! in_array( 'wordpress_update_metadata_not_supported', $state['blockers'], true ) ) {
	fwrite( STDERR, "missing WordPress update metadata did not fail closed\n" );
	exit( 2 );
}

// A site/plugin policy filter may force enablement independently of the stored
// selection. This is observed only; MAD4B does not register such a filter.
$GLOBALS['mad4b_auto_selected'] = array();
$GLOBALS['mad4b_auto_forced'] = true;
$state = $observe->invoke( null );
if ( empty( $state['effective_enabled'] ) || 'forced_enabled' !== $state['forced_state'] || ! empty( $state['current_offer_auto_update_eligible'] ) ) {
	fwrite( STDERR, "forced auto-update policy was not observed correctly\n" );
	exit( 3 );
}

// Global Automatic Updater disablement remains authoritative even when an item
// filter attempts to force the plugin on.
$GLOBALS['mad4b_auto_global'] = false;
$state = $observe->invoke( null );
if ( ! empty( $state['effective_enabled'] ) || ! in_array( 'wordpress_plugin_auto_updates_globally_disabled', $state['blockers'], true ) ) {
	fwrite( STDERR, "global WordPress automatic-updater disablement was not authoritative\n" );
	exit( 4 );
}

$environment_allowed = new ReflectionMethod( 'MAD4B_SCP_Self_Update', 'environment_allowed' );
if ( PHP_VERSION_ID < 80100 ) $environment_allowed->setAccessible( true );
$GLOBALS['mad4b_effective_environment'] = 'staging';
$GLOBALS['mad4b_profile_write_allowed'] = true;
if ( true !== $environment_allowed->invoke( null, false ) ) {
	fwrite( STDERR, "exact Site Profile staging environment did not enable native self-update\n" );
	exit( 5 );
}
if ( true !== $environment_allowed->invoke( null, true ) ) {
	fwrite( STDERR, "exact Staging write profile did not enable governed remote self-update\n" );
	exit( 6 );
}
// The read/planning lane is permitted on an enrolled Production runtime;
// actual remote mutation remains denied without current write authority.
$GLOBALS['mad4b_effective_environment'] = 'production';
$GLOBALS['mad4b_profile_write_allowed'] = false;
if ( true !== $environment_allowed->invoke( null, false )
    || false !== $environment_allowed->invoke( null, true ) ) {
    fwrite( STDERR, "Production read versus write boundary is not enforced\n" );
    exit( 7 );
}
// An unenrolled origin/runtime must fail closed for both read and write,
// independent of the WordPress environment label or a mutable hostname.
$GLOBALS['mad4b_profile_verified'] = false;
$GLOBALS['mad4b_profile_write_allowed'] = true;
if ( false !== $environment_allowed->invoke( null, false )
    || false !== $environment_allowed->invoke( null, true ) ) {
    fwrite( STDERR, "Unverified Site Profile gained release admission\n" );
    exit( 12 );
}
$GLOBALS['mad4b_profile_verified'] = true;


/** Check/read UI remains visible to a site admin who cannot install plugins. */
$GLOBALS['mad4b_test_admin'] = true;
$GLOBALS['mad4b_test_manage_options'] = true;
$GLOBALS['mad4b_test_update_plugins'] = false;
function is_admin() { return (bool) $GLOBALS['mad4b_test_admin']; }
function current_user_can( $cap ) {
    return 'manage_options' === $cap ? (bool) $GLOBALS['mad4b_test_manage_options']
        : ( 'update_plugins' === $cap ? (bool) $GLOBALS['mad4b_test_update_plugins'] : false );
}
function admin_url( $path ) { return 'https://test.invalid/wp-admin/' . ltrim( $path, '/' ); }
function esc_url( $url ) { return (string) $url; }
function esc_html__( $text, $domain = '' ) { return (string) $text; }
$links = MAD4B_SCP_Self_Update::plugin_action_links( array( 'deactivate' => '<a>Deactivate</a>' ) );
if ( empty( $links['mad4b_update_check'] )
    || false === strpos( $links['mad4b_update_check'], 'tab=maintenance' )
    || false !== strpos( $links['mad4b_update_check'], '<form' )
    || false === strpos( $links['mad4b_update_check'], 'Check MAD4B updates' ) ) {
    fwrite( STDERR, "Read-only check link disappeared, used nested form or bypassed maintenance page\n" );
    exit( 8 );
}
$GLOBALS['mad4b_test_admin'] = false;
$links = MAD4B_SCP_Self_Update::plugin_action_links( array() );
if ( isset( $links['mad4b_update_check'] ) ) {
    fwrite( STDERR, "Update check link appeared outside wp-admin\n" );
    exit( 9 );
}
$GLOBALS['mad4b_test_admin'] = true;
$GLOBALS['mad4b_test_manage_options'] = false;
$links = MAD4B_SCP_Self_Update::plugin_action_links( array() );
if ( isset( $links['mad4b_update_check'] ) ) {
    fwrite( STDERR, "Update check link appeared without any update/admin capability\n" );
    exit( 10 );
}
$GLOBALS['mad4b_test_update_plugins'] = true;
$links = MAD4B_SCP_Self_Update::plugin_action_links( array() );
if ( empty( $links['mad4b_update_check'] ) ) {
    fwrite( STDERR, "Update-capable role could not inspect the channel\n" );
    exit( 11 );
}

// Inspect metadata without an enrolled profile, without network or mutations.
$local_observation = new ReflectionMethod( 'MAD4B_SCP_Self_Update', 'local_package_observation' );
if ( PHP_VERSION_ID < 80100 ) $local_observation->setAccessible( true );
$state = $local_observation->invoke( null );
if ( 'root_unavailable' !== $state['provenance_file_state']
    || $state['site_profile_required_for_observation'] || $state['integrity_verified']
    || $state['mutation_performed'] || $state['authorizing']
    || $state['last_recovery_state_scope'] !== 'historical_observation_only'
    || $state['last_recovery_state_is_current_blocker'] !== false ) {
    throw new RuntimeException( 'Local package diagnostic conflated observation and admission' );
}
$root = sys_get_temp_dir() . '/mad4b-package-observation-' . bin2hex( random_bytes( 8 ) );
mkdir( $root, 0700 );
define( 'MAD4B_SCP_DIR', $root . '/' );
$file = $root . '/MAD4B-BUILD-PROVENANCE.json';
try {
    if ( 'missing' !== $local_observation->invoke( null )['provenance_file_state'] ) {
        throw new RuntimeException( 'Missing provenance not observed' );
    }
    file_put_contents( $file, '{}' );
    $state = $local_observation->invoke( null );
    if ( 'present_unverified' !== $state['provenance_file_state'] || $state['integrity_verified'] ) {
        throw new RuntimeException( 'File presence incorrectly treated as verified' );
    }
    unlink( $file );
    mkdir( $file );
    if ( 'unreadable_or_invalid_type' !== $local_observation->invoke( null )['provenance_file_state'] ) {
        throw new RuntimeException( 'Invalid provenance type not observed' );
    }
    rmdir( $file );
    symlink( $root . '/missing-target', $file );
    if ( 'unexpected_link' !== $local_observation->invoke( null )['provenance_file_state'] ) {
        throw new RuntimeException( 'Dangling symlink not observed' );
    }
} finally {
    if ( is_link( $file ) || is_file( $file ) ) unlink( $file );
    elseif ( is_dir( $file ) ) rmdir( $file );
    rmdir( $root );
}
echo "LOCAL_PACKAGE_OBSERVATION: PASS\n";

echo "mad4b.wordpress-plugin-auto-update-observation.v1 runtime: PASS\n";
