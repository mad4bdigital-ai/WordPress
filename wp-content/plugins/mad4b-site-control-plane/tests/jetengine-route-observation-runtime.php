<?php
// Hermetic route discovery: no WordPress installation, network, or mutation.
define('ABSPATH', __DIR__ . '/');
function did_action($name) { return $GLOBALS['rest_ready'] ? 1 : 0; }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$s)); }
function wp_json_encode($v, $flags = 0) { return json_encode($v, $flags); }
function is_wp_error($v) { return $v instanceof WP_Error; }
final class WP_Error {
    private $code;
    public function __construct($code, $message = '', $data = array()) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
final class WP_REST_Request {
    public $method; public $route;
    public function __construct($method, $route) { $this->method = $method; $this->route = $route; }
    public function set_header($name, $value) {}
    public function set_body($body) {}
}
final class RouteFixture {
    public $calls = 0; public $routes = array();
    public function get_routes() { ++$this->calls; return $this->routes; }
}
final class FixtureResponse {
    public function get_status() { return 200; }
    public function get_data() { return array('tools' => array(array('name' => 'tool-add-query', 'type' => 'tool'))); }
}
function rest_do_request($request) {
    if ('POST' === $request->method) {
        // Failed MCP discovery can be followed by newly materialized REST routes.
        $GLOBALS['wp_rest_server']->routes['/jet-engine/v1/mcp-tools'] = array();
        $GLOBALS['wp_rest_server']->routes['/jet-engine/v1/mcp-tools/run/fixture'] = array();
        return new WP_Error('fixture_mcp_unavailable');
    }
    if ('GET' === $request->method && '/jet-engine/v1/mcp-tools' === $request->route) return new FixtureResponse();
    throw new RuntimeException('Unexpected provider dispatch');
}
require dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-jetengine-mcp-client.php';
function check_route($ok, $message) {
    if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}
function reset_route_fixture() {
    foreach (array('endpoint','registry_endpoint','run_route_available','tools') as $name) {
        $p = new ReflectionProperty('MAD4B_SCP_JetEngine_MCP_Client', $name);
        if (PHP_VERSION_ID < 80100) $p->setAccessible(true);
        $p->setValue(null, null);
    }
    $GLOBALS['wp_rest_server'] = new RouteFixture();
    $GLOBALS['rest_ready'] = true;
    return $GLOBALS['wp_rest_server'];
}
$c = 'MAD4B_SCP_JetEngine_MCP_Client';
$r = reset_route_fixture();
$GLOBALS['rest_ready'] = false;
check_route(!$c::transport_status()['available'] && $r->calls === 0, 'No early REST census');
$GLOBALS['rest_ready'] = true;
for ($i=0; $i<2583; $i++) $r->routes['/fixture/v1/resource-'.$i] = array();
$start = hrtime(true);
$missing = $c::transport_status();
$elapsed = (hrtime(true)-$start)/1e6;
check_route(!$missing['available'] && $r->calls === 1, 'One route census for all negative lookups');
check_route(!$missing['authorizing'] && !$missing['mutation_performed'], 'Observation remains nonauthorizing');
$r->routes['/jet-engine/v1/mcp-tools'] = array();
check_route(!$c::transport_status()['available'] && $r->calls === 2, 'Registry alone is insufficient; negative not retained');
$r->routes['/jet-engine/v1/mcp-tools/run/fixture'] = array();
check_route($c::transport_status()['preferred_transport'] === 'native-rest-tools' && $r->calls === 3, 'Late run route remains discoverable');
$r = reset_route_fixture();
$r->routes = array('/custom-jet-engine/v1/mcp'=>array(), '/jet-engine/v1/mcp/'=>array());
check_route($c::endpoint() === '/jet-engine/v1/mcp/', 'Exact MCP endpoint preference retained');
$r = reset_route_fixture();
$r->routes['/jet-engine/v1/mcp'] = array();
$tools = $c::tools();
check_route(!is_wp_error($tools) && isset($tools['tool-add-query']), 'Refresh after failed MCP dispatch discovers native REST fallback');
check_route($r->calls === 2, 'One pre-dispatch and one post-dispatch census');
check_route($tools['tool-add-query']['readonly'] === false, 'Native write mode preserved');
check_route($c::tools() === $tools && $r->calls === 2, 'Existing successful tool cache unchanged');
echo "PASS: JetEngine route observation: one census, late route discovery, exact preference, refresh after dispatch, native mode and cache parity\n";
