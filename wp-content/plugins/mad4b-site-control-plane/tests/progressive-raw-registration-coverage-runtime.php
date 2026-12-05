<?php
// Admin-only inventory; no provider callbacks or real WP state.
define('ABSPATH', __DIR__);
class WP_Error {public function __construct(...$args){}}
class MAD4B_SCP_Policy {
    public static function can_admin(){return $GLOBALS['admin'];}
    public static function can_read(){return ($GLOBALS['fixture_read']??false)===true;}
}
class MAD4B_SCP_Operation_Registry {public static function status(){return ['operations'=>[],'catalog_sha256'=>str_repeat('a',64)];}}
class FixtureAbility {private $name; public function __construct($name){$this->name=$name;}public function get_name(){return $this->name;}public function get_meta(){return ['annotations'=>['readonly'=>true]];}public function get_input_schema(){return ['type'=>'object'];}}
class WP_Abilities_Registry {public static function get_instance(){if(!empty($GLOBALS['fail']))throw new RuntimeException('fixture');return new self;}public function get_all_registered(){return $GLOBALS['raw'];}}
function wp_get_abilities(){return $GLOBALS['visible'];}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label."\n";}
require dirname(__DIR__).'/includes/class-mad4b-scp-progressive-operation-discovery.php';
$cls='MAD4B_SCP_Progressive_Operation_Discovery';
$normal='vendor/visible';$self='mad4b/progressive-requirements-discover';$hidden='vendor/hidden';
$GLOBALS['visible']=[$normal=>new FixtureAbility($normal),$self=>new FixtureAbility($self)];
$GLOBALS['raw']=$GLOBALS['visible'];$GLOBALS['raw'][$hidden]=new FixtureAbility($hidden);
for($i=0;$i<1100;$i++){ $n=sprintf('vendor/gap-%04d',$i);$GLOBALS['raw'][$n]=new FixtureAbility($n);}
$GLOBALS['admin']=false;
$GLOBALS['fixture_read']=true;
$base=$cls::catalog();$fed=$cls::federated_catalog($base);
ck($fed['source_coverage']['wordpress_ability_registration_gaps']['state']==='SOURCE_PERMISSION_REQUIRED','ordinary read cannot enumerate filtered-out registrations');
ck($cls::select($fed,'',null,0,[], '', [], [],$hidden)['match_count']===0,'ordinary read has no hidden identity');
$selfrow=$cls::select($base,'',null,0,[], '', [], [],$self);
ck($selfrow['match_count']===1&&$selfrow['results'][0]['discovery_only']===true&&!$selfrow['results'][0]['available']&&!$selfrow['unambiguous'],'self observer inventoried without recursive planner selection');
$GLOBALS['admin']=true;
$GLOBALS['fixture_read']=false;
$resource=$cls::resource_operation_catalog();
ck($resource['state']==='SOURCE_PERMISSION_REQUIRED'&&$resource['operations']===[]&&!$resource['authorizing'],'admin without read remains denied');
$GLOBALS['fixture_read']=true;
$resource=$cls::resource_operation_catalog();
ck($resource['state']==='RESOURCE_REGISTRY_UNAVAILABLE'&&$resource['operations']===[]&&!$resource['authorizing'],'missing resource registry remains unavailable');
$fed=$cls::federated_catalog($base);$cov=$fed['source_coverage']['wordpress_ability_registration_gaps'];
ck($cov['count']===1101&&$cov['raw_count']===1103&&$cov['shared_count']===2&&$cov['filtered_only_count']===0,'raw/filtered counts reconcile without a total inventory ceiling');
$r=$cls::select($fed,'',null,0,[], '', [], [],$hidden);$row=$r['results'][0];
ck($r['match_count']===1&&$row['discovery_only']&&$row['selector']===''&&$row['executor']===''&&!$row['available']&&!$row['authorizing']&&$r['auto_selection']===null,'raw only is evidence not execution or planner');
$seen=[];$offset=0;do{$page=$cls::select($fed,'',100,$offset,['source'=>'wordpress_ability_registration_gaps']);foreach($page['results'] as $v){if(isset($seen[$v['id']]))throw new RuntimeException('duplicate');$seen[$v['id']]=true;} $offset=$page['next_offset'];}while($offset!==null);
ck(count($seen)===1101,'pagination reaches all raw-only gaps');
$GLOBALS['raw']['vendor/invalid']=new FixtureAbility('vendor/mismatched');
$bad=$cls::federated_catalog($base)['source_coverage']['wordpress_ability_registration_gaps'];
ck($bad['state']==='PARTIAL_INVALID_ROWS'&&$bad['invalid_count']===1&&$bad['count']===1101,'invalid raw identity reported not adopted');
$GLOBALS['fail']=true;$bad=$cls::federated_catalog($base)['source_coverage']['wordpress_ability_registration_gaps'];
ck($bad['state']==='RAW_REGISTRY_OBSERVATION_FAILED'&&$bad['count']===0,'registry failure explicit not complete');
ck($fed['authorizing']===false&&$fed['complete_external_coverage_proven']===false,'no coverage observation grants execution or claims cross-context completeness');
