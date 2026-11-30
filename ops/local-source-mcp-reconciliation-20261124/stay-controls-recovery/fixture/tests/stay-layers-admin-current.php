<?php
/** Standalone in-memory authoring contract for the existing WordPress entities. */
error_reporting(E_ALL);
define('ABSPATH','/');
class WP_Post {
    public $ID;
    public $post_type;
    public function __construct($id,$type){$this->ID=$id;$this->post_type=$type;}
}
function add_action(){return true;}
function add_filter(){return true;}
function current_user_can($cap,$id=null){return $GLOBALS['authorized'];}
function wp_is_post_revision($id){return false;}
function wp_is_post_autosave($id){return false;}
function wp_verify_nonce($nonce,$action){return $nonce==='test_nonce'?1:false;}
function sanitize_text_field($value){return strip_tags((string)$value);}
function wp_unslash($value){return stripslashes($value);}
function get_post_type($id){return (int)$id===100?'properties':((int)$id===200?'units':false);}
function get_post_meta($id,$key,$single=true){return $GLOBALS['meta'][(int)$id][$key]??'';}
function update_post_meta($id,$key,$value){
    $GLOBALS['write_count']++;
    $GLOBALS['meta'][(int)$id][$key]=$value;
}
function delete_post_meta($id,$key){
    $GLOBALS['write_count']++;
    unset($GLOBALS['meta'][(int)$id][$key]);
}
function get_woocommerce_currencies(){return ['USD'=>'Dollar','EUR'=>'Euro','GBP'=>'Pound','EGP'=>'Egyptian Pound'];}
function abk_price_unit_choices(){
    return ['values'=>['per_room_night'=>'Per Room / Night','per_cabin_night'=>'Per Cabin / Night','per_stay'=>'Per Stay']];
}
function assert_eq($name,$actual,$expected){
    if($actual!==$expected)throw new RuntimeException($name.' expected '.
        var_export($expected,true).' actual '.var_export($actual,true));
    $GLOBALS['checks'][]=$name;
}
$GLOBALS['authorized']=true;
$GLOBALS['write_count']=0;
$GLOBALS['meta']=[
    100=>['prop_start_price'=>'50'],
    200=>['unit_start_price'=>'66'],
    300=>['prop_related_property_id'=>'100','prop_related_unit_id'=>''],
    301=>['prop_related_property_id'=>'100','prop_related_unit_id'=>'200'],
];
require __DIR__.'/../wp-content/mu-plugins/007-mad4b-stay-price-layers-admin.php';
$property=new WP_Post(100,'properties');
$unit=new WP_Post(200,'units');
$rateProperty=new WP_Post(300,'property-rates');
$rateUnit=new WP_Post(301,'property-rates');
$_POST=['mad4b_stay_layers_nonce'=>'test_nonce','mad4b_layer_cost_amount'=>'125','mad4b_layer_cost_currency'=>'usd','mad4b_layer_cost_basis'=>'per_room_night','mad4b_layer_cost_reference'=>'Fixture only'];
$c='MAD4B_Stay_Layers_Admin_V1';$c::save_direct(100,$property);$r=get_post_meta(100,'_mad4b_direct_cost_v1');
assert_eq('retail unchanged',get_post_meta(100,'prop_start_price'),'50');
assert_eq('private cost amount',$r['amount'],'125');assert_eq('currency normalized',$r['currency'],'USD');assert_eq('cost not certified',$r['cost_certified'],false);assert_eq('retail not authorized',$r['retail_quote_authorized'],false);
$writes=$GLOBALS['write_count'];$c::save_direct(100,$property);assert_eq('idempotent',$GLOBALS['write_count'],$writes);
foreach(['USD?','ZZZ'] as $bad){$_POST['mad4b_layer_cost_currency']=$bad;$c::save_direct(100,$property);assert_eq('bad currency '.$bad,$GLOBALS['write_count'],$writes);}$_POST['mad4b_layer_cost_currency']='USD';$_POST['mad4b_layer_cost_amount']='-10';$c::save_direct(100,$property);assert_eq('invalid amount',$GLOBALS['write_count'],$writes);
$_POST['mad4b_layer_cost_amount']='200';$GLOBALS['authorized']=false;$c::save_direct(100,$property);assert_eq('unauthorized write blocked',$GLOBALS['write_count'],$writes);$GLOBALS['authorized']=true;$_POST['mad4b_stay_layers_nonce']='bad';$c::save_direct(100,$property);assert_eq('nonce blocked',$GLOBALS['write_count'],$writes);$_POST['mad4b_stay_layers_nonce']='test_nonce';$_POST['mad4b_layer_cost_amount']='';$c::save_direct(100,$property);assert_eq('cost cleared',get_post_meta(100,'_mad4b_direct_cost_v1'),'');assert_eq('retail remains',get_post_meta(100,'prop_start_price'),'50');
$_POST=['mad4b_stay_layers_nonce'=>'test_nonce','mad4b_layer_scope'=>'property'];$c::save_rate(300,$rateProperty);assert_eq('property scope',get_post_meta(300,'mad4b_rate_scope_v1'),'property');$writes=$GLOBALS['write_count'];$_POST['mad4b_layer_scope']='unit';$c::save_rate(300,$rateProperty);assert_eq('unitless rate rejected',$GLOBALS['write_count'],$writes);$GLOBALS['meta'][301]['mad4b_rate_price_kind_v1']='cost';$c::save_rate(301,$rateUnit);assert_eq('cost rate not reclassified',$GLOBALS['write_count'],$writes);$GLOBALS['meta'][301]['mad4b_rate_price_kind_v1']='sell';$GLOBALS['meta'][301]['_mad4b_supplier_sheet_quote_unapproved_v1']='1';$c::save_rate(301,$rateUnit);assert_eq('unapproved sheet edit blocked',$GLOBALS['write_count'],$writes);unset($GLOBALS['meta'][301]['_mad4b_supplier_sheet_quote_unapproved_v1']);$c::save_rate(301,$rateUnit);assert_eq('valid unit scope',get_post_meta(301,'mad4b_rate_scope_v1'),'unit');assert_eq('unit link preserved',get_post_meta(301,'prop_related_unit_id'),'200');
echo 'PASS '.count($GLOBALS['checks'])." current admin assertions. In-memory only.\n";
