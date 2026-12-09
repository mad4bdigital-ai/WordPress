<?php
/* Read-only WP/WPML SQL-model test. No real connection or live site. */
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
$GLOBALS['registered_tax']=['tour-types'=>true,'tour-types_jet'=>true];
function taxonomy_exists($tax){return $GLOBALS['registered_tax'][$tax]??false;}
class FakeTermDB {
 public $terms='wp_terms'; public $term_taxonomy='wp_term_taxonomy'; public $prefix='wp_';
 public $calls=[];public $rows=[];
 public function __construct(){
  $this->rows=[
   ['term_id'=>'2893','slug'=>'combined-tours','taxonomy'=>'tour-types','term_taxonomy_id'=>'2902','language_code'=>'en','element_type'=>'tax_tour-types'],
   ['term_id'=>'625','slug'=>'combined-tours','taxonomy'=>'tour-types_jet','term_taxonomy_id'=>'625','language_code'=>'en','element_type'=>'tax_tour-types_jet'],
  ];
 }
 public function prepare($sql,...$args){return json_encode(['query'=>$sql,'args'=>$args]);}
 public function get_results($sql,$type) {
  if ($type!==ARRAY_A)throw new RuntimeException('wrong row mode');
  $parsed=json_decode($sql,true);
  if(!is_array($parsed)||!isset($parsed['query'],$parsed['args']))throw new RuntimeException('not prepared');
  $query=$parsed['query'];$args=$parsed['args'];
  if(!str_contains($query,'tt.term_taxonomy_id')||!str_contains($query,'tr.element_id=tt.term_taxonomy_id')||!str_contains($query,'tr.element_type=%s'))throw new RuntimeException('wrong WPML join');
  if(!str_contains($query,'LIMIT 2'))throw new RuntimeException('no ambiguity fence');
  $this->calls[]=['query'=>$query,'args'=>$args];
  if(str_contains($query,'WHERE t.term_id=%d')) {
   [$type,$id,$taxonomy]=$args;
   $rows=array_filter($this->rows,fn($r)=>$r['element_type']===$type && (int)$r['term_id']===(int)$id && $r['taxonomy']===$taxonomy);
  }elseif(str_contains($query,'AND BINARY t.slug=BINARY %s')){
   [$type,$taxonomy,$slug,$lang]=$args;
   $rows=array_filter($this->rows,fn($r)=>$r['element_type']===$type && $r['taxonomy']===$taxonomy && $r['slug']===$slug && $r['language_code']===$lang);
  }else throw new RuntimeException('unknown SQL lookup');
  return array_slice(array_values(array_map(function($r){$x=$r;unset($x['element_type']);return $x;},$rows)),0,2);
 }
}
$wpdb=new FakeTermDB();
require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jet-query-native-term-resolver.php';
$class='MAD4B_SCP_Jet_Query_Native_Term_Resolver';
$count=0;
function check($yes,$desc){global $count;if(!$yes)throw new RuntimeException('ASSERTION_FAILED:'.$desc);++$count;echo 'PASS '.$desc.PHP_EOL;}
$a=$class::resolve(2893,'tour-types');
check(is_array($a)&&$a===['id'=>2893,'taxonomy'=>'tour-types','slug'=>'combined-tours','language_code'=>'en'],'ARE native term with distinct term_taxonomy_id');
check(count($wpdb->calls)===2,'Identity and unique semantic key are both proven');
$are=$wpdb->rows[0];
$wpdb->rows[0]=['term_id'=>'3312','slug'=>'combined-tours','taxonomy'=>'tour-types','term_taxonomy_id'=>'3312','language_code'=>'en','element_type'=>'tax_tour-types'];
check($class::resolve(3312,'tour-types')['id']===3312,'ETG native term lookup in its separate site database');
$wpdb->rows[0]=$are;
check($class::resolve(625,'tour-types')===null,'Never copy source number into different taxonomy');
check($class::resolve(625,'tour-types_jet')['taxonomy']==='tour-types_jet','Alias taxonomy remains distinct');
check($class::resolve(0,'tour-types')===null,'Zero term ID not a valid identity');
check($class::resolve(-1,'tour-types')===null,'Negative term ID rejected');
check($class::resolve('2893','tour-types')===null,'Strict integer term ID');
check($class::resolve(2893,'tour-types;DROP TABLE')===null,'Invalid taxonomy name rejected');
$GLOBALS['registered_tax']['tour-types']=false;
$prior=count($wpdb->calls);
check($class::resolve(2893,'tour-types')===null,'Unregistered taxonomy rejected');
check(count($wpdb->calls)===$prior,'Unregistered taxonomy causes no SQL read');
$GLOBALS['registered_tax']['tour-types']=true;
$wpdb->rows[0]['language_code']=null;
check($class::resolve(2893,'tour-types')===null,'Missing WPML language rejected');
$wpdb->rows[0]['language_code']='en';
$wpdb->rows[]=$wpdb->rows[0];
check($class::resolve(2893,'tour-types')===null,'Duplicate WPML translation rows rejected');
array_pop($wpdb->rows);
$wpdb->rows[]=['term_id'=>'9998','slug'=>'combined-tours','taxonomy'=>'tour-types','term_taxonomy_id'=>'9999','language_code'=>'en','element_type'=>'tax_tour-types'];
check($class::resolve(2893,'tour-types')===null,'Ambiguous same-taxonomy slug and language rejected');
array_pop($wpdb->rows);
$wpdb->rows[0]['element_type']='tax_other';
check($class::resolve(2893,'tour-types')===null,'Incorrect WPML element_type rejected');
$wpdb->rows[0]['element_type']='tax_tour-types';
$wpdb->rows[0]['language_code']='fr';
check($class::resolve(2893,'tour-types')['language_code']==='fr','Actual language drift returned for executor to compare');
$wpdb->rows[0]['language_code']='en';
$wpdb->prefix='wp_;unsafe';
check($class::resolve(2893,'tour-types')===null,'Invalid table prefix rejected');
$wpdb->prefix='wp_';
$wpdb->term_taxonomy='wp_term_taxonomy;DROP';
check($class::resolve(2893,'tour-types')===null,'Invalid table name rejected');
$wpdb->term_taxonomy='wp_term_taxonomy';
check($class::resolve(2893,'tour-types')!==null,'Restored native lookup succeeds');
check($class::find('tour-types','combined-tours','en')['id']===2893,'Lookup local term by taxonomy slug and language');
check($class::find('tour-types_jet','combined-tours','en')['id']===625,'Lookup does not confuse native taxonomy alias');
check($class::find('tour-types','combined-tours','fr')===null,'Language mismatch yields no local candidate');
check($class::find('tour-types','bad-slug','en')===null,'Wrong slug yields no candidate');
check($class::find('tour-types','combined-tours','xx-en')===null,'Invalid language format denied');
$wpdb->rows[]=['term_id'=>'9998','slug'=>'combined-tours','taxonomy'=>'tour-types','term_taxonomy_id'=>'9999','language_code'=>'en','element_type'=>'tax_tour-types'];
check($class::find('tour-types','combined-tours','en')===null,'Duplicate taxonomy slug and language denied at lookup');
array_pop($wpdb->rows);
check($class::find('tour-types','combined-tours','en')['id']===2893,'Lookup recovers after duplicate removed');
echo "TOTAL=$count PASS HERMETIC_WPML_SQL_MODEL_NO_SITE_WRITE\n";
