<?php
/** Actual native owner callbacks with isolated, explicit synthetic context.
 * Does not replace the browser/JetEngine lifecycle integration test. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local'||!is_readable(ABSPATH.'service-ids.json'))exit(2);
if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
require_once ABSPATH.'observer/098-service-visibility-elementor.php';
require_once ABSPATH.'observer/market-nationality-recommendations.php';
$seed=json_decode(file_get_contents(ABSPATH.'service-ids.json'),true);
if(service_channel_mode('transportations')!=='tour_only'||service_channel_mode('properties')!=='standalone_and_tour')throw new RuntimeException('fixture service state mismatch');
if(!taxonomy_exists('destinations'))register_taxonomy('destinations',['properties','transportations'],['public'=>true]);
$context=['market_profile_id'=>'','passport_manual'=>'','passport_auto'=>'','destination_id'=>0,'surface'=>'destination','market_country'=>'','passport_verified'=>false];
add_filter('company_recommendation_context',static fn($v)=>$context);
$deny=false;
add_filter('company_recommendation_post_audience',static function($rules,$post)use(&$deny,$seed){
    if($deny&&(int)$post->ID===$seed['posts']['properties'])$rules['market_profile_ids']='fixture-restricted-market';
    return $rules;
},10,2);
// Isolate the native post-result filters from the earlier service restriction.
add_action('pre_get_posts',static function($q)use($seed){
    $ids=array_map('intval',(array)$q->get('post__in'));$expected=array_values($seed['posts']);sort($ids);sort($expected);
    if(!$q->is_main_query()&&$ids===$expected)$q->set('post_type',array_keys($seed['posts']));
},102);
$a=MAD4B_SCP_Native_Presentation_Adapters::class;
$a::observe_queries();
foreach(['allowed','audience-denied','gap'] as $mode){
    $deny=$mode==='audience-denied';
    $native=new WP_Query(['post_type'=>array_keys($seed['posts']),'post_status'=>'publish','post__in'=>array_values($seed['posts']),
        'posts_per_page'=>5,'orderby'=>'ID','order'=>'ASC','ignore_sticky_posts'=>true]);
    if(array_map(static fn($p)=>$p->ID,$native->posts)!==array_values($seed['posts']))throw new RuntimeException('fixture native page mismatch');
    // A synthetic provider definition activates the actual recommendation
    // filter. Native WP_Query rows and the decision owners are real.
    $q=(object)['id'=>$seed['query'],'query'=>['post_type'=>array_keys($seed['posts']),'tax_query'=>[['taxonomy'=>'destinations']]]];
    $a::query_started($q);$a::observe_wp_query($native,$q);
    $fault=static function($items,$query)use($q,$mode,$seed){
        if($query===$q&&$mode==='gap'){$p=get_post($seed['posts']['transportations']);if($p instanceof WP_Post)$items[]=$p;}
        return $items;
    };
    add_filter('jet-engine/query-builder/query/items',$fault,1600,2);
    $result=apply_filters('jet-engine/query-builder/query/items',$native->posts,$q);
    remove_filter('jet-engine/query-builder/query/items',$fault,1600);
    $r=$a::query_observation($q)['policy_observation'];
    $expected=$mode==='gap'?'UNRESOLVED':'OWNER_POLICY_MATCH';
    if(($r['state']??null)!==$expected)throw new RuntimeException('policy chain '.$mode.' '.json_encode($r));
    if($mode!=='gap'&&(array_column($r['stages'],'policy')!==['service_channel_visibility.v1','recommendation_audience_visibility.v1']||
        $r['output_count']!==($deny?0:1)||$r['removed']!==($deny?2:1)))throw new RuntimeException('policy stages mismatch');
    echo wp_json_encode(['mode'=>$mode,'policy'=>$r,'count'=>count($result)]).PHP_EOL;
}
