<?php
namespace Jet_Engine\Query_Builder {
 class Manager {
  public static $instance;
  public static function instance(){return self::$instance;}
 }
}
namespace {
 define('ABSPATH',__DIR__);
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-presentation-adapters.php';
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-query-consumers.php';
 function is_admin(){return false;}
 function is_preview(){return false;}
 function is_feed(){return false;}
 function is_user_logged_in(){return false;}
 function add_action($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook]=$cb;}
 function add_filter($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook]=$cb;}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
 class WP_Post {function __construct(public int $ID,public string $post_status='publish'){}}
 class Query {public function __construct(public int $id){}}
 class Renderer {
  public array $query_vars;
  public function __construct(public int $listing_query_id){$this->query_vars=['request'=>['query_id'=>$listing_query_id]];}
 }
 \Jet_Engine\Query_Builder\Manager::$instance=(object)['listings'=>(object)['source'=>'native_custom_source']];
 $a='MAD4B_SCP_Native_Presentation_Adapters';$c='MAD4B_SCP_Native_Query_Consumers';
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
 check($first['data-mad4b-listing-expected-post']==='11'&&$first['data-mad4b-listing-result-position']==='1'&&$first['data-mad4b-listing-source-match']==='1','native first result identity');
 check($second['data-mad4b-listing-expected-post']==='22'&&$second['data-mad4b-listing-source-match']==='0','same count substitution detected');
 check($third['data-mad4b-listing-result-position']==='3'&&$third['data-mad4b-listing-source-match']==='1','duplicate legitimate result position');
 $c::loop_items([new WP_Post(33,'private')],[],$r);
 check(!isset($c::item_attributes([],new WP_Post(33,'private'),1,$r,false)['data-mad4b-listing-expected-post']),'nonpublic identities not projected');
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
 $wrong=new Renderer(18);$c::bind($q,[],$wrong);$a::query_started($q);$a::query_finished($items,$q);$c::consume($items,[],$wrong);
 check($c::attributes([],[],$wrong)===[],'different query binding unresolved');
 echo "PRESENTATION_NATIVE_QUERY_CONSUMERS: PASS exact renderer, dynamic source, empty cache, stale, recursion and altered result\n";
}
