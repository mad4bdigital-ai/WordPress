<?php
/** Catalog only; never invoke a writer or manufacture an execution identity. */
define('ABSPATH',__DIR__);
function add_filter(...$a){}
function apply_filters($n,$v,...$a){return $v;}
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
class MAD4B_SCP_Site_Profile{static function status(){return array_fill_keys(['write_enabled','authority_ready','origin_match','environment_match','deployment_binding_match'],true);}}
class MAD4B_SCP_Context_Authority{static function ai_review_policy_status(){return ['ready'=>true,'mode'=>'ai_only'];}}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php';
$c=MAD4B_Universal_Media_Apply_V1::class;
$r=$c::adapters();
ck(isset($r['licensed_tour_source_image'])&&!$r['licensed_tour_source_image']['signed_write'],'missing bridge never authorizes source import');
ck(isset($r['post_featured_image']),'other adapter remains discoverable');
if(true){class MAD4B_SCP_Host_Agent_Bridge{
 static $calls=0;static $throw=false;static $ready=true;
 static function binding_ready(){self::$calls++;if(self::$throw)throw new Exception('fixture');return self::$ready;}
}}
$r=$c::adapters();$s=$r['licensed_tour_source_image'];
ck($s['signed_transport_state']==='provider_unavailable'&&!$s['signed_write'],'missing credit or lock provider blocks readiness');
ck(MAD4B_SCP_Host_Agent_Bridge::$calls===1,'binding observed once');
if(true){class MAD4B_Media_Attribution_Registry_V1{
 static function credit_record(){throw new Exception('never execute');}
 static function upsert_credit(){throw new Exception('never execute');}
 static function restore_credit(){throw new Exception('never execute');}
}}
if(true){class MAD4B_SCP_Distributed_Lock{
 static function catalog_name(){throw new Exception('never execute');}
 static function acquire(){throw new Exception('never execute');}
 static function release(){throw new Exception('never execute');}
}}
$r=$c::adapters();$s=$r['licensed_tour_source_image'];
ck($s['signed_transport_ready']&&!$s['execution_authorized'],'all providers observed without authorizing a request');
MAD4B_SCP_Host_Agent_Bridge::$throw=true;
$r=$c::adapters();
ck(!$r['licensed_tour_source_image']['signed_transport_ready']&&isset($r['post_featured_image']),'throwing optional provider does not break catalog');
MAD4B_SCP_Host_Agent_Bridge::$throw=false;MAD4B_SCP_Host_Agent_Bridge::$ready=false;
$r=$c::adapters();
ck(!$r['licensed_tour_source_image']['signed_transport_ready'],'revoked binding observed');
