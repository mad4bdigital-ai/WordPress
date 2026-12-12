<?php
/** Negative membership shortcuts preserve selected-row checks and fresh state. */
define( 'ABSPATH', __DIR__ );
function get_option( $name, $default = false ) { return $GLOBALS['fixture_state'] ?? $default; }
class WP_Error { public function __construct( ...$args ) {} }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
final class MAD4B_SCP_Servers {
    public static $census = 0;
    public static function chatgpt_base_tools() { return array( 'mad4b/required' ); }
    public static function chatgpt_reviewed_direct_step_up_tools() { ++self::$census; return array(); }
}
final class MAD4B_SCP_Site_Profile {
    public static $checks = 0;
    public static $env = 'staging';
    public static function configured() { ++self::$checks; return true; }
    public static function current_environment() { return self::$env; }
    public static function origin_enrolled() { return true; }
    public static function site_urls_match_enrollment() { return true; }
}
final class MAD4B_SCP_Ability_Contract_Inspector {
    public static $checks = 0;
    public static $schema = 'original';
    public static function site_binding() { return array( 'site' => 'fixture' ); }
    public static function inspect( $name ) {
        ++self::$checks;
        return array( 'projection_eligible' => true, 'input_schema_sha256' => self::$schema, 'classification_sha256' => 'classification' );
    }
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-chatgpt-tool-projection.php';
function check( $value, $message ) { if ( ! $value ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); } }
function state( $rows ) {
    $GLOBALS['fixture_state'] = array( 'contract' => MAD4B_SCP_ChatGPT_Tool_Projection::CONTRACT, 'binding' => array( 'site' => 'fixture' ), 'abilities' => $rows );
}
$row = array( 'input_schema_sha256' => 'original', 'classification_sha256' => 'classification' );
state( array() );
check( array() === MAD4B_SCP_ChatGPT_Tool_Projection::effective_projection_rows(), 'empty registry' );
check( 0 === MAD4B_SCP_Site_Profile::$checks && 0 === MAD4B_SCP_Servers::$census, 'empty registry avoids binding and census' );
state( array( 'mad4b/selected' => $row, 'mad4b/malformed' => 'invalid', 'mad4b/required' => $row ) );
for ( $i = 0; $i < 1000; ++$i ) {
    check( ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/absent-' . $i ), 'absent row must be false' );
}
check( ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/malformed' ), 'malformed row must be false' );
check( 0 === MAD4B_SCP_Servers::$census && 0 === MAD4B_SCP_Ability_Contract_Inspector::$checks, '1001 negative lookups avoid census and inspection' );
check( MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/selected' ), 'selected row remains effective' );
check( 1 === MAD4B_SCP_Servers::$census && 1 === MAD4B_SCP_Ability_Contract_Inspector::$checks, 'selected row receives full check' );
check( ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/required' ), 'required base cannot be relabeled' );
MAD4B_SCP_Ability_Contract_Inspector::$schema = 'changed';
check( ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/selected' ), 'fresh schema drift denied' );
MAD4B_SCP_Ability_Contract_Inspector::$schema = 'original';
MAD4B_SCP_Site_Profile::$env = 'production';
check( ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/selected' ), 'wrong environment denied' );
MAD4B_SCP_Site_Profile::$env = 'staging';
state( array( 'mad4b/selected' => $row ) );
check( MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/selected' ), 'restored matching selection accepted' );
state( array() );
check( ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'mad4b/selected' ), 'removal immediately visible without cache' );
echo "PROJECTION_NEGATIVE_FASTPATH: PASS (1001 negative lookups; selected, required, drift, environment and removal checks)\n";
