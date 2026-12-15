<?php
declare(strict_types=1);

function etg_result_count_expect($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$filter = file_get_contents($root . '/includes/Elementor/DynamicTags/FilterValueTag.php');
$observer = file_get_contents($root . '/assets/js/browser-acceptance-observer.js');

etg_result_count_expect(false !== strpos($filter, "array('result_count', 'result_summary')"), 'only ETG result count/summary tags may expose the browser result-count marker');
etg_result_count_expect(false !== strpos($filter, 'data-etg-dfsb-result-count=""'), 'ETG result tags expose a semantic browser acceptance result-count marker');
etg_result_count_expect(false !== strpos($filter, 'observer reads the tag\'s current text'), 'result-count marker deliberately tracks live tag text instead of storing a stale numeric attribute');
etg_result_count_expect(false !== strpos($observer, "'[data-etg-dfsb-result-count]'"), 'browser observer consumes the explicit ETG result-count marker');
etg_result_count_expect(false !== strpos($observer, "node.getAttribute('data-etg-dfsb-result-count') || node.textContent"), 'empty semantic marker falls through to the current live ETG tag text');
etg_result_count_expect(false !== strpos($observer, 'function domIds(limit)'), 'browser observer uses an explicit bounded DOM ID collector');
etg_result_count_expect(false !== strpos($observer, 'Math.min(5000'), 'full digest proof collection remains bounded to 5000 IDs');
etg_result_count_expect(false !== strpos($observer, 'proofIds.slice(0, 100)'), 'transported rendered IDs remain bounded to 100 even when full digest proof is larger');
etg_result_count_expect(false !== strpos($observer, "return { count: ids.length, authoritative: false, source: 'dom_item_count_fallback' };"), 'DOM item-count fallback remains explicitly non-authoritative when no result-count marker exists');
etg_result_count_expect(false === strpos($observer, '.jet-listing-dynamic-field'), 'browser observer must not scrape arbitrary JetEngine dynamic-field numbers');

echo "Alpha13 result-count observability smoke tests passed.\n";

// A background candidate URI is not the ambient JetSmartFilters request.
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function jet_smart_filters() { return (object) ['query' => $GLOBALS['dfsb_ambient_fixture']]; }
class DfsbAmbientFilterFixture {
    public int $reads = 0;
    public ?array $request = null;
    public function get_query_from_request() {
        $this->reads++;
        return $this->request ?? ['post_type' => 'tours-and-activities', 'tax_query' => []];
    }
}
class DfsbCountQueryFixture {
    public $id = 5;
    public $query_id = 'tours_query_archive';
    public function setup_query() {}
    public function set_filtered_prop($key, $value) { $GLOBALS['dfsb_count_props'][$key]=$value; }
    public function get_items_total_count() { return 31; }
}
require_once $root . '/includes/SEO/JetEngineResultCountAdapter.php';
$GLOBALS['dfsb_ambient_fixture'] = new DfsbAmbientFilterFixture();
$identity = new \DynamicFilterSEOBridge\JetEngine\QueryIdentityResolver(static fn() => [new DfsbCountQueryFixture()]);
$adapter = new \DynamicFilterSEOBridge\SEO\JetEngineResultCountAdapter($identity);
$context = ['provider'=>'jet-engine','query_id'=>'tours_query_archive',
    'provider_observation_matches_url'=>true,'filters'=>['destinations'=>'cairo'],
    'profile'=>['routes'=>[['provider'=>'jet-engine','query_id'=>'tours_query_archive']]]];
$synthetic = $context + ['evidence_only'=>true,'synthetic'=>true,'evidence_origin'=>'synthetic_uri'];
$result = $adapter->resolve($synthetic);
etg_result_count_expect($result['count'] === null && !$result['authoritative'], 'synthetic URI inherited the ambient archive count');
etg_result_count_expect($GLOBALS['dfsb_ambient_fixture']->reads === 0, 'synthetic URI consulted the ambient JSF request');
$actual = $adapter->resolve($context + ['evidence_only'=>true,'synthetic'=>false,'evidence_origin'=>'live_request']);
etg_result_count_expect($actual['count'] === 31 && $actual['authoritative'], 'genuine live request count was lost');
etg_result_count_expect($GLOBALS['dfsb_ambient_fixture']->reads === 1, 'live request adapter was not exercised');
$ajax = $adapter->resolveFilteredQuery($context + ['ajax_only'=>true,'evidence_origin'=>'live_ajax'], ['tax_query'=>[['taxonomy'=>'destinations','terms'=>[1]]]]);
etg_result_count_expect($ajax['count'] === 31 && $ajax['authoritative'], 'explicit AJAX query count was lost');
echo "Ambient request isolation regression passed.\n";

$multi = $context + [
    'provider_server_observed'=>true,'scope_valid'=>true,'runtime_ready'=>true,
    'multi_value_filters'=>['destinations'],'filter_values'=>['destinations'=>['cairo','aswan']],
    'filter_operators'=>['destinations'=>'AND'],'taxonomy_roles'=>['destinations'=>'location'],
    'term_sets'=>['location'=>[
        ['term_id'=>1,'taxonomy'=>'destinations','slug'=>'cairo'],
        ['term_id'=>2,'taxonomy'=>'destinations','slug'=>'aswan'],
    ]],
];
$native=['jet_smart_filters'=>'jet-engine/tours_query_archive','suppress_filters'=>false,'tax_query'=>[
    'destinations'=>['taxonomy'=>'destinations','field'=>'term_id','terms'=>['2','1'],'operator'=>'AND','include_children'=>false],
]];
$GLOBALS['dfsb_ambient_fixture']->request=$native;
$result=$adapter->resolve($multi);
etg_result_count_expect($result['count']===31 && $result['authoritative'],'exact multi-term native count');
foreach(['wrong_terms','wrong_operator','wrong_children','extra_date','wrong_provider','nested_or','missing_clause','suppressed_filters'] as $case){
 $query=$native;
 switch($case){
  case 'wrong_terms':$query['tax_query']['destinations']['terms']=[1];break;
  case 'wrong_operator':$query['tax_query']['destinations']['operator']='IN';break;
  case 'wrong_children':$query['tax_query']['destinations']['include_children']=true;break;
  case 'extra_date':$query['date_query']=['year'=>2026];break;
  case 'wrong_provider':$query['jet_smart_filters']='jet-engine/other';break;
  case 'nested_or':$query['tax_query']['relation']='OR';break;
  case 'missing_clause':$query['tax_query']=[];break;
  case 'suppressed_filters':$query['suppress_filters']=true;break;
 }
 $GLOBALS['dfsb_ambient_fixture']->request=$query;
 $result=$adapter->resolve($multi);
 etg_result_count_expect($result['count']===null&&!$result['authoritative'],'reject '.$case);
}
$GLOBALS['dfsb_ambient_fixture']->request=$native;
$unobserved=$multi;$unobserved['provider_server_observed']=false;
etg_result_count_expect(!$adapter->resolve($unobserved)['authoritative'],'no server observation no count');
$syntheticMulti=$multi+['synthetic'=>true];
etg_result_count_expect(!$adapter->resolve($syntheticMulti)['authoritative'],'synthetic multi-state cannot borrow ambient count');
echo "Native multi-term direct count identity regression passed.\n";

function apply_filters($hook,$value,...$args){
 if($hook==='dfsb_commerce_date_count_projection')return $GLOBALS['dfsb_date_projection']??$value;
 return $value;
}
$dateContext=$multi+['commerce_date_params'=>['mad4b_date_mode'=>'fixed','mad4b_date_from'=>'2026-12-20'],'language'=>'en','unsupported_query_params'=>['mad4b_date_mode'=>'fixed','mad4b_date_from'=>'2026-12-20']];
$GLOBALS['dfsb_date_projection']=['contract'=>'mad4b.date-count-projection.v1','language'=>'en','post_ids'=>[11,12],'authorizing'=>false,'booking_authorized'=>false];
$GLOBALS['dfsb_ambient_fixture']->request=$native;
$r=$adapter->resolveCommerceDate($dateContext);
etg_result_count_expect($r['authoritative']&&$GLOBALS['dfsb_count_props']['post__in']===[11,12],'direct canonical date intersects native count');
$ajaxDate=$dateContext+['ajax_only'=>true,'provider_observation_matches_state'=>true,'unsupported_filter_props'=>['commerce_date_intent_unqualified']];
$r=$adapter->resolveCommerceDate($ajaxDate,['tax_query'=>[['taxonomy'=>'destinations','terms'=>[1,2]]]]);
etg_result_count_expect($r['authoritative'],'explicit AJAX date projection');
$GLOBALS['dfsb_date_projection']['post_ids']=[];
etg_result_count_expect($adapter->resolveCommerceDate($ajaxDate,['tax_query'=>[]])['authoritative']&&$GLOBALS['dfsb_count_props']['post__in']===[PHP_INT_MAX],'empty eligibility must not broaden query');
$GLOBALS['dfsb_date_projection']['language']='de';
etg_result_count_expect(!$adapter->resolveCommerceDate($ajaxDate,['tax_query'=>[]])['authoritative'],'wrong projection locale rejected');
$GLOBALS['dfsb_date_projection']['language']='en';
etg_result_count_expect(!$adapter->resolveCommerceDate(array_replace($ajaxDate,['unsupported_filter_props'=>['commerce_date_intent_unqualified','native_meta_query']]),['tax_query'=>[]])['authoritative'],'additional unqualified filter rejected');
etg_result_count_expect(!$adapter->resolveCommerceDate($dateContext+['synthetic'=>true])['authoritative'],'synthetic date count denied');
unset($GLOBALS['dfsb_date_projection']);
etg_result_count_expect(!$adapter->resolveCommerceDate($dateContext)['authoritative'],'missing provider cannot inherit count');
echo "Commerce canonical date count projection regression passed.\n";

$GLOBALS['dfsb_date_projection']=['contract'=>'mad4b.date-count-projection.v1','language'=>'en','post_ids'=>[11,12],'authorizing'=>false,'booking_authorized'=>false,'native_meta_consumed'=>true];
$legacy=array_replace($dateContext,['commerce_date_params'=>['legacy_archive_date'=>'2026.12.20-2026.12.25'],'unsupported_query_params'=>['native_meta'=>'native_path_state']]);
$GLOBALS['dfsb_ambient_fixture']->request=$native+['meta_query'=>[['relation'=>'OR',['key'=>'mad4b_tour_date_start'],['key'=>'mad4b_tour_date_end']]]];
etg_result_count_expect($adapter->resolveCommerceDate($legacy)['authoritative'],'legacy native count only after owner consumes exact meta');
$GLOBALS['dfsb_date_projection']['native_meta_consumed']=false;
etg_result_count_expect(!$adapter->resolveCommerceDate($legacy)['authoritative'],'unconsumed legacy native meta rejected');
$GLOBALS['dfsb_date_projection']['native_meta_consumed']=true;
etg_result_count_expect(!$adapter->resolveCommerceDate(array_replace($legacy,['unsupported_query_params'=>['native_meta'=>'native_path_state','native_sort'=>'native_path_state']]))['authoritative'],'additional route state rejected');
$dateOnly=array_replace($dateContext,['filters'=>[],'filter_values'=>[],'multi_value_filters'=>[],'term_sets'=>[],'taxonomy_roles'=>[]]);
$GLOBALS['dfsb_ambient_fixture']->request=['jet_smart_filters'=>'jet-engine/tours_query_archive','suppress_filters'=>false];
etg_result_count_expect($adapter->resolveCommerceDate($dateOnly)['authoritative'],'observed date-only provider count');
$GLOBALS['dfsb_ambient_fixture']->request=$native;
etg_result_count_expect(!$adapter->resolveCommerceDate($dateOnly)['authoritative'],'date-only URL cannot borrow extra native tax clauses');
echo "Legacy and date-only native count regression passed.\n";
