<?php
/**
 * Original Provider Field Intelligence read-only field catalog, source-only
 * PHP7.4 and PHP8.5. Synthetic WP meta, JetEngine and WPML declarations.
 * No customer metadata values, secrets, DB writes, media edits or web requests.
 */
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
$GLOBALS['field_admin']=false;
$GLOBALS['field_site_ready']=true;
$GLOBALS['field_routes']=[];
$GLOBALS['field_hooks']=[];
$GLOBALS['field_values_read']=0;
class WP_Error{
 private $code;public function __construct($c,$message=''){$this->code=$c;}
 public function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action($hook,$cb,$priority=10){$GLOBALS['field_hooks'][$hook]=$cb;}
function register_rest_route($namespace,$route,$cfg){
 $GLOBALS['field_routes'][$namespace.$route]=$cfg;
}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['field_admin'];}
function rest_ensure_response($r){return $r;}
function wp_json_encode($data,$flags=0){return json_encode($data,$flags);}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function post_type_exists($type){return in_array($type,['post','tours-and-activities','destinations'],true);}
function get_post_type_object($slug){return post_type_exists($slug)?(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>$slug]]:null;}
function get_taxonomy($slug){return taxonomy_exists($slug)?(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>$slug]]:null;}
function get_post_types($args=[],$output='names'){return ['post'=>(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Post']],'tours-and-activities'=>(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Tour']],'destinations'=>(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Destination']]];}
function get_taxonomies($args=[],$output='names'){return ['destinations'=>(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Destination']]];}
function get_post($id){
 return (int)$id===77?(object)['ID'=>77,'post_type'=>'tours-and-activities']:null;
}
function get_post_thumbnail_id($id){return (int)$id===77?12:0;}
function get_post_meta($id,$key,$single=true){
 if((int)$id===12 && $key==='_wp_attachment_image_alt')return '';
 if($key==='rank_math_title')return 'Localized Nile Review';
 if($key==='rank_math_description')return 'Editorial itinerary summary';
 return '';
}
function get_attached_file($id){return '/__mad4b_nonexistent_ci_media__/image.jpg';}
function taxonomy_exists($name){return $name==='destinations';}
function get_registered_meta_keys($type,$name){return $GLOBALS['fixture_core_override']??[
 'rank_math_title'=>['type'=>'string','show_in_rest'=>false],
 '_elementor_data'=>['type'=>'string','show_in_rest'=>false],
 'hero_image'=>['type'=>'integer','show_in_rest'=>true],
 'client_secret'=>['type'=>'string','show_in_rest'=>true],
 'gallery'=>['type'=>'array','show_in_rest'=>false],
 '_wp_attachment_image_alt'=>['type'=>'string','show_in_rest'=>true],
 '_thumbnail_id'=>['type'=>'integer','show_in_rest'=>false],
];}
function get_option($name,$default=[]){
 return $name==='icl_sitepress_settings'?['custom_posts_sync_option'=>['attachment'=>1],
   'custom_fields_translation'=>['rank_math_title'=>2]]:$default;
}
function apply_filters($hook,$value,$context=null){
 if($hook==='wpml_active_languages')return [
 'en'=>['name'=>'English'],'es'=>['name'=>'Spanish']];
 if($hook==='mad4b/field_mapping_discovery/contexts')return $GLOBALS['fixture_field_mapping_contexts']??[];
 if($hook==='mad4b/field_mapping_discovery/schema_adapters')return $GLOBALS['fixture_field_mapping_adapters']??[];
 if($hook==='mad4b/cost_source/basis_definitions')return array_merge((array)$value,['per_guide_shift'=>'Per guide shift']);
 if($hook==='mad4b/provider_field_intelligence/adapters')return $GLOBALS['fixture_extension_override']??[
 'vendor_one'=>[
  'banner_image'=>['field_type'=>'image'],
  'client_secret'=>['field_type'=>'text'],
  'rank_math_title'=>['field_type'=>'image']
 ]];
 return $value;
}
class MockFields {
 public function get_fields_for_context($context,$object){
  if(isset($GLOBALS['fixture_jet_override']))return $GLOBALS['fixture_jet_override'];
  if($object==='destinations')return $context==='taxonomy'
   ?[['name'=>'term_marker','type'=>'text'],['name'=>'shared_marker','type'=>'number']]
   :[['name'=>'post_marker','type'=>'text'],['name'=>'shared_marker','type'=>'text']];
  if($object==='post')return [];
  return $context==='post_type'?($this->get_registered_fields()[$object]??[]):[];
 }

 public function get_registered_fields(){return [
 'destinations'=>[['name'=>'post_marker','type'=>'text'],['name'=>'term_marker','type'=>'text'],['name'=>'shared_marker','type'=>'number']],
 'tours-and-activities'=>[
  ['name'=>'hero_image','type'=>'media','id'=>14,'show_in_rest'=>true],
  ['name'=>'nile_gallery','type'=>'gallery','id'=>15,'repeater-fields'=>[
   ['name'=>'gallery_photo'],['name'=>'session_token']]],
  ['name'=>'schedule','type'=>'repeater','repeater-fields'=>[
   ['name'=>'day','type'=>'number'],
   ['name'=>'label','type'=>'text'],
   ['name'=>'duplicate','type'=>'text'],['name'=>'duplicate','type'=>'number'],
   ['name'=>'section','type'=>'html','object_type'=>'html'],
   ['name'=>'client_secret','type'=>'text'],
   ['name'=>'nested','type'=>'repeater','repeater-fields'=>[['name'=>'label','type'=>'text']]],
  ]],
  ['name'=>'supplier_amount','type'=>'number','id'=>21],
  ['name'=>'supplier_currency','type'=>'select','id'=>22],
  ['name'=>'supplier_unit','type'=>'select','id'=>23],
  ['name'=>'supplier_role','type'=>'select','id'=>24],
  ['name'=>'client_secret','type'=>'text'],
 ]];}
}
class MockJetEngine {
 public $meta_boxes;public function __construct(){$this->meta_boxes=new MockFields();}
}
function jet_engine(){return new MockJetEngine();}
class MockSitepress {
 public function get_custom_fields_translation_settings($flag){
  return $flag===2?['rank_math_title','_wp_attachment_image_alt','hero_image']:[];
 }
}
$GLOBALS['sitepress']=new MockSitepress();
class MockWPDB {
 public $termmeta='wp_termmeta';
 public $term_taxonomy='wp_term_taxonomy';
 public $postmeta='wp_postmeta';
 public $posts='wp_posts';
 public $last_error='';
 public function prepare($sql,...$args){return $sql;}
 public function get_results($query,$style=null){return [
  ['meta_key'=>'hero_image','c'=>'7'],
  ['meta_key'=>'wp_password','c'=>'33'],
  ['meta_key'=>'_thumbnail_id','c'=>'17'],
  ['meta_key'=>'rank_math_description','c'=>'9'],
  ['meta_key'=>'provider_client_token','c'=>'19'],
 ];}
}
$GLOBALS['wpdb']=new MockWPDB();
class MAD4B_SCP_Site_Profile {
 public static function status(){return [
  'site_uuid'=>'12345678-1234-4123-8123-123456789abc',
  'origin_match'=>$GLOBALS['field_site_ready'],
  'environment_match'=>true,'deployment_binding_match'=>true,
  'environment'=>'production'];}
}
function ff_assert($cond,$message){
 if(!$cond)throw new RuntimeException('FAIL PROVIDER FIELD INTELLIGENCE: '.$message);
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-field-mapping-discovery-v1.php';
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-provider-field-intelligence.php';
$c='MAD4B_SCP_Provider_Field_Intelligence';
$c::rest_route();
$route=$GLOBALS['field_routes']['mad4b/v1/provider-fields']??null;
ff_assert(is_array($route)&&$route['methods']==='GET'
 && call_user_func($route['permission_callback'])===false,
 'Provider field inventory REST is admin-only, not publicly callable');
$GLOBALS['field_admin']=true;
ff_assert(call_user_func($route['permission_callback'])===true,
 'An authorized WordPress administrator may inspect registered field names');
$GLOBALS['field_admin']=false;
$bad=$c::discover(['object'=>'post','subtype'=>'foreign','limit'=>300]);
ff_assert($bad instanceof WP_Error && $bad->get_error_code()==='mad4b_provider_fields_unknown_object',
 'Only registered WordPress content types may be discovered');
$unknown=$c::discover(['object'=>'post','subtype'=>'tours-and-activities','db'=>'all']);
ff_assert($unknown instanceof WP_Error && $unknown->get_error_code()==='mad4b_provider_fields_invalid_input',
 'No arbitrary database or unsafe caller parameters accepted');
$GLOBALS['field_site_ready']=false;
$unbound=$c::discover(['object'=>'post','subtype'=>'tours-and-activities']);
ff_assert(is_array($unbound)&&$unbound['discovery_read_only']===true
 && $unbound['site_uuid']===null
 && $unbound['site_identity']['state']==='unbound_or_unverified'
 && $unbound['site_identity']['enrollment_required']===false
 && $unbound['mutations_performed']===false,
 'Schema discovery remains available without site enrollment and reports identity as unverified');
$GLOBALS['field_site_ready']=true;
ff_assert($c::discover()['subtype']==='post','Neutral default post model');
$r=$c::discover(['subtype'=>'tours-and-activities']);
ff_assert(is_array($r)
 && $r['discovery_read_only']===true && $r['mutations_performed']===false
 && $r['translation_changes_authorized']===false
 && $r['physical_media_copied']===false
 && $r['providers']['jetengine']['context_found']===true
 && $r['providers']['wpml']['attachment_translatable_configured']===true
 && $r['counts']['total']>3,
 'Original source must discover provider declarations without modifying them');
$rows=[];
foreach($r['fields'] as $field){$rows[$field['key']]=$field;
 ff_assert($field['authorizes_edit']===false
  && $field['authorizes_translation_write']===false
  && $field['translation_is_approved']===false,
  'An observed meta key cannot confer WordPress write or WPML translation rights');}
foreach(['client_secret','wp_password','provider_client_token'] as $secret)
 ff_assert(!isset($rows[$secret]),'Discovered source secrets must be excluded from catalog');
ff_assert($rows['hero_image']['provider']==='jetengine'
 && $rows['hero_image']['is_media_field']===true
 && $rows['hero_image']['wpml_translation']==='translate',
 'JetEngine image field metadata plus WPML configuration are observations, not approvals');
ff_assert($rows['rank_math_title']['provider']==='wordpress_registered'
 && $rows['rank_math_title']['is_seo_field']===true
 && $rows['rank_math_title']['field_type']==='string',
 'Untrusted extension cannot replace WordPress canonical field type');
$media=$c::media_field_names('tours-and-activities');
ff_assert(in_array('hero_image',$media,true)
 && in_array('nile_gallery',$media,true)
 && !in_array('_thumbnail_id',$media,true)
 && !in_array('banner_image',$media,true),
 'Only JetEngine-registered media fields can participate in guarded galleries');
$limited=$c::discover(['subtype'=>'tours-and-activities','limit'=>2,'only_media'=>true]);
ff_assert($limited['counts']['returned']===2
 && $limited['counts']['filtered']>=2
 && $limited['enumeration_complete']===false,
 'Partial pagination must not falsely certify full field enumeration');
ff_assert($GLOBALS['field_values_read']===0,
 'Read-only inventory must never load private metadata values');
$locale=$c::locale_media_audit(77);
ff_assert($locale['complete']===true
 && $locale['languages_with_posts']===1
 && $locale['featured_alt_missing']===1
 && $locale['locales'][0]['featured_alt_length']===0
 && $locale['locales'][0]['featured_asset_exists']===false
 && $locale['photo_subject_verified']===false
 && $locale['alt_text_generated']===false
 && $locale['translation_data_written']===false
 && $locale['media_binary_duplicated']===false,
 'Locale audit must report missing alt without inventing images, captions or WPML approval');
$GLOBALS['field_site_ready']=false;
$other_site=$c::locale_media_audit(77);
ff_assert($other_site['complete']===false
 && $other_site['error']==='site_identity_unverified',
 'Read-only locale audit cannot inspect unbound company site data');
$GLOBALS['field_site_ready']=true;
ff_assert($GLOBALS['field_values_read']===0,
 'No private meta values were enumerated during locale field discovery');
echo "PROVIDER_FIELDS_SITE_PHP74: PASS original REST, field rights, locale audit and no write\n";// Audited positive exit marker; all denial checks must complete first.
echo "PROVIDER_FIELDS_SITE_PHP74: PASS\n";

$post=$c::discover(['object'=>'post','subtype'=>'destinations']);
$term=$c::discover(['object'=>'term','subtype'=>'destinations']);
$pr=array_column($post['fields'],null,'key');$tr=array_column($term['fields'],null,'key');
ff_assert(isset($pr['post_marker'])&&!isset($pr['term_marker'])&&$pr['shared_marker']['field_type']==='text','post fields isolated from same-slug taxonomy');
echo "PASS typed post context
";
ff_assert(isset($tr['term_marker'])&&!isset($tr['post_marker'])&&$tr['shared_marker']['field_type']==='number','taxonomy fields isolated from same-slug post type');
echo "PASS typed taxonomy context
";
ff_assert($pr['shared_marker']['storage']==='post_meta'&&$tr['shared_marker']['storage']==='term_meta','native object kind retains distinct storage families');
echo "PASS separate storage families
";
ff_assert($post['providers']['jetengine']['context_basis']==='native_typed_context'&&$term['providers']['jetengine']['context_basis']==='native_typed_context','typed declaration provenance exposed');
echo "PASS native context provenance
";

class FixtureCustomMetaManager {
 public static $fixture;
 public $storages=[];
 public static function instance(){return self::$fixture;}
}
class_alias('FixtureCustomMetaManager','Jet_Engine\CPT\Custom_Tables\Manager');
FixtureCustomMetaManager::$fixture=new FixtureCustomMetaManager;
FixtureCustomMetaManager::$fixture->storages=[
 ['object_type'=>'post','object_slug'=>'tours-and-activities','fields'=>['hero_image','nile_gallery']],
 ['object_type'=>'post','object_slug'=>'destinations','fields'=>['post_marker']],
];
$r=$c::discover(['subtype'=>'tours-and-activities']);
$rows=array_column($r['fields'],null,'key');
ff_assert($rows['hero_image']['storage_mode_candidate']==='custom_meta_columns'&&$rows['hero_image']['storage_verified']===false,'custom storage registry overrides conventional storage candidate only');
echo "PASS custom storage candidate
";
ff_assert($rows['hero_image']['observed_records']===7&&$rows['hero_image']['observed_storage']==='post_meta','legacy row counts retain exact source');
echo "PASS conventional observation provenance
";
ff_assert($rows['rank_math_title']['storage_mode_candidate']==='post_meta'&&!$r['enumeration_complete'],'other fields remain conventional and custom inventory is incomplete');
echo "PASS partial physical coverage
";
$r=$c::discover(['object'=>'term','subtype'=>'destinations']);$rows=array_column($r['fields'],null,'key');
ff_assert($rows['term_marker']['storage_mode_candidate']==='term_meta','post storage does not bleed into taxonomy');
echo "PASS typed storage isolation
";
FixtureCustomMetaManager::$fixture->storages[]=['object_type'=>'post','object_slug'=>'tours-and-activities','fields'=>['hero_image']];
$r=$c::discover(['subtype'=>'tours-and-activities']);$rows=array_column($r['fields'],null,'key');
ff_assert($rows['hero_image']['storage_mode_candidate']==='unresolved'&&!$r['enumeration_complete'],'multiple registered stores are ambiguous');
echo "PASS ambiguous storage registry
";

$r=$c::discover(['subtype'=>'tours-and-activities']);$rows=array_column($r['fields'],null,'key');
$nested=$rows['schedule']['nested_field_observation']??[];
ff_assert($nested['state']==='partial'&&$nested['ambiguous_count']===1,'ambiguous nested field identified: '.json_encode($nested));
echo "PASS nested ambiguity
";
$children=array_column($nested['items'],null,'name');
ff_assert($children['day']['path']===['schedule','day']&&$children['day']['field_type']==='number'&&$children['day']['independent_storage']===false,'nested field retains parent storage scope');
echo "PASS nested parent scope
";
ff_assert(!isset($children['duplicate'])&&!isset($children['section'])&&!isset($children['client_secret'])&&!isset($rows['day']),'nested fields never become separate catalog keys');
echo "PASS nested field exclusions
";
ff_assert($children['nested']['children'][0]['path']===['schedule','nested','label']&&$children['label']['path']===['schedule','label'],'same child name remains scoped by ancestry');
echo "PASS nested ancestry
";
ff_assert($rows['nile_gallery']['nested_field_observation']['state']==='non_repeater_review','non-repeater nested declaration not treated as native repeater');
echo "PASS non-repeater shape review
";

FixtureCustomMetaManager::$fixture->storages=[];
$r=$c::discover(['subtype'=>'tours-and-activities']);
ff_assert(!$r['enumeration_complete']&&in_array('nested_definition_incomplete',$r['enumeration_incomplete_reasons']??[],true),'nested ambiguity included in coverage');
echo "PASS nested coverage
";
$r=$c::discover(['subtype'=>'post']);
ff_assert($r['enumeration_complete']&&$r['enumeration_incomplete_reasons']===[],'observed complete bounded default scope');
echo "PASS complete bounded scope
";
$GLOBALS['fixture_jet_override']=array_fill(0,501,['name'=>'fixture_repeat','type'=>'text']);
$r=$c::discover(['subtype'=>'post']);
ff_assert(!$r['enumeration_complete']&&in_array('jetengine_definition_limit',$r['enumeration_incomplete_reasons'],true),'provider cap reported despite duplicate field names');
echo "PASS JetEngine cap
";
unset($GLOBALS['fixture_jet_override']);
$GLOBALS['fixture_core_override']=array_fill_keys(array_map(static fn($i)=>'fixture_'.$i,range(1,501)),['type'=>'string']);
$r=$c::discover(['subtype'=>'post','only_media'=>true]);
ff_assert(!$r['enumeration_complete']&&in_array('wordpress_definition_incomplete',$r['enumeration_incomplete_reasons'],true),'core cap survives output filtering');
echo "PASS WordPress cap
";
unset($GLOBALS['fixture_core_override']);
$GLOBALS['fixture_extension_override']=array_fill_keys(array_map(static fn($i)=>'fixture_vendor_'.$i,range(1,9)),['same_field'=>['field_type'=>'text']]);
$r=$c::discover(['subtype'=>'post']);
ff_assert(!$r['enumeration_complete']&&in_array('extension_inventory_incomplete',$r['enumeration_incomplete_reasons'],true),'extension adapter cap reported');
echo "PASS extension adapter cap
";
$GLOBALS['fixture_extension_override']=['fixture_vendor'=>array_fill_keys(array_map(static fn($i)=>'fixture_'.$i,range(1,121)),['field_type'=>'text'])];
$r=$c::discover(['subtype'=>'post']);
ff_assert(!$r['enumeration_complete']&&in_array('extension_inventory_incomplete',$r['enumeration_incomplete_reasons'],true),'extension field cap reported');
echo "PASS extension field cap
";
unset($GLOBALS['fixture_extension_override']);
$r=$c::discover(['subtype'=>'post','limit'=>1]);
ff_assert(!$r['enumeration_complete']&&in_array('response_limit',$r['enumeration_incomplete_reasons'],true),'response cap independently reported');
echo "PASS response cap
";


// Cost Registry is an independent consumer of the MAD4B Platform discovery API.
require dirname(__DIR__).'/wp-content/mu-plugins/mad4b-cost-source-registry-v1.php';
$schema=MAD4B_Cost_Source_Registry_V1::schema('post_type','tours-and-activities');
ff_assert(is_array($schema)&&$schema['contract']==='mad4b.field-mapping-discovery.v1'&&$schema['read_only']===true,
 'Cost Source Registry consumes the platform-owned field schema contract');
$mapping=['amount'=>'supplier_amount','currency'=>'supplier_currency','unit'=>'supplier_unit','cost_role'=>'supplier_role'];
$validated=MAD4B_Cost_Source_Registry_V1::validate_field_map('post_type','tours-and-activities',$mapping,$schema['schema_fingerprint']);
ff_assert(is_array($validated)&&$validated['field_map']['amount']['path']==='supplier_amount'
 &&$validated['field_map']['currency']['path']==='supplier_currency'
 &&$validated['schema_fingerprint']===$schema['schema_fingerprint'],
 'Custom JetEngine field names map to semantic cost roles without fixed meta keys');
$stale=MAD4B_Cost_Source_Registry_V1::validate_field_map('post_type','tours-and-activities',$mapping,str_repeat('0',64));
ff_assert(is_wp_error($stale)&&$stale->get_error_code()==='cost_schema_changed_refresh_mapping',
 'A stale JetEngine fingerprint cannot save a mapping');
$wrong=['amount'=>'supplier_currency'];
$bad=MAD4B_Cost_Source_Registry_V1::validate_field_map('post_type','tours-and-activities',$wrong,$schema['schema_fingerprint']);
ff_assert(is_wp_error($bad)&&$bad->get_error_code()==='cost_field_type_mismatch_amount',
 'Non-numeric fields cannot be mapped to Cost Amount');
$customCost=MAD4B_Cost_Source_Registry_V1::validate([
 'kind'=>'post_type','slug'=>'tours-and-activities','amount_field'=>'supplier_amount','relation_field'=>'',
 'currency'=>'CAD','basis'=>'per_guide_shift','currency_field'=>'supplier_currency','basis_field'=>'supplier_unit',
 'schema_fingerprint'=>$schema['schema_fingerprint'],'field_map'=>$mapping
]);
ff_assert(is_array($customCost)&&$customCost['currency']==='CAD'&&$customCost['basis']==='per_guide_shift',
 'ISO currencies and provider-registered cost units are not hardcoded to a short built-in list');
$nested=MAD4B_Cost_Source_Registry_V1::validate_field_map('post_type','tours-and-activities',['amount'=>'schedule.day'],$schema['schema_fingerprint']);
ff_assert(is_wp_error($nested)&&$nested->get_error_code()==='cost_field_not_selectable',
 'Repeater children cannot be mistaken for independently stored meta fields');
$platformBootstrap=file_get_contents(dirname(__DIR__).'/wp-content/plugins/mad4b-platform/mad4b-platform.php');
ff_assert(strpos($platformBootstrap,"require_once __DIR__.'/includes/class-mad4b-field-mapping-discovery-v1.php';")!==false
 && is_file(dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-field-mapping-discovery-v1.php')
 && !file_exists(dirname(__DIR__).'/wp-content/mu-plugins/mad4b-field-mapping-discovery-v1.php'),
 'MAD4B Platform owns the single discovery service; no duplicate MU engine remains');
echo "PASS shared Platform discovery consumed by Cost Source Registry\n";

// A plugin may contribute a new object family (such as a JetEngine CCT)
// through the central Platform adapter contract, without modifying the owner.
$GLOBALS['fixture_field_mapping_contexts']=[
 'guide-services'=>['kind'=>'cct','slug'=>'guide-services','label'=>'Guide Services','provider'=>'jetengine_cct']
];
$GLOBALS['fixture_field_mapping_adapters']=[
 'jetengine_cct'=>[
  'context_kind'=>'cct','context_slug'=>'guide-services','complete'=>true,
  'fields'=>['supplier_fee'=>['field_type'=>'number','storage'=>'jetengine_cct_row','independent_storage'=>true,'selectable'=>true]]
 ]
];
$adapterContexts=MAD4B_Field_Mapping_Discovery_V1::contexts();
ff_assert(isset($adapterContexts['cct:guide-services']),'Platform owner exposes third-party provider contexts');
$cctSchema=MAD4B_Field_Mapping_Discovery_V1::discover('cct','guide-services');
ff_assert(is_array($cctSchema)&&$cctSchema['enumeration_complete']===true
 &&$cctSchema['context_provider']==='jetengine_cct'
 &&$cctSchema['fields'][0]['key']==='supplier_fee'
 &&$cctSchema['fields'][0]['kind']==='number'
 &&$cctSchema['read_only']===true&&$cctSchema['values_read']===false,
 'A third-party CCT adapter can contribute typed schema without values or writes');
echo "PASS central Platform provider adapter contract\n";
