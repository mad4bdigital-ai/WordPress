<?php
// Execute actual native authorization with WordPress API fixtures.
define('ABSPATH', __DIR__);
$GLOBALS['meta']=[7=>['tour_extras_status'=>'1','tour_optional_extras'=>'8, 9'],8=>['tour_mode'=>'activity'],9=>['tour_mode'=>'activity']];
$GLOBALS['posts']=[7=>(object)['post_status'=>'publish','post_password'=>''],8=>(object)['post_status'=>'publish','post_password'=>''],9=>(object)['post_status'=>'publish','post_password'=>'']];
$GLOBALS['langs']=[7=>'en',8=>'en',9=>'fr'];
$GLOBALS['edit']=false;
function get_post_type($id){return isset($GLOBALS['posts'][$id])?'tours-and-activities':false;}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function maybe_unserialize($v){return $v;}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function apply_filters($key,$default,...$args){return ['language_code'=>$GLOBALS['langs'][$args[0]]??'en'];}
function is_user_logged_in(){return $GLOBALS['edit'];}
function current_user_can($cap,$id){return $GLOBALS['edit']&&$cap==='edit_post'&&$id===7;}
function wp_verify_nonce($nonce,$action){return $nonce==='valid'&&$action==='mad4b-extra-preview:7:8';}
function add_action(...$args){}
function add_filter(...$args){}
require __DIR__.'/../modules/presentation/mu-batch/mad4b-extra-quick-preview-v1.php';
function expect($actual,$expected,$label){if($actual!==$expected){fwrite(STDERR,"FAIL: $label\n");exit(1);}}
function allowed($parent=7,$extra=8,$nonce=''){return MAD4B_Extra_Quick_Preview_V1::authorized($parent,$extra,$nonce);}
expect(allowed(),true,'public authorized CSV child');
expect(allowed(7,9),false,'WPML mismatch');
expect(allowed(7,99),false,'unrelated');
$GLOBALS['meta'][8]['stop_sale']='yes';expect(allowed(),false,'stop sale');
$GLOBALS['meta'][8]['stop_sale']='';$GLOBALS['posts'][8]->post_password='secret';expect(allowed(),false,'protected child');
$GLOBALS['posts'][8]->post_password='';$GLOBALS['posts'][8]->post_status='draft';expect(allowed(),false,'draft child');
$GLOBALS['posts'][8]->post_status='publish';$GLOBALS['posts'][7]->post_status='draft';expect(allowed(),false,'public draft parent denied');
$GLOBALS['edit']=true;expect(allowed(7,8,'invalid'),false,'invalid editor nonce');
expect(allowed(7,8,'valid'),true,'authorized editor nonce');
echo "PASS native quick-preview authorization\n";
