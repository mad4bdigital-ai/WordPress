<?php
/** Hermetic regression for native package query argument resolution. */
namespace Jet_Engine\Query_Builder {
    class Manager {
        public static $instance;
        public $saved=[];
        public static function instance(){return self::$instance ??= new self();}
        public function get_query_by_id($id){return $this->saved[$id]??null;}
    }
}
namespace {
define('ABSPATH','/');
class WP_Post {public function __construct(public int $ID,public string $post_type,public string $post_status='publish'){}}
class WP_Term {public function __construct(public int $term_id,public string $taxonomy='package_levels'){}}
class WP_Error {}
$GLOBALS['hook']=null;
$GLOBALS['current']=null;
$GLOBALS['lang']='en';
$GLOBALS['posts']=[10=>new WP_Post(10,'tours-and-activities'),20=>new WP_Post(20,'tour-rates'),21=>new WP_Post(21,'tour-rates'),30=>new WP_Post(30,'post'),40=>new WP_Post(40,'tours-and-activities','draft')];
$GLOBALS['terms']=[1=>new WP_Term(1),2=>new WP_Term(2),3=>new WP_Term(3,'other'),11=>new WP_Term(11),12=>new WP_Term(12)];
$GLOBALS['meta']=[20=>['related_package_term_id'=>['1'],'related_tour_id'=>['10']],21=>['related_package_term_id'=>[],'related_tour_id'=>['10']]];
function add_action($name,$cb,$priority=10){if($name!=='jet-engine/query-builder/query/after-query-setup'||$priority!==30)throw new \RuntimeException('unexpected hook');$GLOBALS['hook']=$cb;}
function jet_engine(){return (object)['listings'=>(object)['data'=>new class {public function get_current_object(){return $GLOBALS['current'];}}]];}
function wp_get_object_terms($id,$tax,$args){return $id===10?[1,1,2]:[];}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??[];}
function get_post_type($id){return $GLOBALS['posts'][$id]->post_type??false;}
function get_post_status($id){return $GLOBALS['posts'][$id]->post_status??false;}
function get_term($id,$taxonomy){$t=$GLOBALS['terms'][$id]??null;return $t&&$t->taxonomy===$taxonomy?$t:null;}
function apply_filters($name,$v,...$args){
 if($name==='wpml_current_language')return $GLOBALS['lang'];
 if($name==='wpml_object_id')return $GLOBALS['lang']==='fr'?([1=>11,2=>12,11=>11,12=>12][$v]??null):($GLOBALS['lang']==='en'?$v:null);
 return $v;
}
class FixtureQuery {
 public $query_type='terms';
 public $query=['taxonomy'=>['package_levels']];
 public $dynamic_query=['include'=>'fixture'];
 public $final_query;
 public $parsed_macros=[];
 public function __construct(public $id,public $query_id,$context){$this->final_query=['taxonomy'=>['package_levels'],'include'=>'old','object_ids'=>[$context],'queried_object_id'=>$context];}
 public function apply_macros($macro){return $this->parsed_macros[$macro]=(string)($GLOBALS['current']->ID??0);}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/native-package-context-v1.php';
$tour='current_tour_related_package_level_terms';$rate='current_tour_rate_related_package_level_terms';
$n=0;
function check($condition,$name){global $n;if(!$condition)throw new \RuntimeException($name);$n++;}
function run($key,$id,$expected,$name,$context=null,$lang='en'){
 $GLOBALS['current']=$GLOBALS['posts'][$id]??null;$GLOBALS['lang']=$lang;$q=new FixtureQuery(99,$key,$context??$id);($GLOBALS['hook'])($q);
 check($q->final_query['include']===$expected&&!isset($q->final_query['object_ids'])&&count($q->parsed_macros)===1,$name);
}
run($tour,10,[1,2],'tour unique');
run($tour,10,[11,12],'tour terms resolved in local language',null,'fr');
run($tour,10,[0],'tour terms without translations fail closed',null,'ar');
run($tour,10,[1,2],'WPML unavailable retains native local terms',null,'');
run($rate,20,[1],'WPML unavailable retains native rate term',null,'');

run($rate,10,[0],'rate query on tour');
run($tour,20,[1],'rate in tour visibility');
run($rate,20,[1],'rate query');
run($rate,20,[11],'translated rate',null,'fr');
run($rate,20,[0],'missing term translation',null,'ar');
run($rate,21,[0],'missing meta');
run($rate,30,[0],'unrelated post');
run($rate,20,[0],'context mismatch',10);
run($rate,40,[0],'draft object');
foreach(['0','invalid','999','3'] as $bad){$GLOBALS['meta'][20]['related_package_term_id']=[$bad];run($rate,20,[0],'invalid term '.$bad);}
$GLOBALS['meta'][20]['related_package_term_id']=['1','1'];run($rate,20,[0],'duplicate meta');
$GLOBALS['meta'][20]['related_package_term_id']=['1'];
foreach([[],['30'],['40'],['10','10']] as $bad){$GLOBALS['meta'][20]['related_tour_id']=$bad;run($rate,20,[0],'invalid parent '.json_encode($bad));}
$GLOBALS['meta'][20]['related_tour_id']=['10'];
$GLOBALS['current']=$GLOBALS['posts'][20];$GLOBALS['lang']='en';
$saved=new FixtureQuery(99,$rate,20);\Jet_Engine\Query_Builder\Manager::instance()->saved[99]=$saved;
$q=new FixtureQuery(99,null,20);($GLOBALS['hook'])($q);check($q->final_query['include']===[1],'exact preview');
foreach(['query','dynamic_query'] as $prop){$q=new FixtureQuery(99,null,20);$q->{$prop}['changed']=true;$before=$q->final_query;($GLOBALS['hook'])($q);check($q->final_query===$before&&!$q->parsed_macros,'unsaved '.$prop);}
$q=new FixtureQuery(777,null,20);$before=$q->final_query;($GLOBALS['hook'])($q);check($q->final_query===$before,'unknown preview');
$q=new FixtureQuery(99,'unrelated',20);$before=$q->final_query;($GLOBALS['hook'])($q);check($q->final_query===$before,'unrelated semantic key');
$q=new FixtureQuery(99,$rate,20);$q->final_query['taxonomy']=['destinations'];$before=$q->final_query;($GLOBALS['hook'])($q);check($q->final_query===$before,'unrelated taxonomy');
$q=new FixtureQuery(99,$rate,20);$q->query_type='posts';$before=$q->final_query;($GLOBALS['hook'])($q);check($q->final_query===$before,'unrelated query type');
echo "PACKAGE_CONTEXT_PASS $n\n";
}
