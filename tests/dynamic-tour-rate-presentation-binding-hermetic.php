<?php
namespace Jet_Engine\Query_Builder {
 class Manager {
  static function instance(){return new self();}
  function get_query_by_id($id){return in_array((int)$id,[310,311,912],true)?(object)['id'=>$id]:null;}
 }
}
namespace {
define('ABSPATH',__DIR__.'/');
define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
define('SHARED_PRODUCT_LAB_ONLY',true);
class WP_Post {public $ID=19;}
function wp_get_environment_type(){return 'local';}
function add_filter($name,$fn,$priority=10,$args=1){$GLOBALS['hooks'][$name][$priority]=$fn;}
function add_action(...$args){}
function add_shortcode(...$args){}
function get_post_type($id){return $GLOBALS['types'][$id]??false;}
function get_post_status($id){return $GLOBALS['statuses'][$id]??'publish';}
function get_post_meta($id,$key,$single){return $key==='_elementor_data'?json_encode($GLOBALS['trees'][$id]??[]):'Accordion';}
function get_posts($args){return array_keys($GLOBALS['trees']);}
function apply_filters($name,$value,...$args){return $name==='wpml_post_language_details'?['language_code'=>$GLOBALS['languages'][$args[0]]??'en']:($name==='wpml_current_language'?'en':$value);}
function get_woocommerce_currency(){return 'USD';}
function sanitize_text_field($s){return $s;}
function get_option($name,$default=[]){return $GLOBALS['options']??$default;}
function is_admin(){return $GLOBALS['admin']??false;}
function shared_presentation_primary_tour_post_v1(){return new WP_Post;}
function shared_lab_tour_price_resolve($id){return ['status'=>'available','source'=>$GLOBALS['source']??'tour-rates'];}
function is_wp_error($x){return false;}
function grid($provider,$listing,$query,$id){return ['id'=>$id,'elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['_element_id'=>$provider,'lisitng_id'=>$listing,'custom_query_id'=>$query,'custom_query'=>'yes'],'elements'=>[]];}
function tree($container,$a,$g,$q){return [['id'=>'outer','elType'=>'container','elements'=>[['id'=>$container,'elType'=>'container','elements'=>[grid('tour_rates_accordion',$a,$q,'acc'),grid('tour_rates',$g,$q,'grid')]]]]];}
function check($condition,$label){if(!$condition)throw new \RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__);
$base=$root.'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/adapters';
if(($argv[1]??'')==='package')$base=$root.'/packages/mad4b-shared-product-core/mu-plugins/shared-product-core/adapters';
require $base.'/presentation-compatibility-manifest-v1.php';
require $base.'/presentation-context-v1.php';
$GLOBALS['types']=[19=>'tours-and-activities',43610=>'elementor_library',48317=>'elementor_library',783=>'elementor_library',43976=>'jet-engine',43582=>'jet-engine',56197=>'jet-engine',46193=>'jet-engine'];
$GLOBALS['trees']=[43610=>tree('local-container',43976,43582,311)];
$c='Shared_Tour_Rate_Presentation_Binding_v1';
$b=$c::template(43610);
check($b['container_id']==='local-container'&&$b['bindings']['accordion']['listing_id']===43976&&$b['bindings']['grid']['query_id']===311,'local IDs and container discovered');
check(Shared_Product_Presentation_Context_v1::inspect(19)['binding']['template_id']===43610,'inspect uses native local descriptor');
$hook=$GLOBALS['hooks']['elementor/frontend/builder_content_data'][185];
$raw=$GLOBALS['trees'][43610];$nodes=$hook($raw,43610);
check(count($nodes[0]['elements'][0]['elements'])===3&&$nodes[0]['elements'][0]['elements'][2]['settings']['shortcode']==='[shared_tour_included_bundle_label]','rates preserves native grids and adds bundle label');
$GLOBALS['source']='simple';$nodes=$hook($raw,43610);
check(count($nodes[0]['elements'][0]['elements'])===1&&$nodes[0]['elements'][0]['elements'][0]['settings']['shortcode']==='[etg_dynamic_tour_price]','direct projects into discovered container');
check($GLOBALS['trees'][43610]===$raw,'saved tree unchanged');
$GLOBALS['trees'][48317]=tree('central-container',56197,46193,310);
check($c::for_tour(19,'grid')===null,'ambiguous locale refuses binding');
$GLOBALS['languages'][48317]='fr';
check($c::for_tour(19,'grid')['template_id']===43610,'locale selection is local');
$GLOBALS['languages'][19]='de';
check($c::for_tour(19,'grid')===null,'missing locale not guessed');
$GLOBALS['languages'][19]='en';
$bad=$raw;$bad[0]['elements'][0]['elements'][0]['settings']['_element_id']='tour_rates';
$GLOBALS['trees'][43610]=$bad;
check($c::template(43610)===null&&$hook($bad,43610)===$bad,'duplicate provider remains unchanged');
$GLOBALS['trees'][43610]=$raw;
$GLOBALS['statuses'][43976]='draft';
check($c::template(43610)===null,'unpublished listing rejected');
unset($GLOBALS['statuses'][43976]);
$bad=$raw;$bad[0]['elements'][0]['elements'][0]['settings']['custom_query_id']='9999';$GLOBALS['trees'][43610]=$bad;
check($c::template(43610)===null,'unknown query rejected');
$GLOBALS['trees'][43610]=$raw;
$ambiguous=$raw;$ambiguous[]=$raw[0];
check($hook($ambiguous,43610)===$ambiguous,'duplicate rendered container unchanged');
$GLOBALS['options']=['shared_tour_presentation_mode'=>'native'];
check($hook($raw,43610)===$raw,'native mode untouched');
unset($GLOBALS['options']);$GLOBALS['admin']=true;
check($hook($raw,43610)===$raw,'admin mode untouched');
echo "DYNAMIC_RATE_PRESENTATION: PASS\n";
}
