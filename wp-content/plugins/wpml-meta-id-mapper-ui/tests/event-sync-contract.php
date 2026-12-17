<?php
// Isolated contract test: WordPress/WPML APIs are stubs, no live data writes.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) { exit; }
define('ABSPATH', __DIR__);
define('ICL_SITEPRESS_VERSION', 'test');
define('WPML_COPY_CUSTOM_FIELD', 1);
class WP_Post {
    public $post_type = 'tour';
    public $post_status = 'publish';
}
class WP_Term {
    public $taxonomy = 'destinations';
    public $term_taxonomy_id;
    public $term_id;
    public function __construct($id) { $this->term_taxonomy_id = $id; $this->term_id = $id-90; }
    public static function get_instance($id, $taxonomy = null) {
        if (!in_array($id,[11,12,13],true) || ($taxonomy !== null && $taxonomy !== 'destinations')) return null;
        $term = new self($id+90);
        if (isset($GLOBALS['raw_term_taxonomy'][$id])) $term->taxonomy = $GLOBALS['raw_term_taxonomy'][$id];
        return $term;
    }
}
$GLOBALS['hooks'] = [];
$GLOBALS['calls'] = [];
$GLOBALS['roots'] = [101=>null, 102=>101, 103=>101];
$GLOBALS['family_duplicate'] = false;
function add_action($h,$cb,$p=10,$n=1) { $GLOBALS['hooks'][$h][]=$cb; }
function do_action($h,...$args) {
    $GLOBALS['calls'][]=[$h,...$args];
    foreach ($GLOBALS['hooks'][$h]??[] as $cb) { $cb(...$args); }
}
function home_url($path='/') { return ($GLOBALS['site_origin']??'https://test.invalid').$path; }
function get_option($key,$default=false) {
    if ($key==='icl_sitepress_settings') return ['translation-management'=>[
        'custom_fields_translation'=>$GLOBALS['post_copy_preferences']??['price'=>1]
    ]];
    return $default;
}
function has_action($hook) {
    return !empty($GLOBALS['hooks'][$hook]);
}

function wp_next_scheduled($hook,$args) {
    return $GLOBALS['scheduled_events'][serialize([$hook,$args])]??false;
}
function wp_schedule_single_event($timestamp,$hook,$args) {
    if (!empty($GLOBALS['scheduler_failure'])) return false;
    $GLOBALS['scheduled_events'][serialize([$hook,$args])]=$timestamp;
    return true;
}
function wp_is_post_revision($id) { return $id===9; }
function wp_is_post_autosave($id) { return false; }
function get_post($id) { return in_array($id,[1,2,9],true)?new WP_Post():null; }
function get_term($id) { return in_array($id,[11,12,13],true)?new WP_Term(!empty($GLOBALS['language_filtered_terms'])?101:$id+90):null; }
function get_term_by($field,$id,$tax) { return in_array($id,[101,102,103],true)?new WP_Term(!empty($GLOBALS['language_filtered_terms'])?101:$id):null; }
function get_term_meta($id) { return $GLOBALS['term_metadata'][$id]??[]; }
function apply_filters($h,$value,...$args) {
    if ($h==='wpml_default_language') return 'en';
    if ($h==='wpml_element_trid') return strpos($args[1],'post_')===0?10:20;
    if ($h==='wpml_get_element_translations') {
        $post=$args[0]===10;
        $ids=$post?[1,2]:[101,102,103];
        $langs=$post?['en','fr']:['en','fr','de'];
        if ($GLOBALS['family_duplicate']) $langs[1]='en';
        return array_map(fn($id,$lang)=>(object)['element_id'=>$id,'language_code'=>$lang,
            'source_language_code'=>$id===$ids[0]?null:'en'],$ids,$langs);
    }
    return $value;
}
class TestSitePress {
    public function core_tm(){return $this;}
    public function settings_factory(){return $this;}
    public function term_meta_setting($key){return new TestSetting($key);}
    public function term_translations(){return $this;}
    public function get_original_element($id){return $GLOBALS['roots'][$id]??null;}
    public function get_element_translations($id,$include_original,$ids_only){return $GLOBALS['native_targets']??[102,103];}
    public function adjust_term_id_for_ttid($id){return $GLOBALS['native_term_mapping'][$id]??($id-90);}
    public function get_term_meta_keys(){return $GLOBALS['native_meta_keys']??['featured','description'];}
}
class TestSetting {
    private $key;
    public function __construct($key){$this->key=$key;}
    public function status(){return $this->key==='featured'?1:2;}
}
class WPML_Sync_Term_Meta_Action {
    private $id;
    private $new;
    public function __construct($sitepress,$id,$new){$this->id=$id;$this->new=$new;}
    public function run() {
        $GLOBALS['calls'][]=['term_sync',$this->id,$this->new];
        // Provider writes must not re-enter the queue.
        if (isset($GLOBALS['sync'])) $GLOBALS['sync']->term_meta(1,11,'featured','1');
    }
}
$GLOBALS['sitepress']=new TestSitePress();
require dirname(__DIR__).'/includes/class-wpml-meta-id-mapper-event-sync.php';
function check($name,$expected,$schedule) {
    $GLOBALS['calls']=[];
    $GLOBALS['hooks']=[];
    $GLOBALS['scheduled_events']=[];
    $s=new WPML_Meta_ID_Mapper_Event_Sync();
    $GLOBALS['sync']=$s;
    $s->boot();
    $schedule($s);
    $s->flush();
    $s->flush();
    if ($GLOBALS['calls']!==$expected) {
        fwrite(STDERR,$name.': '.json_encode($GLOBALS['calls']).PHP_EOL);
        exit(1);
    }
    echo 'PASS '.$name.PHP_EOL;
}
check('source post add/update/delete coalesce',[['wpml_sync_custom_field',1,'price']],
    function($s){$s->post_meta(1,1,'price');$s->post_meta(2,1,'price');$s->post_meta([2],1,'price');});
check('translated post cannot reverse sync',[],fn($s)=>$s->post_meta(1,2,'price'));
check('post save subsumes field events',[['wpml_sync_all_custom_fields',1]],
    function($s){$s->post_meta(1,1,'price');$s->post_saved(1,new WP_Post(),true);});
check('late translation link',[['wpml_sync_all_custom_fields',1]],
    fn($s)=>$s->language_linked(['element_type'=>'post_tour','element_id'=>2]));
check('post revisions ignored',[],fn($s)=>$s->post_meta(1,9,'price'));
check('source Copy term event and recursion guard',[['term_sync',101,false]],
    function($s){$s->term_meta(1,11,'featured');$s->term_meta([1],11,'featured');});
check('Translate term field not dispatched',[],fn($s)=>$s->term_meta(1,11,'description'));
check('translated term cannot reverse sync',[],fn($s)=>$s->term_meta(1,12,'featured'));
check('combined source Copy and new translation Copy Once',[['term_sync',101,false],['term_sync',102,true]],
    function($s){$s->term_created(12,102,'destinations');$s->term_meta(1,11,'featured');});
check('new translation alone initializes only new member',[['term_sync',102,true]],
    fn($s)=>$s->term_created(12,102,'destinations'));
check('source Copy and multiple new members preserve both paths',[['term_sync',101,false],['term_sync',102,true],['term_sync',103,true]],
    function($s){$s->term_meta(1,11,'featured');$s->term_created(12,102,'destinations');$s->term_created(13,103,'destinations');});
check('non-Copy source edit does not broaden new member initialization',[['term_sync',102,true]],
    function($s){$s->term_meta(1,11,'description');$s->term_created(12,102,'destinations');});
check('existing term link does not repeat Copy Once',[['term_sync',101,false]],
    fn($s)=>$s->language_linked(['element_type'=>'tax_destinations','element_id'=>102]));
$GLOBALS['family_duplicate']=true;
check('ambiguous family fails closed',[],fn($s)=>$s->term_meta(1,11,'featured'));
$GLOBALS['family_duplicate']=false;
$GLOBALS['roots'][102]=103;
check('provider root disagreement fails closed',[],fn($s)=>$s->term_created(12,102,'destinations'));
echo "15 metadata contract cases passed\n";



// The actual native hooks were verified on installed JetEngine relation.php.
// Stub the provider only; verify the deferred event adapter's real callbacks.
class RelationEventFixture {
    public $children = [2];
    public $parents = [1];
    public $reads = 0;
    public function get_id() { return 41; }
    public function get_children($id, $fields) {
        if ($id !== 1 || $fields !== 'ids') throw new RuntimeException('unexpected child read');
        $this->reads++;
        return $this->children;
    }
    public function get_parents($id, $fields) {
        if ($id !== 2 || $fields !== 'ids') throw new RuntimeException('unexpected parent read');
        $this->reads++;
        return $this->parents;
    }
}
class RelationEventManagerFixture {
    public $instance;
    public function get_active_relations($id) { return $id === 41 ? $this->instance : null; }
}
function jet_engine() { return (object)['relations'=>$GLOBALS['relation_event_manager']]; }
class WPML_Meta_ID_Mapper_Provider_Schema {
    public static function relations() {
        return ['relations'=>[['relation_id'=>41, 'runtime_registered'=>true,
            'definition_sha256'=>($GLOBALS['relation_definition_digest']??str_repeat('a',64)),'state'=>'translation_policy_review_required']]];
    }
}
$manager = new RelationEventManagerFixture();
$instance = new RelationEventFixture();
$manager->instance = $instance;
$GLOBALS['relation_event_manager'] = $manager;
function relation_observation($parent,$child,$events,$read=null) {
    return ['wpml_meta_id_mapper_relation_review_required',[
        'relation_id'=>41,'parent_id'=>$parent,'child_id'=>$child,'events'=>$events,
        'definition_sha256'=>str_repeat('a',64),'definition_state'=>'translation_policy_review_required',
        'contract'=>'wpml.mapper.relation-event-observation.v1',
        'scope'=>($parent===false||$child===false)?'bulk':'exact_edge',
        'state'=>'RECONCILIATION_REVIEW_REQUIRED','mutation_performed'=>false,
        'write_qualified'=>false,'edge_readback_verified'=>false,
        'provider_edge_observation'=>$read??(($parent===false||$child===false)?['state'=>'bulk_scope_requires_inventory','present'=>null]:['state'=>'provider_directions_agree','present'=>true]),
    ]];
}
check('defer and coalesce native edge and metadata events',
    [relation_observation(1,2,['edge_update','metadata_update'])],
    function($s)use($instance){
        foreach(['jet-engine/relation/update/after','jet-engine/relation/delete/after','jet-engine/relation/update-all-meta/after'] as $hook) {
            if (count($GLOBALS['hooks'][$hook]??[])!==1) exit(1);
        }
        ($GLOBALS['hooks']['jet-engine/relation/update/after'][0])(1,2,false,$instance);
        $s->relation_updated('1','2',999,$instance);
        $s->relation_meta_updated(1,2,['secret'=>'not included'],$instance);
        if ($GLOBALS['calls']) exit(1);
    });
check('bulk delete is review scope, not enumerated edge writes',
    [relation_observation(false,2,['edge_delete']),relation_observation(false,false,['edge_delete'])],
    function($s)use($instance){
        $s->relation_deleted(false,2,true,$instance);
        $s->relation_deleted(false,false,true,$instance);
    });
check('invalid IDs and foreign relation instances rejected',[],
    function($s)use($instance){
        $s->relation_updated('1oops',2,1,$instance);
        $s->relation_updated(false,2,1,$instance);
        $s->relation_updated(1,2,1,new RelationEventFixture());
        $s->relation_deleted(0,2,true,$instance);
    });
check('relation runtime replacement before flush held',[],
    function($s)use($instance,$manager){
        $s->relation_updated(1,2,1,$instance);
        $manager->instance=new RelationEventFixture();
    });

$manager->instance=$instance;
$instance->children=[];
$instance->parents=[];
check('final relation absence observed in both directions',
    [relation_observation(1,2,['edge_delete'],['state'=>'provider_directions_agree','present'=>false])],
    fn($s)=>$s->relation_deleted(1,2,true,$instance));
$instance->children=[2];
check('inconsistent provider directions never certify deletion or presence',
    [relation_observation(1,2,['edge_update'],['state'=>'provider_read_direction_conflict','present'=>null])],
    fn($s)=>$s->relation_updated(1,2,1,$instance));
$instance->parents=[1];
$instance->children=[2,2];
check('duplicate provider edges remain ambiguous',
    [relation_observation(1,2,['edge_update'],['state'=>'provider_read_ambiguous','present'=>null])],
    fn($s)=>$s->relation_updated(1,2,1,$instance));
$instance->children=[2];
$before=$instance->reads;
check('wildcard delete does not trigger unscoped native reads',
    [relation_observation(false,false,['edge_delete'])],
    fn($s)=>$s->relation_deleted(false,false,true,$instance));
if ($instance->reads!==$before) exit(1);
echo "23 immediate event contract cases passed\n";



// Source Copy recovery persists a scope in native WP-Cron, not a value.
$GLOBALS['roots'][102]=101;
$GLOBALS['calls']=[];
$GLOBALS['hooks']=[];
$GLOBALS['scheduled_events']=[];
$sync=new WPML_Meta_ID_Mapper_Event_Sync();
$GLOBALS['sync']=$sync;
$sync->boot();
$hook='wpml_meta_id_mapper_term_copy_recheck_v1';
$args=['https://test.invalid/','tax_destinations',101,20,'featured'];
$sync->term_meta(1,11,'featured','old-value');
$sync->term_meta(1,11,'featured','new-value');
$sync->term_meta(1,12,'featured','local-value');
$sync->term_meta(1,11,'description','translated-text');
if (array_keys($GLOBALS['scheduled_events'])!==[serialize([$hook,$args])] ||
    count($GLOBALS['hooks'][$hook]??[])!==1) exit(1);
echo "PASS source Copy recovery persists only one exact scope, excludes translations and non-Copy fields\n";
$sync->flush();
$GLOBALS['calls']=[];
$GLOBALS['hooks']=[];
$recovery=new WPML_Meta_ID_Mapper_Event_Sync();
$GLOBALS['sync']=$recovery;
$recovery->boot();
($GLOBALS['hooks'][$hook][0])(...$args);
if ($GLOBALS['calls']!==[['term_sync',101,false]]) exit(1);
echo "PASS new request invokes current native Copy only\n";
$GLOBALS['calls']=[];
$recovery->recover_term_copy('https://other.invalid/','tax_destinations',101,20,'featured');
$recovery->recover_term_copy('https://test.invalid/','tax_destinations',101,21,'featured');
$recovery->recover_term_copy('https://test.invalid/','tax_destinations',102,20,'featured');
$recovery->recover_term_copy('https://test.invalid/','tax_destinations',101,20,'description');
$GLOBALS['family_duplicate']=true;
$recovery->recover_term_copy(...$args);
$GLOBALS['family_duplicate']=false;
if ($GLOBALS['calls']) exit(1);
echo "PASS recovery rejects site, family, source and policy drift\n";
$GLOBALS['scheduled_events']=[];
$GLOBALS['scheduler_failure']=true;
$recovery->term_meta(1,11,'featured');
if ($GLOBALS['scheduled_events'] || count($GLOBALS['calls'])!==1 ||
    $GLOBALS['calls'][0][0]!=='wpml_meta_id_mapper_term_recovery_required' ||
    $GLOBALS['calls'][0][1]['state']!=='schedule_unconfirmed') exit(1);
$GLOBALS['scheduler_failure']=false;
echo "PASS scheduler failure emits unresolved recovery evidence\n";
echo "27 total event contract cases passed\n";


// The same native scheduler contract protects post Copy fields.
$GLOBALS['calls']=[];
$GLOBALS['hooks']=[];
$GLOBALS['scheduled_events']=[];
$GLOBALS['post_copy_preferences']=['price'=>1,'title'=>2,'once'=>3];
$sync=new WPML_Meta_ID_Mapper_Event_Sync();
$GLOBALS['sync']=$sync;
$sync->boot();
$hook='wpml_meta_id_mapper_post_copy_recheck_v1';
$args=['https://test.invalid/','post_tour',1,10,'price'];
$sync->post_meta(1,1,'price','old');
$sync->post_meta(2,1,'price','new');
$sync->post_meta([1],1,'price');
$sync->post_meta(1,2,'price');
$sync->post_meta(1,1,'title');
$sync->post_meta(1,1,'once');
$sync->post_meta(1,9,'price');
if (array_keys($GLOBALS['scheduled_events'])!==[serialize([$hook,$args])] ||
    count($GLOBALS['hooks'][$hook]??[])!==1) exit(1);
echo "PASS post recovery schedules only source Copy scope once\n";
$GLOBALS['calls']=[];
$GLOBALS['hooks']=[];
$recovery=new WPML_Meta_ID_Mapper_Event_Sync();
$GLOBALS['sync']=$recovery;
$recovery->boot();
add_action('wpml_sync_custom_field',function($id,$key)use($recovery){
    $recovery->post_meta(1,$id,$key,'provider-write');
});
$before=$GLOBALS['scheduled_events'];
($GLOBALS['hooks'][$hook][0])(...$args);
$recovery->flush();
if ($GLOBALS['calls']!==[['wpml_sync_custom_field',1,'price']] ||
    $GLOBALS['scheduled_events']!==$before) exit(1);
echo "PASS post recovery delegates native field Copy without recursive scheduling\n";
$GLOBALS['calls']=[];
$recovery->recover_post_copy('https://other.invalid/','post_tour',1,10,'price');
$recovery->recover_post_copy('https://test.invalid/','post_tour',1,11,'price');
$recovery->recover_post_copy('https://test.invalid/','post_tour',2,10,'price');
$recovery->recover_post_copy('https://test.invalid/','post_tour',1,10,'title');
$GLOBALS['post_copy_preferences']['price']=3;
$recovery->recover_post_copy(...$args);
$GLOBALS['post_copy_preferences']['price']=1;
$GLOBALS['family_duplicate']=true;
$recovery->recover_post_copy(...$args);
$GLOBALS['family_duplicate']=false;
if ($GLOBALS['calls']) exit(1);
echo "PASS post recovery rejects identity and policy drift\n";
unset($GLOBALS['hooks']['wpml_sync_custom_field']);
$recovery->recover_post_copy(...$args);
if (count($GLOBALS['calls'])!==1 ||
    $GLOBALS['calls'][0][0]!=='wpml_meta_id_mapper_post_recovery_required' ||
    $GLOBALS['calls'][0][1]['state']!=='native_copy_action_unavailable') exit(1);
echo "PASS missing native post action emits unresolved evidence\n";
$GLOBALS['calls']=[];
$GLOBALS['scheduled_events']=[];
$GLOBALS['scheduler_failure']=true;
$recovery->post_meta(1,1,'price');
if ($GLOBALS['scheduled_events'] || count($GLOBALS['calls'])!==1 ||
    $GLOBALS['calls'][0][0]!=='wpml_meta_id_mapper_post_recovery_required' ||
    $GLOBALS['calls'][0][1]['state']!=='schedule_unconfirmed') exit(1);
$GLOBALS['scheduler_failure']=false;
echo "PASS post scheduler failure emits unresolved evidence\n";
echo "32 total event contract cases passed\n";


// Persistent relationship scope: a later request observes, never replays writes.
$GLOBALS['calls']=[];
$GLOBALS['hooks']=[];
$GLOBALS['scheduled_events']=[];
$manager->instance=$instance;
$instance->children=[2];
$instance->parents=[1];
$sync=new WPML_Meta_ID_Mapper_Event_Sync();
$GLOBALS['sync']=$sync;
$sync->boot();
$hook='wpml_meta_id_mapper_relation_recheck_v1';
$args=['https://test.invalid/',41,1,2,str_repeat('a',64)];
$sync->relation_updated(1,2,7,$instance);
$sync->relation_meta_updated(1,2,['secret'=>'excluded'],$instance);
$sync->relation_deleted(1,2,true,$instance);
if (array_keys($GLOBALS['scheduled_events'])!==[serialize([$hook,$args])] ||
    count($GLOBALS['hooks'][$hook]??[])!==1) exit(1);
echo "PASS relation recovery deduplicates scope without persisting metadata or operation payload\n";
$GLOBALS['calls']=[];
$GLOBALS['hooks']=[];
$recovery=new WPML_Meta_ID_Mapper_Event_Sync();
$GLOBALS['sync']=$recovery;
$recovery->boot();
$instance->children=[];
$instance->parents=[];
($GLOBALS['hooks'][$hook][0])(...$args);
if ($GLOBALS['calls']!==[relation_observation(1,2,['scheduled_recheck'],['state'=>'provider_directions_agree','present'=>false])]) exit(1);
echo "PASS scheduled relation recovery reads current state without replaying edge writes\n";
$GLOBALS['calls']=[];
$before=$instance->reads;
$recovery->recover_relation_observation('https://other.invalid/',41,1,2,str_repeat('a',64));
$recovery->recover_relation_observation('https://test.invalid/',41,'1bad',2,str_repeat('a',64));
if ($GLOBALS['calls'] || $instance->reads!==$before) exit(1);
$GLOBALS['relation_definition_digest']=str_repeat('b',64);
$recovery->recover_relation_observation(...$args);
if (count($GLOBALS['calls'])!==1 || $GLOBALS['calls'][0][0]!=='wpml_meta_id_mapper_relation_recovery_required' ||
    $GLOBALS['calls'][0][1]['state']!=='definition_or_provider_changed' || $instance->reads!==$before) exit(1);
unset($GLOBALS['relation_definition_digest']);
echo "PASS relation recovery rejects site and definition drift\n";
$GLOBALS['calls']=[];
$GLOBALS['scheduled_events']=[];
$recovery->relation_deleted(false,false,true,$instance);
$bulk=['https://test.invalid/',41,false,false,str_repeat('a',64)];
if (array_keys($GLOBALS['scheduled_events'])!==[serialize([$hook,$bulk])]) exit(1);
$recovery->recover_relation_observation(...$bulk);
if ($GLOBALS['calls']!==[relation_observation(false,false,['scheduled_recheck'])] ||
    $instance->reads!==$before) exit(1);
echo "PASS bulk recovery retains review scope without unbounded provider reads\n";
$GLOBALS['calls']=[];
$GLOBALS['scheduled_events']=[];
$GLOBALS['scheduler_failure']=true;
$recovery->relation_updated(1,2,7,$instance);
if ($GLOBALS['scheduled_events'] || count($GLOBALS['calls'])!==1 ||
    $GLOBALS['calls'][0][0]!=='wpml_meta_id_mapper_relation_recovery_required' ||
    $GLOBALS['calls'][0][1]['state']!=='schedule_unconfirmed') exit(1);
$GLOBALS['scheduler_failure']=false;
echo "PASS relation scheduling failure emits unresolved evidence\n";
echo "37 total event contract cases passed\n";


// Historical drift discovery reads the family, never copies or schedules values.
$GLOBALS['calls']=[];
$GLOBALS['hooks']=[];
$GLOBALS['scheduled_events']=[];
$observer=new WPML_Meta_ID_Mapper_Event_Sync();
$GLOBALS['term_metadata']=[
    11=>['featured'=>['1','0'],'description'=>['Source text']],
    12=>['featured'=>['0','1'],'description'=>['French text']],
    13=>['description'=>['German text']],
];
$GLOBALS['language_filtered_terms']=true;
if (get_term(12)->term_taxonomy_id!==101 || get_term_by('term_taxonomy_id',103,'destinations')->term_taxonomy_id!==101) exit(1);
$report=$observer->audit_term_copy_family('tax_destinations',102);
if ($report['state']!=='copy_drift_observed' || $report['fields_checked']!==1 ||
    $report['comparisons']!==2 || $report['source_element_id']!==101 ||
    $report['issues']!==[['target_element_id'=>103,'meta_key'=>'featured','state'=>'target_missing']] ||
    $report['write_qualified'] || $report['mutation_performed'] || $GLOBALS['calls'] ||
    $GLOBALS['scheduled_events']) exit(1);
echo "PASS family audit finds missing Copy values without treating localized text or row order as drift\n";
unset($GLOBALS['language_filtered_terms']);
echo "PASS audit resolves exact translated identities despite language-filtered public term APIs\n";
$GLOBALS['term_metadata'][13]['featured']=[''];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['issues'][0]['state']!=='value_divergent') exit(1);
echo "PASS empty target value differs from missing metadata\n";
unset($GLOBALS['term_metadata'][11]['featured']);
$report=$observer->audit_term_copy_family('tax_destinations',101);
if (array_column($report['issues'],'state')!==['target_only','target_only']) exit(1);
echo "PASS source deletion drift remains visible without deleting target rows\n";
$GLOBALS['term_metadata'][11]['featured']=['1','0'];
$GLOBALS['term_metadata'][12]['featured']=['1','0','1'];
$GLOBALS['term_metadata'][13]['featured']=['1','0'];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['issues']!==[['target_element_id'=>102,'meta_key'=>'featured','state'=>'value_divergent']]) exit(1);
echo "PASS Copy row multiplicity is checked\n";
$GLOBALS['term_metadata'][12]['featured']=['0','1'];
if ($observer->audit_term_copy_family('tax_destinations',101)['state']!=='no_copy_drift_observed') exit(1);
$GLOBALS['family_duplicate']=true;
if ($observer->audit_term_copy_family('tax_destinations',101)['state']!=='family_unresolved') exit(1);
$GLOBALS['family_duplicate']=false;
$GLOBALS['roots'][101]=102;
if ($observer->audit_term_copy_family('tax_destinations',101)['state']!=='provider_root_conflict') exit(1);
$GLOBALS['roots'][101]=null;
echo "PASS matching family is distinct from ambiguous or conflicting source identity\n";
echo "42 total event and audit contract cases passed\n";


// Physical storage readback is separate from the cached metadata API.
define('ARRAY_A','ARRAY_A');
class TermStorageFixture {
    public $termmeta='fixture_termmeta';
    public $last_error='';
    public $rows=[];
    public $reads=0;
    public $change_on_read=0;
    public function prepare($query,$id) {
        if ($query!=='SELECT meta_key, meta_value FROM fixture_termmeta WHERE term_id = %d') throw new RuntimeException('unexpected query');
        return (string)$id;
    }
    public function get_results($id,$format) {
        $this->reads++;
        $rows=$this->rows[(int)$id]??[];
        if ($this->change_on_read===$this->reads) $rows['featured']=['changed'];
        $out=[];
        foreach ($rows as $key=>$values) foreach ($values as $value) $out[]=['meta_key'=>$key,'meta_value'=>$value];
        return $out;
    }
}
$GLOBALS['term_metadata']=[11=>['featured'=>['1']],12=>['featured'=>['1']],13=>[]];
$wpdb=new TermStorageFixture();
$wpdb->rows=$GLOBALS['term_metadata'];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['storage_readback']!=='api_and_storage_agree' ||
    $report['repair_candidate']!=='missing_only_native_copy_review' ||
    $report['mutation_performed'] || $report['write_qualified']) {fwrite(STDERR,json_encode($report));exit(1);}
echo "PASS independent term storage readback supports missing-only review without authorizing writes\n";
$wpdb->rows[11]['featured']=[null];
$GLOBALS['term_metadata'][11]['featured']=[''];
$nullableReport=$observer->audit_term_copy_family('tax_destinations',101);
if (empty($nullableReport['nullable_storage_observed']) || $nullableReport['storage_readback']!=='api_and_storage_agree'
    || $nullableReport['repair_candidate']!=='not_qualified' || isset($nullableReport['repair_preview'])) exit(1);
$GLOBALS['term_metadata'][11]['featured']=[null];
if ($observer->audit_term_copy_family('tax_destinations',101)['storage_readback']!=='api_and_storage_agree') exit(1);
$GLOBALS['term_metadata'][11]['featured']=['1'];
if ($observer->audit_term_copy_family('tax_destinations',101)['state']!=='storage_readback_conflict') exit(1);
$wpdb->rows[11]['featured']=['1'];
echo "PASS nullable metadata remains observation only\n";
$wpdb->rows[13]['featured']=['0'];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['state']!=='storage_readback_conflict' || $report['repair_candidate']!=='not_qualified') exit(1);
echo "PASS cached metadata conflicting with term storage is held\n";
$wpdb->rows=$GLOBALS['term_metadata'];
$wpdb->reads=0;$wpdb->change_on_read=4;
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['state']!=='storage_changed_during_observation' || $report['repair_candidate']!=='not_qualified') exit(1);
echo "PASS storage changing during observation is held\n";
$wpdb->change_on_read=0;
$GLOBALS['term_metadata'][12]['featured']=['0'];
$wpdb->rows=$GLOBALS['term_metadata'];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['storage_readback']!=='api_and_storage_agree' || $report['repair_candidate']!=='not_qualified') exit(1);
echo "PASS existing divergent Copy value is not missing-only candidate\n";
$wpdb->last_error='fixture storage unavailable';
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['storage_readback']!=='unavailable' || $report['repair_candidate']!=='not_qualified') exit(1);
echo "PASS unavailable physical readback cannot qualify repair review\n";
echo "47 total event and audit contract cases passed\n";


// The preview covers the whole family, including local non-Copy metadata.
function wp_salt($scheme='auth'){return 'fixture-site-specific-test-salt';}
function current_user_can($cap){return $cap==='manage_options'&&!empty($GLOBALS['preview_actor_allowed']);}
$GLOBALS['preview_actor_allowed']=true;
$wpdb->last_error='';
$GLOBALS['term_metadata']=[11=>['featured'=>['1'],'description'=>['source']],12=>['featured'=>['1'],'description'=>['French']],13=>['description'=>['German']]];
$wpdb->rows=$GLOBALS['term_metadata'];
$report=$observer->audit_term_copy_family('tax_destinations',101);
$preview=$report['repair_preview']??[];
if (($preview['contract']??null)!=='wpml.mapper.term-missing-preview.v1' ||
    ($preview['operations']??null)!==[['target_element_id'=>103,'meta_key'=>'featured','state'=>'target_missing']] ||
    $preview['write_qualified'] || $preview['mutation_performed'] ||
    $preview['observed_state_hmac']===$preview['expected_state_hmac'] ||
    $observer->verify_term_missing_preview($preview)['state']!=='original_family_state_observed') exit(1);
echo "PASS signed missing-only preview binds exact scope and initial family state\n";
$roundtrip=json_decode(json_encode($preview),true);
ksort($roundtrip);
$roundtrip['operations'][0]=array_reverse($roundtrip['operations'][0],true);
if ($observer->verify_term_missing_preview($roundtrip)['state']!=='original_family_state_observed') exit(1);
$roundtrip['operations'][0]['meta_key']='description';
if ($observer->verify_term_missing_preview($roundtrip)['state']!=='invalid_preview') exit(1);
echo "PASS reordered JSON survives verification while altered operations fail integrity\n";
$GLOBALS['term_metadata'][13]['featured']=['1'];
$wpdb->rows=$GLOBALS['term_metadata'];
$verified=$observer->verify_term_missing_preview($preview);
if ($verified['state']!=='expected_family_state_observed' || $verified['execution_verified'] ||
    $verified['mutation_performed'] || $verified['write_qualified']) exit(1);
echo "PASS independently observed expected state does not claim execution authority\n";
$GLOBALS['term_metadata'][13]['description']=['altered local value'];
$wpdb->rows=$GLOBALS['term_metadata'];
if ($observer->verify_term_missing_preview($preview)['state']!=='family_state_changed') exit(1);
echo "PASS disappearance of Copy drift alone cannot conceal unrelated local metadata changes\n";
$GLOBALS['preview_actor_allowed']=false;
if ($observer->verify_term_missing_preview($preview)['state']!=='permission_denied') exit(1);
$GLOBALS['preview_actor_allowed']=true;
echo "PASS preview verification respects administrator read scope\n";
echo "52 total event and audit contract cases passed\n";


// WPML's native action scope is separate from the public family filters.
$GLOBALS['term_metadata']=[11=>['featured'=>['1'],'description'=>['source']],12=>['featured'=>['1'],'description'=>['French']],13=>['description'=>['German']]];
$wpdb->rows=$GLOBALS['term_metadata'];
$report=$observer->audit_term_copy_family('tax_destinations',101);
$preview=$report['repair_preview'];
if ($report['native_scope']!=='native_scope_observed') exit(1);
$GLOBALS['native_targets']=[102];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['native_scope']!=='native_translation_scope_conflict' || isset($report['repair_preview']) ||
    $observer->verify_term_missing_preview($preview)['state']!=='independent_readback_unresolved') exit(1);
unset($GLOBALS['native_targets']);
echo "PASS missing native translation cannot qualify a family-wide repair\n";
$GLOBALS['native_term_mapping']=[103=>12];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['state']!=='family_unresolved' || isset($report['repair_preview'])) exit(1);
unset($GLOBALS['native_term_mapping']);
echo "PASS native term-ID mismatch blocks preview issuance\n";
$GLOBALS['native_meta_keys']=['description'];
$report=$observer->audit_term_copy_family('tax_destinations',101);
if ($report['native_scope']!=='native_copy_field_scope_conflict' || isset($report['repair_preview'])) exit(1);
unset($GLOBALS['native_meta_keys']);
echo "PASS observed Copy field absent from native inventory is not executable\n";
$GLOBALS['native_meta_keys']=['featured','description','new_native_field'];
if ($observer->verify_term_missing_preview($preview)['state']!=='family_state_changed') exit(1);
unset($GLOBALS['native_meta_keys']);
echo "PASS signed preview detects native configured-field inventory drift\n";
$GLOBALS['language_filtered_terms']=true;
check('filtered translated metadata event cannot reverse sync',[],fn($s)=>$s->term_meta(1,12,'featured'));
check('filtered source metadata event retains exact native scope',[['term_sync',101,false]],fn($s)=>$s->term_meta(1,11,'featured'));
$GLOBALS['raw_term_taxonomy']=[13=>'wrong_taxonomy'];
check('raw taxonomy conflict fails closed',[],fn($s)=>$s->term_meta(1,11,'featured'));
unset($GLOBALS['raw_term_taxonomy'],$GLOBALS['language_filtered_terms']);
echo "60 total event and audit contract cases passed\n";
