<?php
define('ABSPATH',__DIR__);function add_action(...$a){}function current_user_can($c){return true;}function wp_has_ability($n){return true;}function wp_get_ability($n){return new FixtureAbility($n);}
class FixtureAbility{private string $name; function __construct(string $name){$this->name=$name;}function get_meta(){return $GLOBALS['meta'];}}
class MAD4B_SCP_Impact_Policy{static function classify(...$a){return ['operation_type'=>$GLOBALS['type'],'impact'=>'low'];}}
class MAD4B_SCP_Servers{static function provider_for_ability(...$a){return $GLOBALS['provider'];}}
class MAD4B_SCP_Staging_Write_Authority{static function current_status(){return [];}static function effective(){return false;}static function reconciliation_plan(){return ['exact_grants_missing_count'=>1];}static function candidate_binding_status(){return [];}}
require dirname(__DIR__,3).'/plugins/mad4b-platform/modules/infra/529-mad4b-unified-execution-plan.php';
function ck($ok,$label){if(!$ok)throw new Exception($label);echo "PASS $label\n";}
function plan(){return MAD4B_Unified_Execution_Plan::plan(['ability_name'=>'mad4b/fixture']);}
$GLOBALS['type']='observe';$GLOBALS['provider']=null;$GLOBALS['meta']=['annotations'=>['readonly'=>true],'mcp'=>['surface'=>'read']];
$r=plan();ck($r['workflow']==='original_read_admission'&&!$r['blockers'],'read has no unrelated write blockers');ck(!$r['execution_authorized']&&!$r['execution_ready_to_prepare']&&!$r['mutation_performed'],'no authority granted');
$GLOBALS['meta']['annotations']['readonly']=false;ck(in_array('exact_grants_not_current',plan()['blockers'],true),'conflicting annotation retains original gates');
$GLOBALS['meta']['annotations']['readonly']=true;$GLOBALS['provider']='core';ck(in_array('exact_grants_not_current',plan()['blockers'],true),'write mount retains original gates');
$GLOBALS['provider']=null;$GLOBALS['type']='system_admin';ck(plan()['tier']==='sensitive'&&in_array('exact_grants_not_current',plan()['blockers'],true),'sensitive impact retains original gates');
$GLOBALS['type']='observe';$GLOBALS['meta']=[];ck(in_array('exact_grants_not_current',plan()['blockers'],true),'missing metadata retains original path');
