<?php
// Original router and catalog; no callbacks, WordPress writes or auth exercised.
define('ABSPATH',__DIR__.'/');
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_\-]/','',strtolower($v));}
define('MAD4B_SCP_DIR',dirname(__DIR__).'/');
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-provider-contracts.php';
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-package-route-resolver.php';
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-progressive-operation-discovery.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$r=MAD4B_SCP_Package_Route_Resolver::class;
$c=MAD4B_SCP_Progressive_Operation_Discovery::class;
$p=MAD4B_SCP_Provider_Contracts::all();
ck(count($p)>0,'real source provider registry loaded');
$routes=$r::inventory('staging',$p);
ck(count($routes)===count($p)+1,'all declared provider identities plus core');
foreach($routes as $row){
    ck($row['route_observation']===$r::resolve($row['source_identity'],'staging',$p),'route matches original '.$row['source_identity']);
    if($row['available']||$row['authorizing']||!$row['discovery_only'])throw new RuntimeException('unexpected admission');
}
$added=$p+['future_fixture_provider'=>['version'=>'1.0.0']];
ck(count($r::inventory('staging',$added))===count($routes)+1,'new declared provider dynamically discovered');
$prod=$r::inventory('production',$p);
ck(!array_filter($prod,fn($v)=>$v['route_observation']['eligible_to_plan']),'production restriction unchanged');
$native=[['id'=>'native-host:company.code.release','source_identity'=>'company.code.release','available'=>false,'discovery_only'=>true],
    ['id'=>'native-host:database.backup.capture','source_identity'=>'database.backup.capture','available'=>false,'discovery_only'=>true]];
$local=[['id'=>'ability.mad4b.control-plane-native-apply','target_ability_name'=>'mad4b/control-plane-native-apply','declared_release_family'=>'control_plane_self_update','available'=>true,'executor'=>'example'],
    ['id'=>'ability.mad4b.control-plane-update-status','target_ability_name'=>'mad4b/control-plane-update-status','available'=>true,'executor'=>'example']];
$rows=$c::release_metadata_rows($native,$local,$routes);
ck(count($rows)===count($routes)+3,'declared and lexical release discovery across registries');
$declared=$c::select(['operations'=>$rows],'',null,0,['family'=>'control_plane_self_update']);
ck($declared['match_count']===1&&$declared['auto_selection']===null&&$declared['results'][0]['classification']['classification_basis']==='runtime_release_family_declaration','native apply discovered by own descriptive metadata, never admitted');
$one=$c::select(['operations'=>$rows],'company.code.release');
ck($one['match_count']===1&&$one['auto_selection']===null&&!$one['results'][0]['available'],'release match remains advisory');
$q=$c::select(['operations'=>$rows],'',null,0,['semantic_family'=>'release']);
ck($q['match_count']===count($rows),'one release classification across sources');
ck($c::release_operation_catalog()['state']==='SOURCE_PERMISSION_REQUIRED','original administrative permission remains required');

require_once MAD4B_SCP_DIR.'includes/class-mad4b-scp-cross-plugin-deployment.php';
$declared=MAD4B_SCP_Cross_Plugin_Deployment::sources();
$sourceRows=$c::release_source_rows($declared);
ck(count($sourceRows)===count($declared),'all exact reviewed source declarations dynamically exposed');
foreach($sourceRows as $row){
    ck(!$row['available']&&!$row['authorizing']&&$row['discovery_only']&&$row['executor']==='', 'source stays nonauthorizing '.$row['source_identity']);
    if($row['source_observation']['review_state']==='source_reviewed_artifact_pending'){
        $plan=MAD4B_SCP_Cross_Plugin_Lifecycle::certification_plan(['source_id'=>$row['source_identity']]);
        ck(!$plan['candidate_is_certified']&&in_array('package_certification_pending',$plan['blockers'],true),'pending source not certified '.$row['source_identity']);
    }
}
$extra=$declared;$extra['future-fixture']=array_replace(reset($declared),['id'=>'future-fixture','provider_id'=>'future-fixture','review_state'=>'source_reviewed_artifact_pending']);
ck(count($c::release_source_rows($extra))===count($sourceRows)+1,'future source added without code changes');
$selected=$c::select(['operations'=>$c::release_metadata_rows($native,$local,array_merge($routes,$sourceRows))],'',null,0,['family'=>'release_sources']);
ck($selected['match_count']===count($sourceRows)&&$selected['auto_selection']===null,'source candidates use existing catalog facets without dispatch');
