<?php
define('ABSPATH', __DIR__ . '/');
class WP_Error { public $c; public $m; public $d; function __construct($c,$m='',$d=[]){$this->c=$c;$this->m=$m;$this->d=$d;} function get_error_code(){return $this->c;} function get_error_message(){return $this->m;} }
class WP_REST_Server { const READABLE='GET'; const CREATABLE='POST'; const DELETABLE='DELETE'; }
class WP_REST_Response { public $data; public $status; function __construct($d,$s=200){$this->data=$d;$this->status=$s;} }
class WP_REST_Request { public $p=[]; function get_param($k){return $this->p[$k]??null;} function get_params(){return $this->p;} function get_json_params(){return $this->p;} }
function is_wp_error($v):bool { return $v instanceof WP_Error; }
$GLOBALS['_actions']=[]; $GLOBALS['_opts']=[]; $GLOBALS['_meta']=[]; $GLOBALS['_caps']=true;
function add_action($h,$cb,$p=10){ $GLOBALS['_actions'][$h][]=$cb; }
function current_user_can($cap,$id=0):bool { return (bool)$GLOBALS['_caps']; }
function get_option($k,$d=[]){ return $GLOBALS['_opts'][$k]??$d; }
function update_option($k,$v,$a=false){ $GLOBALS['_opts'][$k]=$v; return true; }
function get_post_type($id){ return $id===501 ? 'property-rates' : ''; }
function get_post_meta($id,$k,$s=false){ return $GLOBALS['_meta']["$id:$k"]??''; }
function update_post_meta($id,$k,$v){ $GLOBALS['_meta']["$id:$k"]=$v; return true; }
function get_term_meta($id,$k,$s=false){ return $GLOBALS['_meta']["t$id:$k"]??''; }
function update_term_meta($id,$k,$v){ $GLOBALS['_meta']["t$id:$k"]=$v; return true; }
function register_rest_route($ns,$r,$a){ $GLOBALS['_routes'][]=$ns.$r; }
function wp_register_ability($n,$a){ $GLOBALS['_abilities'][]=$n; }
final class MAD4B_Cost_Source_Registry_V1 {
    public const OPTION = 'mad4b_cost_source_registry_v1';
    public static function manageable():bool { return current_user_can('manage_options'); }
    public static function validKey($v):bool { return is_string($v)&&preg_match('/^[a-zA-Z0-9_:-]{1,100}$/D',$v)===1; }
    public static function mappings():array { return get_option(self::OPTION,[]); }
}
require_once dirname(__DIR__) . '/modules/commerce/native-pricing-admin/mad4b-dynamic-field-mapping-rest-v1.php';
require_once dirname(__DIR__, 2) . '/mad4b-jetengine/modules/functional-modes/class-dynamic-pricing-control-rest.php';
MAD4B_Dynamic_Pricing_Control_REST_V1::boot();

$GLOBALS['_opts']['mad4b_cost_source_registry_v1'] = [
    'legacy_key' => ['kind'=>'post_type','slug'=>'property-rates','amount_field'=>'base_amount','currency_field'=>'currency','basis_field'=>'prop_price_unit'],
    'mapped_key' => ['kind'=>'post_type','slug'=>'property-rates','schema_fingerprint'=>'fp123','field_map'=>['amount'=>['path'=>'base_amount'],'currency'=>['path'=>'currency']]],
];
$GLOBALS['_meta']['501:base_amount'] = '120';
$list = MAD4B_Dynamic_Field_Mapping_REST_V1::list_mappings();
assert($list['count']===2 && count($list['legacy_warnings'])===1 && $list['legacy_warnings'][0]['key']==='legacy_key', 'legacy warning expected');
$dry = MAD4B_Dynamic_Field_Mapping_REST_V1::write_mapped_fields(['mapping_key'=>'mapped_key','object_type'=>'post','object_id'=>501,'fields'=>['amount'=>'150'],'expected'=>['amount'=>'120'],'dry_run'=>true]);
assert(!is_wp_error($dry) && $dry['status']==='dry_run_ok' && $GLOBALS['_meta']['501:base_amount']==='120', 'dry run failed');
$cas = MAD4B_Dynamic_Field_Mapping_REST_V1::write_mapped_fields(['mapping_key'=>'mapped_key','object_type'=>'post','object_id'=>501,'fields'=>['amount'=>'150'],'expected'=>['amount'=>'999']]);
assert(is_wp_error($cas) && $cas->get_error_code()==='cas_conflict', 'CAS conflict expected');
$unm = MAD4B_Dynamic_Field_Mapping_REST_V1::write_mapped_fields(['mapping_key'=>'mapped_key','object_type'=>'post','object_id'=>501,'fields'=>['evil_key'=>'1']]);
assert(is_wp_error($unm) && $unm->get_error_code()==='unmapped_semantic_field', 'unmapped rejection expected');
$wr = MAD4B_Dynamic_Field_Mapping_REST_V1::write_mapped_fields(['mapping_key'=>'mapped_key','object_type'=>'post','object_id'=>501,'fields'=>['amount'=>'155','currency'=>'USD'],'expected'=>['amount'=>'120']]);
assert(!is_wp_error($wr) && $wr['status']==='written' && $wr['readback']['amount']==='155' && $GLOBALS['_meta']['501:currency']==='USD', 'write + readback failed');
$st = MAD4B_Dynamic_Pricing_Control_REST_V1::status();
assert($st['status']==='ok' && in_array('dynamic-pricing-controls', $st['options_slugs'], true), 'pricing control status failed');
echo "DYNAMIC_FIELD_MAPPING_AND_PRICING_CONTROL_HERMETIC_PASS\n";
