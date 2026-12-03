<?php
define('ABSPATH',__DIR__.'/');
define('ICL_SITEPRESS_VERSION','fixture');
$GLOBALS['meta']=[];$GLOBALS['writes']=0;$GLOBALS['fail']=false;$GLOBALS['hooks']=[];
function is_admin(){return true;}
function add_action($h,$cb,$p=10){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function wp_slash($v){return $v;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{}
class WP_Term{public function __construct(public int $term_id,public int $term_taxonomy_id,public string $taxonomy){}}
function get_term($id,$tax){return $id===7&&$tax==='destinations'?new WP_Term(7,101,$tax):null;}
function get_term_by($field,$id,$tax){if($field!=='term_taxonomy_id')throw new RuntimeException('wrong lookup');return match($id){101=>new WP_Term(7,101,'destinations'),202=>new WP_Term(8,202,'destinations'),303=>new WP_Term(9,303,'other'),default=>false};}
function metadata_exists($mode,$id,$key){return array_key_exists($key,$GLOBALS['meta'][$mode][$id]??[]);}
function get_metadata($mode,$id,$key,$single){return $GLOBALS['meta'][$mode][$id][$key]??'';}
function update_metadata($mode,$id,$key,$value){++$GLOBALS['writes'];if($GLOBALS['fail'])return false;$GLOBALS['meta'][$mode][$id][$key]=$value;return true;}
function add_metadata($mode,$id,$key,$value,$unique){return update_metadata($mode,$id,$key,$value);}
function get_post_types($args,$output){return ['tours'=>(object)[],'attachment'=>(object)[]];}
function get_taxonomies($args,$output){return ['destinations'=>(object)[]];}
$wpdb=new class{public $prefix='wp_';function prepare($q,...$args){return [$q,$args];}function get_var($q){if($q[1]!==[101,'tax_destinations'])throw new RuntimeException('wrong source identity');return 42;}function get_col($q){if($q[1]!==[42,'tax_destinations'])throw new RuntimeException('wrong translation identity');return [101,202,303,404,202];}};
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/services/tripklik-mu-meta-admin-toolkit.php';
$check=static function($ok,$label){if(!$ok)throw new RuntimeException($label);};
$check(count($GLOBALS['hooks'])===2&&$GLOBALS['writes']===0,'bootstrap registration only');
$obj=$GLOBALS['hooks'][0][1][0];
$call=static function($method,...$args)use($obj){return (new ReflectionMethod($obj,$method))->invoke($obj,...$args);};
$check($call('get_wpml_translation_ids','term','destinations',7)===[7,8],'term taxonomy identity and deduplication');
$check($call('object_is_supported','post','tours')&&!$call('object_is_supported','post','attachment')&&!$call('object_is_supported','post','hidden'),'scope parity');
$check($call('object_is_supported','term','destinations')&&!$call('object_is_supported','term','other'),'taxonomy scope');
$value=['ids'=>[2,3],'text'=>'quoted'];
$check($call('persist_meta_value','post',1,'field',$value)==='verified','verified array write');
$check($call('persist_meta_value','post',1,'field',$value)==='unchanged'&&$GLOBALS['writes']===1,'unchanged no write');
$check($call('persist_meta_value','post',1,'field','new',true)==='skipped'&&$GLOBALS['writes']===1,'missing only preserves');
$GLOBALS['fail']=true;
$check($call('persist_meta_value','term',8,'field','x')==='failed','failed write not success');
$GLOBALS['fail']=false;
$check($call('persist_meta_value','term',8,'field','',true)==='verified'&&metadata_exists('term',8,'field'),'empty existing value distinct from missing');
echo "PASS meta-admin-toolkit\n";
