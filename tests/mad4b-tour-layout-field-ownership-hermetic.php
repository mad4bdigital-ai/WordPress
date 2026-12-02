<?php
define('ABSPATH',__DIR__);
$GLOBALS['options']=[];$GLOBALS['writes']=0;$GLOBALS['allowed']=true;
function add_action(...$args){}
function add_filter(...$args){}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['allowed'];}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['writes']++;$GLOBALS['options'][$key]=$value;return true;}
function add_option($key,$value,...$args){if(isset($GLOBALS['options'][$key]))return false;$GLOBALS['options'][$key]=$value;return true;}
function jet_engine(){return $GLOBALS['jet'];}
function check($value,$message){if(!$value)throw new RuntimeException($message);}
final class Fixture_CPT {
 public $items=[];public $fields=[];
 function get_items(){return $this->items;}
 function get_item_for_edit($id){return ['meta_fields'=>$this->fields];}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/compat/tour-content-layout-control.php';
$c=MAD4B_Tour_Layout_Control_V1::class;
$generated=$c::generated_presentation_fields();
$other=['name'=>'custom_layout','type'=>'text','local'=>true];
$native=array_map(static function($f){$f['id']=123;$f['options']=[['key'=>'a','value'=>'A']];$f['conditional_logic']=true;return $f;},$generated);
$rows=array_merge($generated,[$other]);
check($c::without_shadow_fields($rows,$native)===[$other],'generated shadows retired');
check($c::without_shadow_fields($rows,[])===$rows,'no native owner must retain fallback');
$modified=$rows;$modified[1]['options']=[['key'=>'local','value'=>'Local']];
check($c::without_shadow_fields($modified,$native)===[$modified[1],$other],'local option customization preserved');
$ambiguous=array_merge($native,[$native[0]]);
check($c::without_shadow_fields($rows,$ambiguous)===[$generated[0],$other],'ambiguous native owner retained');
$unusable=$native;$unusable[0]['options']=[];
check($c::without_shadow_fields($rows,$unusable)===[$generated[0],$other],'empty native domain retained');
$unusable=$native;$unusable[0]['options'][]=$unusable[0]['options'][0];
check($c::without_shadow_fields($rows,$unusable)===[$generated[0],$other],'duplicate native options retained');
$unusable=$native;$unusable[0]['is_multiple']=true;
check($c::without_shadow_fields($rows,$unusable)===[$generated[0],$other],'different storage cardinality retained');
$duplicate=array_merge($rows,[$generated[0]]);
check($c::without_shadow_fields($duplicate,$native)===[$generated[0],$other,$generated[0]],'ambiguous fallback retained');
$data=new Fixture_CPT();$data->items=[['id'=>'15','slug'=>'tours-and-activities','status'=>'publish']];$data->fields=$native;
$GLOBALS['jet']=(object)['cpt'=>(object)['data'=>$data]];
$box=['id'=>$c::BOX,'args'=>['object_type'=>'post','allowed_post_type'=>['tours-and-activities']],'meta_fields'=>$rows];
$GLOBALS['options']['jet_engine_meta_boxes']=[$c::BOX=>$box,'unrelated'=>['local'=>true]];
$r=$c::reconcile_shadow_fields();
check($r===['status'=>'reconciled','removed_count'=>2],'existing generated box reconciled');
check($GLOBALS['options']['jet_engine_meta_boxes'][$c::BOX]['meta_fields']===[$other],'unrelated field retained');
check($GLOBALS['options']['jet_engine_meta_boxes']['unrelated']===['local'=>true],'unrelated box retained');
$writes=$GLOBALS['writes'];check($c::reconcile_shadow_fields()['status']==='unchanged'&&$GLOBALS['writes']===$writes,'idempotent reconciliation');
$GLOBALS['options']['jet_engine_meta_boxes'][$c::BOX]=$box;
$GLOBALS['allowed']=false;
check($c::reconcile_shadow_fields()['status']==='not_authorized'&&$GLOBALS['writes']===$writes,'authority preserved');
$GLOBALS['allowed']=true;
$GLOBALS['options']['jet_engine_meta_boxes'][$c::BOX]['args']['allowed_post_type'][]='another_type';
check($c::reconcile_shadow_fields()['status']==='scope_unresolved','other post types preserved');
$GLOBALS['options']['jet_engine_meta_boxes']=[];
$c::register_box();
check(array_column($GLOBALS['options']['jet_engine_meta_boxes'][$c::BOX]['meta_fields'],'name')===[$c::ORDER],'new box avoids shadow definitions');
echo "PASS: Tour layout ownership (15 assertions)\n";
