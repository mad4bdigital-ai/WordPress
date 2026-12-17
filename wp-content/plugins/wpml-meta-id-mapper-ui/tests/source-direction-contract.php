<?php
// Isolated contract for the actual mapper and source recovery.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) { exit; }
define('ABSPATH', __DIR__);
define('ICL_SITEPRESS_VERSION', 'test');
define('WPML_COPY_CUSTOM_FIELD', 1);
class WP_Post {
    public $post_type;
    public $post_status = 'publish';
    public function __construct($type) { $this->post_type = $type; }
}
class WP_Term {
    public $taxonomy = 'destinations';
    public $term_id;
    public $term_taxonomy_id;
    public static function get_instance($id, $taxonomy = null) {
        if (!in_array($id,[31,32],true) || $taxonomy !== 'destinations') return null;
        $term = new self();
        $term->term_id = $id;
        $term->term_taxonomy_id = $id+100;
        if (!empty($GLOBALS['bad_term_identity']) && $id===32) $term->term_id=31;
        return $term;
    }
}
function get_term($id,$taxonomy='') { return WP_Term::get_instance(31,$taxonomy); }
class WP_Error {
    public $code;
    public function __construct($code) { $this->code = $code; }
}
function add_action(...$args) {}
function add_filter($hook,$cb,...$args) { $GLOBALS['test_filters'][$hook] = $cb; }
function get_post($id) {
    return in_array((int)$id,[1,2],true) ? new WP_Post('tour') :
        (in_array((int)$id,[10,20],true) ? new WP_Post('destination') : null);
}
function get_post_type($id) { $p=get_post($id); return $p ? $p->post_type : false; }
function get_option($key,$default=false) {
    if ($key==='wpml_meta_id_mapper_repeater_rules') return $GLOBALS['repeater_rules']??$default;
    if ($key==='icl_sitepress_settings') return ['translation-management'=>['custom_fields_translation'=>($GLOBALS['audit_preferences']??['provider_reference'=>($GLOBALS['provider_copy']??1)])]];
    return $key==='wpml_meta_id_mapper_rules' ? [[
        'post_type'=>'tour','meta_key'=>'linked_destination','type'=>'post',
        'object_type'=>'destination','storage_mode'=>'id'
    ]] : $default;
}
function sanitize_key($v) { return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$v)); }
function sanitize_text_field($v) { return (string)$v; }
function absint($v) { return abs((int)$v); }
function maybe_unserialize($v) { return $v; }
function wp_is_post_revision($id) { return false; }
function wp_is_post_autosave($id) { return false; }
function get_post_meta($id,$key='',$single=true) {
    if (isset($GLOBALS['test_store'])) {
        if ($key==='') {
            $rows=$GLOBALS['test_store'][$id]??[];
            if (!empty($GLOBALS['physical_meta_fixture'])) foreach ($rows as &$values) $values=array_map('maybe_serialize',$values);
            return $rows;
        }
        $rows=$GLOBALS['test_store'][$id][$key]??[];
        if (!$single && $key==='price' && $id==1 && isset($GLOBALS['scalar_price'])) return $GLOBALS['scalar_price'];
        return $single?($rows[0]??''):$rows;
    }
    return (int)$id===1 && $key==='linked_destination' ? '10' : '';
}
function wp_slash($value) { return $value; }
function update_post_meta($id,$key,$value,$previous='') {
    if ($id!==2 || count($GLOBALS['test_store'][$id][$key]??[])!==1 ||
        $GLOBALS['test_store'][$id][$key][0]!==$previous) {
        throw new RuntimeException('unexpected write or missing exact old value');
    }
    $GLOBALS['test_writes'][]=[$id,$key,$previous,$value];
    $GLOBALS['test_store'][$id][$key]=[$value];
    return true;
}
function home_url($path='') { return 'https://test.invalid'.$path; }
function apply_filters($hook,$value,...$args) {
    $lang = static function($id) { return in_array((int)$id,[1,10,131],true) ? 'en' : 'fr'; };
    if ($hook==='wpml_default_language') return 'en';
    if ($hook==='wpml_is_translated_post_type') return $GLOBALS['provider_translated']??true;
    if ($hook==='wpml_is_translated_taxonomy') return $args[0]==='destinations'?true:null;
    if ($hook==='wpml_post_language_details') {
        $l=$lang($args[0]);
        return ['language_code'=>$l,'source_language_code'=>$l==='en'?null:'en'];
    }
    if ($hook==='wpml_element_language_details') return (object)['language_code'=>$lang($args[0]['element_id'])];
    if ($hook==='wpml_object_id') {
        if ($args[0]==='destinations') return $args[2]==='fr'?32:31;
        if ($args[0]!=='destination') return null;
        if (!empty($GLOBALS['missing_reference'])) return null;
        return $args[2]==='fr'?20:10;
    }
    if ($hook==='wpml_element_trid') return $args[1]==='tax_destinations'?300:($args[1]==='post_destination'?200:100);
    if ($hook==='wpml_get_element_translations') {
        $ids=$args[0]===300?[131,132]:($args[0]===200?[10,20]:[1,2]);
        return [
            (object)['element_id'=>$ids[0],'language_code'=>'en','source_language_code'=>null],
            (object)['element_id'=>$ids[1],'language_code'=>'fr','source_language_code'=>'en']
        ];
    }
    if ($hook==='wpml_meta_id_mapper_repeater_identity_key') return $GLOBALS['stable_key']??'';
    if (isset($GLOBALS['test_filters'][$hook])) return ($GLOBALS['test_filters'][$hook])($value,...$args);
    return $value;
}
require dirname(__DIR__).'/wpml-meta-id-mapper-ui.php';
new WPML_Meta_ID_Mapper_UI();
$mapped=apply_filters('wpml_sync_custom_field_copied_value','10',1,2,'linked_destination',[]);
if ($mapped!=='20') { fwrite(STDERR,"Native filter direction mismatch\n"); exit(1); }
echo "PASS native source -> translated target reference\n";
$plan=WPML_Meta_ID_Mapper_Source_Recovery::assess(2,'linked_destination');
if (!is_array($plan) || $plan['mapped_id']!==20 || $plan['source_id']!==1 || $plan['target_language']!=='fr') {
    fwrite(STDERR,"Source recovery direction mismatch\n"); exit(1);
}
echo "PASS existing source recovery uses native filter argument order\n";


$mapper=new WPML_Meta_ID_Mapper_UI();
$method=new ReflectionMethod($mapper,'project_repeater_references');
$method->setAccessible(true);
$fields=[['meta_key'=>'itinerary_destination','type'=>'post','object_type'=>'destination']];
$source=['item-0'=>['title'=>'English title','destination'=>'10','description'=>'English description']];
$target=['item-0'=>['title'=>'Titre français','destination'=>'10','description'=>'Texte français']];
$expected=$target;
$expected['item-0']['destination']='20';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==$expected) {
    fwrite(STDERR,"Repeater local content preservation failed\n"); exit(1);
}
echo "PASS configured repeater reference projection preserves translated text\n";
if ($method->invoke($mapper,$source,[],'itinerary',$fields,'fr','en')!==null ||
    $method->invoke($mapper,$source,['item-1'=>$target['item-0']],'itinerary',$fields,'fr','en')!==null) {
    fwrite(STDERR,"Repeater structural mismatch was not held\n"); exit(1);
}
echo "PASS missing or mismatched repeater rows require review\n";
$source['item-0']['itinerary_destination']='10';
$target['item-0']['itinerary_destination']='10';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==null) {
    fwrite(STDERR,"Ambiguous repeater field aliases were accepted\n"); exit(1);
}
echo "PASS ambiguous repeater field aliases require review\n";

$reference=new ReflectionMethod($mapper,'project_reference_value');
$reference->setAccessible(true);
$got=$reference->invoke($mapper,['10','10|10','10,10'],'post','destination','fr');
if ($got!==['ok'=>true,'value'=>['20','20|20','20,20']]) exit(1);
echo "PASS exact typed array and delimited references\n";
if (get_term(32,'destinations')->term_id!==31 ||
    $reference->invoke($mapper,'31','term','destinations','fr')!==['ok'=>true,'value'=>'32']) exit(1);
echo "PASS typed term reference verifies raw target identity despite language filtering\n";
$GLOBALS['bad_term_identity']=true;
if ($reference->invoke($mapper,'31','term','destinations','fr')['ok']) exit(1);
unset($GLOBALS['bad_term_identity']);
echo "PASS inconsistent raw target identity fails closed\n";
$GLOBALS['missing_reference']=true;
if ($reference->invoke($mapper,'10','post','destination','fr')['ok']) exit(1);
echo "PASS missing translated reference is held\n";
$GLOBALS['missing_reference']=false;
$source=['item-0'=>['uid'=>'a','destination'=>'10','title'=>'EN A'],'item-1'=>['uid'=>'b','destination'=>'10','title'=>'EN B']];
$target=['item-0'=>['uid'=>'a','destination'=>'10','title'=>'FR A'],'item-1'=>['uid'=>'b','destination'=>'10','title'=>'FR B']];
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==null) exit(1);
echo "PASS positional multi-row identity is insufficient\n";
$GLOBALS['stable_key']='uid';
$expected=$target;
$expected['item-0']['destination']='20';
$expected['item-1']['destination']='20';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==$expected) exit(1);
$target['item-0']['uid']='b';
$target['item-1']['uid']='a';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==null) exit(1);
echo "PASS provider stable row keys required and reordered rows held\n";


class NativeSchemaFixture {
    public function get_meta_fields_for_object($type) {
        $field=['name'=>'provider_reference','object_type'=>'field','type'=>'posts',
            'search_post_type'=>['destination'],'is_multiple'=>true];
        if (!empty($GLOBALS['provider_multi_type'])) $field['search_post_type'][]='tour';
        return !empty($GLOBALS['provider_duplicate']) ? [$field,$field] : [$field];
    }
}
function jet_engine() {
    return (object)['meta_boxes'=>new NativeSchemaFixture(),
        'relations'=>$GLOBALS['relation_manager']??null, 'options_pages'=>$GLOBALS['options_manager']??null];
}
function taxonomy_exists($type) { return $type==='destinations'; }
function is_serialized($value) { return is_string($value) && preg_match('/^a:\d+:/D',$value); }
function post_type_exists($type) { return in_array($type,['tour','destination'],true); }

$native=WPML_Meta_ID_Mapper_Provider_Schema::fields('tour');
if (($native['provider_reference']['state']??null)!=='typed_reference_candidate') exit(1);
if (apply_filters('wpml_sync_custom_field_copied_value',['10'],1,2,'provider_reference',[])!==['20']) exit(1);
echo "PASS discover provider reference and map native Copy without manual rule\n";
$GLOBALS['provider_translated']=false;
if (apply_filters('wpml_sync_custom_field_copied_value',['10'],1,2,'provider_reference',[])!==['10']) exit(1);
echo "PASS shared provider references preserved\n";
$GLOBALS['provider_translated']=true;
$GLOBALS['provider_copy']=2;
if (apply_filters('wpml_sync_custom_field_copied_value',['10'],1,2,'provider_reference',[])!==['10']) exit(1);
echo "PASS non-Copy configuration not expanded\n";
$GLOBALS['provider_copy']=1;
$GLOBALS['provider_duplicate']=true;
if (WPML_Meta_ID_Mapper_Provider_Schema::configured_copy_candidate('tour','provider_reference')!==null) exit(1);
echo "PASS ambiguous provider definitions held\n";
$GLOBALS['provider_duplicate']=false;
$GLOBALS['provider_multi_type']=true;
if (WPML_Meta_ID_Mapper_Provider_Schema::configured_copy_candidate('tour','provider_reference')!==null) exit(1);
echo "PASS multiple reference types require explicit policy\n";
$GLOBALS['provider_multi_type']=false;
$GLOBALS['missing_reference']=true;
if (apply_filters('wpml_sync_custom_field_copied_value',['10'],1,2,'provider_reference',[])!==['10']) exit(1);
echo "PASS unresolved translation leaves native result unchanged\n";


$GLOBALS['missing_reference']=false;
$GLOBALS['repeater_rules']=[['post_type'=>'tour','repeater_base'=>'itinerary',
    'sub_fields'=>[['meta_key'=>'itinerary_destination','type'=>'post','object_type'=>'destination']]]];
$apply=new ReflectionMethod($mapper,'apply_repeater_rules_for_post');
$apply->setAccessible(true);
$source=['item-0'=>['destination'=>'10','title'=>'English']];
$target=['item-0'=>['destination'=>'10','title'=>'Français']];
$GLOBALS['test_store']=[
    1=>['itinerary'=>[$source],'itinerary_destination'=>['10']],
    2=>['itinerary'=>[$target],'itinerary_destination'=>['10']],
];
$before=$GLOBALS['test_store'];
$GLOBALS['test_writes']=[];
$expected=$target;
$expected['item-0']['destination']='20';
if (!$apply->invoke($mapper,2,'fr','en') || count($GLOBALS['test_writes'])!==2 ||
    $GLOBALS['test_store'][1]!==$before[1] ||
    $GLOBALS['test_store'][2]!==['itinerary'=>[$expected],'itinerary_destination'=>['20']]) exit(1);
echo "PASS actual repeater storage writes preserve source and local text with old-value matching\n";
if ($apply->invoke($mapper,2,'fr','en') || count($GLOBALS['test_writes'])!==2) exit(1);
echo "PASS repeated storage synchronization is idempotent\n";
$GLOBALS['test_store']=$before;
$GLOBALS['test_store'][1]['itinerary_destination']=['10','10'];
$GLOBALS['test_store'][2]['itinerary_destination']=['10','20'];
$GLOBALS['test_writes']=[];
$apply->invoke($mapper,2,'fr','en');
if (count($GLOBALS['test_writes'])!==1 || $GLOBALS['test_writes'][0][1]!=='itinerary' ||
    $GLOBALS['test_store'][2]['itinerary_destination']!==['10','20']) exit(1);
echo "PASS flattened multi-row storage is preserved without row identity\n";
$GLOBALS['test_store']=$before;
$GLOBALS['missing_reference']=true;
$GLOBALS['test_writes']=[];
if ($apply->invoke($mapper,2,'fr','en') || $GLOBALS['test_writes'] || $GLOBALS['test_store']!==$before) exit(1);
echo "PASS unresolved reference performs no storage mutation\n";


class RelationDefinitionFixture {
    public $rows=[];
    public function get_raw() { return $this->rows; }
}
class RelationManagerFixture {
    public $data;
    public function __construct() { $this->data=new RelationDefinitionFixture(); }
    public function get_active_relations($id) { return $id===7?null:new stdClass(); }
}
$manager=new RelationManagerFixture();
$GLOBALS['relation_manager']=$manager;
$GLOBALS['provider_translated']=true;
function relation_row($id,$parent,$child,$extra=[],$fields=[]) {
    return ['id'=>$id,'args'=>json_encode(array_merge(['parent_object'=>$parent,
        'child_object'=>$child,'type'=>'one_to_many'],$extra)), 'meta_fields'=>$fields];
}
$manager->data->rows=[
    relation_row(1,'posts::tour','terms::destinations'),
    relation_row(2,'posts::tour','cct::unknown'),
    relation_row(3,'posts::tour','posts::destination',['parent_rel'=>1]),
    relation_row(4,'posts::tour','posts::destination',[],[['name'=>'weight','type'=>'number']]),
    relation_row(5,'posts::tour','posts::destination'),
    relation_row(5,'posts::destination','posts::tour'),
    relation_row(7,'posts::tour','posts::destination'),
    ['id'=>8,'args'=>'invalid'],
];
$report=WPML_Meta_ID_Mapper_Provider_Schema::relations();
$rows=array_column($report['relations'],null,'relation_id');
if (count($rows)!==7 || $report['write_qualified'] || $report['mutation_performed'] ||
    $rows[1]['state']!=='translation_policy_review_required' ||
    $rows[1]['child']['scope']!=='translated' ||
    $rows[2]['state']!=='endpoint_scope_unresolved' ||
    $rows[3]['state']!=='dependency_or_metadata_review_required' ||
    $rows[4]['state']!=='dependency_or_metadata_review_required' ||
    $rows[5]['state']!=='definition_ambiguous' ||
    $rows[7]['state']!=='runtime_relation_unavailable' ||
    $rows[8]['state']!=='definition_encoding_unresolved') exit(1);
foreach ($rows as $row) if ($row['event_contract_verified'] || $row['write_qualified']) exit(1);
echo "PASS native relation inventory distinguishes endpoint, dependency, metadata and runtime gaps\n";
$GLOBALS['provider_translated']=false;
$rows=array_column(WPML_Meta_ID_Mapper_Provider_Schema::relations()['relations'],null,'relation_id');
if ($rows[1]['parent']['scope']!=='shared' || $rows[1]['child']['scope']!=='translated') exit(1);
echo "PASS shared and translated relation endpoints remain distinct\n";
unset($GLOBALS['relation_manager']);
if (WPML_Meta_ID_Mapper_Provider_Schema::relations()['state']!=='provider_unavailable') exit(1);
echo "PASS absent relation provider is not an empty verified inventory\n";


// Audit projected reference identity instead of requiring identical IDs.
$GLOBALS['provider_translated']=true;
$GLOBALS['missing_reference']=false;
$GLOBALS['audit_preferences']=['provider_reference'=>1,'linked_destination'=>1,'price'=>1,'description'=>2,'itinerary'=>1];
$GLOBALS['repeater_rules']=[['post_type'=>'tour','repeater_base'=>'itinerary',
    'sub_fields'=>[['meta_key'=>'itinerary_destination','type'=>'post','object_type'=>'destination']]]];
$GLOBALS['test_store']=[
    1=>['provider_reference'=>[['10']],'linked_destination'=>['10'],'price'=>['50'],
        'description'=>['Source text'],'itinerary'=>[['item-0'=>['destination'=>'10']]]],
    2=>['provider_reference'=>[['20']],'linked_destination'=>['20'],'price'=>['50'],
        'description'=>['Local text'],'itinerary'=>[['item-0'=>['destination'=>'20']]]],
];
$GLOBALS['test_writes']=[];
$audit=new WPML_Meta_ID_Mapper_Event_Sync($mapper);
$before=$GLOBALS['test_store'];
$report=$audit->audit_post_copy_family('post_tour',2);
if ($report['state']!=='partial_projection_observation' ||
    $report['fields_checked']!==4 || $report['comparisons']!==3 ||
    $report['issues']!==[] || count($report['holds'])!==1 ||
    $report['holds'][0]['meta_key']!=='itinerary' ||
    $report['mutation_performed'] || $report['write_qualified'] ||
    $report['effective_policy_verified'] || $GLOBALS['test_writes'] ||
    $GLOBALS['test_store']!==$before) {
    fwrite(STDERR,json_encode($report).PHP_EOL); exit(1);
}
echo "PASS translated post references agree by projection, structured fields held, localized text excluded\n";
$GLOBALS['test_store'][2]['provider_reference']=[['10']];
unset($GLOBALS['test_store'][2]['price']);
$report=$audit->audit_post_copy_family('post_tour',1);
$issues=array_column($report['issues'],null,'meta_key');
if (($issues['provider_reference']['projection']??null)!=='typed_projection_observed' ||
    ($issues['provider_reference']['state']??null)!=='value_divergent' ||
    ($issues['price']['state']??null)!=='target_missing' ||
    ($issues['price']['projection']??null)!=='raw_observation_only') exit(1);
echo "PASS stale reference and missing raw field distinguished\n";
$GLOBALS['missing_reference']=true;
$report=$audit->audit_post_copy_family('post_tour',1);
$holds=array_column($report['holds'],null,'meta_key');
if (($holds['linked_destination']['projection']??null)!=='reference_unresolved' ||
    ($holds['provider_reference']['projection']??null)!=='reference_unresolved' ||
    $GLOBALS['test_writes']) exit(1);
echo "PASS absent reference translation never becomes an inferred expected value\n";
$GLOBALS['missing_reference']=false;
$GLOBALS['test_store']=$before;
unset($GLOBALS['test_store'][1]['price']);
$report=$audit->audit_post_copy_family('post_tour',1);
$issues=array_column($report['issues'],null,'meta_key');
if (($issues['price']['state']??null)!=='target_only') exit(1);
echo "PASS target-only metadata detected without deletion\n";


class RelationMetadataAuditFixture {
    public $fields=[['name'=>'weight','type'=>'number'],['name'=>'note','type'=>'text'],['name'=>'empty','type'=>'text']];
    public $meta=[1=>['weight'=>'3','note'=>'source','empty'=>''],2=>['weight'=>'4','note'=>'local']];
    public $reads=0;
    public $target_present=true;
    public function get_meta_fields(){return $this->fields;}
    public function get_children($id,$format){return $id===1?[10]:($id===2&&$this->target_present?[20]:[]);}
    public function get_parents($id,$format){return $id===10?[1]:($id===20&&$this->target_present?[2]:[]);}
    public function get_all_meta($parent,$child){$this->reads++;return $this->meta[$parent]??[];}
}
class RelationMetadataManagerFixture {
    public $data;
    public $instance;
    public function __construct($instance){
        $this->instance=$instance;
        $this->data=new RelationDefinitionFixture();
        $this->data->rows=[relation_row(41,'posts::tour','posts::destination')];
    }
    public function get_active_relations($id){return (int)$id===41?$this->instance:null;}
}
$edge=new RelationMetadataAuditFixture();
$GLOBALS['relation_manager']=new RelationMetadataManagerFixture($edge);
$GLOBALS['provider_translated']=true;
$definitions=WPML_Meta_ID_Mapper_Provider_Schema::relations();
$digest=$definitions['relations'][0]['definition_sha256'];
$source=['parent'=>1,'child'=>10];
$target=['parent'=>2,'child'=>20];
$report=$audit->audit_relation_metadata_pair(41,$digest,$source,$target);
$diff=array_column($report['differences'],'state','meta_key');
if ($report['state']!=='metadata_observed_policy_review_required' ||
    $report['fields_checked']!==3 || $diff!==['weight'=>'value_difference_observed',
        'note'=>'value_difference_observed','empty'=>'target_missing_observed'] ||
    $report['translation_policy_verified'] || $report['physical_storage_verified'] ||
    $report['mutation_performed'] || $report['write_qualified'] || $GLOBALS['test_writes']) {
    fwrite(STDERR,json_encode($report).PHP_EOL); exit(1);
}
echo "PASS relation metadata differences remain policy-review observations, not copy authorization\n";
$before_reads=$edge->reads;
$report=$audit->audit_relation_metadata_pair(41,$digest,$source,['parent'=>2,'child'=>10]);
if ($report['state']!=='identity_unresolved' || $edge->reads!==$before_reads) exit(1);
echo "PASS wrong translation endpoint rejected before metadata read\n";
$report=$audit->audit_relation_metadata_pair(41,str_repeat('0',64),$source,$target);
if ($report['state']!=='identity_unresolved' || $edge->reads!==$before_reads) exit(1);
echo "PASS stale relation definition rejected before metadata read\n";
$edge->target_present=false;
$report=$audit->audit_relation_metadata_pair(41,$digest,$source,$target);
if ($report['state']!=='edge_presence_unresolved' || $edge->reads!==$before_reads) exit(1);
echo "PASS absent target edge not treated as missing metadata\n";
$edge->target_present=true;
$edge->fields[]=['name'=>'note','type'=>'text'];
$report=$audit->audit_relation_metadata_pair(41,$digest,$source,$target);
if ($report['state']!=='metadata_schema_ambiguous' || $edge->reads!==$before_reads) exit(1);
echo "PASS ambiguous relation field definitions rejected before metadata read\n";


// Non-post storage is discovered separately from WPML post meta preferences.
class CCTDefinitionModuleFixture {
    public static function instance(){return (object)['manager'=>$GLOBALS['cct_manager']??null];}
}
class_alias('CCTDefinitionModuleFixture','Jet_Engine\Modules\Custom_Content_Types\Module');
class CCTDefinitionManagerFixture {
    public $data;
    public function __construct(){
        $this->data=new RelationDefinitionFixture();
    }
    public function get_content_type_by_id($id){return $id===304?(object)['db'=>new stdClass()]:null;}
}
function storage_definition($id,$slug,$args,$fields){
    return ['id'=>$id,'slug'=>$slug,'args'=>json_encode($args),'meta_fields'=>$fields];
}
$fields=[['name'=>'value','type'=>'number'],['name'=>'heading','type'=>'text','object_type'=>'layout']];
$options=new RelationDefinitionFixture();
$options->rows=[
    storage_definition(11,'grouped',['storage_type'=>'default'],$fields),
    storage_definition(12,'separate',['storage_type'=>'separate','option_prefix'=>'test_'],$fields),
    storage_definition(13,'unknown',['storage_type'=>'other'],$fields),
    storage_definition(14,'duplicate',['storage_type'=>'default'],$fields),
    storage_definition(15,'duplicate',['storage_type'=>'default'],$fields),
    storage_definition(16,'invalid-fields',['storage_type'=>'default'],[$fields[0],$fields[0]]),
];
$GLOBALS['options_manager']=(object)['data'=>$options];
$cct_manager=new CCTDefinitionManagerFixture();
$cct_manager->data->rows=[
    storage_definition(304,'rates',['has_single'=>false],$fields),
    storage_definition(394,'media',['has_single'=>true,'related_post_type'=>'attachment'],$fields),
];
$GLOBALS['cct_manager']=$cct_manager;
$report=WPML_Meta_ID_Mapper_Provider_Schema::non_post_storage();
$op=array_column($report['providers']['options_page']['resources'],null,'resource_id');
$cct=array_column($report['providers']['content_type']['resources'],null,'resource_id');
if ($report['mutation_performed'] || $report['write_qualified'] ||
    $op[11]['storage_mode']!=='grouped_option' ||
    $op[12]['storage_mode']!=='separate_options' || !$op[12]['option_prefix_configured'] ||
    $op[13]['state']!=='storage_mode_unresolved' ||
    $op[14]['state']!=='definition_ambiguous' || $op[15]['state']!=='definition_ambiguous' ||
    $op[16]['state']!=='field_schema_unresolved' ||
    $op[11]['fields']!==[['name'=>'value','type'=>'number','translation_policy'=>'unresolved']]) exit(1);
echo "PASS options storage discovery distinguishes modes and ambiguous definitions without reading values\n";
if ($cct[304]['storage_mode']!=='cct_columns' || !$cct[304]['native_db_available'] ||
    $cct[304]['single_post_enabled'] || $cct[394]['state']!=='runtime_storage_unavailable' ||
    $cct[394]['related_post_type']!=='attachment' || !$cct[394]['single_post_enabled']) exit(1);
foreach (array_merge(array_values($op),array_values($cct)) as $row)
    if ($row['write_qualified'] || $row['translation_policy_verified'] || $row['physical_storage_verified']) exit(1);
echo "PASS CCT columns and linked-post configuration do not imply translation identity or mutation authority\n";
unset($GLOBALS['options_manager'],$GLOBALS['cct_manager']);
$report=WPML_Meta_ID_Mapper_Provider_Schema::non_post_storage();
if ($report['providers']['options_page']['state']!=='provider_unavailable' ||
    $report['providers']['content_type']['state']!=='provider_unavailable') exit(1);
echo "PASS absent non-post providers are not verified empty storage inventories\n";


// CLI uses the same observer, validates the whole batch and never grants writes.
function current_user_can($cap){return $cap==='manage_options' && !empty($GLOBALS['audit_actor_allowed']);}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
class WP_CLI {
    public static $commands=[];
    public static $lines=[];
    public static function add_command($name,$callback,$args=[]){self::$commands[$name]=[$callback,$args];}
    public static function line($s){self::$lines[]=$s;}
    public static function halt($code){throw new RuntimeException('halt:'.$code);}
    public static function error($s){throw new RuntimeException('error:'.$s);}
}
define('WP_CLI',true);
$GLOBALS['audit_actor_allowed']=true;
$edge->fields=array_slice($edge->fields,0,3);
$GLOBALS['options_manager']=(object)['data'=>$options];
$GLOBALS['cct_manager']=$cct_manager;
$audit->boot();
$request=['site'=>'https://test.invalid/','scopes'=>[
    ['kind'=>'post','type'=>'post_tour','id'=>1],
    ['kind'=>'relation','id'=>41,'definition_sha256'=>$digest,'source'=>$source,'target'=>$target],
    ['kind'=>'providers'],
]];
$before_reads=$edge->reads;
$before_store=$GLOBALS['test_store'];
$callback=WP_CLI::$commands['wpml-mapper audit'][0]??null;
if (!is_callable($callback)) exit(1);
$callback([],['request'=>json_encode($request)]);
$result=json_decode(WP_CLI::$lines[0]??'',true);
if (($result['state']??null)!=='observations_returned' || ($result['site']??null)!==$request['site'] ||
    $result['mutation_performed'] || $result['write_qualified'] ||
    array_column($result['results'],'kind')!==['post','relation','providers'] ||
    array_column($result['results'],'scope')!==$request['scopes'] ||
    $result['results'][1]['observation']['state']!=='metadata_observed_policy_review_required' ||
    $edge->reads!==$before_reads+2 || $GLOBALS['test_writes'] || $GLOBALS['test_store']!==$before_store) exit(1);
echo "PASS native CLI dispatches a mixed site-bound read-only audit batch\n";
$before_reads=$edge->reads;
$bad=$request;
$bad['scopes'][]=['kind'=>'term','type'=>'post_tour','id'=>1];
if ($audit->audit_batch($bad)['state']!=='invalid_request' || $edge->reads!==$before_reads) exit(1);
echo "PASS malformed final scope prevents earlier provider reads\n";
$bad=$request;
$bad['site']='https://another.invalid/';
if ($audit->audit_batch($bad)['state']!=='invalid_request' || $edge->reads!==$before_reads) exit(1);
echo "PASS mismatched site rejected before observation\n";
$GLOBALS['audit_actor_allowed']=false;
if ($audit->audit_batch($request)['state']!=='permission_denied' || $edge->reads!==$before_reads) exit(1);
try {
    $callback([],['request'=>json_encode($request)]);
    exit(1);
} catch (RuntimeException $error) {
    if ($error->getMessage()!=='halt:1') exit(1);
}
if (json_decode(end(WP_CLI::$lines),true)['state']!=='permission_denied') exit(1);
echo "PASS unauthorized CLI actor cannot invoke the provider, and exits nonzero\n";


// Independently read the raw WordPress postmeta representation and compare
// decoded per-key values; translated reference IDs need not be identical.
define('ARRAY_A','ARRAY_A');
function maybe_serialize($v){return is_array($v)?serialize($v):$v;}
class PostPhysicalStorageFixture {
    public $postmeta='fixture_postmeta';
    public $last_error='';
    public $rows=[];
    public $reads=0;
    public $change_on_read=0;
    public function prepare($query,$id){
        if ($query!=='SELECT meta_key, meta_value FROM fixture_postmeta WHERE post_id = %d') throw new RuntimeException('unexpected query');
        return (string)$id;
    }
    public function get_results($id,$format){
        $this->reads++;
        $rows=$this->rows[(int)$id]??[];
        if ($this->change_on_read===$this->reads) $rows['price']=['changed'];
        $out=[];
        foreach ($rows as $key=>$values) foreach($values as $value) $out[]=['meta_key'=>$key,'meta_value'=>maybe_serialize($value)];
        return $out;
    }
}
$GLOBALS['physical_meta_fixture']=true;
$GLOBALS['test_store']=[
    1=>['provider_reference'=>[['10']],'linked_destination'=>['10'],'price'=>['50']],
    2=>['provider_reference'=>[['20']],'linked_destination'=>['20']],
];
$wpdb=new PostPhysicalStorageFixture();
$wpdb->rows=$GLOBALS['test_store'];
$report=$audit->audit_post_copy_family('post_tour',1);
if ($report['storage_readback']!=='api_and_storage_agree' ||
    $report['repair_candidate']!=='not_qualified' ||
    $report['issues']!==[['target_element_id'=>2,'meta_key'=>'price','projection'=>'raw_observation_only','state'=>'target_missing']] ||
    $report['write_qualified'] || $report['effective_policy_verified'] || $GLOBALS['test_writes']) {
    fwrite(STDERR,json_encode($report).PHP_EOL);exit(1);
}
echo "PASS physical postmeta readback preserves serialized reference projection and missing-field observation\n";
$GLOBALS['scalar_price']='50';
if ($audit->audit_post_copy_family('post_tour',1)['issues']!==$report['issues']) exit(1);
$GLOBALS['scalar_price']='51';
if ($audit->audit_post_copy_family('post_tour',1)['state']!=='metadata_observation_unavailable') exit(1);
unset($GLOBALS['scalar_price']);
echo "PASS filtered scalar requires exact singleton storage\n";
$wpdb->rows[2]['linked_destination']=['10'];
$report=$audit->audit_post_copy_family('post_tour',1);
if ($report['state']!=='storage_readback_conflict' || $report['storage_readback']!=='conflict') exit(1);
echo "PASS cached postmeta disagreement with physical rows is held\n";
$wpdb->rows=$GLOBALS['test_store'];
$wpdb->reads=0;$wpdb->change_on_read=3;
$report=$audit->audit_post_copy_family('post_tour',1);
if ($report['state']!=='storage_changed_during_observation' || $report['storage_readback']!=='conflict') exit(1);
echo "PASS concurrent post storage changes are not verified\n";
$wpdb->change_on_read=0;$wpdb->last_error='fixture failure';
$report=$audit->audit_post_copy_family('post_tour',1);
if ($report['storage_readback']!=='unavailable' || $report['repair_candidate']!=='not_qualified' || $report['write_qualified']) exit(1);
echo "PASS physical postmeta read failure remains unqualified\n";
