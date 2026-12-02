<?php
namespace BookingExperience {
 function tour_stay_rate_plan($id){return $GLOBALS['plan'];}
}
namespace {
 define('ABSPATH',__DIR__.'/');
 function add_action(...$a){}
 function add_filter(...$a){}
 class WP_Post {public function __construct(public int $ID,public string $post_type){}}
 class WP_Error {}
 function is_wp_error($v){return $v instanceof WP_Error;}
 function get_post_type($id){return $GLOBALS['posts'][$id][0]??null;}
 function get_post_status($id){return $GLOBALS['posts'][$id][1]??null;}
 function get_post_meta($id,$key,$single){return $GLOBALS['has_properties']??'1';}
 function service_channel_allowed($service,$channel){return $GLOBALS['allowed']??true;}
 class MacroStub {function get_macros_object(){return $GLOBALS['object']??null;}}
 class DataStub {function get_current_object(){return $GLOBALS['fallback']??null;}}
 function jet_engine(){return (object)['listings'=>(object)['macros'=>new MacroStub,'data'=>new DataStub]];}
 require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/native-rate-runtime-owner-v1.php';
 function check($value,$name){if(!$value)throw new \RuntimeException($name);}
 $empty=(string)PHP_INT_MAX;
 $GLOBALS['posts']=[7=>['tour-rates','publish'],10=>['properties','publish'],11=>['properties','publish'],12=>['properties','draft'],13=>['post','publish']];
 $GLOBALS['object']=new WP_Post(7,'tour-rates');
 $GLOBALS['plan']=['mode'=>'simple_or','properties'=>[10,10,11,12,13],'stages'=>[]];
 check(mad4b_native_rate_accommodation_ids_v1()==='10,11','simple_or published typed IDs');
 $GLOBALS['plan']=['mode'=>'multi_stage','stages'=>[['properties'=>[11]],['properties'=>[10,11]]]];
 check(mad4b_native_rate_accommodation_ids_v1()==='11,10','staged');
 $GLOBALS['allowed']=false;check(mad4b_native_rate_accommodation_ids_v1()===$empty,'channel denied');$GLOBALS['allowed']=true;
 $GLOBALS['has_properties']='0';check(mad4b_native_rate_accommodation_ids_v1()===$empty,'explicit no properties');$GLOBALS['has_properties']='1';
 $GLOBALS['plan']=new WP_Error;check(mad4b_native_rate_accommodation_ids_v1()===$empty,'invalid plan');
 $GLOBALS['plan']=['mode'=>'simple_or','properties'=>[]];check(mad4b_native_rate_accommodation_ids_v1()===$empty,'empty not unbounded');
 $GLOBALS['plan']=['mode'=>'simple_or','properties'=>[10]];
 unset($GLOBALS['object']);$GLOBALS['fallback']=new WP_Post(7,'tour-rates');
 check(mad4b_native_rate_accommodation_ids_v1()==='10','native listing fallback');
 $GLOBALS['object']=new WP_Post(10,'properties');check(mad4b_native_rate_accommodation_ids_v1()===$empty,'wrong context');
 $GLOBALS['object']=new WP_Post(7,'tour-rates');$GLOBALS['posts'][7][1]='draft';check(mad4b_native_rate_accommodation_ids_v1()===$empty,'draft rate');
 $legacy=['tour_rate_accommodation_ids'=>['cb'=>'legacy']];check(mad4b_native_rate_accommodation_macro_v1($legacy)===$legacy,'preserve legacy owner');
 check(mad4b_native_rate_accommodation_macro_v1([])['tour_rate_accommodation_ids']['cb']==='mad4b_native_rate_accommodation_ids_v1','register');
 $GLOBALS['plan']=['mode'=>'unknown','stages'=>[['properties'=>[10]]]];$GLOBALS['posts'][7][1]='publish';
 check(mad4b_native_rate_accommodation_ids_v1()===$empty,'unknown plan mode not accepted');
 echo "NATIVE_RATE_ACCOMMODATION_MACRO: PASS 12 cases\n";
}
