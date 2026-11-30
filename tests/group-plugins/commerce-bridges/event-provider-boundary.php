<?php
// Isolated partial-provider fixture; no database, live hooks or network.
namespace Commerce\Composition {final class WorkflowJobs {} final class SubmissionProvenance {} final class RequestCheckout {} final class ContactBridge {}}
namespace {
define('ABSPATH',__DIR__);
class WP_Error {public function __construct(public string $code,...$args){}}
class WP_REST_Request {} class WP_REST_Response {}
function add_action(...$args){} function register_activation_hook(...$args){} function wp_get_environment_type(){return 'staging';} function untrailingslashit($x){return rtrim($x,'/');} function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function is_wp_error($x){return $x instanceof WP_Error;}
function do_action(...$args){throw new RuntimeException('unexpected event');}
require dirname(__DIR__,3).'/wp-content/plugins/commerce-event-bridge/commerce-event-bridge.php';
$c=Commerce_Event_Bridge_V2::class;
$GLOBALS['options']=['siteurl'=>'https://fixture.invalid',$c::OPTION=>['enabled'=>true,'environments'=>['staging'],'bound_site_hash'=>hash('sha256','https://fixture.invalid'),'site_id'=>str_repeat('a',32),'key_id'=>str_repeat('b',16)]];
$r=$c::handleWebhook(new WP_REST_Request());if(!($r instanceof WP_Error)||$r->code!=='event_bridge_unavailable')throw new RuntimeException('partial provider accepted');
$c::onRequestSubmitted(['status'=>'request_submitted','request_id'=>1],[]);
$c::onContactLinked(['domain'=>'request','role'=>'requester','source_id'=>1,'contact_id'=>2,'source_key'=>'fixture'],[]);
$GLOBALS['options'][$c::OPTION]['enabled']=false;
$c::onRequestSubmitted(['status'=>'request_submitted','request_id'=>1],[]);
$c::onContactLinked(['domain'=>'request','role'=>'requester','source_id'=>1,'contact_id'=>2,'source_key'=>'fixture'],[]);
echo "PASS partial provider unavailable and disabled hooks (5 paths)\n";
}
