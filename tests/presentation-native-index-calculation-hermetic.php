<?php
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-native-index-calculation.php';

function expect($condition,$message){if(!$condition)throw new RuntimeException($message);}
function is_post_type_viewable($type){return in_array($type,['tours','properties'],true);}
function is_taxonomy_viewable($tax){return in_array($tax,['destinations','tour-types'],true);}
function add_filter($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook]=[$cb,$priority,$args];}
function apply_filters($hook,$value){return $hook==='mad4b_presentation_observe_native_index_calculation'?($GLOBALS['enabled']??false):$value;}
function do_action($hook,$value){$GLOBALS['receipts'][]=[$hook,$value];}
function is_admin(){return false;}
function is_user_logged_in(){return false;}
function did_action($hook){return $hook==='wp'?1:0;}
function jet_smart_filters(){return (object)['indexer'=>(object)['is_indexer_enabled'=>true,'indexed_post_types'=>['tours','properties']]];}
final class IndexDatabase {
    public $posts='wp_posts';
    public $postmeta='wp_postmeta';
    public $term_relationships='wp_term_relationships';
    public $term_taxonomy='wp_term_taxonomy';
    public $last_error='';
    public $rows=[];
    public $source_rows=null;
    public $reads=0;
    public $args=[];
    public $sql='';
    public function prepare($sql,$args){$this->sql=$sql;$this->args=$args;return $sql;}
    public function get_results($sql,$format){
        $this->reads++;
        if($this->source_rows!==null){
            $key=str_contains($sql,'wp_postmeta')?$this->args[count($this->args)-2]:'taxonomy';
            return $this->source_rows[$key]??[];
        }
        return $this->rows;
    }
}
$c=MAD4B_SCP_Native_Index_Calculation::class;
$wpdb=new IndexDatabase;
$ctx=['type'=>'post','queried_ids'=>[11,12,12,13],'indexing_data'=>['tax_query'=>['destinations'=>[21,22,23],'tour-types'=>[31]]]];
$indexed=['tax_query'=>['destinations'=>[21=>'2',22=>1],'tour-types'=>[31=>1]]];
$types=['tours','properties'];$budget=['objects'=>20,'options'=>20];
$wpdb->rows=[
 ['taxonomy'=>'destinations','term_id'=>'21','total'=>'2'],
 ['taxonomy'=>'destinations','term_id'=>'22','total'=>'1'],
 ['taxonomy'=>'tour-types','term_id'=>'31','total'=>'1'],
];
$r=$c::compare($indexed,$ctx,$types,$budget);
expect($r['state']==='SOURCE_MATCHED'&&$r['matched']===4&&$r['options']===4,'source counts and omitted zero');
expect(!$r['certifies_query_membership']&&!$r['certifies_index_calculation']&&!$r['authorizing'],'no broad certification or write authority');
expect($wpdb->args===[11,12,13,'tours','properties','destinations','tour-types',21,22,23,31],'query bound to native scope, dynamic types and option IDs');
expect(str_contains($wpdb->sql,'COUNT(DISTINCT p.ID)')&&!str_contains($wpdb->sql,'indexer'),'independent direct relationship source');
$bad=$indexed;$bad['tax_query']['destinations'][21]=3;
$r=$c::compare($bad,$ctx,$types,$budget);
expect($r['state']==='SOURCE_DIFFERS'&&$r['mismatched']===1,'stale or duplicate index count');
$bad=$indexed;$bad['tax_query']['destinations'][99]=1;
expect($c::compare($bad,$ctx,$types,$budget)['state']==='UNRESOLVED','foreign option count not qualified');
$bad=$indexed;$bad['tax_query']['destinations'][21]=-1;
expect($c::compare($bad,$ctx,$types,$budget)['state']==='UNRESOLVED','invalid count');
$reads=$wpdb->reads;
$badctx=$ctx;$badctx['queried_ids']=[1];
expect($c::compare($indexed,$badctx,$types,$budget)['reason']==='native_empty_or_ambiguous_scope','native empty sentinel normalization');
$badctx['queried_ids']=[-1];
expect($c::compare($indexed,$badctx,$types,$budget)['state']==='UNRESOLVED','negative sentinel');
$badctx=$ctx;$badctx['type']='user';
expect($c::compare($indexed,$badctx,$types,$budget)['state']==='UNRESOLVED','unsupported user scope');
$badctx=$ctx;$badctx['indexing_data']=['tax_query'=>['destinations'=>[21]],'meta_query'=>['destinations'=>[21]]];
$collisionNative=['tax_query'=>['destinations'=>[21=>2]]];
$r=$c::compare($collisionNative,$badctx,$types,$budget);
expect($r['state']==='UNRESOLVED'&&$r['colliding_groups']===2,'same native group key cannot be attributed independently');
expect($c::compare($indexed,$ctx,['private'],$budget)['state']==='UNRESOLVED','private post type');
expect($c::compare($indexed,$ctx,$types,['objects'=>2,'options'=>20])['reason']==='object_budget_exceeded','explicit object budget');
expect($c::compare($indexed,$ctx,$types,['objects'=>20,'options'=>2])['reason']==='option_budget_exceeded','explicit option budget');
expect($wpdb->reads===$reads,'unqualified scope never reads source');
$wpdb->last_error='private SQL details';
$r=$c::compare($indexed,$ctx,$types,$budget);
expect($r['reason']==='native_database_error'&&!str_contains(json_encode($r),'private SQL details'),'errors do not export details');
$wpdb->last_error='';
$wpdb->rows[]=$wpdb->rows[0];
expect($c::compare($indexed,$ctx,$types,$budget)['reason']==='ambiguous_source_result','duplicate source rows rejected');
array_pop($wpdb->rows);
$c::register();
expect($GLOBALS['hooks']['jet-smart-filters/filters/indexed-data'][0]===[$c,'observe'],'exact native final index hook');
$reads=$wpdb->reads;
expect($c::observe($indexed,$ctx)===$indexed&&$wpdb->reads===$reads,'ordinary request does not run independent audit');
$GLOBALS['enabled']=true;
expect($c::observe($indexed,$ctx)===$indexed&&$wpdb->reads===$reads+1,'opt-in observer preserves native result');
$r=$GLOBALS['receipts'][0][1];
expect($r['state']==='SOURCE_MATCHED'&&!str_contains(json_encode($r),'destinations'),'aggregate receipt only');
echo "PRESENTATION_NATIVE_INDEX_CALCULATION: PASS direct source scope, zero, drift, native hook, privacy and conservative qualification\n";

$meta=$ctx;
$meta['indexing_data']=['meta_query'=>['service_status'=>['active','inactive','0','pending']]];
$metaCounts=['meta_query'=>['service_status'=>['active'=>2,'inactive'=>1,0=>1]]];
$wpdb->rows=[
 ['meta_key'=>'service_status','meta_value'=>'active','total'=>'2','objects'=>'2'],
 ['meta_key'=>'service_status','meta_value'=>'inactive','total'=>'1','objects'=>'1'],
 ['meta_key'=>'service_status','meta_value'=>'0','total'=>'1','objects'=>'1']
];
$r=$c::compare($metaCounts,$meta,$types,$budget);
expect($r['state']==='SOURCE_MATCHED'&&$r['matched']===4&&$r['source']==='direct_post_metadata_scalar','scalar metadata and zero');
expect($wpdb->args===[11,12,13,'tours','properties','service_status',5001],'metadata query bound to exact scope');
expect(str_contains($wpdb->sql,'wp_postmeta')&&str_contains($wpdb->sql,'COUNT(*)')&&!str_contains($wpdb->sql,'indexer'),'metadata independent of index');
expect(!str_contains(json_encode($r),'service_status')&&!str_contains(json_encode($r),'active'),'no metadata keys or values in result');
$bad=$metaCounts;$bad['meta_query']['service_status']['active']=1;
expect($c::compare($bad,$meta,$types,$budget)['mismatched']===1,'metadata count drift');
$wpdb->rows[0]['total']='3';
expect($c::compare($metaCounts,$meta,$types,$budget)['reason']==='ambiguous_metadata_rows','duplicate rows ambiguous across native index writer modes');
$wpdb->rows[0]['total']='2';
$wpdb->rows[0]['meta_value']='a:1:{i:0;s:6:"active";}';
expect($c::compare($metaCounts,$meta,$types,$budget)['state']==='UNRESOLVED','serialized values not guessed');
$wpdb->rows[0]['meta_value']='Active';
expect($c::compare($metaCounts,$meta,$types,$budget)['state']==='UNRESOLVED','collation ambiguity not guessed');
$wpdb->rows[0]['meta_value']='active';
expect($c::compare($metaCounts,$meta,$types,$budget+['values'=>2])['reason']==='value_budget_exceeded','bounded metadata groups');
$badctx=$meta;$badctx['indexing_data']['meta_query']['service_status|range']=['0_1'=>['min'=>0,'max'=>1]];
$r=$c::compare($metaCounts,$badctx,$types,$budget);
expect($r['state']==='UNRESOLVED'&&$r['colliding_groups']===2,'scalar and range definitions sharing the native key cannot be split');
$range=$ctx;
$range['indexing_data']=['meta_query'=>['duration|range'=>[
 '-5_0'=>['min'=>-5,'max'=>0],'0_10'=>['min'=>0,'max'=>10],
 '10_20'=>['min'=>10,'max'=>20],'30_40'=>['min'=>30,'max'=>40]
]]];
$wpdb->rows=[
 ['meta_key'=>'duration','meta_value'=>'-5','total'=>'1','objects'=>'1'],
 ['meta_key'=>'duration','meta_value'=>'0','total'=>'1','objects'=>'1'],
 ['meta_key'=>'duration','meta_value'=>'10','total'=>'2','objects'=>'2'],
 ['meta_key'=>'duration','meta_value'=>'20','total'=>'1','objects'=>'1'],
];
$rangeCounts=['meta_query'=>['duration'=>['-5_0'=>2,'0_10'=>3,'10_20'=>3]]];
$r=$c::compare($rangeCounts,$range,$types,$budget);
expect($r['state']==='SOURCE_MATCHED'&&$r['matched']===4&&$r['source']==='direct_post_metadata_integer_range','inclusive, overlapping integer ranges');
$bad=$rangeCounts;$bad['meta_query']['duration']['0_10']=2;
expect($c::compare($bad,$range,$types,$budget)['mismatched']===1,'range drift detected');
$wpdb->rows[0]['meta_value']='01';
expect($c::compare($rangeCounts,$range,$types,$budget)['state']==='UNRESOLVED','noncanonical numeric spellings');
$wpdb->rows[0]['meta_value']='2.5';
$r=$c::compare($rangeCounts,$range,$types,$budget);
expect($r['state']==='SOURCE_DIFFERS'&&$r['mismatched']===2,'decimal source changes two range buckets');
$decimalCounts=$rangeCounts;
$decimalCounts['meta_query']['duration']['-5_0']=1;
$decimalCounts['meta_query']['duration']['0_10']=4;
$r=$c::compare($decimalCounts,$range,$types,$budget);
expect($r['state']==='SOURCE_MATCHED'&&$r['source']==='direct_post_metadata_decimal_values_in_integer_ranges','decimal values inside native integer boundaries');
$wpdb->rows[0]['meta_value']='10.000001';
$decimalCounts['meta_query']['duration']['0_10']=3;
$decimalCounts['meta_query']['duration']['10_20']=4;
expect($c::compare($decimalCounts,$range,$types,$budget)['state']==='SOURCE_MATCHED','decimal above boundary excluded from lower range');
$wpdb->rows[0]['meta_value']='9.999999';
$decimalCounts['meta_query']['duration']['0_10']=4;
$decimalCounts['meta_query']['duration']['10_20']=3;
expect($c::compare($decimalCounts,$range,$types,$budget)['state']==='SOURCE_MATCHED','decimal below boundary excluded from upper range');
$wpdb->rows[0]['meta_value']='10.00000001';
expect($c::compare($decimalCounts,$range,$types,$budget)['state']==='UNRESOLVED','excess precision not guessed');
echo "PRESENTATION_NATIVE_META_INDEX: PASS scalar, inclusive range, zero, overlap, drift, ambiguity, privacy and budgets\n";

$wpdb->rows=[
 ['meta_key'=>'service_status','meta_value'=>serialize(['active'=>'true','inactive'=>'false']),'total'=>'2','objects'=>'2'],
 ['meta_key'=>'service_status','meta_value'=>serialize(['inactive','0']),'total'=>'1','objects'=>'1']
];
$r=$c::compare($metaCounts,$meta,$types,$budget);
expect($r['state']==='SOURCE_MATCHED'&&$r['source']==='direct_post_metadata_flat_serialized'&&$r['matched']===4,'canonical checkbox map and flat string list');
expect(!$r['certifies_index_calculation']&&!str_contains(json_encode($r),'active'),'aggregate comparison only');
$bad=$metaCounts;$bad['meta_query']['service_status']['active']=1;
expect($c::compare($bad,$meta,$types,$budget)['mismatched']===1,'serialized source drift');
$wpdb->rows[1]['meta_value']=serialize(['active','0']);
expect($c::compare($metaCounts,$meta,$types,$budget)['reason']==='serialized_option_overlap_unqualified','overlap across serialized groups not guessed');
$wpdb->rows[1]['meta_value']=serialize(['inactive','inactive']);
expect($c::compare($metaCounts,$meta,$types,$budget)['state']==='UNRESOLVED','duplicate values inside serialized list');
$wpdb->rows[1]['meta_value']=serialize(['inactive'=>['nested']]);
expect($c::compare($metaCounts,$meta,$types,$budget)['state']==='UNRESOLVED','nested serialized values rejected');
$wpdb->rows[1]['meta_value']=serialize((object)['inactive'=>'true']);
expect($c::compare($metaCounts,$meta,$types,$budget)['state']==='UNRESOLVED','serialized objects rejected');
$wpdb->rows[1]['meta_value']='inactive';
expect($c::compare($metaCounts,$meta,$types,$budget)['reason']==='mixed_or_unsupported_metadata_representation','mixed scalar and serialized storage not guessed');
echo "PRESENTATION_NATIVE_META_REPRESENTATION: PASS decimal boundaries, flat serialized list/map, overlap, objects, privacy and qualified comparison\n";

$wpdb->source_rows=[
 'taxonomy'=>[
  ['taxonomy'=>'destinations','term_id'=>'21','total'=>'2'],
  ['taxonomy'=>'destinations','term_id'=>'22','total'=>'1']
 ],
 'service_status'=>[
  ['meta_key'=>'service_status','meta_value'=>'active','total'=>'2','objects'=>'2'],
  ['meta_key'=>'service_status','meta_value'=>'inactive','total'=>'1','objects'=>'1'],
 ],
 'duration'=>[
  ['meta_key'=>'duration','meta_value'=>'5.5','total'=>'2','objects'=>'2'],
  ['meta_key'=>'duration','meta_value'=>'10','total'=>'1','objects'=>'1'],
 ]
];
$composite=$ctx;
$composite['indexing_data']=[
 'tax_query'=>['destinations'=>[21,22,23]],
 'meta_query'=>['service_status'=>['active','inactive'],'duration|range'=>['0_10'=>['min'=>0,'max'=>10],'10_20'=>['min'=>10,'max'=>20]]]
];
$native=['tax_query'=>['destinations'=>[21=>2,22=>1]],'meta_query'=>['service_status'=>['active'=>2,'inactive'=>1],'duration'=>['0_10'=>3,'10_20'=>1]]];
$reads=$wpdb->reads;
$r=$c::compare($native,$composite,$types,$budget+['values'=>10]);
expect($r['state']==='SOURCE_MATCHED'&&$r['complete']&&$r['groups']===3&&$r['qualified_groups']===3&&$r['matched']===7,'mixed independent disjoint groups');
expect($wpdb->reads===$reads+3&&end($wpdb->args)===6,'one shared value budget across metadata groups');
expect(!str_contains(json_encode($r),'service_status')&&!str_contains(json_encode($r),'destinations'),'no source identities in aggregate');
$native['meta_query']['duration']['0_10']=2;
$r=$c::compare($native,$composite,$types,$budget);
expect($r['state']==='SOURCE_DIFFERS'&&$r['mismatched']===1&&$r['complete'],'all qualified sources with drift');
$wpdb->source_rows['service_status'][0]['meta_value']='unsupported value';
$r=$c::compare($native,$composite,$types,$budget);
expect($r['state']==='SOURCE_PARTIAL'&&!$r['complete']&&$r['qualified_groups']===2&&$r['unresolved_groups']===1&&$r['mismatched']===1,'partial retains independently observed mismatch');
$r=$c::compare($native,$composite,$types,$budget+['values'=>1]);
expect($r['state']==='SOURCE_PARTIAL'&&$r['qualified_groups']===1&&$r['unresolved_groups']===2,'global budget cannot be multiplied by group count');
$reads=$wpdb->reads;
expect($c::compare($native,$composite,$types,['objects'=>20,'options'=>6])['reason']==='option_budget_exceeded','global option budget preflight');
expect($wpdb->reads===$reads,'over-budget request does not query');
$conflict=$composite;
$conflict['indexing_data']['meta_query']['destinations']=[21];
$r=$c::compare($native,$conflict,$types,$budget);
expect($r['state']==='SOURCE_PARTIAL'&&$r['colliding_groups']===2&&$r['qualified_groups']===1,'colliding key groups remain unresolved while other sources are compared');
$alias=$composite;$alias['indexing_data']['meta_query']['duration,service_status']=['yes'];
expect($c::compare($native,$alias,$types,$budget)['reason']==='ambiguous_composite_key','native key aliases need independent matching semantics');
$foreign=$native;$foreign['meta_query']['unknown']=['yes'=>1];
expect($c::compare($foreign,$composite,$types,$budget)['reason']==='native_option_scope_differs','foreign native groups rejected');
echo "PRESENTATION_NATIVE_COMPOSITE_INDEX: PASS disjoint sources, shared budgets, collisions, partial and mismatch preservation\n";
