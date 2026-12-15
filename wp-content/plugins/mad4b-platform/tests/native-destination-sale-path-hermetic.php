<?php
define('ABSPATH',__DIR__);
class WP_Term {
 public $term_taxonomy_id,$term_id,$taxonomy,$parent;
 function __construct($id,$parent,$taxonomy='destinations'){$this->term_taxonomy_id=$this->term_id=$id;$this->parent=$parent;$this->taxonomy=$taxonomy;}
 static function get_instance($id,$tax=''){ $t=$GLOBALS['terms'][$id]??null;return $t&&(!$tax||$t->taxonomy===$tax)?$t:null; }
}
class DB {
 public $posts='posts',$term_relationships='rels',$term_taxonomy='tt',$postmeta='meta';
 function get_results($sql){return $GLOBALS['rows'];}
}
$wpdb=new DB;
function add_action(...$a){}
function add_filter(...$a){}
function absint($v){return abs((int)$v);}
function wp_json_encode($v){return json_encode($v);}
function esc_sql($v){return $v;}
function get_current_blog_id(){return $GLOBALS['blog'];}
function get_option($k,$d=null){return $GLOBALS['opts'][$k]??$d;}
function get_term_meta($id,$key,$single=true){return $GLOBALS['meta'][$id][$key]??'';}
function service_channel_allowed($owner,$channel){return $owner==='tours'&&$channel==='standalone';}
function apply_filters($hook,$value,...$args){
 if($hook==='wpml_default_language'||$hook==='wpml_current_language')return 'en';
 if($hook==='wpml_object_id')return $GLOBALS['translations'][$value]??$value;
 if($hook==='native_destinations/public_sale_product_allowed')return !in_array($args[0],$GLOBALS['denied_products'],true);
 return $value;
}
require dirname(__DIR__).'/modules/presentation/product-navigation-native-destinations.php';
function fixture($name){
 static $n=0;$GLOBALS['blog']=++$n;
 $GLOBALS['opts']=['service-activation'=>['active_services'=>['tours'],'fixture'=>$name],'destination-activation'=>['active_continents'=>[10],'active_countries'=>[20],'active_governorates'=>[30]]];
 $GLOBALS['terms']=[10=>new WP_Term(10,0),20=>new WP_Term(20,10),30=>new WP_Term(30,20),40=>new WP_Term(40,30)];
 $GLOBALS['meta']=[10=>['destination_type'=>'continent','is_public'=>'1'],20=>['destination_type'=>'country','is_public'=>'1'],30=>['destination_type'=>'state_governorate','is_public'=>'1'],40=>['destination_type'=>'city','is_public'=>'1']];
 $GLOBALS['rows']=[(object)['product_id'=>100,'post_type'=>'tours-and-activities','term_id'=>40]];
 $GLOBALS['translations']=[];$GLOBALS['denied_products']=[];
}
function assert_index($label,$expected,$change=null){fixture($label);if($change)$change();$got=array_keys(native_destinations_sale_term_index('en'));sort($got);sort($expected);if($got!==$expected)throw new RuntimeException($label.' '.json_encode($got));echo "PASS $label\n";}
assert_index('authorized child promotes its complete path',[10,20,30,40]);
assert_index('direct country membership promotes approved continent',[10,20],fn()=>$GLOBALS['rows'][0]->term_id=20);
assert_index('standalone continent is not a sale destination',[],fn()=>$GLOBALS['rows'][0]->term_id=10);
assert_index('unapproved country remains denied',[],fn()=>$GLOBALS['opts']['destination-activation']['active_countries']=[]);
assert_index('unapproved governorate remains denied',[],fn()=>$GLOBALS['opts']['destination-activation']['active_governorates']=[]);
assert_index('unapproved continent remains denied',[],fn()=>$GLOBALS['opts']['destination-activation']['active_continents']=[]);
assert_index('ancestor public veto remains denied',[],fn()=>$GLOBALS['meta'][10]['is_public']='0');
assert_index('leaf public veto remains denied',[],fn()=>$GLOBALS['meta'][40]['is_public']='false');
assert_index('cycle remains denied',[],fn()=>$GLOBALS['terms'][10]->parent=40);
assert_index('broken parent remains denied',[],fn()=>$GLOBALS['terms'][30]->parent=99);
assert_index('wrong ancestor taxonomy remains denied',[],fn()=>$GLOBALS['terms'][10]->taxonomy='category');
assert_index('explicit product policy remains denied',[],fn()=>$GLOBALS['denied_products']=[100]);
assert_index('disabled service remains denied',[],fn()=>$GLOBALS['opts']['service-activation']['active_services']=[]);
assert_index('translated membership maps to canonical path',[10,20,30,40],function(){$GLOBALS['terms'][41]=new WP_Term(41,30);$GLOBALS['translations'][41]=40;$GLOBALS['rows'][0]->term_id=41;});
assert_index('unapproved second country cannot borrow approved path',[10,20,30,40],function(){$GLOBALS['terms'][50]=new WP_Term(50,10);$GLOBALS['meta'][50]=['destination_type'=>'country','is_public'=>'1'];$GLOBALS['rows'][]=(object)['product_id'=>101,'post_type'=>'tours-and-activities','term_id'=>50];});
function metadata_exists($type,$id,$key){return array_key_exists($key,$GLOBALS['meta'][$id]??[]);}
function mad4b_homepage_destination_is_eligible($id){return $GLOBALS['modern_flags'][$id]??false;}
function wp_get_attachment_url($id){return 'https://example.org/image.jpg';}
foreach([[null,true,true],[null,false,false],['',true,false],['0',true,false]] as [$legacy,$modern,$expected]){
 fixture('publication-'.json_encode([$legacy,$modern]));
 $GLOBALS['meta'][40]=['destination_type'=>'city','is_featured'=>'true','featured_image'=>5];
 if($legacy!==null)$GLOBALS['meta'][40]['is_public']=$legacy;
 $GLOBALS['modern_flags'][40]=$modern;
 if(native_destinations_sale_term_enabled(40,'en')!==$expected)throw new RuntimeException('Incorrect fallback for '.json_encode([$legacy,$modern]));
 echo "PASS city publication precedence ".json_encode([$legacy,$modern])."\n";
}
fixture('distinct country coverage');
foreach ([100,101] as $productId) {
    $GLOBALS['rows'][]=(object)['product_id'=>$productId,'post_type'=>'tours-and-activities','term_id'=>20];
}
$scores=native_destinations_sale_term_index('en');
if (($scores[20]??0)!==2 || ($scores[40]??0)!==1) {
    throw new RuntimeException('Duplicate direct and descendant product coverage');
}
echo "PASS distinct country coverage\n";


fixture('distinct service counts across paths');
$GLOBALS['rows'][]=(object)['product_id'=>100,'post_type'=>'tours-and-activities','term_id'=>30];
$GLOBALS['rows'][]=(object)['product_id'=>101,'post_type'=>'tours-and-activities','term_id'=>40];
$counts=native_destinations_sale_term_index('en');
if($counts!==[40=>2,30=>2,20=>2,10=>2])throw new RuntimeException('unique service rank '.json_encode($counts));
echo "PASS unique service counts across paths
";
