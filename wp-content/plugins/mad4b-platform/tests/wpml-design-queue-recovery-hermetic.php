<?php
/** Exercise the original native WPML queue, not a substitute worker. */
define('ABSPATH',__DIR__);
define('ICL_SITEPRESS_VERSION','fixture');
class WP_Error {
    function __construct(private string $code){}
    function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$args){}
function add_filter(...$args){}
function wp_get_environment_type(){return 'staging';}
function home_url(){return 'https://tours.dev.mad4b.com';}
function wp_cache_delete(...$args){return true;}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$autoload=false){$GLOBALS['options'][$k]=$v;return true;}
function wp_generate_uuid4(){return 'fixture-generation-'.++$GLOBALS['generation'];}
function wp_next_scheduled($event){return $GLOBALS['scheduled']??false;}
function wp_schedule_single_event($ts,$event){$GLOBALS['scheduled']=$ts;return true;}
function wp_unschedule_event($ts,$event){unset($GLOBALS['scheduled']);return true;}
function get_post_types(...$args){return ['page'=>'page'];}
function get_post_meta($id,$key,$single){return '';}
function get_post_type($id){return 'page';}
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
    return match($tag){
        'wpml_default_language'=>$GLOBALS['default_language']??'es',
        'wpml_post_language_details'=>['language_code'=>'es'],
        'wpml_active_languages'=>['es'=>['code'=>'es']],
        'wpml_element_trid'=>(int)$args[0],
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
$GLOBALS['generation']=0;
$GLOBALS['options']=['icl_sitepress_settings'=>['active_languages'=>['es']]];
require __DIR__.'/../modules/presentation/349-mad4b-wpml-design-reconciliation.php';
$c='MAD4B_WPML_Design_Reconciliation_V1';
function ok($label,$condition){if(!$condition)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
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
ok('worker and ledger locks released',$GLOBALS['wpdb']->locks===[]);
