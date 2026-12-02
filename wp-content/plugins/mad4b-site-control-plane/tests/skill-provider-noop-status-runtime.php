<?php
/** Offline fixture: unchanged provider discovery must not persist duplicate status. */
define( 'ABSPATH', __DIR__ );
define( 'MAD4B_SCP_DIR', dirname( __DIR__ ) . '/' );
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function apply_filters( $hook, $value ) {
    return array( 'contract' => 'mad4b.skill-provider-catalog.v1', 'packs' => array( 'fixture' => array() ) );
}
function get_option( $key, $default = false ) { return $GLOBALS['stored'] ?? $default; }
function update_option( $key, $value, $autoload = null ) { ++$GLOBALS['writes']; $GLOBALS['stored'] = $value; return true; }
function is_wp_error( $value ) { return false; }
class MAD4B_SCP_Site_Profile { public static function origin_enrolled() { return true; } }
class MAD4B_SCP_Skill_Registry { public static function catalog_enabled() { return true; } }
class MAD4B_SCP_Skill_Seeder { public static function status() { return array( 'current_request_observed' => true, 'state' => 'ready' ); } }
class MAD4B_SCP_Audit { public static function storage_status() { return array( 'ready' => true ); } }
class MAD4B_SCP_Plugin_Discovery {
    public static $active = false;
    public static function coverage() {
        ++$GLOBALS['scans'];
        return array( 'plugins' => array( array( 'family' => 'fixture', 'active' => self::$active,
            'adapter_registered' => true, 'adapter_runtime_available' => true ) ) );
    }
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-skill-provider-discovery.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$GLOBALS['writes'] = $GLOBALS['scans'] = 0;
$first = MAD4B_SCP_Skill_Provider_Discovery::reconcile();
check( 1 === $GLOBALS['writes'] && 'ready' === $first['state'], 'Initial observation not persisted' );
$GLOBALS['stored']['updated_at'] = '2020-01-01T00:00:00+00:00';
$unchanged = MAD4B_SCP_Skill_Provider_Discovery::reconcile();
check( 1 === $GLOBALS['writes'] && 2 === $GLOBALS['scans'], 'Unchanged observation performed duplicate status write' );
check( true === $unchanged['current_request_observed'] && '2020-01-01T00:00:00+00:00' === $GLOBALS['stored']['updated_at'],
    'Fresh observation or stored timestamp lost' );
MAD4B_SCP_Plugin_Discovery::$active = true;
$changed = MAD4B_SCP_Skill_Provider_Discovery::reconcile();
check( 2 === $GLOBALS['writes'] && true === $changed['families']['fixture']['desired_enabled'], 'Actual provider change was not recorded' );
$GLOBALS['stored']['skipped_conflict'] = array( 'fixture:old_conflict' );
$resolved = MAD4B_SCP_Skill_Provider_Discovery::reconcile();
check( 3 === $GLOBALS['writes'] && array() === $resolved['skipped_conflict'], 'Resolved conflict was not persisted' );
echo "PASS managed Skills status no-op, current observation, actual changes and conflict resolution\n";

// UI readiness must not conflate local authoring with managed certification.
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-skills-admin-ui.php';
foreach ( array(
    array( array(), array(), 'disabled', 'not_enabled' ),
    array( array( 'editor_enabled' => true, 'storage_writable' => true ), array(), 'ready', 'not_enabled' ),
    array( array( 'editor_enabled' => true ), array(), 'storage_unavailable', 'not_enabled' ),
    array( array( 'catalog_enabled' => true ), array(), 'disabled', 'verification_required' ),
    array( array( 'catalog_enabled' => true, 'editor_enabled' => true, 'storage_writable' => true ), array( 'ready' => true ), 'ready', 'verification_required' ),
    array( array( 'catalog_enabled' => true ), array( 'ready' => true, 'build_identity_current' => true ), 'disabled', 'verified' ),
    array( array(), array( 'ready' => true, 'build_identity_current' => true ), 'disabled', 'not_enabled' ),
) as $case ) {
    list( $status, $certificate, $local, $managed ) = $case;
    $result = MAD4B_SCP_Skills_Admin_UI::workspace_readiness( $status, $certificate );
    check( $result === array( 'local_authoring' => $local, 'managed_catalog' => $managed, 'authorizing' => false ),
        'Skill workspace dimensions must remain independent and non-authorizing' );
}
echo "PASS local Skill workspace readiness (7 cases)\n";
