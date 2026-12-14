<?php
/** Hermetic schema and actor contracts for the dynamic cost-source registry. */
define('ABSPATH',__DIR__);
class WP_Error { public function __construct(public string $code,public string $message=''){} public function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}
function add_filter(...$a){}
function apply_filters($hook,$value,...$args){return $value;}
function current_user_can($cap,...$args){return ($GLOBALS['caps'][$cap]??false);}
function get_post_type_object($slug){return (object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Fixture']];}
function get_taxonomy($slug){return null;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
$GLOBALS['caps']=['manage_options'=>true,'commerce_manage_pricing'=>true];
class MAD4B_Field_Mapping_Discovery_V1 {
 public static function discover($kind,$slug){
  if(!empty($GLOBALS['schema_blocked']))return new WP_Error('schema_unavailable');
  return ['schema_fingerprint'=>'fixture-schema-v1','contract'=>'fixture-field-schema.v1',
   'incomplete_reasons'=>$GLOBALS['incomplete']??[],'fields'=>[
    'amount'=>['path'=>'base_cost','field_id'=>1,'field_type'=>'number','kind'=>'number','selectable'=>true,'independent_storage'=>true,'source'=>'native','storage'=>'meta'],
    'currency'=>['path'=>'currency','field_id'=>2,'field_type'=>'text','kind'=>'scalar','selectable'=>true,'independent_storage'=>true,'source'=>'native','storage'=>'meta'],
    'unit'=>['path'=>'cost_unit','field_id'=>3,'field_type'=>'select','kind'=>'choice','selectable'=>true,'independent_storage'=>true,'source'=>'native','storage'=>'meta'],
    'blocked'=>['path'=>'computed_cost','field_id'=>4,'field_type'=>'number','kind'=>'number','selectable'=>false,'independent_storage'=>false,'source'=>'computed','storage'=>'virtual'],
   ]];
 }
 public static function field($schema,$path){return $schema['fields'][$path==='base_cost'?'amount':($path==='currency'?'currency':($path==='cost_unit'?'unit':'blocked'))]??null;}
 public static function contexts(){return [];}
}
require dirname(__DIR__).'/wp-content/mu-plugins/000-mad4b-pricing-page-context.php';
$registryFile=dirname(__DIR__).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-cost-source-registry-v1.php';
require $registryFile;
function expect($condition,$label){if(!$condition)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
function code_is($value,$code){return is_wp_error($value)&&$value->get_error_code()===$code;}
$c='MAD4B_Cost_Source_Registry_V1';
expect($c::manageable(),'admin and pricing capability required together');
$GLOBALS['caps']['commerce_manage_pricing']=false;
expect(!$c::manageable(),'missing pricing capability blocks management');
$GLOBALS['caps']['commerce_manage_pricing']=true;
$map=['amount'=>'base_cost','currency'=>'currency','unit'=>'cost_unit'];
$valid=$c::validate_field_map('post_type','fixture',$map,'fixture-schema-v1');
expect(is_array($valid)&&$valid['field_map']['amount']['path']==='base_cost','native dynamic field mapping accepted');
expect(code_is($c::validate_field_map('post_type','fixture',$map,'stale-fingerprint'),'cost_schema_changed_refresh_mapping'),'stale schema fingerprint rejected');
$GLOBALS['incomplete']=['taxonomy_inventory_incomplete'];
expect(code_is($c::validate_field_map('post_type','fixture',$map,'fixture-schema-v1'),'cost_schema_discovery_incomplete'),'incomplete schema blocks mapping');
$GLOBALS['incomplete']=[];
expect(code_is($c::validate_field_map('post_type','fixture',['amount'=>'computed_cost'],'fixture-schema-v1'),'cost_field_not_selectable'),'computed or non-independent field rejected');
expect(code_is($c::validate_field_map('post_type','fixture',['amount'=>'currency'],'fixture-schema-v1'),'cost_field_type_mismatch_amount'),'wrong amount field type rejected');
$validInput=['kind'=>'post_type','slug'=>'fixture','amount_field'=>'base_cost','relation_field'=>'',
 'currency'=>'USD','basis'=>'per_person','currency_field'=>'currency','basis_field'=>'cost_unit',
 'field_map'=>$map,'schema_fingerprint'=>'fixture-schema-v1'];
$normalized=$c::validate($validInput);
expect(is_array($normalized)&&$normalized['role']==='unverified_cost_reference','valid dynamic mapping remains an unverified reference');
$missingAmount=$validInput;$missingAmount['field_map']=['currency'=>'currency'];
expect(code_is($c::validate($missingAmount),'cost_amount_field_required'),'amount mapping remains mandatory');
$source=file_get_contents($registryFile);
foreach(['GET_LOCK(%s,0)','try{','update_option(self::OPTION,$all,false)','get_option(self::OPTION,[])!==$all','RELEASE_LOCK(%s)'] as $token)
 expect(strpos($source,$token)!==false,'save path preserves lock and readback invariant: '.$token);
echo "COST_SOURCE_REGISTRY_MAPPING_CONTRACT: PASS".PHP_EOL;
