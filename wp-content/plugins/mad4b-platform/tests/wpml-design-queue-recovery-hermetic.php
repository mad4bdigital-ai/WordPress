<?php
/** Exercise the original native WPML queue, not a substitute worker. */
define('ABSPATH',__DIR__);
define('WP_CONTENT_DIR',dirname(__DIR__,3));
define('WP_PLUGIN_DIR',dirname(__DIR__,2));
define('WPMU_PLUGIN_DIR',dirname(__DIR__,2).'/fixture-no-mu');
define('ICL_SITEPRESS_VERSION','fixture');
class WP_Error {
    function __construct(private string $code){}
    function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action($hook,$callback,$priority=10,$accepted=1){$GLOBALS['hooks'][$hook][$priority][]=$callback;}
function is_admin(){return false;}
function did_action($hook){return 0;}
function add_filter(...$args){}
function add_shortcode($tag,$callback){$GLOBALS['shortcodes'][$tag]=$callback;}
function wp_get_environment_type(){return $GLOBALS['environment']??'staging';}
function home_url(){return $GLOBALS['origin']??'https://fixture.invalid';}
function untrailingslashit($s){return rtrim((string)$s,'/\\');}
function shortcode_exists($tag){return false;}
function has_filter($hook){return !in_array($hook,$GLOBALS['missing_hooks']??[],true)?10:false;}
function current_user_can($cap,...$args){return !empty($GLOBALS['allowed']);}
function wp_doing_cron(){return !empty($GLOBALS['cron']);}
function wp_cache_delete(...$args){return true;}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$autoload=false){$GLOBALS['options'][$k]=$v;return true;}
function wp_generate_uuid4(){return 'fixture-generation-'.++$GLOBALS['fixture_generation_counter'];}
function wp_next_scheduled($event){return $GLOBALS['scheduled']??false;}
function wp_schedule_single_event($ts,$event){$GLOBALS['scheduled']=$ts;return true;}
function wp_unschedule_event($ts,$event){unset($GLOBALS['scheduled']);return true;}
function get_post_types(...$args){return ['page'=>'page','new_fixture_type'=>'new_fixture_type'];}
function post_type_exists($type){return in_array($type,['page','elementor_library','new_fixture_type'],true);}
function is_post_type_viewable($type){return true;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_post_meta($id,$key,$single){if($key==='_elementor_data'&&isset($GLOBALS['archive_trees'][$id]))return json_encode($GLOBALS['archive_trees'][$id]);return $key==='_elementor_data'&&!empty($GLOBALS['section_fixture'])?'[{"id":"a","elType":"container","settings":[],"elements":[]}]':'';}
function get_post_type($id){return isset($GLOBALS['archive_trees'][$id])?'elementor_library':'page';}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
function wp_is_uuid($v){return is_string($v)&&preg_match('/^[0-9a-f-]{36}$/D',$v)===1;}
function is_preview(){return false;}
function is_post_type_archive($type){return $type==='tours-and-activities';}
function is_singular($types=''){return false;}
function esc_attr($v){return htmlspecialchars($v,ENT_QUOTES);}
function get_post_status($id){return 'publish';}
function get_post($id){
    if(!empty($GLOBALS['reenqueue'])&&$GLOBALS['reenqueue']===$id){
        unset($GLOBALS['reenqueue']);
        MAD4B_WPML_Design_Reconciliation_V1::enqueue($id);
    }
    if(in_array($id,$GLOBALS['missing']??[],true))return null;
    return (object)['ID'=>$id,'post_type'=>'page','post_status'=>'publish'];
}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function apply_filters($tag,$value,...$args){
    if($tag==='wpml_object_id')return $GLOBALS['archive_map'][(int)$value]??0;
    return match($tag){
        'wpml_default_language'=>$GLOBALS['default_language']??'es',
        'wpml_current_language'=>$GLOBALS['current_language']??'es',
        'wpml_post_language_details'=>['language_code'=>'es'],
        'wpml_active_languages'=>['es'=>['code'=>'es']],
        'wpml_element_trid'=>(int)($GLOBALS['archive_trids'][$args[0]]??$args[0]),
        'wpml_get_element_translations'=>['es'=>(object)['element_id'=>(int)$args[0]]],
        'mad4b_wpml_design_queue_batch_size'=>$GLOBALS['batch']??8,
        default=>$value,
    };
}
class FixtureDB {
    public $options='wp_fixture_options';
    public array $locks=[];
    function prepare($query,$key){return [$query,$key];}
    function get_var($query){
        [$sql,$key]=$query;
        if(str_contains($sql,'GET_LOCK')){
            if(isset($this->locks[$key]))return 0;
            $this->locks[$key]=true;return 1;
        }
        unset($this->locks[$key]);return 1;
    }
}
$GLOBALS['wpdb']=new FixtureDB;
$GLOBALS['fixture_generation_counter']=0;
$GLOBALS['options']=['icl_sitepress_settings'=>['active_languages'=>['es']]];
$GLOBALS['allowed']=true;
require __DIR__.'/../mad4b-platform.php';
foreach($GLOBALS['hooks']['plugins_loaded'][60]??[] as $loader)$loader();
if(!class_exists('MAD4B_WPML_Design_Reconciliation_V1',false))throw new RuntimeException('native owner not loaded');
$c='MAD4B_WPML_Design_Reconciliation_V1';
function ok($label,$condition){if(!$condition)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
ok('native plugin loads original WPML owner without MU bootstrap',class_exists($c,false));
foreach($GLOBALS['hooks']['plugins_loaded'][15]??[] as $loader)$loader();
$owners=['MAD4B_Elementor_Localization_V1','MAD4B_Elementor_Style_Parity_V1','MAD4B_WPML_ContentJob_Adapter','MAD4B_WPML_Translation_Need_V1','MAD4B_WPML_Technical_Copy_V1','MAD4B_WPML_Section_Content_Jobs'];
foreach($owners as $owner)ok('native owner loaded '.$owner,class_exists($owner,false));
// Other native owners (for example gallery) may share the hook priority.
$before_hooks=$GLOBALS['hooks'];
foreach($GLOBALS['hooks']['plugins_loaded'][15]??[] as $loader)$loader();
$localization_boots=array_filter($GLOBALS['hooks']['plugins_loaded'][30]??[],static fn($callback)=>$callback===['MAD4B_Elementor_Localization_V1','boot']);
ok('native loader idempotent',count($localization_boots)===1&&$GLOBALS['hooks']===$before_hooks);

foreach($GLOBALS['hooks']['plugins_loaded'][60]??[] as $loader)$loader();
foreach($GLOBALS['hooks']['plugins_loaded'][75]??[] as $boot)$boot();
$c::boot();
ok('native and fallback boot register only one worker',count($GLOBALS['hooks'][$c::EVENT][10]??[])===1);
foreach(['staging','production','development','local'] as $environment){
    $GLOBALS['environment']=$environment;$GLOBALS['origin']='https://'.$environment.'.fixture.invalid';
    ok('native diagnostic parity '.$environment,$c::available()&&!$c::enabled()&&!is_wp_error($c::reconcile(1,false)));
}
ok('no automatic write on unconfigured site',!$c::enqueue(1)&&is_wp_error($c::reconcile(1,true)));
ok('localization and style discovery independent of site identity',MAD4B_Elementor_Localization_V1::enabled()&&MAD4B_Elementor_Style_Parity_V1::enabled());
ok('technical classifier and sections independent of site identity',MAD4B_WPML_Translation_Need_V1::ready()&&MAD4B_WPML_Section_Content_Jobs::enabled());
ok('portable design write opt-in retained',!MAD4B_Portable_Module_Scope_V1::design_sync_allowed());
ok('new registered post type included',in_array('new_fixture_type',(new ReflectionMethod(MAD4B_Elementor_Localization_V1::class,'types'))->invoke(null),true));
ok('ContentJob executor still requires actual provider',!MAD4B_WPML_ContentJob_Adapter::ready());

$GLOBALS['options']['mad4b_wpml_design_auto_sync_enabled_v1']='yes';
ok('explicit local policy independent of environment',$c::enabled());
$GLOBALS['missing_hooks']=['wpml_element_trid'];
ok('incomplete provider not admitted',!$c::available()&&!$c::enabled());
$GLOBALS['missing_hooks']=[];
$GLOBALS['allowed']=false;
ok('manual apply still requires native editor',is_wp_error($c::reconcile(1,true)));
ok('unauthorized direct worker denied',is_wp_error($c::run_queue()));
$GLOBALS['allowed']=true;
for($i=1;$i<=100;$i++)if($c::enqueue($i)!==true)throw new RuntimeException('enqueue');
ok('more than 60 source jobs retained',count(get_option($c::QUEUE))===100);
ok('native event scheduled',wp_next_scheduled($c::EVENT)!==false);
$first=get_option($c::QUEUE)[1]['generation'];
$c::enqueue(1);
ok('new edit replaces exact generation',get_option($c::QUEUE)[1]['generation']!==$first&&count(get_option($c::QUEUE))===100);
$GLOBALS['options'][$c::QUEUE]=[1=>time()-100,2=>time()-100,3=>time()-100];
$GLOBALS['missing']=[2];$GLOBALS['batch']=2;unset($GLOBALS['scheduled']);
$c::run_queue();$queue=get_option($c::QUEUE);
ok('legacy queue migrated and successful source removed',!isset($queue[1]));
ok('failed source retained with backoff',($queue[2]['attempts']??0)===1&&$queue[2]['state']==='retry'&&$queue[2]['next_at']>time());
ok('configurable batch preserves remaining work',isset($queue[3])&&$queue[3]['attempts']===0);
ok('next native event scheduled',wp_next_scheduled($c::EVENT)!==false);
$GLOBALS['missing']=[];unset($GLOBALS['scheduled']);$c::run_queue();$queue=get_option($c::QUEUE);
ok('future retry does not block ready work',!isset($queue[3])&&isset($queue[2])&&$queue[2]['attempts']===1);
$GLOBALS['options'][$c::QUEUE][2]['next_at']=0;unset($GLOBALS['scheduled']);
$c::run_queue();
ok('restart resumes retained job without replay payload',get_option($c::QUEUE)===[]);
$GLOBALS['options'][$c::QUEUE]=[4=>time()-100];$GLOBALS['reenqueue']=4;unset($GLOBALS['scheduled']);
$c::run_queue();
ok('new generation survives older worker completion',isset(get_option($c::QUEUE)[4])&&get_option($c::QUEUE)[4]['generation']!=='legacy-'.(time()-100));
$GLOBALS['default_language']='';
ok('unresolved default language cannot enqueue',!$c::enqueue(5));
$GLOBALS['default_language']='es';
$GLOBALS['options']['mad4b_wpml_design_auto_sync_enabled_v1']='no';
ok('existing mutation policy respected',!$c::enqueue(5));
$GLOBALS['options']['mad4b_wpml_design_auto_sync_enabled_v1']='yes';
$base=['unresolved_refs_or_widgets'=>0,'unmet_language_count'=>0,'translations'=>[],'family_coverage'=>['structural_readback_pass'=>true]];
ok('verified structural result reconciled',$c::queue_result_state($base)['state']==='reconciled');
ok('unresolved translation retained',$c::queue_result_state(array_replace($base,['unmet_language_count'=>1]))['state']==='review');
ok('incomplete family retained',$c::queue_result_state(array_replace($base,['family_coverage'=>['structural_readback_pass'=>false]]))['state']==='review');
ok('CSS error retained',$c::queue_result_state(array_replace($base,['translations'=>[['css_warning'=>'regeneration_required']]]))['reason']==='css_regeneration_required');
ok('unverified write retained',$c::queue_result_state(array_replace($base,['translations'=>[['would_update'=>true,'updated'=>false]]]))['state']==='retry');
ok('invalid result retained',$c::queue_result_state([])['state']==='retry');
$GLOBALS['allowed']=false;$GLOBALS['cron']=true;
$GLOBALS['options'][$c::QUEUE]=[8=>time()-100];
$c::run_queue();
ok('explicit local policy permits original native cron worker',get_option($c::QUEUE)===[]);
$GLOBALS['cron']=false;$GLOBALS['allowed']=true;
$c::enqueue(9);$generation=get_option($c::QUEUE)[9]['generation'];
ok('stale cancellation rejected',is_wp_error($c::cancel_pending(9,'obsolete'))&&isset(get_option($c::QUEUE)[9]));
$worker='mad4b_design_'.substr(hash('sha256',$GLOBALS['wpdb']->options.'|worker'),0,40);
$GLOBALS['wpdb']->locks[$worker]=true;
ok('active worker not interrupted',is_wp_error($c::cancel_pending(9,$generation))&&isset(get_option($c::QUEUE)[9]));
unset($GLOBALS['wpdb']->locks[$worker]);
$GLOBALS['allowed']=false;
ok('unauthorized cancellation denied',is_wp_error($c::cancel_pending(9,$generation)));
$GLOBALS['allowed']=true;
$receipt=$c::cancel_pending(9,$generation);
ok('exact pending cancellation',($receipt['state']??'')==='cancelled'&&!isset(get_option($c::QUEUE)[9])&&$receipt['active_process_terminated']===false);
$GLOBALS['section_fixture']=true;
$sections=MAD4B_WPML_Section_Content_Jobs::class;
$key='mad4b_wpml_section_jobs_queue_v1';
for($i=1;$i<=100;$i++)$sections::request($i);
ok('section queue retains more than 80 sources',count(get_option($key))===100);
$GLOBALS['options'][$key]=[1=>time()-100,2=>time()-100];
$GLOBALS['missing']=[2];
$sections::drain();
ok('section drain preserves unavailable source',!isset(get_option($key)[1])&&get_option($key)[2]['attempts']===1);
$GLOBALS['missing']=[];$GLOBALS['options'][$key][2]['next_at']=0;
$sections::drain();
ok('section drain resumes after provider readback',get_option($key)===[]);
ok('worker and ledger locks released',$GLOBALS['wpdb']->locks===[]);
$GLOBALS['options']['home']='http://local.fixture.invalid';
$GLOBALS['environment']='local';
$scope=MAD4B_Portable_Module_Scope_V1::class;
ok('local modules do not require UUID or HTTPS enrollment',$scope::local_available()&&$scope::evidence_site_uuid('338-mad4b-js-cpu-intelligence')==='');
ok('CPU diagnostics available without imported identity',MAD4B_JS_CPU_Intelligence::scope()&&!MAD4B_JS_CPU_Intelligence::report());
ok('critical frontend changes retain explicit local opt-in',!MAD4B_Critical_Front_Scripts_V1::scope());
$GLOBALS['options']['mad4b_critical_front_scripts_enabled_v1']='yes';
ok('critical frontend explicit local opt-in independent of environment',MAD4B_Critical_Front_Scripts_V1::scope());
$GLOBALS['current_language']='pt-br';
ok('passport locale not limited to original six languages',MAD4B_Fluent_Passport_Locale_V1::language()==='pt-br');
$GLOBALS['options']['mad4b_explore_global_contrast_v1']=['enabled'=>true,'widget_id'=>'local-cta'];
ob_start();foreach($GLOBALS['hooks']['wp_head'][90]??[] as $callback)$callback();$markup=ob_get_clean();
ok('contrast targets locally configured widget',str_contains($markup,'elementor-element-local-cta')&&!str_contains($markup,'40a11b6b'));
$archive=MAD4B_Archive_Hero_Price_V1::class;
$node=['id'=>'local-price','widgetType'=>'text-editor','settings'=>['editor'=>'old']];
$GLOBALS['archive_trees']=[71=>[$node],72=>[$node],73=>[$node]];
$GLOBALS['archive_map']=[72=>71,73=>71];$GLOBALS['archive_trids']=[71=>10,72=>10,73=>20];
ok('archive without local binding stays inactive',!$archive::scope());
$GLOBALS['options']['mad4b_archive_hero_price_binding_v1']=['template_id'=>71,'widget_id'=>'local-price'];
ok('archive local template binding verified',$archive::scope()&&$archive::binding()['legacy_geometry']===false);
ok('archive canonical widget rewritten by exact local binding',str_contains($archive::patch_elementor([$node],71)[0]['settings']['editor'],'mad4b-archive-price-value'));
ok('archive translated family recognized dynamically',str_contains($archive::patch_elementor([$node],72)[0]['settings']['editor'],'mad4b-archive-price-value'));
ok('archive unrelated translation family not modified',$archive::patch_elementor([$node],73)===[$node]);
ok('duplicate translated widget not modified',$archive::patch_elementor([$node,$node],72)===[$node,$node]);
$GLOBALS['archive_trees'][71]=[$node,$node];
ok('ambiguous archive widget binding rejected',!$archive::scope());
