<?php
/** Hermetic contract for native TRID season-pair registration and plans. No database writes. */
define('ABSPATH', __DIR__);
define('ARRAY_A','ARRAY_A');
$GLOBALS['registered']=true;
function apply_filters($tag,$value){return $value;}
function sanitize_key($s){return $s;}
function post_type_exists($p){return in_array($p,['tour-rates','tours-and-activities'],true);}
function taxonomy_exists($t){return in_array($t,['season','tour-types'],true);}
function is_object_in_taxonomy($p,$t){return ($p==='tour-rates'&&$t==='season'&&$GLOBALS['registered'])||($p==='tours-and-activities'&&$t==='tour-types');}
function get_post($id){return (object)['post_type'=>'tour-rates','post_status'=>'publish'];}
function check($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
class SeasonFixtureDB {
 public $prefix='wp_',$term_relationships='wp_term_relationships',$term_taxonomy='wp_term_taxonomy';
 public $rows=[],$matches=[];
 public function prepare($sql,...$params){return [$sql,$params];}
 public function get_var($query){return 'fr';}
 public function get_results($query,$mode){return $this->rows;}
 public function get_col($query){return $this->matches[$query[1][2]]??[];}
}
$GLOBALS['wpdb']=new SeasonFixtureDB;
require_once __DIR__.'/../includes/class-mad4b-wpml-term-parity-v1.php';
$c=MAD4B_WPML_Term_Parity_V1::class;
check(in_array(['tour-rates','season'],$c::pairs(),true),'registered season pair');
check(in_array(['tours-and-activities','tour-types'],$c::pairs(),true),'existing pair preserved');
$GLOBALS['registered']=false;
check(!in_array(['tour-rates','season'],$c::pairs(),true),'unregistered relation fails closed');
$GLOBALS['registered']=true;
$db=$GLOBALS['wpdb'];
$db->rows=[['tt'=>101,'trid'=>7,'term_language'=>'en','ordering'=>0],['tt'=>102,'trid'=>7,'term_language'=>'fr','ordering'=>0],['tt'=>103,'trid'=>8,'term_language'=>'fr','ordering'=>0]];
$db->matches=[7=>[102]];
$r=$c::plan(100,'season');
check($r['state']==='REPAIR_REQUIRED'&&$r['after']===[102,103]&&$r['duplicates_removed']===1,'deduplicate only same TRID and retain other season');
$db->matches=[7=>[102,104]];
$r=$c::plan(100,'season');
check($r['state']==='HOLD_UNRESOLVED','ambiguous translation remains unresolved');
$db->rows=[['tt'=>102,'trid'=>7,'term_language'=>'fr','ordering'=>0]];
$r=$c::plan(100,'season');
check($r['state']==='PASS'&&$r['before']===$r['after'],'idempotent existing relation');
