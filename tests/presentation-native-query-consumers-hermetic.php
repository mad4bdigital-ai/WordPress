<?php
namespace Jet_Engine\Query_Builder {
 class Manager {
  public static $instance;
  public static function instance(){return self::$instance;}
 }
}
namespace Jet_Engine\Query_Builder\Queries {
 class SQL_Query {
  public int $id=17;
  public $cast='WP_Post';
  public array $sql_query_strings=['items'=>['error'=>'']];
  public function get_allowed_cast_object(){return $this->cast;}
 }
}
namespace Jet_Engine\Modules\Custom_Content_Types {
 class Module {
  public static $instance;
  public static function instance(){return self::$instance;}
 }
}
namespace Jet_Engine\Modules\Custom_Content_Types\Query_Builder {
 class CCT_Query {
  public int $id=17;
  public $content_type;
 }
}
namespace {
 define('ABSPATH',__DIR__);
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-presentation-adapters.php';
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-query-consumers.php';
 function is_admin(){return $GLOBALS['admin_context']??false;}
 function is_preview(){return false;}
 function is_feed(){return false;}
 function is_user_logged_in(){return $GLOBALS['logged_in']??false;}
 function add_action($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook]=$cb;}
 function add_filter($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook]=$cb;}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
 class WP_Post {function __construct(public int $ID,public string $post_status='publish',public string $post_type='post',public string $post_password=''){}}
 class WP_Term {function __construct(public int $term_id,public string $taxonomy){}}
 class WP_User {function __construct(public int $ID){}}
 function is_post_type_viewable($type){return in_array($type,['post','product'],true);}
 function get_post($id){return $GLOBALS['public_posts'][$id]??null;}
 function get_term($id,$taxonomy){return $GLOBALS['public_terms'][$taxonomy][$id]??null;}
 class WC_Product {
  public function __construct(private int $id,private string $status='publish'){}
  public function get_id(){return $this->id;}
  public function get_status(){return $this->status;}
 }
 class CCT_Factory {
  public function __construct(private array $args){}
  public function get_arg($key){return $this->args[$key]??false;}
 }
 class CCT_Manager {
  public function __construct(public array $types){}
  public function get_content_types($slug){return $this->types[$slug]??false;}
 }
 function is_taxonomy_viewable($taxonomy){return $taxonomy==='destinations';}
 function apply_filters($hook,$value,...$args){return $GLOBALS['identity_adapter']??$value;}
 class Query {public function __construct(public int $id){}}
 class Renderer {
  public array $query_vars;
  public function __construct(public int $listing_query_id){$this->query_vars=['request'=>['query_id'=>$listing_query_id]];}
 }
 \Jet_Engine\Query_Builder\Manager::$instance=(object)['listings'=>(object)['source'=>'native_custom_source']];
 $a='MAD4B_SCP_Native_Presentation_Adapters';$c='MAD4B_SCP_Native_Query_Consumers';
 class Jet_Smart_Filters_Provider_Jet_Engine {}
 if(($argv[1]??'')==='filter-render'){
  $GLOBALS['admin_context']=true;$GLOBALS['logged_in']=true;
  $provider=new Jet_Smart_Filters_Provider_Jet_Engine();
  $c::register_filter_render(null,'jet-engine','default',$provider);
  check(empty($GLOBALS['hooks']),'authenticated filter excluded');
  $GLOBALS['logged_in']=false;
  $c::register_filter_render(null,'foreign','default',$provider);
  $c::register_filter_render(null,'jet-engine','default',new stdClass);
  check(empty($GLOBALS['hooks']),'foreign or unbound filter provider excluded');
  $c::register_filter_render(null,'jet-engine','default',$provider);
  check(isset($GLOBALS['hooks']['jet-engine/listing/query/items']),'native public filter renderer registered');
  $q=new Query(17);$r=new Renderer(17);$items=[new WP_Post(11),new WP_Post(22)];
  $prepare=function()use($c,$a,$q,$r,$items){
   $r->query_vars['page']=2;$r->query_vars['pages']=4;
   $c::bind($q,[],$r);$a::query_started($q);$a::query_finished($items,$q);$c::consume($items,[],$r);
   return $c::attributes([],[],$r);
  };
  $attrs=$prepare();$c::loop_items($items,[],$r);
  $item=$c::item_attributes([],$items[0],1,$r,false);
  $token=$item['data-mad4b-listing-filter-batch'];
  check(preg_match('/^[a-f0-9]{32}$/D',$token)===1&&in_array('data-mad4b-listing-filter-batch="'.$token.'"',$attrs,true),'container and extracted child share filter batch');
  check($item['data-mad4b-listing-filter-pages']==='4'&&in_array('data-mad4b-listing-filter-pages="4"',$attrs,true),'native page bounds retained');
  $a::query_started($q);$a::query_finished($items,$q);
  check($c::item_attributes([],$items[1],2,$r,false)===[],'stale native execution cannot emit child receipt');
  $prepare();$c::loop_items($items,[],$r);$next=$c::item_attributes([],$items[0],1,$r,false);
  check($next['data-mad4b-listing-filter-batch']!==$token,'fresh filter render gets independent batch');
  $c::finish($r);$c::loop_items($items,[],$r);
  check($c::item_attributes([],$items[0],1,$r,false)===[],'consumed receipt not replayed');
  foreach([[1,0,[],true],[2,0,[],false],[1,0,$items,false],[1,3,[],true]] as [$page,$pages,$rows,$expected]){
   $r->query_vars=['request'=>['query_id'=>17],'page'=>$page,'pages'=>$pages];
   $c::bind($q,[],$r);$a::query_started($q);$a::query_finished($rows,$q);$c::consume($rows,[],$r);
   $attrs=$c::attributes([],[],$r);
   check(in_array('data-mad4b-listing-filter-pages="'.$pages.'"',$attrs,true)===$expected,'native filter zero pagination scope');
   $c::finish($r);
  }
  echo "NATIVE_FILTER_RENDER_RECEIPT: PASS provider scope, container-child binding, page bounds, stale execution and replay\n";exit(0);
 }
 if(($argv[1]??'')==='load-more'){
  $GLOBALS['admin_context']=true;$GLOBALS['logged_in']=true;
  $c::register();$c::register_load_more();
  check(empty($GLOBALS['hooks']),'logged-in and generic admin paths remain excluded');
  $GLOBALS['logged_in']=false;
  $c::register();check(empty($GLOBALS['hooks']),'generic anonymous admin does not register');
  $c::register_load_more();
  check(isset($GLOBALS['hooks']['jet-engine/listing/query/items']),'native public load more registers observer');
  $q=new Query(17);$r=new Renderer(17);$items=[new WP_Post(11),new WP_Post(22)];
  $prepare=function($renderer,$page=2,$pages=4)use($c,$a,$q,$items){
   $renderer->query_vars['page']=$page;$renderer->query_vars['pages']=$pages;
   $c::bind($q,[],$renderer);$a::query_started($q);$a::query_finished($items,$q);
   check($c::consume($items,[],$renderer)===$items,'native result unchanged');
  };
  $prepare($r);
  check($c::loop_items($items,[],$r)===$items,'direct loop unchanged');
  $one=$c::item_attributes([],$items[0],3,$r,false);
  $two=$c::item_attributes([],$items[1],4,$r,false);
  check(preg_match('/^[a-f0-9]{32}$/D',$one['data-mad4b-listing-fragment'])===1,'opaque fragment identity');
  check($one['data-mad4b-listing-fragment']===$two['data-mad4b-listing-fragment']&&$one['data-mad4b-listing-item-query']==='17'&&$one['data-mad4b-listing-item-page']==='2'&&$one['data-mad4b-listing-fragment-pages']==='4','same native fragment and bounds');
  check($one['data-mad4b-listing-result-position']==='1'&&$two['data-mad4b-listing-result-position']==='2','native offset does not affect local order');
  $c::finish($r);
  $c::loop_items($items,[],$r);check($c::item_attributes([],$items[0],1,$r,false)===[],'receipt cannot replay');
  $prepare($r);$c::loop_items($items,[],$r);
  $retry=$c::item_attributes([],$items[0],1,$r,false);
  check($retry['data-mad4b-listing-fragment']!==$one['data-mad4b-listing-fragment'],'separate retry batch');
  $a::query_started($q);$a::query_finished($items,$q);
  check($c::item_attributes([],$items[1],2,$r,false)===[],'later execution invalidates fragment');
  $prepare($r);$r->query_vars['page']=3;$c::loop_items($items,[],$r);
  check($c::item_attributes([],$items[0],1,$r,false)===[],'handler overwrite cannot relabel native page');
  $prepare($r,5,4);$c::loop_items($items,[],$r);
  check($c::item_attributes([],$items[0],1,$r,false)===[],'out-of-range fragment not marked');
  $prepare($r);$other=new Renderer(17);$c::loop_items($items,[],$other);
  check($c::item_attributes([],$items[0],1,$other,false)===[],'unbound renderer not marked');
  $c::loop_items($items,[],$r);$c::loop_items($items,[],$r);
  check($c::item_attributes([],$items[0],1,$r,false)===[],'ambiguous second loop not marked');
  $prepare($r);$c::attributes([],[],$r);$c::loop_items($items,[],$r);
  check(!isset($c::item_attributes([],$items[0],1,$r,false)['data-mad4b-listing-fragment']),'container path not misclassified as fragment');
  echo "NATIVE_LOAD_MORE_FRAGMENT: PASS registration, exact receipt, page bounds, retry, replay, stale execution and renderer isolation\n";exit(0);
 }
 $c::register();
 check(isset($GLOBALS['hooks']['jet-engine/listing/grid/query/native_custom_source']),'native registered source discovered');
 $q=new Query(17);$r=new Renderer(17);$s=new Renderer(17);$items=[(object)['private'=>'not-exported']];
 $c::bind($q,[],$r);$a::query_started($q);$a::query_finished($items,$q);
 check($c::consume($items,[],$r)===$items,'result never mutated');
 check($c::attributes([],[],$s)===[],'unbound renderer has no evidence');
 $attrs=$c::attributes([],[],$r);
 check($attrs===['data-mad4b-query-result-count="1"','data-mad4b-query-result-id="17"'],'exact consumer count');
 $filtered=[$items[0],null,(object)['other'=>1]];
 check($c::loop_items($filtered,[],$r)===$filtered,'native final loop input unchanged');
 check($c::item_attributes([],null,1,$r,false)===['data-mad4b-listing-item-kind'=>'result','data-mad4b-listing-loop-count'=>'2'],'result marker after native loop filter');
 check($c::item_attributes([],null,1,$r,true)===['data-mad4b-listing-item-kind'=>'static','data-mad4b-listing-loop-count'=>'2'],'static injection distinguished');
 check($c::item_attributes([],null,1,$s,false)===[],'different renderer not marked');
 $posts=[new WP_Post(11),new WP_Post(22),new WP_Post(11)];
 $c::loop_items($posts,[],$r);
 $static=$c::item_attributes([],$posts[0],1,$r,true);
 check(!isset($static['data-mad4b-listing-result-position']),'static does not consume position');
 $first=$c::item_attributes([],$posts[0],1,$r,false);
 $second=$c::item_attributes([],$posts[0],2,$r,false);
 $third=$c::item_attributes([],$posts[2],3,$r,false);
 check($first['data-mad4b-listing-expected-object']==='11'&&$first['data-mad4b-listing-result-position']==='1'&&$first['data-mad4b-listing-source-match']==='1','native first result identity');
 check($second['data-mad4b-listing-expected-object']==='22'&&$second['data-mad4b-listing-source-match']==='0','same count substitution detected');
 check($third['data-mad4b-listing-result-position']==='3'&&$third['data-mad4b-listing-source-match']==='1','duplicate legitimate result position');
 $c::loop_items([new WP_Post(33,'private')],[],$r);
 check(!isset($c::item_attributes([],new WP_Post(33,'private'),1,$r,false)['data-mad4b-listing-expected-object']),'nonpublic identities not projected');
 $term=new WP_Term(11,'destinations');
 $c::loop_items([$term,new WP_Post(11)],[],$r);
 $t=$c::item_attributes([],$term,1,$r,false);
 check($t['data-mad4b-listing-identity-kind']==='term'&&$t['data-mad4b-listing-expected-object']==='11'&&$t['data-mad4b-listing-source-match']==='1','native public term identity');
 $p=$c::item_attributes([],$term,2,$r,false);
 check($p['data-mad4b-listing-identity-kind']==='post'&&$p['data-mad4b-listing-source-match']==='0','same numeric ID different kind rejected');
 $privateTerm=new WP_Term(11,'internal');
 $c::loop_items([$privateTerm],[],$r);
 check(!isset($c::item_attributes([],$privateTerm,1,$r,false)['data-mad4b-listing-expected-object']),'private taxonomy unqualified');
 $GLOBALS['identity_adapter']=['kind'=>'custom','scope'=>'public-catalog','id'=>77];
 $custom=(object)['custom_id'=>77];
 $c::loop_items([$custom],[],$r);
 check($c::item_attributes([],$custom,1,$r,false)['data-mad4b-listing-identity-kind']==='custom','explicit registered adapter');
 $c::loop_items([new WP_User(11)],[],$r);
 check(!isset($c::item_attributes([],new WP_User(11),1,$r,false)['data-mad4b-listing-expected-object']),'user identity not automatically exposed');
 unset($GLOBALS['identity_adapter']);
 $c::loop_items([new WP_Post(11),new WP_Post(22,'publish','internal'),new WP_Post(33)],[],$r);
 check($c::item_attributes([],new WP_Post(11),1,$r,false)['data-mad4b-listing-source-match']==='1','known item in mixed list');
 check(!isset($c::item_attributes([],new WP_Post(22,'publish','internal'),2,$r,false)['data-mad4b-listing-expected-object']),'nonviewable type unqualified');
 check($c::item_attributes([],new WP_Post(33),3,$r,false)['data-mad4b-listing-result-position']==='3','unknown item does not shift later positions');
 $c::loop_items([new WP_Post(11,'publish','post','protected')],[],$r);
 check(!isset($c::item_attributes([],new WP_Post(11,'publish','post','protected'),1,$r,false)['data-mad4b-listing-expected-object']),'password protected identity not projected');

 $GLOBALS['public_posts']=[100=>new WP_Post(100,'publish','product'),101=>new WP_Post(101,'draft','product'),200=>new WP_Post(200)];
 $wc=new WC_Product(100);
 $c::loop_items([$wc,new WC_Product(101)],[],$r);
 check($c::item_attributes([],$wc,1,$r,false)['data-mad4b-listing-identity-kind']==='wc_product','public native WooCommerce product');
 check(!isset($c::item_attributes([],new WC_Product(101),2,$r,false)['data-mad4b-listing-expected-object']),'draft product unresolved');
 $c::loop_items([(object)['sql_query_item_id'=>'17-0','ID'=>100]],[],$r);
 check(!isset($c::item_attributes([],(object)['sql_query_item_id'=>'17-0','ID'=>100],1,$r,false)['data-mad4b-listing-expected-object']),'SQL positional ID not semantic identity');
 $factory=new CCT_Factory(['slug'=>'catalog','has_single'=>true,'related_post_type'=>'post']);
 $manager=new CCT_Manager(['catalog'=>$factory]);
 \Jet_Engine\Modules\Custom_Content_Types\Module::$instance=(object)['manager'=>$manager];
 $cq=new \Jet_Engine\Modules\Custom_Content_Types\Query_Builder\CCT_Query;
 $cq->content_type=$factory;
 $cct=(object)['_ID'=>'77','cct_slug'=>'catalog','cct_status'=>'publish','cct_single_post_id'=>'200'];
 $cr=new Renderer(17);
 $c::bind($cq,[],$cr);$a::query_started($cq);$a::query_finished([$cct],$cq);$c::consume([$cct],[],$cr);$c::attributes([],[],$cr);
 $c::loop_items([$cct],[],$cr);
 $ca=$c::item_attributes([],$cct,1,$cr,false);
 check($ca['data-mad4b-listing-identity-kind']==='cct'&&$ca['data-mad4b-listing-expected-object']==='77'&&$ca['data-mad4b-listing-source-match']==='1','native CCT factory public association');
 foreach(['missing_type'=>(object)array_replace((array)$cct,['cct_slug'=>'unknown']),
 'draft'=>(object)array_replace((array)$cct,['cct_status'=>'draft']),
 'missing_single'=>(object)array_replace((array)$cct,['cct_single_post_id'=>'999']),
 'wrong_single'=>(object)array_replace((array)$cct,['cct_single_post_id'=>'100'])] as $case=>$bad){
  $c::loop_items([$bad],[],$cr);
  check(!isset($c::item_attributes([],$bad,1,$cr,false)['data-mad4b-listing-expected-object']),$case.' unresolved');
 }
 $c::loop_items([$cct],[],$r);
 check(!isset($c::item_attributes([],$cct,1,$r,false)['data-mad4b-listing-expected-object']),'arbitrary query cannot assume CCT identity');
 $c::finish($cr);
 $sq=new \Jet_Engine\Query_Builder\Queries\SQL_Query;
 $sr=new Renderer(17);
 $sqlPost=new WP_Post(200);
 $c::bind($sq,[],$sr);$a::query_started($sq);$a::query_finished([$sqlPost],$sq);$c::consume([$sqlPost],[],$sr);$c::attributes([],[],$sr);
 $c::loop_items([$sqlPost,new WP_Post(999),new WP_Post(101,'publish','product')],[],$sr);
 check($c::item_attributes([],$sqlPost,1,$sr,false)['data-mad4b-listing-expected-object']==='200','native SQL cast resolves persisted public post');
 check(!isset($c::item_attributes([],new WP_Post(999),2,$sr,false)['data-mad4b-listing-expected-object']),'invented SQL post cannot qualify');
 check(!isset($c::item_attributes([],new WP_Post(101,'publish','product'),3,$sr,false)['data-mad4b-listing-expected-object']),'SQL row cannot override persisted draft');
 $sq->cast='WP_Term';
 $GLOBALS['public_terms']=['destinations'=>[11=>$term]];
 $c::loop_items([$term,new WP_Term(99,'destinations')],[],$sr);
 check($c::item_attributes([],$term,1,$sr,false)['data-mad4b-listing-identity-kind']==='term','native SQL cast persisted term');
 check(!isset($c::item_attributes([],new WP_Term(99,'destinations'),2,$sr,false)['data-mad4b-listing-expected-object']),'invented SQL term unresolved');
 $sq->cast=false;
 $c::loop_items([$sqlPost],[],$sr);
 check(!isset($c::item_attributes([],$sqlPost,1,$sr,false)['data-mad4b-listing-expected-object']),'uncast SQL row cannot qualify by shape');
 $c::finish($sr);
 $sq->sql_query_strings=['items'=>['error'=>'private database details']];
 $a::query_started($sq);$a::query_finished([],$sq);
 $error=$a::query_observation($sq);
 check($error['state']==='QUERY_ERROR'&&$error['count']===null,'native SQL failure not empty');
 check(!str_contains(json_encode($error),'private database details'),'SQL errors not projected');
 $sq->sql_query_strings=['items'=>['error'=>'']];
 $a::query_started($sq);$a::query_finished([],$sq);
 check($a::query_observation($sq)['state']==='EMPTY','real SQL empty preserved');

 $c::finish($r);
 check($c::item_attributes([],null,1,$r,false)===[],'finished loop cannot mark next render');
 check(!str_contains(json_encode($attrs),'not-exported'),'no result values exposed');
 check($c::attributes([],[],$r)===[],'one receipt only');
 $c::bind($q,[],$s);$a::query_started($q,true);$a::query_finished([],$q);$c::consume([],[],$s);
 check($c::attributes([],[],$s)===['data-mad4b-query-result-count="0"','data-mad4b-query-result-id="17"'],'native empty cached result');
 $c::bind($q,[],$r);$c::consume([],[],$r);
 check($c::attributes([],[],$r)===[],'old execution cannot qualify new render');
 $c::bind($q,[],$r);$a::query_started($q);$a::query_started($q);$a::query_finished([],$q);
 check($a::query_observation($q)===null,'recursive inner return is not settled');
 $a::query_finished($items,$q);$c::consume($items,[],$r);
 check($a::query_observation($q)['state']==='UNRESOLVED'&&$c::attributes([],[],$r)===[],'ambiguous recursion not certified');
 $c::bind($q,[],$r);$a::query_started($q);$a::query_finished($items,$q);$c::consume([],[],$r);
 check($c::attributes([],[],$r)===[],'changed result count unresolved');
 $paged=new Renderer(17);$paged->query_vars['page']=2;$paged->query_vars['pages']=5;
 $c::bind($q,[],$paged);$a::query_started($q);$a::query_finished($items,$q);$c::consume($items,[],$paged);
 $page_attrs=$c::attributes([],[],$paged);
 check(in_array('data-mad4b-native-page="2"',$page_attrs,true)&&in_array('data-mad4b-native-pages="5"',$page_attrs,true),'native pagination evidence');
 $paged->query_vars['page']=6;
 $c::bind($q,[],$paged);$a::query_started($q);$a::query_finished($items,$q);$c::consume($items,[],$paged);
 check(count($c::attributes([],[],$paged))===2,'invalid native pagination not projected');
 $wrong=new Renderer(18);$c::bind($q,[],$wrong);$a::query_started($q);$a::query_finished($items,$q);$c::consume($items,[],$wrong);
 check($c::attributes([],[],$wrong)===[],'different query binding unresolved');
 $c::bind($q,[],$r);$c::bind($q,[],$r);$c::bind($q,[],$r);
 $a::query_started($q);$a::query_finished($items,$q);$c::consume($items,[],$r);
 check($c::attributes([],[],$r)===[],'repeated pending bindings remain ambiguous');
 $c::bind($q,[],$r);$a::query_started($q);$a::query_finished($items,$q);$c::consume($items,[],$r);
 $a::query_started($q);$a::query_finished($items,$q);
 check($c::attributes([],[],$r)===[],'later execution invalidates container receipt');
 check(!array_key_exists('public_post_ids',$a::query_observation($q)),'internal identity list not exposed');
 $c::finish($r);
 $original=['data-existing'=>'keep'];
 check($c::item_attributes($original,$items[0],1,$r,false)===$original,'finished renderer preserves authored attributes');
 $c::bind($q,[],$r);$a::query_started($q);$a::query_finished($items,$q);
 check($c::consume($items,[],$r)===$items,'consumer never replaces native query results');
 check($c::loop_items($items,[],$r)===$items,'loop observer never replaces native items');

 echo "PRESENTATION_NATIVE_QUERY_CONSUMERS: PASS exact renderer, dynamic source, empty cache, stale, recursion and altered result\n";
 echo "PASS native hermetic assertions complete\n";
}
