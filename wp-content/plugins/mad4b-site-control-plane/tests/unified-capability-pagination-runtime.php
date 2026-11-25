<?php
/**
 * Native regression test for the metadata-only capability search cursor.
 * php wp-content/plugins/mad4b-site-control-plane/tests/unified-capability-pagination-runtime.php
 * Includes the real production search implementation, not a cursor-model clone.
 */
define( 'ABSPATH', __DIR__ );
class WP_Error {
    private $code;
    public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_json_encode( $v ) { return json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
function get_transient( $key ) {
    $entry = $GLOBALS['test_transients'][$key] ?? null;
    if ( ! is_array( $entry ) || $entry['expires_at'] <= $GLOBALS['test_clock'] ) return false;
    return $entry['value'];
}
function set_transient( $key, $value, $ttl ) {
    $GLOBALS['test_transients'][$key] = array( 'value' => $value, 'expires_at' => $GLOBALS['test_clock'] + $ttl );
    return true;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['test_hooks'][$hook] = $callback; }
function get_option( $key, $default = false ) { return $GLOBALS['test_options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['test_options'][$key] = $value; return true; }
function wp_generate_uuid4() { return 'fixture-epoch-' . ( ++$GLOBALS['test_epoch'] ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
class MAD4B_SCP_Ability_Catalog_Transport {
    public static function current_authority_scope() {
        return hash( 'sha256', $GLOBALS['test_user'] . ':' . $GLOBALS['test_profile'] . ':' . $GLOBALS['test_oauth'] );
    }
}
function wp_salt( $scheme = 'auth' ) { return 'fixture-private-hmac-key'; }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\\-]/', '', (string) $v ) ); }
function get_current_blog_id() { return 1; }
function get_current_user_id() { return $GLOBALS['test_user']; }
function wp_has_ability( $name ) { return isset( $GLOBALS['abilities'][$name] ); }
function wp_get_ability( $name ) { if ( ($GLOBALS['test_unavailable'] ?? '') === $name ) throw new RuntimeException('fixture temporary failure'); return $GLOBALS['abilities'][$name] ?? null; }
class MAD4B_SCP_Site_Profile {
    public static function status() { return array( 'profile_digest' => $GLOBALS['test_profile'] ); }
}
class MAD4B_SCP_ChatGPT_Tool_Projection {
    public static function all_site_ability_names() { return array_keys( $GLOBALS['abilities'] ); }
    public static function can_apply() { return new WP_Error( 'fixture_no_projection_authority' ); }
}
class FixtureAbility {
    private $name;
    private $category;
    private $readonly;
    public function __construct( $name, $category, $readonly ) {
        $this->name = $name; $this->category = $category; $this->readonly = $readonly;
    }
    public function get_name() { return $this->name; }
    public function get_label() { ++$GLOBALS['test_label_reads']; return 'Capability ' . $this->name . ( $GLOBALS['test_label_suffix'] ?? '' ); }
    public function get_description() { return 'Managed capability metadata'; }
    public function get_category() { return $this->category; }
    public function get_meta() {
        return array(
            'mcp' => array( 'surface' => 'read' === $this->category ? 'read' : 'admin' ),
            'annotations' => null === $this->readonly ? array() : array( 'readonly' => $this->readonly ),
        );
    }
}
require __DIR__ . '/../includes/class-mad4b-scp-capability-search-index.php';
require __DIR__ . '/../includes/class-mad4b-scp-unified-capability-gateway.php';
$assert = static function ( $ok, $message ) {
    if ( ! $ok ) throw new RuntimeException( $message );
};
$GLOBALS['test_user'] = 17;
$GLOBALS['test_profile'] = str_repeat( 'a', 64 );
$GLOBALS['test_label_suffix'] = '';
$GLOBALS['test_oauth'] = 'fixture-oauth-scope';
$GLOBALS['test_label_reads'] = 0;
$GLOBALS['test_transients'] = array();
$GLOBALS['test_clock'] = 1000000;
$GLOBALS['abilities'] = array();
for ( $i = 0; $i < 73; $i++ ) {
    $name = sprintf( 'fixture/capability-%03d', $i );
    $category = $i < 35 ? 'read' : 'admin';
    $GLOBALS['abilities'][$name] = new FixtureAbility( $name, $category, 72 === $i ? null : $i < 35 );
}
$options = array( 'task' => 'capability', 'limit' => 8, 'sort' => 'name' );
$seen = array(); $cursor = null; $pages = 0;
do {
    $request = $options;
    if ( null !== $cursor ) $request['cursor'] = $cursor;
    $result = MAD4B_SCP_Unified_Capability_Gateway::search( $request );
    $assert( ! is_wp_error( $result ), 'Cursor page read failed' );
    $assert( 73 === $result['total_match_count'], 'Total matches truncated' );
    $assert( count( $result['items'] ) <= 8, 'Page budget exceeded' );
    foreach ( $result['items'] as $item ) {
        $assert( ! isset( $seen[$item['ability_name']] ), 'Duplicate capability across pages' );
        $seen[$item['ability_name']] = true;
    }
    $cursor = $result['next_cursor'];
    if ( $pages > 0 ) $assert( ! empty( $result['catalog_cache_hit'] ) && ! empty( $result['results_cache_hit'] ), 'Ranked index was rebuilt between pages' );
    $pages++;
    $assert( $pages < 15, 'Cursor never terminated' );
} while ( null !== $cursor );
$assert( count( $seen ) === 73 && $pages === 10, 'Not all abilities were streamed' );
$assert( 73 === $GLOBALS['test_label_reads'], 'Full ability metadata was read more than once' );
$first = MAD4B_SCP_Unified_Capability_Gateway::search( $options );
$cursor = $first['next_cursor'];
$changed = $options; $changed['task'] = 'managed';
$assert( is_wp_error( MAD4B_SCP_Unified_Capability_Gateway::search( $changed + array( 'cursor' => $cursor ) ) ), 'Query-drifted cursor was accepted' );
$GLOBALS['test_user'] = 18;
$assert( is_wp_error( MAD4B_SCP_Unified_Capability_Gateway::search( $options + array( 'cursor' => $cursor ) ) ), 'Cross-user cursor was accepted' );
$other_user = MAD4B_SCP_Unified_Capability_Gateway::search( $options );
$assert( ! is_wp_error( $other_user ) && ! $other_user['catalog_cache_hit'],
    'Different user inherited another authority scope metadata cache' );
$GLOBALS['test_user'] = 17;
$GLOBALS['test_oauth'] = 'changed-bearer-scope';
$assert( is_wp_error( MAD4B_SCP_Unified_Capability_Gateway::search( $options + array( 'cursor' => $cursor ) ) ), 'Cross-OAuth-scope cursor was accepted' );
$GLOBALS['test_oauth'] = 'fixture-oauth-scope';
$GLOBALS['test_profile'] = str_repeat( 'b', 64 );
$assert( is_wp_error( MAD4B_SCP_Unified_Capability_Gateway::search( $options + array( 'cursor' => $cursor ) ) ), 'Cross-profile cursor was accepted' );
$GLOBALS['test_profile'] = str_repeat( 'a', 64 );
// Simulate the WordPress transient clock advancing past the real 60s TTL,
 // without sleeping or bypassing get_transient/set_transient.
$GLOBALS['test_clock'] += MAD4B_SCP_Capability_Search_Index::TTL + 1;
MAD4B_SCP_Capability_Search_Index::reset_request_cache();
$GLOBALS['test_label_suffix'] = ' drift';
$assert( is_wp_error( MAD4B_SCP_Unified_Capability_Gateway::search( $options + array( 'cursor' => $cursor ) ) ), 'Changed search snapshot was accepted' );
$GLOBALS['test_label_suffix'] = '';
$tampered = substr( $cursor, 0, -1 ) . ( 'a' === substr( $cursor, -1 ) ? 'b' : 'a' );
$assert( is_wp_error( MAD4B_SCP_Unified_Capability_Gateway::search( $options + array( 'cursor' => $tampered ) ) ), 'Forged cursor was accepted' );
$read = MAD4B_SCP_Unified_Capability_Gateway::search( array( 'browse' => true, 'category' => 'read', 'declared_readonly_only' => true, 'limit' => 25 ) );
$assert( ! is_wp_error( $read ) && $read['total_match_count'] === 35, 'Read-only metadata facet failed' );
$write = MAD4B_SCP_Unified_Capability_Gateway::search( array( 'browse' => true, 'declared_writeonly_only' => true, 'limit' => 25 ) );
$assert( ! is_wp_error( $write ) && $write['total_match_count'] === 37, 'Unknown annotations were promoted to write' );
$all = MAD4B_SCP_Unified_Capability_Gateway::search( array( 'task' => 'Capability', 'keywords' => array( 'fixture', 'missing' ), 'match_mode' => 'all' ) );
$assert( ! is_wp_error( $all ) && 0 === $all['total_match_count'], 'All-term matching failed' );
// Plugin lifecycle changes with identical registered names invalidate cached metadata.
$GLOBALS['test_epoch'] = 0;
$GLOBALS['test_label_suffix'] = ' before upgrade';
MAD4B_SCP_Capability_Search_Index::reset_request_cache();
call_user_func( $GLOBALS['test_hooks']['activated_plugin'] );
$before = MAD4B_SCP_Unified_Capability_Gateway::search( $options );
$assert( ! is_wp_error($before) && ! $before['catalog_cache_hit'], 'Activation did not invalidate metadata' );
$GLOBALS['test_label_suffix'] = ' after upgrade';
call_user_func( $GLOBALS['test_hooks']['upgrader_process_complete'], null, array('type'=>'plugin') );
$assert( is_wp_error( MAD4B_SCP_Unified_Capability_Gateway::search( $options + array('cursor'=>$before['next_cursor']) ) ), 'Old cursor survived lifecycle change' );
$after = MAD4B_SCP_Unified_Capability_Gateway::search( $options );
$assert( strpos($after['items'][0]['label'], 'after upgrade') !== false, 'Old metadata survived upgrade' );
call_user_func( $GLOBALS['test_hooks']['deactivated_plugin'] );
$GLOBALS['test_unavailable'] = 'fixture/capability-000';
$partial = MAD4B_SCP_Unified_Capability_Gateway::search( $options );
$assert( 'PARTIAL' === $partial['coverage_state'] && 1 === $partial['skipped_count'] && ! $partial['catalog_cache_persisted'], 'Partial discovery was cached or hidden' );
$GLOBALS['test_unavailable'] = '';
$recovered = MAD4B_SCP_Unified_Capability_Gateway::search( $options );
$assert( 'COMPLETE' === $recovered['coverage_state'] && 73 === $recovered['total_match_count'], 'Recovered capability remained missing' );
$epoch = $GLOBALS['test_epoch'];
call_user_func( $GLOBALS['test_hooks']['upgrader_process_complete'], null, array('type'=>'theme') );
call_user_func( $GLOBALS['test_hooks']['deleted_plugin'], 'fixture/plugin.php', false );
$assert( $epoch === $GLOBALS['test_epoch'], 'Unrelated update invalidated index' );
call_user_func( $GLOBALS['test_hooks']['deleted_plugin'], 'fixture/plugin.php', true );
$assert( $epoch + 1 === $GLOBALS['test_epoch'], 'Plugin removal did not invalidate index' );
echo "PASS lifecycle refresh, same-name metadata drift, partial recovery and deletion\n";
echo "PASS unified capability indexed cursor: 73 results, 10 pages, TTL expiry, isolated user/OAuth/site caches, HMAC, filters\\n";
