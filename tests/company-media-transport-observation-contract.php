<?php
/** Read-only projection of existing router metadata. */
define('ABSPATH',__DIR__.'/');function add_action(...$a){} function ck($v,$s){if(!$v)throw new Exception($s);echo 'PASS '.$s.PHP_EOL;}
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-z-company-media-mcp.php';$c=MAD4B_Company_Media_MCP_V1::class;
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
 public static $mode='delegated_user';public static $throw=false;public static $invalid='';
 public static function binding($name,$consumer){
  if(self::$throw)throw new Exception('fixture');
  return ['ability_name'=>$name,'authorizing'=>$name===self::$invalid,
   'authority_revalidation_required'=>true,'authority_snapshot_is_grant'=>false,
   'descriptor_sha256'=>str_repeat('a',64),'execution_lane'=>'write'];
 }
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

// An exact native route is an independent operation, never a signed approval.
MAD4B_SCP_Capability_Descriptor_Registry::$throw=false;
MAD4B_Universal_Media_Apply_V1::$throw=false;
MAD4B_Universal_Media_Apply_V1::$rows=[
 'post_featured_image'=>['signed_write_declared'=>true,'signed_transport_ready'=>false,'signed_transport_state'=>'signed_transport_binding_pending'],
 'term_featured_image'=>['signed_write_declared'=>true,'signed_transport_ready'=>false,'signed_transport_state'=>'signed_transport_binding_pending'],
 'post_registered_composite'=>['signed_write_declared'=>true,'signed_transport_ready'=>false,'signed_transport_state'=>'signed_transport_binding_pending'],
 'tour_association'=>['signed_write_declared'=>true,'signed_transport_ready'=>false,'signed_transport_state'=>'signed_transport_binding_pending']];
$r=$c::media_transport_snapshot();$a=$r['adapters']['post_featured_image'];$n=$a['independent_native_route'];
ck($n['ability']==='media/set-featured'&&$n['state']==='independent_native_ability_observed','exact original featured image ability linked');
ck(!$a['binding_observed']&&!$n['execution_authorized']&&!$n['signed_review_substitution'],'native discovery cannot activate signed lane');
ck($n['expected_thumbnail_id_cas_required']&&$n['original_permission_and_input_schema_required'],'original CAS and permission retained');
foreach(['term_featured_image','post_registered_composite','tour_association'] as $name)
 ck($r['adapters'][$name]['independent_native_route']['ability']===null,'no implicit native mapping '.$name);
MAD4B_SCP_Delegation_Mode::$names=['media/update-metadata'];
ck($c::media_transport_snapshot()['adapters']['post_featured_image']['independent_native_route']['ability']===null,'removed native ability disappears');
MAD4B_SCP_Delegation_Mode::$names=['media/set-featured'];MAD4B_SCP_Capability_Descriptor_Registry::$throw=true;
ck($c::media_transport_snapshot()['adapters']['post_featured_image']['independent_native_route']['ability']===null,'descriptor error cannot invent route');

MAD4B_SCP_Capability_Descriptor_Registry::$throw=false;
$r=$c::media_transport_snapshot()['original_capabilities'];
ck(count($r['abilities'])===4,'original acquisition and review abilities discovered separately');
ck($r['abilities']['media/remote-import-apply']['role']==='library_acquisition','import not association');
ck(!$r['execution_authorized']&&!$r['signed_review_substitution'],'canonical descriptor not approval');
MAD4B_SCP_Capability_Descriptor_Registry::$invalid='media/remote-import-apply';
$r=$c::media_transport_snapshot()['original_capabilities'];
ck(!isset($r['abilities']['media/remote-import-apply']),'authorizing descriptor rejected');
MAD4B_SCP_Capability_Descriptor_Registry::$throw=true;
ck($c::media_transport_snapshot()['original_capabilities']['abilities']===[],'descriptor errors do not invent operations');
