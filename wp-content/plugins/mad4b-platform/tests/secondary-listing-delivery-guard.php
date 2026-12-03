<?php
namespace Elementor {
 class Plugin { public static $instance; }
}
namespace {
 define('ABSPATH',__DIR__.'/');
 function add_filter(...$args){$GLOBALS['registered'][]=$args;}
 function is_admin(){return $GLOBALS['admin']??false;}
 function wp_doing_ajax(){return $GLOBALS['ajax']??false;}
 function is_user_logged_in(){return $GLOBALS['logged']??false;}
 function is_preview(){return $GLOBALS['preview']??false;}
 function absint($v){return abs((int)$v);}
 function mad4b_secondary_grid_lazy_eligible($s){return $GLOBALS['eligible']??true;}
 function mad4b_secondary_grid_lazy_ajax_parity_proven($q,$l,$d){return ($GLOBALS['proof']??true)&&[$q,$l,$d]===[12,13,14];}
 function mad4b_secondary_grid_lazy_measured_mobile_height($s,$band='mobile'){return $GLOBALS[$band]??400;}
 function mad4b_secondary_grid_inner_source_widget($id,$element){return ($GLOBALS['saved']??true)&&$id===14&&$element==='a123456'?['custom_query'=>'yes','custom_query_id'=>12,'lisitng_id'=>13]:false;}
 \Elementor\Plugin::$instance=(object)['documents'=>new class {
  public function get_current(){return ($GLOBALS['document']??true)?new class {public function get_main_id(){return 14;}}:null;}
 }];
 require dirname(__DIR__).'/modules/presentation/secondary-listing-delivery-guard.php';
 $s=['_id'=>'a123456','custom_query'=>'yes','custom_query_id'=>12,'lisitng_id'=>13,'lazy_load'=>'yes'];
 $cases=0;
 function check($expected,$enabled,$s,$label){global $cases;if(mad4b_secondary_listing_delivery_guard_v1($enabled,$s)!==$expected)throw new \RuntimeException($label);++$cases;}
 check(true,true,$s,'certified');
 check(false,false,$s,'native SSR retained');
 foreach(['eligible','proof','document','saved'] as $k){$GLOBALS[$k]=false;check(false,true,$s,$k);unset($GLOBALS[$k]);}
 foreach(['mobile','wide'] as $k){$GLOBALS[$k]=0;check(false,true,$s,$k);unset($GLOBALS[$k]);}
 foreach(['admin','ajax','logged','preview'] as $k){$GLOBALS[$k]=true;$GLOBALS['proof']=false;check(true,true,$s,$k);unset($GLOBALS[$k],$GLOBALS['proof']);}
 foreach(['custom_query'=>'no','custom_query_id'=>0,'lisitng_id'=>99,'_id'=>'unknown'] as $k=>$v)check(false,true,array_replace($s,[$k=>$v]),$k);
 if(count($GLOBALS['registered'])!==1||$GLOBALS['registered'][0][2]!==1000)throw new \RuntimeException('guard hook');
 echo "PASS $cases delivery guard cases\n";
}
