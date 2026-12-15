<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/modules/field-edit/module.php';
class WP_Error { public function __construct(public $code,...$rest){} }
function is_wp_error($r){return $r instanceof WP_Error;}
function get_post($id){return (object)['post_type'=>'fixture','ID'=>$id];}
function current_user_can(...$args){return true;}
function get_taxonomy($key){return (object)['show_in_rest'=>true,'cap'=>(object)['assign_terms'=>'assign']];}
function is_object_in_taxonomy(...$args){return true;}
function term_exists($id,$key){return in_array($id,[1,2,3],true);}
function home_url(){return 'fixture';}
function wp_get_object_terms(...$args){return $GLOBALS['ids'];}
function wp_add_object_terms($id,$values,$key){return $GLOBALS['ids']=array_values(array_unique(array_merge($GLOBALS['ids'],$values)));}
function wp_remove_object_terms($id,$values,$key){$GLOBALS['ids']=array_values(array_diff($GLOBALS['ids'],$values));return true;}
function check($b){if(!$b)throw new RuntimeException('field change regression');}
$ids=[1,2];
$a=['post_id'=>5,'field'=>'topics','mode'=>'add','value'=>[2,3]];
$call=[MAD4B_Field_Edit::class,'run'];
$p=$call($a);
check($p['changed'] && !$p['applied'] && $ids===[1,2]);
$apply=$a+['revision'=>$p['revision']];
check($call($apply)['applied'] && $ids===[1,2,3]);
check($call($apply)->code==='field_changed');
check(!$call($a)['changed']);
$a['mode']='remove';
$a['value']=[2];
check($call($a+['revision'=>$call($a)['revision']])['applied'] && $ids===[1,3]);
$a['value']=[1,99];
check(is_wp_error($call($a)) && $ids===[1,3]);
echo "PASS preview, additive, stale, duplicate, remove, invalid term\n";
