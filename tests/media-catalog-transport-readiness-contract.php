<?php
/** Catalog observation only; no signed requests or real authority. */
define('ABSPATH',__DIR__.'/');
function add_filter(...$a){} function apply_filters($n,$v,...$a){if($n==='mad4b/media/apply/adapters')$v['unknown_custom']=['signed_write'=>true];return $v;}
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo 'PASS '.$s.PHP_EOL;}
$root=dirname(__DIR__);$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';require $root.'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php';
$c=MAD4B_Universal_Media_Apply_V1::class;$r=$c::adapters();
ck($r['post_featured_image']['signed_write_declared']===true&&!$r['post_featured_image']['signed_write']&&$r['post_featured_image']['signed_transport_state']==='signed_transport_binding_pending','missing bridge does not advertise ready transport');
ck($r['tour_association']['signed_transport_state']==='provider_unavailable'&&!$r['tour_association']['signed_write'],'missing tour provider not ready');
ck($r['term_featured_image']['signed_transport_state']==='provider_unavailable'&&!$r['term_featured_image']['signed_write'],'missing term provider not ready');
ck(!$r['unknown_custom']['signed_write']&&!$r['unknown_custom']['execution_authorized'],'filter cannot assert unknown executable provider');
if(true){class MAD4B_SCP_Host_Agent_Bridge{public static $ready=false;public static function binding_ready(){return self::$ready;}}}
if(true){class MAD4B_Tour_Media_Association_V1{public static function execute($x){throw new Exception('must never execute');}}}
if(true){class MAD4B_Composite_Media_Adapter_V1{public static function run(...$a){throw new Exception('must never execute');}}}
MAD4B_SCP_Host_Agent_Bridge::$ready=true;$r=$c::adapters();
ck($r['tour_association']['signed_transport_ready']===true&&!$r['tour_association']['execution_authorized'],'registered provider and binding are metadata only');
ck($r['post_registered_composite']['signed_transport_ready']===true&&!$r['post_registered_composite']['execution_authorized'],'composite dynamically discovered');
ck($r['post_featured_image']['signed_transport_ready']===true&&$r['post_featured_image']['signed_transport_state']==='binding_observed_request_proof_required','local owner still requires request proof');
ck(!$r['term_featured_image']['signed_transport_ready'],'binding alone cannot supply missing provider');
MAD4B_SCP_Host_Agent_Bridge::$ready=false;$r=$c::adapters();ck(!$r['tour_association']['signed_transport_ready'],'readback observes binding revocation');
