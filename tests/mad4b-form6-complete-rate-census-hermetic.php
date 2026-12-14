<?php
define('ABSPATH','/');
class WP_Error{function __construct(private string $code){}function get_error_code(){return $this->code;}}
function add_action(...$args){}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_post($id){return (object)['post_type'=>'tours-and-activities','post_status'=>'publish','post_password'=>''];}
function get_post_meta($id,$key,$single){
 if($key==='related_tour_id')return $id===201?77:19;
 if($key==='stop_sale')return $id===202?'1':'';
 if($key==='start_price')return '1780';
 if($key==='tour_base_currency')return 'USD';
 if($key==='tour_price_unit')return 'per_person';
 return '';
}
function get_post_field($key,$id){return $id===203?'protected':'';}
function absint($v){return abs((int)$v);}
function shared_product_price_source_policy($mode){return ['rate_weight'=>50,'direct_weight'=>50,'tie_break'=>'rate','fallback'=>'next_valid'];}
function shared_product_booking_v2_rate_covers_date($id,$date){return $id!==204;}
function pricing_rate_presentation($id){return ['status'=>$id===205?'unavailable':'available'];}
function shared_product_rate_locale_decision($id,$parent){return ['allowed'=>$id!==206];}
function get_posts($args){
 if($args['meta_value']!=='19'||$args['post_status']!=='publish'||$args['post_type']!=='tour-rates'||$args['orderby']!=='ID'||$args['order']!=='ASC')throw new RuntimeException('scope drift');
 $GLOBALS['pages'][]=$args['paged'];
 if($GLOBALS['mode']==='nonprogress')return range(100,199);
 if($GLOBALS['mode']==='malformed')return false;
 return array_slice(range(100,350),($args['paged']-1)*$args['posts_per_page'],$args['posts_per_page']);
}
$root=dirname(__DIR__);
$base=($argv[1]??'')==='package'?$root.'/packages/mad4b-shared-product-core/mu-plugins/shared-product-core/adapters':$root.'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/adapters';
require $base.'/presentation-form6-source-context-v1.php';
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$date=gmdate('Y-m-d',time()+86400);
$GLOBALS['mode']='normal';$GLOBALS['pages']=[];
$r=shared_form6_source_context_v1(19,$date);
check($GLOBALS['pages']===[1,2,3],'complete parent-scoped census uses three pages');
check($r['source']==='rate'&&count($r['eligible_rate_ids'])===245&&in_array(350,$r['eligible_rate_ids'],true),'no fixed 100-rate ceiling');
check(!array_intersect(range(201,206),$r['eligible_rate_ids']),'foreign parent, stopped, protected, date, presentation and locale rejections retained');
check(!$r['checkout_ready']&&!$r['order_created'],'read-only context grants no booking authority');
$GLOBALS['mode']='nonprogress';
check(shared_form6_source_context_v1(19,$date)->get_error_code()==='form6_source_discovery_nonprogress','nonprogress aborts');
$GLOBALS['mode']='malformed';
check(shared_form6_source_context_v1(19,$date)->get_error_code()==='form6_source_discovery_invalid','malformed query aborts');
echo "FORM6_COMPLETE_CENSUS_PASS 6\n";
