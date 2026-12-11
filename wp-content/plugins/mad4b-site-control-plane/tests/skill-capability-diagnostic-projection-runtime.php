<?php
define('ABSPATH', __DIR__);
function sanitize_key($x) {return preg_replace('/[^a-z0-9_-]/','',strtolower($x));}
function is_wp_error($x) {return false;}
class MAD4B_SCP_Skill_Runtime_Certification {
    public static function current_status(){return $GLOBALS['fixture'];}
    public static function persisted_status(){return $GLOBALS['fixture'];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-read-consistency.php';
function invoke_projection($name,...$args) {
    return (new ReflectionMethod(MAD4B_SCP_Read_Consistency::class,$name))->invoke(null,...$args);
}
function verify($condition,$label) {
    if(!$condition) throw new RuntimeException($label);
    echo "PASS ".$label.PHP_EOL;
}
$GLOBALS['fixture']=['ready'=>false,'persistence'=>'read_only_live_inspection','capability_readiness'=>[
 'catalog_read_ready'=>true,'local_operations_ready'=>true,'external_app_projection_ready'=>false,'authoring_ready'=>false
]];
$deep=invoke_projection('deep_skills_projection');
verify(($deep['live_skill_local_operations_ready']??null)===true,'local readiness independent of full certification');
verify($deep['ready']===false && $deep['live_skill_external_app_projection_ready']===false && $deep['live_skill_authoring_ready']===false,'external and authoring readiness remain blocked');
$compact=invoke_projection('compact_status_data','skills_runtime',$deep);
verify(($compact['live_skill_catalog_read_ready']??null)===true && ($compact['live_skill_authoring_ready']??null)===false,'compact output retains distinct capability states');
$recorded=invoke_projection('skills_projection');
verify(($recorded['recorded_skill_local_operations_ready']??null)===true && !array_key_exists('live_skill_local_operations_ready',$recorded),'historical data never reported as live');
$GLOBALS['fixture']['persistence']='historical_evidence_only';
$deep=invoke_projection('deep_skills_projection');
verify(($deep['skill_capability_evidence_scope']??null)==='historical_checkpoint_only' && !array_key_exists('live_skill_catalog_read_ready',$deep),'deep fallback retains historical scope');
$GLOBALS['fixture']=['ready'=>false,'persistence'=>'read_only_live_inspection','capability_readiness'=>['catalog_read_ready'=>'yes']];
$deep=invoke_projection('deep_skills_projection');
verify(array_key_exists('live_skill_catalog_read_ready',$deep) && $deep['live_skill_catalog_read_ready']===null && $deep['live_skill_local_operations_ready']===null,'invalid and absent observations remain unknown');
