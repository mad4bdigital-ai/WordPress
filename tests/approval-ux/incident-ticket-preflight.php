<?php
// Current read-only successor: the archived positive ticket fixture is retained
// at e70a8746e9. It is NOT a passing test of ticket creation on this source.
define('ABSPATH',__DIR__);
class WP_REST_Server {const READABLE='GET';}
function register_rest_route($ns,$path,$args){$GLOBALS['routes'][$path]=$args;}
function ck($v,$m){if(!$v)throw new Exception($m);echo "PASS $m\n";}
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-original305-incident-review.php';
$c=MAD4B_SCP_Original305_Incident_Review::class;
$c::register_routes();
ck(count($GLOBALS['routes'])===1,'only status route registered');
ck(!isset($GLOBALS['routes'][$c::PATH.'/tickets']),'no ticket mutation route');
ck(!is_callable([$c,'create_pending']),'no legacy ticket creation callback');
ck($GLOBALS['routes'][$c::PATH.'/status']['methods']==='GET','diagnostics only');
