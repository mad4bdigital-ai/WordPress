<?php
// Inventory bounds must run before inspecting tools or resolving their bindings.
define( 'ABSPATH', __DIR__ . '/' );
class WP_Error { private $code; function __construct( $code, $message = '', $data = array() ) { $this->code = $code; } function get_error_code() { return $this->code; } }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $s ) { return strtolower( $s ); }
class FixtureAdapter { const VERSION = 'fixture'; static $servers = array(); static function instance() { return new self(); } function get_servers() { return self::$servers; } }
class FixtureExposure {}
class_alias( 'FixtureAdapter', 'WP\\MCP\\Core\\McpAdapter' );
class_alias( 'FixtureExposure', 'WP\\MCP\\Abilities\\McpAbilityExposure' );
class FixtureServer {
 public $reads = 0; public $bindings = 0;
 function get_server_id() { return 'foreign'; }
 function get_tools() { $this->reads++; return array_fill( 0, 501, new stdClass() ); }
 function get_mcp_tool( $name ) { $this->bindings++; throw new RuntimeException( 'Unbounded binding lookup' ); }
}
class FixtureMcpTool { function get_adapter_meta() { return array(); } }
class RegisteredReadFixture extends FixtureServer {
 public $tool_count = 517;
 function __construct( $count = 517 ) { $this->tool_count = $count; }
 function get_server_id() { return 'mad4b-read'; }
 function count_tools() { return $this->tool_count; }
 function get_tools() { $this->reads++; return array_fill( 0, $this->tool_count, new stdClass() ); }
 function get_mcp_tool( $name ) { $this->bindings++; return new FixtureMcpTool(); }
 function get_server_route_namespace() { return 'mad4b-read'; }
 function get_server_route() { return '/mcp'; }
}
class FixtureRestServer { function get_routes() { return array(); } }
function wp_get_abilities() { return array_fill( 0, $GLOBALS['fixture_ability_count'] ?? 517, 'fixture' ); }
function get_option( $name, $default = null ) { return $default; }
function is_multisite() { return false; }
function wp_json_encode( $value ) { return json_encode( $value ); }
$GLOBALS['wp_rest_server'] = new FixtureRestServer();
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-mcp-peer-governance.php';
function check( $ok, $why ) { if ( ! $ok ) throw new RuntimeException( $why ); }
$server = new FixtureServer();
FixtureAdapter::$servers = array_fill( 0, 101, $server );
$status = MAD4B_SCP_MCP_Peer_Governance::status();
check( ! $status['inventory_ready'] && 'mcp_server_inventory_overflow' === $status['reason'] && 0 === $server->reads, 'Oversized server inventory inspected before bound' );
FixtureAdapter::$servers = array( $server );
$status = MAD4B_SCP_MCP_Peer_Governance::status();
check( ! $status['inventory_ready'] && 'mcp_tool_inventory_overflow' === $status['reason'] && 0 === $server->bindings, 'Oversized tool inventory traversed before bound' );

class MAD4B_SCP_Servers { static function expected_server_ids() { return array('mad4b-read'); } }
$limit = new ReflectionMethod('MAD4B_SCP_MCP_Peer_Governance','inventory_limit');
if (PHP_VERSION_ID < 80100) $limit->setAccessible(true);
check(517 === $limit->invoke(null,new RegisteredReadFixture()), 'Registry capacity missing');
check(500 === $limit->invoke(null,$server), 'Foreign peer limit changed');
$registered = new RegisteredReadFixture( 517 );
FixtureAdapter::$servers = array( $registered );
$status = MAD4B_SCP_MCP_Peer_Governance::status();
check( ! empty( $status['inventory_ready'] ) && 517 === $status['peers'][0]['tool_count'], 'Actual registered-peer inventory path rejected 517 tools' );
$GLOBALS['fixture_ability_count'] = 1200;
$registered = new RegisteredReadFixture( 1200 );
FixtureAdapter::$servers = array( $registered );
$status = MAD4B_SCP_MCP_Peer_Governance::status();
check( 1024 === $limit->invoke( null, $registered ) && ! $status['inventory_ready'] && 'mcp_tool_inventory_overflow' === $status['reason'] && 0 === $registered->reads && 0 === $registered->bindings, 'Registered peer inventory exceeded its fixed cap or was traversed before rejection' );
echo "MCP peer inventory bounds runtime: PASS\n";
