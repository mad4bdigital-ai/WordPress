<?php
/** Read-only projection of existing router metadata. */
define('ABSPATH',__DIR__.'/');function add_action(...$a){} function ck($v,$s){if(!$v)throw new Exception($s);echo 'PASS '.$s.PHP_EOL;}
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';require dirname(__DIR__).'/'.$prefix.'wp-content/mu-plugins/mad4b-z-company-media-mcp.php';$c=MAD4B_Company_Media_MCP_V1::class;
$r=$c::media_transport_snapshot();ck($r['state']==='router_unavailable'&&!$r['execution_authorized'],'missing router');
if(true){class MAD4B_Universal_Media_Apply_V1{public static $rows=[];public static $throw=false;public static function adapters(){if(self::$throw)throw new Exception('fixture');return self::$rows;}}}
MAD4B_Universal_Media_Apply_V1::$rows=['legacy'=>['signed_write'=>true],'new_adapter'=>['signed_write_declared'=>true,'signed_transport_ready'=>true,'signed_transport_state'=>'binding_observed_request_proof_required','execution_authorized'=>true],'missing'=>['signed_write_declared'=>true,'signed_transport_ready'=>false,'signed_transport_state'=>'provider_unavailable'],'bad'=>['signed_transport_ready'=>true,'signed_transport_state'=>'untrusted'],'bad name'=>[]];
$r=$c::media_transport_snapshot();ck($r['count']===4&&!$r['execution_authorized'],'dynamic valid rows only');ck($r['adapters']['legacy']['declared']&&!$r['adapters']['legacy']['binding_observed'],'legacy declaration not readiness');ck($r['adapters']['new_adapter']['binding_observed']&&!$r['adapters']['new_adapter']['execution_authorized'],'binding is not execution grant');ck($r['adapters']['missing']['state']==='provider_unavailable','missing provider reported');ck(!$r['adapters']['bad']['binding_observed']&&$r['adapters']['bad']['state']==='transport_not_observed','unknown state not ready');MAD4B_Universal_Media_Apply_V1::$rows=[];ck($c::media_transport_snapshot()['count']===0,'fresh observation');MAD4B_Universal_Media_Apply_V1::$throw=true;ck($c::media_transport_snapshot()['state']==='router_observation_failed','provider error isolated');

ck($r['native_transport']['state']==='native_catalog_unavailable','native catalog missing is explicit');
if(true){class MAD4B_SCP_Delegation_Mode {
 public static $names=['media/set-featured','media/update-metadata','media/missing','media/forged','seo/update-meta'];
 public static function native_write_abilities(){return self::$names;}
}}
if(true){class MAD4B_SCP_Capability_Descriptor_Registry {
 public static $mode='delegated_user';public static $throw=false;
 public static function native_principal_observation($name){
  if(self::$throw)throw new Exception('fixture');
  return ['provider'=>'wordpress_native_principal','scope'=>'local_wordpress_only',
   'principal_mode'=>self::$mode,'actor_and_operation_revalidation_required'=>true,
   'authorizing'=>$name==='media/forged'];
 }
}}
if(true){function wp_has_ability($name){return $name!=='media/missing';}}
$r=$c::media_transport_snapshot();$n=$r['native_transport'];
ck($n['count']===2&&array_keys($n['abilities'])===['media/set-featured','media/update-metadata'],'native registered media abilities separately discovered');
ck(!$n['execution_authorized']&&!$n['signed_review_substitution']&&!$n['abilities']['media/set-featured']['execution_authorized'],'native discovery never authorizes or substitutes signed review');
ck($r['state']==='router_observation_failed','signed router failure remains independently reported');
MAD4B_SCP_Capability_Descriptor_Registry::$mode='independent_agent';
ck($c::media_transport_snapshot()['native_transport']['abilities']['media/set-featured']['principal_mode']==='not_delegated_user','mode reobserved');
MAD4B_SCP_Capability_Descriptor_Registry::$throw=true;
$n=$c::media_transport_snapshot()['native_transport'];
ck($n['state']==='native_catalog_observation_failed'&&$n['count']===0,'native provider error fails closed');
