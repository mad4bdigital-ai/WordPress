<?php
/** Catalog Feed Mapper is a consumer of the MAD4B Platform field schema contract. */
define('ABSPATH', __DIR__ . '/');
class WP_Error { private $code; public function __construct($code){$this->code=$code;} public function get_error_code(){return $this->code;} }
function is_wp_error($value){return $value instanceof WP_Error;}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function apply_filters($name,$value,...$args){return $value;}
function absint($value){return abs((int)$value);}
function post_type_exists($slug){return $slug==='fixture-catalog-item';}
function taxonomy_exists($slug){return $slug==='fixture-catalog-group';}
function get_post_type_object($slug){return post_type_exists($slug)?(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Catalog Item']]:null;}
function get_taxonomy($slug){return taxonomy_exists($slug)?(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Catalog Group']]:null;}
function get_post_types($args=[],$output='objects'){return ['fixture-catalog-item'=>get_post_type_object('fixture-catalog-item')];}
function get_taxonomies($args=[],$output='objects'){return ['fixture-catalog-group'=>get_taxonomy('fixture-catalog-group')];}
function get_registered_meta_keys($type,$slug){return ['vendor_amount'=>['type'=>'number','show_in_rest'=>false]];}
class MCFM_Fixture_Meta_Boxes { public function get_fields_for_context($kind,$slug){return $kind==='post_type'&&$slug==='fixture-catalog-item'?[['name'=>'vendor_amount','type'=>'number'],['name'=>'vendor_currency','type'=>'select']]:[];} }
class MCFM_Fixture_JetEngine { public $meta_boxes; public function __construct(){$this->meta_boxes=new MCFM_Fixture_Meta_Boxes();} }
function jet_engine(){return new MCFM_Fixture_JetEngine();}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-field-mapping-discovery-v1.php';
$source=file_get_contents(dirname(__DIR__).'/wp-content/plugins/meta-catalog-feed-mapper-pro/meta-catalog-feed-mapper-pro.php');
$needle='function mcfm_get_shared_field_schema( $feed ) {';$start=strpos($source,$needle);if($start===false)throw new RuntimeException('MCFM_PLATFORM_SCHEMA_CONSUMER_MISSING');
$open=strpos($source,'{',$start);$depth=0;$end=null;for($i=$open;$i<strlen($source);$i++){if($source[$i]==='{')$depth++;elseif($source[$i]==='}'&&--$depth===0){$end=$i;break;}}
if($end===null)throw new RuntimeException('MCFM_SCHEMA_CONSUMER_UNBALANCED');
eval(substr($source,$start,$end-$start+1));
$schema=mcfm_get_shared_field_schema(['object_type'=>'post_type','object_key'=>'fixture-catalog-item']);
if(!is_array($schema)||$schema['contract']!=='mad4b.field-mapping-discovery.v1')throw new RuntimeException('MCFM_SCHEMA_CONTRACT_NOT_CONSUMED');
if(!MAD4B_Field_Mapping_Discovery_V1::field($schema,'vendor_currency'))throw new RuntimeException('JETENGINE_FIELD_NOT_SHARED');
if($schema['read_only']!==true||$schema['values_read']!==false||$schema['mutations_performed']!==false)throw new RuntimeException('MCFM_DISCOVERY_NOT_READ_ONLY');
if(strpos($source,"MAD4B_Field_Mapping_Discovery_V1::discover")===false||strpos($source,'mcfm_get_shared_field_schema( $feed )')===false)throw new RuntimeException('MCFM_DISCOVERY_CACHE_NOT_SCHEMA_BOUND');
echo "MCFM_PLATFORM_FIELD_SCHEMA: PASS\\n";
