<?php
// Run actual native engine with isolated read-only WordPress fixtures.
if (!isset($argv[1])) {
    foreach (['success','sql-error','query-error'] as $case) {
        $p=proc_open([PHP_BINARY,__FILE__,$case],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
        if(!is_resource($p)||proc_close($p)!==0)exit(1);
    }
    exit(0);
}
define('ABSPATH',__DIR__);define('ICL_SITEPRESS_VERSION','fixture');define('ARRAY_A','ARRAY_A');
$GLOBALS['locale']='en';$GLOBALS['switches']=[];$GLOBALS['queries']=0;$GLOBALS['mode']=$argv[1];
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
function add_filter(...$args){}function add_action(...$args){}function absint($v){return abs((int)$v);}
function apply_filters($hook,$value,...$args){if($hook==='wpml_current_language')return $GLOBALS['locale'];if($hook==='wpml_default_language')return 'en';if($hook==='wpml_object_id')return $value===17?11:$value;return $value;}
function do_action($hook,...$args){if($hook==='wpml_switch_language'){$GLOBALS['locale']=$args[0];$GLOBALS['switches'][]=$args[0];}}
class WP_Query {public array $posts=[101,102,102];function __construct($args){$GLOBALS['queries']++;check($GLOBALS['locale']==='ar','query locale');check($args['post_status']==='publish'&&$args['suppress_filters']===false&&$args['fields']==='ids','canonical public query');if($GLOBALS['mode']==='query-error')throw new RuntimeException('fixture query error');}}
class wpdb {public $term_relationships='fixture_rel',$term_taxonomy='fixture_tax',$last_error='';function prepare($sql,...$ids){check(str_starts_with(trim($sql),'SELECT ')&&$ids===[101,102],'read-only distinct visible IDs');return $sql;}function get_results($sql,$format){check($GLOBALS['locale']==='ar'&&$format===ARRAY_A,'SQL locale');if($GLOBALS['mode']==='sql-error'){$this->last_error='fixture';return null;}return [['post_id'=>101,'term_id'=>17],['post_id'=>101,'term_id'=>11],['post_id'=>102,'term_id'=>11],['post_id'=>101,'term_id'=>18]];}}
$GLOBALS['wpdb']=new wpdb;
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-platform/modules/presentation/destination-demand-rank-engine.php';
$c='MAD4B_Destination_Demand_Rank_V1';
if($GLOBALS['mode']==='query-error'){try{$c::counts([17,18],'ar');throw new LogicException('exception missing');}catch(RuntimeException $e){check($e->getMessage()==='fixture query error','unexpected failure');}}
elseif($GLOBALS['mode']==='sql-error'){check($c::counts([17,18],'ar')===null,'SQL failure not admitted');}
else{check($c::counts([17,18],'ar')===[17=>2,18=>1],'distinct translated/original union');check($c::counts([18,17],'ar')===[17=>2,18=>1]&&$GLOBALS['queries']===1,'request-local reuse');}
check($GLOBALS['locale']==='en'&&$GLOBALS['switches']===['ar','en'],'WPML context restored');echo 'PASS native index '.$GLOBALS['mode'].PHP_EOL;
