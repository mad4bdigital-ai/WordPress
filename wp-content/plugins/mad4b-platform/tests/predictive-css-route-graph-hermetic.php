<?php
// No network or WordPress writes: options and manifest are isolated fixtures.
define('ABSPATH',__DIR__.'/');
$root=sys_get_temp_dir().'/mad4b-predictive-graph-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/mad4b-predictive-css-v2',0700);define('WP_CONTENT_DIR',$root);
$file=$root.'/mad4b-predictive-css-v2/manifest.json';
register_shutdown_function(static function()use($file,$root){if(is_file($file))unlink($file);rmdir(dirname($file));rmdir($root);});
function add_action(...$a){} function do_action(...$a){}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['opts'][$key]=$value;return true;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function wp_get_environment_type(){return 'staging';}
function apply_filters($name,$value,...$rest){return $name==='wpml_active_languages'?['en'=>[]]:($name==='wpml_current_language'?'en':$value);}
final class MAD4B_LSC_Local_Provider_V1 {public static function local_css_eligible(){return true;}}
final class MAD4B_Page_Dependency_Cache {public static array $live=[];public static function route_revision($path,$language,$device){return self::$live[$device]??[];}}
require dirname(__DIR__).'/modules/critical-css/422-mad4b-public-critical-css-runtime.php';
require dirname(__DIR__).'/modules/compat/company-performance-intelligence.php';
$c=MAD4B_Company_Performance_Intelligence::class;$checks=0;
function check($label,$ok){if(!$ok)throw new RuntimeException($label);++$GLOBALS['checks'];echo "PASS $label\n";}
$host='fixture.invalid';$sha=str_repeat('a',64);$doc=str_repeat('b',64);$critical=str_repeat('c',64);
$ctx=['site_host'=>$host,'environment'=>'staging','path'=>'/','locale'=>'en','device'=>'desktop','source_bundle_sha'=>$sha,'elementor_doc_fingerprint'=>$doc,'css_epoch'=>129,'approved_variant_shas'=>[$sha],'discovery_fresh'=>true,'live_runtime_mode'=>'on'];
$graph=['contract'=>'mad4b.page-dependency.route-revision.v1','state'=>'observed','site_uuid'=>'12345678-1234-4321-8123-123456789abc','site_host'=>$host,'environment'=>'staging','path'=>'/','language'=>'en','device'=>'desktop','graph_epoch'=>'7','edge_digest'=>str_repeat('d',64),'qualification_revision'=>str_repeat('e',64),'global_css_epoch'=>129,'requires_global_epoch'=>true,'selective_reuse_authorized'=>false];
$binding=array_intersect_key($graph,array_flip(['contract','site_uuid','site_host','environment','path','language','device','graph_epoch','edge_digest','qualification_revision','global_css_epoch']));
MAD4B_Page_Dependency_Cache::$live=['desktop'=>$graph,'mobile'=>array_replace($graph,['device'=>'mobile','qualification_revision'=>str_repeat('f',64)])];
$pairs=[];for($i=0;$i<6;$i++)$pairs[]=['native'=>['ttfb_ms'=>100,'fcp_ms'=>1000,'lcp_ms'=>1500,'cls'=>0,'js_errors'=>0],'candidate'=>['ttfb_ms'=>100,'fcp_ms'=>700,'lcp_ms'=>1200,'cls'=>0,'js_errors'=>0],'same_document'=>true,'same_css_source'=>true,'order'=>$i%2?'AB':'BA','cache_tier'=>$i<3?'cold':'warm','viewport_width'=>$i%2?1440:1024,'interaction_state'=>'pass','visual_state'=>'pass'];
$record=array_intersect_key($ctx,array_flip(['site_host','environment','path','locale','device','source_bundle_sha','elementor_doc_fingerprint','css_epoch']))+['contract'=>'mad4b.css-evidence-record.v2','source'=>'staging_chromium_ab','candidate'=>'critical_async','captured_at_utc'=>gmdate('c'),'pairs'=>$pairs];
$bound=$record+['route_graph_revision'=>$binding];
check('legacy evidence retains existing qualification',$c::css_evidence_policy_v2($record,$ctx)['public_eligible']);
$d=$c::css_evidence_policy_v2($bound,$ctx);check('desktop graph bound to actual evidence',$d['public_eligible']&&$d['route_graph_revision']===$binding);
$mobile=$ctx;$mobile['device']='mobile';$bad=$bound;$bad['device']='mobile';check('desktop graph rejected in mobile scope',!$c::css_evidence_policy_v2($bad,$mobile)['public_eligible']);
$opts=['home'=>'https://'.$host,'mad4b_perf_predictive_css_v2'=>'on','mad4b_css_ai_epoch_v1'=>129,'mad4b_adaptive_presentation_discovery_v1'=>['state'=>'observed','published_graph_digest'=>str_repeat('1',64)],'mad4b_perf_css_browser_evidence_v2'=>['contract'=>'mad4b.css-evidence-collection.v2','site_host'=>$host,'records'=>[$bound]]];
$plan=['state'=>'certified','performance_gate'=>['status'=>'pass'],'critical_sha'=>$critical,'route_graph_revision'=>$binding];
$manifest=['contract'=>'mad4b.predictive-css-plan.v2','site_host'=>$host,'release_state'=>'device_certified','routes'=>['/|en'=>['path'=>'/','language'=>'en','css_epoch'=>129,'elementor_doc_fingerprint'=>$doc,'bundle_sha'=>$sha,'discovery_digest'=>str_repeat('1',64),'devices'=>['desktop'=>$plan]]]];
file_put_contents($file,json_encode($manifest));$receipt=$c::refresh_css_policy_receipt_v2();check('receipt carries exact measured graph',$receipt['approved_count']===1&&reset($receipt['policies'])['route_graph_revision']===$binding);
MAD4B_Page_Dependency_Cache::$live['desktop']['qualification_revision']=str_repeat('9',64);
check('changed graph rejects browser evidence',!$c::css_evidence_policy_v2($bound,$ctx)['public_eligible']);
check('refresh cannot renew stale graph',$c::refresh_css_policy_receipt_v2()['approved_count']===0);
MAD4B_Page_Dependency_Cache::$live['desktop']=$graph;$opts['mad4b_perf_css_browser_evidence_v2']['records']=[$record];
check('graph bound plan cannot use legacy evidence',$c::refresh_css_policy_receipt_v2()['approved_count']===0);
$opts['mad4b_perf_css_browser_evidence_v2']['records']=[$bound];MAD4B_Page_Dependency_Cache::$live=[];
check('missing graph restores native policy',$c::refresh_css_policy_receipt_v2()['approved_count']===0);
echo "PASS $checks/$checks predictive graph evidence and receipt cases\n";
