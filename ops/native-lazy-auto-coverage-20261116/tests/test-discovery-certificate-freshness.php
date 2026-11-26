<?php
namespace Jet_Engine\Query_Builder {
 class Manager {
  static function instance(){return new self;}
  function get_query_by_id($id){return (object)['query_type'=>'terms'];}
 }
}
namespace {
 define('WP_CLI',true);define('DAY_IN_SECONDS',86400);
 define('WP_CONTENT_DIR',sys_get_temp_dir().'/mad4b-freshness-fixture-'.getmypid());
 $dir=WP_CONTENT_DIR.'/uploads/elementor/css';mkdir($dir,0700,true);
 file_put_contents($dir.'/post-51.css',str_repeat('css;',40));
 register_shutdown_function(static function()use($dir){unlink($dir.'/post-51.css');rmdir($dir);rmdir(dirname($dir));rmdir(dirname(dirname($dir)));rmdir(WP_CONTENT_DIR);});
 $case=$argv[2];$now=time();
 $GLOBALS['lang']='en';$GLOBALS['calls']=0;
 $GLOBALS['opts']=['elementor_active_kit'=>44,'mad4b_css_ai_epoch_v1'=>12,
  'icl_sitepress_settings'=>['active_languages'=>['en']],'page_on_front'=>11,
  '_wcml_settings'=>['currency_options'=>['USD'=>[]]],
  'mad4b_secondary_grid_lazy_layout_proofs_v1'=>['entries'=>[
   '51|en|mobile'=>['ajax_parity_by_market'=>['de-usd'=>['audited_at'=>$now-100]]],
   '51|en|wide'=>['ajax_parity_by_market'=>['de-usd'=>['audited_at'=>$now-200]]],
  ]]];
 if($case==='missing')unset($GLOBALS['opts']['mad4b_secondary_grid_lazy_layout_proofs_v1']['entries']['51|en|wide']);
 if($case==='future')$GLOBALS['opts']['mad4b_secondary_grid_lazy_layout_proofs_v1']['entries']['51|en|wide']['ajax_parity_by_market']['de-usd']['audited_at']=$now+30;
 if($case==='expired')$GLOBALS['opts']['mad4b_secondary_grid_lazy_layout_proofs_v1']['entries']['51|en|wide']['ajax_parity_by_market']['de-usd']['audited_at']=$now-8*DAY_IN_SECONDS;
 function get_option($k,$default=false){return $GLOBALS['opts'][$k]??$default;}
 function home_url($p=''){return 'https://fixture.test'.$p;}
 function wp_parse_url($url,$part){return parse_url($url,$part);}
 function wp_get_environment_type(){return 'staging';}
 function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
 function apply_filters($h,$v,...$args){return $h==='wpml_current_language'?$GLOBALS['lang']:$v;}
 function do_action($h,$v){if($h==='wpml_switch_language')$GLOBALS['lang']=$v;}
 function get_post_status($id){return 'publish';}
 function get_permalink($id){return home_url('/fixture');}
 function get_post_meta($id,$key,$single){
  if($key==='_elementor_page_settings')return ['viewport_mobile'=>767];
  if($id===51)return str_repeat('listing source;',20);
  return json_encode([['widgetType'=>'jet-listing-grid','id'=>'123abcd','settings'=>['custom_query_id'=>41,'lisitng_id'=>51,'padding'=>str_repeat('x',200)]]]);
 }
 function mad4b_render_query_market_identity(){
  return ['country'=>($GLOBALS['case']==='market'&&$GLOBALS['calls']?'US':'DE'),'currency'=>'USD'];
 }
 function mad4b_secondary_grid_lazy_parent_condition_proven(...$args){return true;}
 function mad4b_render_query_sensitive_semantics($q){return false;}
 function mad4b_render_query_generation_for_id($q){return 'fixture-generation';}
 function mad4b_secondary_grid_lazy_ajax_parity_proven(...$args){
  $GLOBALS['calls']++;
  if($GLOBALS['case']==='epoch')$GLOBALS['opts']['mad4b_css_ai_epoch_v1']=13;
  if($GLOBALS['case']==='registry')$GLOBALS['opts']['mad4b_secondary_grid_lazy_layout_proofs_v1']['changed']=true;
  return $GLOBALS['case']!=='denied';
 }
 $wpdb=new class {public $posts='fixture_posts';function prepare(...$args){return '';}function get_col($q){return [];}};
 ob_start();require $argv[1];$result=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
 if(count($result['candidates'])!==1||$GLOBALS['calls']!==1)throw new \RuntimeException('Discovery or validator count');
 $row=$result['candidates'][0];$f=$row['certificate_freshness'];
 if($f['authorizing']!==false)throw new \RuntimeException('Unexpected authority');
 if($case==='valid'){
  if($f['state']!=='runtime_validated_timing_observed'||$f['oldest_audited_at']!==$now-200||$f['earliest_expiry_at']!==$now-200+7*DAY_IN_SECONDS)throw new \RuntimeException('Expected validated timing');
 }else if($f['state']!=='unobserved'||$f['oldest_audited_at']!==null||$f['earliest_expiry_at']!==null)throw new \RuntimeException('Unexpected timing: '.$case);
 if($row['runtime_admitted']!==($case!=='denied'))throw new \RuntimeException('Native validator result changed');
 echo "PASS $case\n";
}
