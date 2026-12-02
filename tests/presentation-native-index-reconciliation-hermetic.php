<?php
if(!defined('ABSPATH'))define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-index-reconciliation.php';
function expect($v,$m){if(!$v)throw new RuntimeException($m);}
function is_post_type_viewable($type){return $type==='tours';}
function is_taxonomy_viewable($tax){return in_array($tax,['destinations','tour-types'],true);}
function has_filter($hook){return $GLOBALS['custom_writer']??false;}
class WP_Post {
    public $post_type='tours',$post_status='publish',$post_password='';
    public function __construct(public int $ID){}
}
class WP_Term {
    public function __construct(public int $term_id,public string $taxonomy){}
}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function wp_get_post_terms($id,$tax){return $GLOBALS['terms'][$id]??[];}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??[];}
class Jet_Smart_Filters_DB {
    public static function get_table_full_name($key){return $key==='indexer'?'wp_jet_smart_filters_indexer':false;}
}
class Jet_Smart_Filters_Indexer_Manager {
    public $is_indexer_enabled=true;
    public $indexed_post_types=['tours'];
    public $table_name='wp_jet_smart_filters_indexer';
    public $definitions=['tax_query'=>['destinations','tour-types'],'meta_query'=>['normal'=>['service_status'=>['active','inactive']],'range'=>['duration'=>['min'=>0,'max'=>20]],'serialized'=>[]]];
    public function filters_data(){return $this->definitions;}
    public function post_updated($id=null,$post=null){throw new RuntimeException('planning must not mutate');}
}
$manager=new Jet_Smart_Filters_Indexer_Manager;
function jet_smart_filters(){return (object)['indexer'=>$GLOBALS['manager']];}
class SourceDatabase {
    public $posts='wp_posts',$term_relationships='wp_term_relationships',$term_taxonomy='wp_term_taxonomy',$last_error='';
    public $scope=[],$source=[],$index=[],$full_index=[],$reads=0,$sql=[];
    public function prepare($sql,$args){
        expect(str_starts_with($sql,'SELECT'),'read-only SQL');
        $this->sql[]=[$sql,$args];
        return $sql;
    }
    public function get_results($sql,$format){
        $this->reads++;
        return str_contains($sql,'jet_smart_filters_indexer')?
            (str_contains($sql,"item_query='tax_query'")?$this->index:$this->full_index):
            (str_contains($sql,'term_relationships')?$this->source:$this->scope);
    }
}
$wpdb=new SourceDatabase;
$wpdb->scope=[['item_id'=>11],['item_id'=>12],['item_id'=>13]];
$row=static fn($id,$term)=>['item_id'=>$id,'item_key'=>'destinations','item_value'=>$term];
$wpdb->source=[$row(11,21),$row(12,22)];
$wpdb->index=[$row(12,21),$row(11,22)];
$context=['type'=>'post','queried_ids'=>[13,11,12],'indexing_data'=>['tax_query'=>['destinations'=>[22,21]]]];
$budget=['objects'=>10,'options'=>10,'rows'=>20];
$c=MAD4B_SCP_Native_Index_Reconciliation::class;
$r=$c::plan_taxonomy($context,$budget);
expect($r['state']==='CANDIDATES_LOCALIZED'&&$r['candidate_objects']===2&&$r['missing_rows']===2&&$r['extra_rows']===2,'same aggregate count with swapped membership');
expect(!$r['execution_ready']&&!$r['mutation_granted']&&!$r['snapshot_atomic']&&$r['requires_full_object_scope']&&$r['requires_revalidation'],'planning never grants write or atomicity');
expect($r['candidates'][11]===['missing'=>1,'extra'=>1,'duplicates'=>0],'exact local candidate');
$summary=$c::summary($r);
expect(!isset($summary['candidates'],$summary['revision'])&&$summary['candidate_objects']===2,'aggregate-only ledger');
$revision=$r['revision'];
$context['queried_ids']=[12,11,13];$context['indexing_data']['tax_query']['destinations']=[21,22];
expect($c::plan_taxonomy($context,$budget)['revision']===$revision,'canonical revision stable across input order');
$wpdb->index=$wpdb->source;
$r=$c::plan_taxonomy($context,$budget);
expect($r['state']==='NO_ROW_DRIFT'&&$r['next_step']==='verify_native_aggregate_calculation','matching rows cannot explain count drift');
$wpdb->index[]=$row(11,21);
$r=$c::plan_taxonomy($context,$budget);
expect($r['candidate_objects']===1&&$r['duplicate_rows']===1&&$r['revision']!==$revision,'duplicate native row localization');
$wpdb->index[]=$row(13,21);
$r=$c::plan_taxonomy($context,$budget);
expect($r['candidate_objects']===2&&$r['extra_rows']===1,'unexpected membership');
$wpdb->scope=[['item_id'=>11],['item_id'=>12]];
expect($c::plan_taxonomy($context,$budget)['reason']==='public_object_scope_not_verified','unqualified object cannot become removal candidate');
$wpdb->scope[]=['item_id'=>13];
expect($c::plan_taxonomy($context,['objects'=>10,'options'=>10,'rows'=>3])['reason']==='row_budget_exceeded','combined source and index row budget');
$bad=$context;$bad['indexing_data']['meta_query']=['destinations|range'=>[]];
expect($c::plan_taxonomy($bad,$budget)['reason']==='shared_native_index_key','ambiguous key collision');
$manager->table_name='other_table';
$reads=$wpdb->reads;
expect($c::plan_taxonomy($context,$budget)['reason']==='native_table_identity_unqualified'&&$wpdb->reads===$reads,'native table ownership');
$manager->table_name='wp_jet_smart_filters_indexer';
$wpdb->source[]=$row(11,21);
expect($c::plan_taxonomy($context,$budget)['reason']==='ambiguous_source_rows','duplicate original relationships unresolved');
echo "PRESENTATION_NATIVE_INDEX_RECONCILIATION: PASS membership swaps, duplicates, source qualification, native table identity, budgets, revision and nonauthorizing plan\n";

array_pop($wpdb->source);
$wpdb->index=[$row(12,21),$row(11,22)];
$previous=$c::plan_taxonomy($context,$budget);
$GLOBALS['posts']=[11=>new WP_Post(11),12=>new WP_Post(12)];
$GLOBALS['terms']=[11=>[new WP_Term(21,'destinations'),new WP_Term(31,'tour-types')],12=>[new WP_Term(22,'destinations')]];
$GLOBALS['meta']=[11=>['service_status'=>['active'],'duration'=>['0']],12=>['service_status'=>['inactive'],'duration'=>['10']]];
$full=static fn($id,$kind,$key,$value)=>['item_id'=>$id,'item_query'=>$kind,'item_key'=>$key,'item_value'=>$value,'item_value_num'=>is_numeric($value)?$value.'.000000':null];
$wpdb->full_index=[
 $full(11,'tax_query','destinations','22'),$full(12,'tax_query','destinations','21'),
 $full(11,'tax_query','tour-types','31'),
 $full(11,'meta_query','service_status','active'),$full(12,'meta_query','service_status','inactive'),
 $full(11,'meta_query','duration','0'),$full(12,'meta_query','duration','10')
];
$wide=['objects'=>10,'options'=>20,'rows'=>30];
$r=$c::qualify_full_object_scope($context,$previous,$wide);
expect($r['state']==='FULL_OBJECT_SCOPE_PROJECTED'&&$r['complete']&&$r['missing_rows']===2&&$r['extra_rows']===2,'complete global scope includes unrelated taxonomy and metadata');
expect(!$r['execution_ready']&&!$r['mutation_granted']&&$r['requires_revalidation'],'projection not execution');
$revision=$r['revision'];
$GLOBALS['meta'][11]['duration']=['5'];
$r=$c::qualify_full_object_scope($context,$previous,$wide);
expect($r['revision']!==$revision&&$r['missing_rows']===3&&$r['extra_rows']===3,'unrelated source metadata revision affects full object scope');
$GLOBALS['meta'][11]['duration']=['0'];
$GLOBALS['meta'][11]['service_status']=['active','inactive'];
expect($c::qualify_full_object_scope($context,$previous,$wide)['reason']==='multiple_metadata_rows_not_qualified','multiple native rows require additional semantics');
$GLOBALS['meta'][11]['service_status']=['active'];
$wpdb->full_index[]=$full(11,'meta_query','unregistered','value');
expect($c::qualify_full_object_scope($context,$previous,$wide)['reason']==='unknown_object_index_row','unregistered row cannot be silently removed');
array_pop($wpdb->full_index);
$manager->definitions['meta_query']['serialized']=['amenities'=>['pool']];
expect($c::qualify_full_object_scope($context,$previous,$wide)['reason']==='global_index_definition_not_qualified','serialized writer not guessed');
$manager->definitions['meta_query']['serialized']=[];
$GLOBALS['custom_writer']=true;
expect($c::qualify_full_object_scope($context,$previous,$wide)['reason']==='custom_index_writer_not_qualified','custom row hooks require adapter');
$GLOBALS['custom_writer']=false;
$wpdb->index=$wpdb->source;
expect($c::qualify_full_object_scope($context,$previous,$wide)['reason']==='localization_revision_not_current','stale candidate revision cannot be reused');
echo "PRESENTATION_NATIVE_INDEX_FULL_SCOPE: PASS native global definitions, unaffected rows, source drift, stale plans, custom writers and unresolved metadata\n";

$wpdb->index=[$row(12,21),$row(11,22)];
$before=$c::plan_taxonomy($context,$budget);
$baseline=$c::qualify_full_object_scope($context,$before,$wide);
expect($baseline['state']==='FULL_OBJECT_SCOPE_PROJECTED'&&$baseline['numeric_drift_rows']===0,'full projection contains numeric parity');
$wpdb->index=$wpdb->source;
$wpdb->full_index[0]=$full(11,'tax_query','destinations','21');
$wpdb->full_index[1]=$full(12,'tax_query','destinations','22');
$r=$c::verify_full_object_scope($context,$baseline,$wide);
expect($r['state']==='INDEX_READBACK_MATCHED'&&$r['index_rows_verified']&&!$r['certifies_live_behavior'],'readback still works after localized drift disappears');
$wpdb->full_index[5]['item_value_num']='1.000000';
$r=$c::verify_full_object_scope($context,$baseline,$wide);
expect($r['state']==='INDEX_READBACK_DIFFERS'&&$r['numeric_drift_rows']===1&&!$r['index_rows_verified'],'numeric projection drift despite matching textual values');
$wpdb->full_index[5]['item_value_num']='0.000000';
$GLOBALS['meta'][11]['duration']=['5'];
$wpdb->full_index[5]=$full(11,'meta_query','duration','5');
$r=$c::verify_full_object_scope($context,$baseline,$wide);
expect($r['state']==='SOURCE_CHANGED'&&!$r['index_rows_verified'],'source drift prevents successful readback even if new index matches');
$GLOBALS['meta'][11]['duration']=['0'];
$wpdb->full_index[5]=$full(11,'meta_query','duration','0');
$wpdb->full_index[]=$wpdb->full_index[5];
$r=$c::verify_full_object_scope($context,$baseline,$wide);
expect($r['state']==='INDEX_READBACK_DIFFERS'&&$r['duplicate_rows']===1,'duplicate row readback');
array_pop($wpdb->full_index);
echo "PRESENTATION_NATIVE_INDEX_READBACK: PASS exact row and numeric projection, stale source and duplicates\n";

// A term no longer present in the actual source must still invalidate
// consumers of the previous indexed membership.
$wpdb->index=[$row(12,21),$row(11,22)];
$wpdb->full_index[0]=$full(11,'tax_query','destinations','22');
$wpdb->full_index[1]=$full(12,'tax_query','destinations','21');
$wpdb->full_index[]=$full(11,'tax_query','destinations','99');
$before=$c::plan_taxonomy($context,$budget);
$impact_baseline=$c::qualify_full_object_scope($context,$before,$wide);
expect(in_array('query_tax:destinations:99',$impact_baseline['cache_dependencies'],true),'removed membership dependency captured before write');
expect($c::plan_verified_cache_impact($context,$impact_baseline,$wide)['reason']==='index_readback_not_verified','impact planning requires verified repair');
$wpdb->index=$wpdb->source;
$wpdb->full_index[0]=$full(11,'tax_query','destinations','21');
$wpdb->full_index[1]=$full(12,'tax_query','destinations','22');
array_pop($wpdb->full_index);
$r=$c::plan_verified_cache_impact($context,$impact_baseline,$wide);
expect($r['state']==='IMPACT_PLANNED'&&$r['index_rows_verified']&&!$r['coverage_complete']&&!$r['cache_invalidated']&&!$r['browser_verified'],'repair verification not closure');
expect(in_array('query_tax:destinations:99',$r['dependencies'],true)&&in_array('post:11',$r['dependencies'],true)&&in_array('query_pt:tours',$r['dependencies'],true),'old and new dependencies retained');
expect(!$r['graph_available']&&$r['unknown_dependency_count']===$r['dependency_count'],'missing graph never treated as negative evidence');
expect($c::plan_verified_cache_impact($context,$impact_baseline,$wide+['dependencies'=>1])['reason']==='dependency_budget_exceeded','no silent truncation');
echo "PRESENTATION_NATIVE_INDEX_CACHE_IMPACT: PASS prior membership, verified readback gate, missing graph and dependency budgets\n";
