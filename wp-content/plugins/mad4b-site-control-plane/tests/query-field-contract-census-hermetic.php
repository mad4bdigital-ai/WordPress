<?php
/** Hermetic census; no native query execution, SQL or WordPress writes. */
namespace Jet_Engine\Query_Builder {
    final class Manager {
        public $data;
        public static function instance(){ $m=new self; $m->data=new \FixtureProvider($GLOBALS['queries']); return $m; }
    }
}
namespace {
define('ABSPATH',__DIR__);
class WP_CLI {}
class FixtureProvider {private $rows; function __construct($rows){$this->rows=$rows;}function get_raw(){return $this->rows;}}
function current_user_can($cap){return $cap==='manage_options';}
function maybe_unserialize($v){return $v;}
function wp_json_encode($v){return json_encode($v);}
function jet_engine(){return $GLOBALS['jet'];}
$choice=static function($name,$id){return ['name'=>$name,'type'=>'select','object_type'=>'field','options_source'=>'query','query_id'=>$id];};
$GLOBALS['queries']=[['id'=>1,'args'=>['query_type'=>'terms']],['id'=>2,'args'=>'invalid']];
$fields=[$choice('valid',1),$choice('missing',9),$choice('invalid','01'),$choice('incomplete',2),
 $choice('duplicate',1),$choice('duplicate',1),
 ['name'=>'parent','type'=>'repeater','repeater-fields'=>[$choice('nested',1)]],
 ['name'=>'parent','type'=>'repeater','repeater-fields'=>[$choice('nested',1)]],
 $choice('malformed',[])];
$jet=new \stdClass;
foreach(['cpt','taxonomies','meta_boxes','options_pages','relations'] as $family)
 $jet->$family=(object)['data'=>new FixtureProvider($family==='cpt'?[['id'=>10,'meta_fields'=>$fields]]:[])];
$GLOBALS['jet']=$jet;
ob_start();require __DIR__.'/query-field-contract-census-runtime.php';$out=ob_get_clean();
if(!preg_match('/^CENSUS=(.+)$/m',$out,$m))throw new \RuntimeException('census output missing');
$r=json_decode($m[1],true,512,JSON_THROW_ON_ERROR);
$expected=['native_editor_option_candidate'=>1,'query_reference_unresolved'=>1,'query_reference_invalid'=>2,'query_contract_incomplete'=>1,'field_identity_ambiguous'=>4];
foreach($expected as $state=>$count)if(($r['states'][$state]??null)!==$count)throw new \RuntimeException('incorrect '.$state);
if(count($r['editor_reference_review'])!==8||$r['editor_candidate_distinct_queries']!==1||$r['authorizing']!==false||$r['query_execution_performed']!==false||$r['definitions_unchanged']!==true)throw new \RuntimeException('review evidence incorrect');
echo "QUERY_FIELD_CENSUS_HERMETIC_PASS\n";
}
