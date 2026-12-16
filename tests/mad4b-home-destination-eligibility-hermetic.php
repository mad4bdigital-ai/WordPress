<?php
/** Hermetic regression for canonical homepage eligibility; no real WP data. */
declare(strict_types=1);
define('ABSPATH', '/');
$GLOBALS['terms']=[];$GLOBALS['meta']=[];$GLOBALS['hooks']=[];$GLOBALS['rows']=[];$GLOBALS['lang']='fr';
class WP_Term {
 public string $taxonomy='destinations';
 public function __construct(public int $term_id,public int $term_taxonomy_id,public int $parent) {}
 public static function get_instance($id,$tax){return $GLOBALS['terms'][$id]??false;}
}
function get_term_meta($id,$key,$single=false){$v=$GLOBALS['meta'][$id][$key]??[];return $single?($v[0]??''):$v;}
function is_wp_error($v){return false;}
function apply_filters($name,$default){return $name==='wpml_default_language'?'de':$default;}
function add_action($name,$fn,$priority=10,$count=1){$GLOBALS['hooks'][$name][$priority]=$fn;}
function add_filter($name,$fn,$priority=10,$count=1){add_action($name,$fn,$priority,$count);}
function wp_get_upload_dir(){return ['basedir'=>$GLOBALS['upload'],'baseurl'=>'https://test.example/uploads'];}
function wp_parse_url($v){return parse_url($v);}
function wp_check_filetype($p){return ['type'=>str_ends_with($p,'.jpg')?'image/jpeg':'text/plain'];}
function wp_attachment_is_image($i){return $i===99;}
function get_attached_file($i){return $i===99?$GLOBALS['upload'].'/café.jpg':false;}
function wp_parse_id_list($ids){return array_map('intval',(array)$ids);}
function get_ancestors($id,$tax,$type){$seen=[];$out=[];while(isset($GLOBALS['terms'][$id])&&$GLOBALS['terms'][$id]->parent){if(isset($seen[$id]))break;$seen[$id]=true;$id=$GLOBALS['terms'][$id]->parent;$out[]=$id;}return $out;}
function get_term_children($id,$tax){return array_values(array_filter(array_keys($GLOBALS['terms']),fn($i)=>$i!==$id&&in_array($id,get_ancestors($i,$tax,'taxonomy'),true)));}
function get_terms($args){return $GLOBALS['country_ids']??[];}
function is_tax($tax){return $tax==='destinations'&&!empty($GLOBALS['current']);}
function get_queried_object(){return $GLOBALS['current']??null;}
function get_taxonomy($name){return in_array($name,['destinations','stars','board-type','property-types','amenities','unit-type'],true)?(object)['object_type'=>['properties']]:false;}
function taxonomy_exists($name){return $name==='tour-types';}
class WP_Post {public function __construct(public int $ID,public string $post_type){}}
function wp_get_object_terms($id,$tax){return $GLOBALS['tour_terms'][$id]??[];}
function is_singular($pt){return ($GLOBALS['singular']??'')===$pt;}
function jet_engine(){return (object)['listings'=>(object)['data'=>new class {public function get_current_object(){return $GLOBALS['nested_context']??null;}}]];}
define('ARRAY_A','ARRAY_A');
class FakeDB {
 public string $prefix='wp_';public string $term_taxonomy='wp_term_taxonomy';
 function prepare($sql,...$args){return [$sql,$args];}
 function get_results($query,$mode){[$sql,$a]=$query;
  if(str_contains($sql,'JOIN'))return array_values(array_map(fn($r)=>['term_id'=>$r['term_id'],'parent'=>$GLOBALS['terms'][$r['term_id']]->parent],array_filter($GLOBALS['rows'],fn($r)=>$r['trid']===$a[0]&&$r['language_code']===$a[1])));
  if(str_contains($sql,' IN '))return array_values(array_filter($GLOBALS['rows'],fn($r)=>in_array((int)$r['element_id'],$a,true)));
  return array_values(array_filter($GLOBALS['rows'],fn($r)=>(int)$r['element_id']===$a[0]));
 }
}
$GLOBALS['wpdb']=new FakeDB();
class WP_Term_Query {
 public array $terms=[];public array $query_vars=[];
 function __construct($args=[]){$this->query_vars=$args;$this->terms=array_values($GLOBALS['probe']??[]);}
}
function term($id,$parent,$role,$status,$trid,$lang){$t=new WP_Term($id,$id+100,$parent);$GLOBALS['terms'][$id]=$t;$GLOBALS['meta'][$id]=['destination_type'=>[$role],'destination_public_status'=>$status,'is_featured'=>['true']];$GLOBALS['rows'][]=['element_id'=>(string)($id+100),'term_id'=>(string)$id,'trid'=>$trid,'language_code'=>$lang];return $t;}
$passed=0;
function check($ok,$label){if(!$ok)throw new RuntimeException($label);$GLOBALS['passed']++;}
$root=term(1,0,'continent',['1'],'1','de');term(2,1,'country',['1'],'2','de');term(3,2,'city',['1'],'3','de');term(4,3,'place_attraction',['1'],'4','de');
term(11,0,'continent',['1'],'1','fr');term(12,11,'country',['1'],'2','fr');term(13,12,'city',[],'3','fr');$a=term(14,13,'place_attraction',['1'],'4','fr');$b=term(15,13,'place_attraction',['0'],'5','fr');
term(21,0,'country',['1'],'21','de');term(22,21,'zone_area',['1'],'22','de');term(23,0,'city',['1'],'23','de');term(24,25,'city',['1'],'24','de');term(25,24,'city',['1'],'25','de');
$legacy_first=($argv[1]??'')==='legacy-first';
if($legacy_first)require dirname(__DIR__).'/wp-content/mu-plugins/mad4b-homepage-featured-policy.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-top-cities-eligibility.php';
$owner=(new ReflectionFunction('mad4b_homepage_featured_terms_args'))->getFileName();
check(str_ends_with($owner,$legacy_first?'/mu-plugins/mad4b-homepage-featured-policy.php':'/modules/presentation/company-top-cities-eligibility.php'),'featured query helper owner');
$initial=['number'=>7,'offset'=>2,'meta_query'=>[['key'=>'custom','value'=>'preserve']]];
$featured=mad4b_homepage_featured_terms_args($initial,['state_governorate','city']);
check($featured['taxonomy']===['destinations']&&$featured['number']===7&&$featured['offset']===2,'featured query scope and pagination preserved');
check($featured['meta_query'][0]===$initial['meta_query'][0]&&$featured['meta_query']['relation']==='AND','existing meta condition retained');
check($featured['meta_query'][1]===['key'=>'destination_type','value'=>['state_governorate','city'],'compare'=>'IN'],'semantic destination types preserved');
check($featured['meta_query'][2]===['key'=>'destination_public_status','value'=>'1','compare'=>'=']&&$featured['meta_query'][3]===['key'=>'is_featured','value'=>['true','1'],'compare'=>'IN'],'visibility and feature predicates preserved');
$all=mad4b_homepage_featured_terms_args([]);check(count($all['meta_query'])===3&&$all['meta_query'][0]['key']==='destination_public_status','optional type scope unchanged');
check($initial['meta_query']===[['key'=>'custom','value'=>'preserve']],'input unmodified');

check(mad4b_homepage_destination_is_eligible(4),'continent-root chain');
check(mad4b_homepage_destination_is_eligible(14),'missing local parent inherits dynamic German default');
$GLOBALS['meta'][13]['destination_public_status']=['0'];check(!mad4b_homepage_destination_is_eligible(14),'explicit disable wins');$GLOBALS['meta'][13]['destination_public_status']=[];
$GLOBALS['terms'][13]->parent=11;check(!mad4b_homepage_destination_is_eligible(14),'wrong parent identity rejected');$GLOBALS['terms'][13]->parent=12;
check(mad4b_homepage_destination_is_eligible(22),'legacy country root');check(!mad4b_homepage_destination_is_eligible(23),'missing country');check(!mad4b_homepage_destination_is_eligible(24),'cycle');check(!mad4b_homepage_destination_is_eligible(15),'disabled leaf');
$upload=sys_get_temp_dir().'/mad4b-home-test-'.bin2hex(random_bytes(6));mkdir($upload);$GLOBALS['upload']=$upload;file_put_contents($upload.'/café.jpg','fixture');
try{
 $GLOBALS['meta'][14]['featured_image']=['https://test.example/uploads/café.jpg'];check(mad4b_home_term_has_local_image(14),'Unicode URL');
 $GLOBALS['meta'][14]['featured_image']=['https://test.example/uploads/caf%C3%A9.jpg'];check(mad4b_home_term_has_local_image(14),'encoded URL');
 $GLOBALS['meta'][14]['featured_image']=['99'];check(mad4b_home_term_has_local_image(14),'attachment ID');
 $GLOBALS['meta'][14]['featured_image']=['https://external.example/uploads/café.jpg'];check(!mad4b_home_term_has_local_image(14),'external URL rejected');
 $GLOBALS['meta'][14]['featured_image']=['https://test.example/uploads/missing.jpg'];check(!mad4b_home_term_has_local_image(14),'missing file rejected');
 $GLOBALS['meta'][14]['featured_image']=['99'];$GLOBALS['meta'][15]['featured_image']=['99'];
 $scope=$GLOBALS['hooks']['jet-engine/query-builder/query/after-query-setup'][1001];$pre=$GLOBALS['hooks']['pre_get_terms'][31];
 $q=(object)['query_id'=>'mad4b-home-attractions-static','query_type'=>'terms','final_query'=>['taxonomy'=>['destinations']]];$scope($q);
 check($q->final_query['_mad4b_home_featured_role']==='place_attraction','semantic opt-in');
 $other=(object)['query_id'=>'archive','query_type'=>'terms','final_query'=>['taxonomy'=>['destinations']]];$scope($other);check(!isset($other->final_query['_mad4b_home_featured_role']),'archive untouched');
 $GLOBALS['probe']=[$a,$b];$query=new WP_Term_Query($q->final_query);$pre($query);check($query->query_vars['include']===[14],'eligible IDs before pagination');
 $query=new WP_Term_Query(array_merge($q->final_query,['include'=>[15]]));$pre($query);check($query->query_vars['include']===[0],'empty intersection stays empty');

 term(30,0,'continent',['1'],'30','de');term(31,30,'country',['1'],'31','de');term(32,30,'country',['0'],'32','de');
 term(33,2,'state_governorate',['1'],'33','de');term(34,33,'city',['1'],'34','de');term(35,34,'zone_area',['1'],'35','de');term(36,34,'zone_area',['1'],'36','de');term(37,35,'place_attraction',['1'],'37','de');term(38,36,'place_attraction',['1'],'38','de');term(39,34,'zone_area',['0'],'39','de');
 foreach([2,21,31,32,35,36,37,38,39] as $id)$GLOBALS['meta'][$id]['featured_image']=['99'];
 $GLOBALS['country_ids']=[2,21,31,32];
 check(mad4b_destination_related_scope($GLOBALS['terms'][37],'same_city:zone_area')===[36],'exclude current zone and disabled sibling');
 check(mad4b_destination_related_scope($GLOBALS['terms'][35],'same_governorate:place_attraction')===[38],'exclude descendants from regional section');
 check(mad4b_destination_related_scope($GLOBALS['terms'][2],'descendants:place_attraction')===[37,38],'country descendants remain scoped');
 check(mad4b_destination_related_scope($GLOBALS['terms'][2],'other_countries:country')===[21,31],'cross-continent and legacy roots, no disabled country');
 check(mad4b_destination_related_scope($GLOBALS['terms'][21],'other_countries:country')===[2,31],'legacy country current context');
 check(mad4b_destination_related_scope($GLOBALS['terms'][22],'same_city:zone_area')===[],'missing city returns no results');
 check(mad4b_destination_related_scope(null,'descendants:city')===[],'missing archive context');
 $related=$GLOBALS['hooks']['jet-engine/query-builder/query/after-query-setup'][1002];
 $GLOBALS['current']=$GLOBALS['terms'][37];$query=(object)['query_id'=>'mad4b-destination-related-same_city--zone_area','query_type'=>'terms','final_query'=>['taxonomy'=>['destinations']]];$related($query);
 check($query->final_query['include']===[36],'semantic related scope applied before pagination');
 $query->final_query=['taxonomy'=>['destinations'],'include'=>[39]];$related($query);check($query->final_query['include']===[0],'empty constrained relation never broadens');
 $GLOBALS['current']=null;$query->final_query=['taxonomy'=>['destinations']];$related($query);check($query->final_query['include']===[0],'missing queried object fails closed');
}finally{unlink($upload.'/café.jpg');rmdir($upload);}

$star=new WP_Term(99,199,0);$star->taxonomy='stars';
$unknown=new WP_Term(100,200,0);$unknown->taxonomy='other-tax';
$args=['post_type'=>['properties'],'tax_query_relation'=>'or','tax_query'=>[
 ['_id'=>1,'taxonomy'=>'destinations','terms'=>'2','operator'=>'IN','exclude_children'=>true],
 ['_id'=>2,'taxonomy'=>'stars','terms'=>'2','operator'=>'IN'],
 ['_id'=>3,'taxonomy'=>'board-type','terms'=>'2','operator'=>'IN'],
 ['_id'=>4,'taxonomy'=>'property-types','terms'=>'2','operator'=>'IN'],
 ['_id'=>5,'taxonomy'=>'amenities','terms'=>[91],'operator'=>'IN'],
 ['_id'=>6,'taxonomy'=>'destinations','terms'=>[34],'operator'=>'IN'],
 ],'meta_query'=>[['key'=>'prop_puplic','value'=>'true','compare'=>'=']]];
$dyn=['tax_query'=>[]];foreach([1,2,3,4] as $i)$dyn['tax_query'][$i]=['terms'=>'%queried_term%{"context":"default_object"}'];
$r=mad4b_property_archive_scope_args($args,$dyn,$GLOBALS['terms'][2]);
check(count($r['tax_query'])===3,'remove four ambiguous context clauses and keep two facets');
check($r['tax_query'][0]===$args['tax_query'][4],'preserve amenity facet');
check($r['tax_query'][1]['include_children']===true,'destination facet inherits');
check($r['tax_query'][2]===['taxonomy'=>'destinations','field'=>'term_id','terms'=>[2],'operator'=>'IN','custom'=>true,'include_children'=>true],'typed mandatory geographic constraint');
check($r['tax_query_relation']==='or'&&$r['meta_query']===$args['meta_query'],'retain facet group and public visibility');
$r=mad4b_property_archive_scope_args($args,$dyn,$star);
check($r['tax_query'][2]['taxonomy']==='stars'&&$r['tax_query'][2]['terms']===[99]&&$r['tax_query'][2]['custom']===true,'typed stars context');
$r=mad4b_property_archive_scope_args($args,$dyn,$unknown);check($r['post__in']===[0],'unbound taxonomy cannot widen');
$r=mad4b_property_archive_scope_args($args,$dyn,null);check($r['post__in']===[0],'unresolved macro cannot widen');
$empty=$args;for($i=0;$i<4;$i++)$empty['tax_query'][$i]['terms']='';
$r=mad4b_property_archive_scope_args($empty,$dyn,null);check(!isset($r['post__in'])&&count($r['tax_query'])===2,'ordinary properties archive retains facets');
$r=mad4b_property_archive_scope_args($args,$dyn,$GLOBALS['terms'][32]);check($r['post__in']===[0],'disabled country excluded');
$hook=$GLOBALS['hooks']['jet-engine/query-builder/query/after-query-setup'][1003];
$q=(object)['query_id'=>'other','query_type'=>'posts','final_query'=>$args,'dynamic_query'=>$dyn];$hook($q);check($q->final_query===$args,'unrelated query unchanged');
$GLOBALS['current']=$star;$q->query_id='property_query_archive';$hook($q);check($q->final_query['tax_query'][2]['terms']===[99],'hook uses typed archive term');$GLOBALS['current']=null;

// Independently model the classification family; no WordPress data is mutated.
class TourTypeDB {
 public string $prefix='wp_';public string $terms='wp_terms';public string $term_taxonomy='wp_term_taxonomy';
 public array $anchors=[['term_id'=>'410','term_taxonomy_id'=>'510']];
 public array $groups=[['trid'=>'77']];
 public array $family=[['term_id'=>'410','term_taxonomy_id'=>'510','language_code'=>'de'],['term_id'=>'420','term_taxonomy_id'=>'520','language_code'=>'fr']];
 function prepare($sql,...$args){return [$sql,$args];}
 function get_results($query,$mode){[$sql,$args]=$query;
  if(str_contains($sql,'t.slug=%s'))return $args[0]==='combined-tours'?$this->anchors:[];
  if(str_contains($sql,'SELECT trid FROM'))return $this->groups;
  if(str_contains($sql,'w.trid=%d'))return $this->family;
  throw new RuntimeException('unrecognized classification query');
 }
}
$GLOBALS['wpdb']=new TourTypeDB();
$db=$GLOBALS['wpdb'];
check(mad4b_tour_type_family_ids('combined-tours')===[410,420],'classification resolved through non-English default');
$db->family[]=['term_id'=>'430','term_taxonomy_id'=>'530','language_code'=>'nl'];
check(mad4b_tour_type_family_ids('combined-tours')===[410,420,430],'future language automatically discovered');
check(mad4b_tour_type_family_ids('missing')===[],'missing classification returns no family');
$db->family[]=['term_id'=>'440','term_taxonomy_id'=>'540','language_code'=>'nl'];
check(mad4b_tour_type_family_ids('combined-tours')===[],'ambiguous language rejected');array_pop($db->family);
$default=array_shift($db->family);check(mad4b_tour_type_family_ids('combined-tours')===[],'missing default rejected');array_unshift($db->family,$default);
$db->anchors[]=['term_id'=>'900','term_taxonomy_id'=>'901'];check(mad4b_tour_type_family_ids('combined-tours')===[],'duplicate semantic anchor rejected');array_pop($db->anchors);
$base=['_id'=>515,'taxonomy'=>'tour-types','operator'=>'IN','terms'=>'0'];
$facet=['_id'=>516,'taxonomy'=>'destinations','operator'=>'IN','terms'=>[9]];
$final=['post_type'=>['tours-and-activities'],'tax_query'=>[$base,$facet],'meta_query'=>[['key'=>'tour_public_status','value'=>'1']]];
$q=(object)['query_id'=>'mad4b-home-featured-combined-tours','query_type'=>'posts','query'=>['tax_query'=>[$base]],'final_query'=>$final];
$hook=$GLOBALS['hooks']['jet-engine/query-builder/query/after-query-setup'][1004];$hook($q);
check($q->final_query['tax_query'][0]===$facet,'retain independent destination filter');
check($q->final_query['tax_query'][1]['terms']===[410,420,430]&&$q->final_query['tax_query'][1]['custom']===true&&!$q->final_query['tax_query'][1]['include_children'],'classification mandatory and dynamically expanded');
check($q->final_query['meta_query']===$final['meta_query'],'visibility policy unchanged');
$db->groups=[];$q->final_query=$final;$hook($q);check($q->final_query['post__in']===[0],'missing WPML family fails closed');
$q->query_id='unrelated';$q->final_query=$final;$hook($q);check($q->final_query===$final,'unrelated query unaffected');

$GLOBALS['wpdb']=new FakeDB();
$tour=new WP_Post(501,'tours-and-activities');
$other=new WP_Post(502,'properties');
$GLOBALS['tour_terms']=[501=>[$GLOBALS['terms'][37],$GLOBALS['terms'][35],$GLOBALS['terms'][39]],502=>[$GLOBALS['terms'][38]]];
check(mad4b_tour_destination_scope($tour,'country')===[2],'derive country once from attached descendants');
check(mad4b_tour_destination_scope($tour,'state_governorate')===[33],'derive governorate');
check(mad4b_tour_destination_scope($tour,'city')===[34],'derive city');
check(mad4b_tour_destination_scope($tour,'zone_area')===[35],'exclude inactive zone and deduplicate ancestor');
check(mad4b_tour_destination_scope($tour,'place_attraction')===[37],'never infer sibling attractions');
check(mad4b_tour_destination_scope($other,'place_attraction')===[],'reject property context');
check(mad4b_tour_destination_scope($GLOBALS['terms'][35],'place_attraction')===[],'reject term context');
check(mad4b_tour_destination_scope($tour,'unknown')===[],'reject unsupported role');
$r=mad4b_tour_destination_query_args(['object_ids'=>[501],'include'=>[35,36],'taxonomy'=>['destinations']],$tour,'zone_area');
check($r['include']===[35]&&!isset($r['object_ids']),'intersect existing include and permit ancestors');
$r=mad4b_tour_destination_query_args(['object_ids'=>[501],'include'=>[36]],$tour,'zone_area');
check($r['include']===[0],'empty intersection never broadens');
$hook=$GLOBALS['hooks']['jet-engine/query-builder/query/after-query-setup'][1005];
$GLOBALS['nested_context']=$tour;$q=(object)['query_id'=>'single_tour_city','query_type'=>'terms','final_query'=>['taxonomy'=>['destinations'],'object_ids'=>['999']]];$hook($q);
check($q->final_query['include']===[34]&&!isset($q->final_query['object_ids']),'typed nested context overrides stale numeric macro');
$GLOBALS['nested_context']=$other;$q->final_query=['taxonomy'=>['destinations']];$hook($q);check($q->final_query['include']===[0],'non-tour nested context never broadens');
$GLOBALS['nested_context']=null;$GLOBALS['singular']='tours-and-activities';$GLOBALS['current']=$tour;$q->final_query=['taxonomy'=>['destinations']];$hook($q);check($q->final_query['include']===[34],'singular tour fallback');
$GLOBALS['singular']='';$GLOBALS['current']=null;$q->query_id='unrelated';$q->final_query=['taxonomy'=>['destinations']];$hook($q);check($q->final_query===['taxonomy'=>['destinations']],'unrelated terms query untouched');
$group=['relation'=>'OR',['key'=>'one'],['key'=>'two']];
$merged=mad4b_homepage_featured_terms_args(['meta_query'=>$group]);
check($merged['meta_query'][0]===$group&&$merged['meta_query']['relation']==='AND','inherit disjunctive controls as a group');
foreach([['include'=>'0'],['include'=>0],['exclude'=>[34]],['include'=>[34],'exclude'=>[34]]] as $args){
 check(mad4b_tour_destination_query_args($args,$tour,'city')['include']===[0],'preserve empty scope and exclusion');
}
$filter=$GLOBALS['hooks']['jet-engine/query-builder/query/items'][40];
check($filter(['probe'],(object)['id'=>288,'query_id'=>'unrelated','query_type'=>'terms'])===['probe'],'local id collision');
check($filter(['probe'],(object)['id'=>386,'query_id'=>'state_governorate','query_type'=>'terms'])===[],'governorate semantic binding');
echo json_encode(['passed'=>$passed,'failed'=>0]).PHP_EOL;
