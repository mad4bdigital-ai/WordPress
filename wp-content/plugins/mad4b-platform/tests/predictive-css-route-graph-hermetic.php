<?php
// No network or WordPress writes: options and manifest are isolated fixtures.
define('ABSPATH',__DIR__.'/');
$root=sys_get_temp_dir().'/mad4b-predictive-graph-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/mad4b-predictive-css-v2',0700);define('WP_CONTENT_DIR',$root);
$file=$root.'/mad4b-predictive-css-v2/manifest.json';
// Only remove paths created by this isolated fixture.
$bundle=str_repeat('1',32).'.css';$cssPath=$root.'/litespeed/css/'.$bundle;
mkdir(dirname($cssPath),0700,true);$sourceCss=str_repeat('.fixture{color:red}',2000);file_put_contents($cssPath,$sourceCss);
$criticalCss=str_repeat('.fixture{color:red}',1000);$criticalName=hash('sha256',$criticalCss).'.css';$criticalPath=dirname($file).'/'.$criticalName;file_put_contents($criticalPath,$criticalCss);
define('WP_PLUGIN_DIR',$root.'/plugins');$library=WP_PLUGIN_DIR.'/litespeed-cache/assets/js/css_async.min.js';mkdir(dirname($library),0700,true);file_put_contents($library,'/*'.str_repeat('fixture ',40).'*/');
register_shutdown_function(static function()use($file,$root,$cssPath,$criticalPath,$library){
 foreach([$file,$cssPath,$criticalPath,$library] as $f)if(is_file($f))unlink($f);
 foreach([dirname($file),dirname($cssPath),$root.'/litespeed',dirname($library),dirname(dirname($library)),WP_PLUGIN_DIR.'/litespeed-cache',WP_PLUGIN_DIR,$root] as $d)if(is_dir($d))rmdir($d);
});
function add_action(...$a){} function do_action(...$a){}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['opts'][$key]=$value;return true;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function wp_get_environment_type(){return 'staging';}
function apply_filters($name,$value,...$rest){return $name==='wpml_active_languages'?['en'=>[]]:($name==='wpml_current_language'?'en':$value);}
final class MAD4B_LSC_Local_Provider_V1 {public static function local_css_eligible(){return true;}public static function safe_cookie_header($cookie,$locale){return $cookie==='';}}
final class MAD4B_Experience_Site_Scope_V1 {public static function bound(){return true;}}
final class MAD4B_Shared_First_Paint_Performance {public static function home_view(){return true;}}
function is_admin(){return false;} function wp_doing_ajax(){return false;} function is_user_logged_in(){return false;} function is_preview(){return false;}
function get_current_blog_id(){return 1;} function get_queried_object_id(){return 42;} function get_permalink($id){return 'https://fixture.invalid/';}
function esc_url($url){return htmlspecialchars($url,ENT_QUOTES,'UTF-8');} function esc_attr($v){return htmlspecialchars($v,ENT_QUOTES,'UTF-8');}

final class MAD4B_Page_Dependency_Cache {public static array $live=[];public static function route_revision($path,$language,$device){return self::$live[$device]??[];}}
$ownerRoot=in_array('--mu-owner',$argv,true)?dirname(__DIR__,2).'/../mu-plugins':dirname(__DIR__).'/modules/critical-css';
require $ownerRoot.'/422-mad4b-public-critical-css-runtime.php';
require $ownerRoot.'/415-mad4b-critical-css-orchestrator.php';
require dirname(__DIR__).'/modules/compat/company-performance-intelligence.php';
$c=MAD4B_Company_Performance_Intelligence::class;$checks=0;
function check($label,$ok){if(!$ok)throw new RuntimeException($label);++$GLOBALS['checks'];echo "PASS $label\n";}
$host='fixture.invalid';$sha=hash('sha256',$sourceCss);$doc=hash('sha256','42');$critical=hash('sha256',$criticalCss);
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
// End-to-end original transformer with the real generated receipt and exact CSS bytes.
$opts['mad4b_scp_brand_context_profile_v1']=['site_uuid'=>$graph['site_uuid']];
$opts['mad4b_adaptive_presentation_discovery_v1']['site_uuid']=$graph['site_uuid'];
$opts['mad4b_adaptive_presentation_discovery_v1']['site_host']=$host;
$manifest['version']=2;$route=&$manifest['routes']['/|en'];$route['page_id']=42;$route['bundle_file']=$bundle;
$route['devices']['desktop']+=['strategy'=>'critical_inline_then_native_async','critical_file'=>$criticalName];
$predict=MAD4B_Predictive_CSS_Plan_V2::class;$cached=new ReflectionProperty($predict,'cachedBySite');
if(PHP_VERSION_ID<80100)$cached->setAccessible(true);
$writePlan=static function()use(&$manifest,$file,$cached){file_put_contents($file,json_encode($manifest));$cached->setValue(null,[]);};
$writePlan();$_SERVER=['REQUEST_METHOD'=>'GET','REQUEST_URI'=>'/','QUERY_STRING'=>'','MAD4B_TRUSTED_DEVICE_CLASS'=>'desktop'];
$html='<html><head><link rel="stylesheet" href="https://'.$host.'/wp-content/litespeed/css/'.$bundle.'"></head><body class="page-id-42 elementor-42">'.str_repeat('fixture ',180).'</body></html>';
MAD4B_Page_Dependency_Cache::$live=['desktop'=>$graph];$receipt=$c::refresh_css_policy_receipt_v2();
$transformed=$predict::transform($html);
check('actual HTML receives exact critical CSS plus native fallback',$transformed!==$html&&substr_count($transformed,'id="mad4b-predictive-critical-v2"')===1&&str_contains($transformed,'<noscript><link rel="stylesheet"')&&str_contains($transformed,$criticalCss));
check('repeat transform remains idempotent',$predict::transform($transformed)===$transformed);
MAD4B_Page_Dependency_Cache::$live['desktop']['qualification_revision']=str_repeat('8',64);
check('existing receipt cannot serve changed graph',$predict::transform($html)===$html);
MAD4B_Page_Dependency_Cache::$live=[];check('missing graph retains complete CSS',$predict::transform($html)===$html);
MAD4B_Page_Dependency_Cache::$live=['desktop'=>$graph];$_SERVER['MAD4B_TRUSTED_DEVICE_CLASS']='mobile';check('desktop receipt cannot activate mobile transform',$predict::transform($html)===$html);$_SERVER['MAD4B_TRUSTED_DEVICE_CLASS']='desktop';
$receiptKey=array_key_first($receipt['policies']);$opts['mad4b_perf_css_policy_receipt_v2']['policies'][$receiptKey]['expires_at_epoch']=time()-1;check('expired receipt remains native',$predict::transform($html)===$html);
$opts['mad4b_perf_css_policy_receipt_v2']=$receipt;file_put_contents($cssPath,'.fixture{color:blue}');check('source bytes still mandatory',$predict::transform($html)===$html);file_put_contents($cssPath,$sourceCss);
check('changed rendered document still mandatory',$predict::transform(str_replace('elementor-42','elementor-43',$html))===str_replace('elementor-42','elementor-43',$html));
// Bundle plan cannot downgrade a required graph from its parent device plan.
$variantPlan=$route['devices']['desktop'];unset($variantPlan['route_graph_revision']);$route['bundle_variants']=[$bundle=>['bundle_file'=>$bundle,'bundle_sha'=>$sha,'devices'=>['desktop'=>$variantPlan]]];$writePlan();
$opts['mad4b_perf_css_browser_evidence_v2']['records']=[$record];check('legacy bundle cannot issue receipt for graph-bound route',$c::refresh_css_policy_receipt_v2()['approved_count']===0);
$legacyReceipt=$receipt;unset($legacyReceipt['policies'][$receiptKey]['route_graph_revision']);$opts['mad4b_perf_css_policy_receipt_v2']=$legacyReceipt;
check('legacy bundle cannot erase base graph in HTML transform',$predict::transform($html)===$html);
$opts['mad4b_perf_css_browser_evidence_v2']['records']=[$bound];$receipt=$c::refresh_css_policy_receipt_v2();check('matching graph-bound receipt admits exact legacy bundle',$receipt['approved_count']===1&&$predict::transform($html)!==$html);
$route['bundle_variants'][$bundle]['devices']['desktop']['route_graph_revision']=array_replace($binding,['graph_epoch'=>'8']);$writePlan();
check('conflicting base and bundle graph rejects receipt',$c::refresh_css_policy_receipt_v2()['approved_count']===0);
$opts['mad4b_perf_css_policy_receipt_v2']=$receipt;check('conflicting bundle graph rejects HTML transform',$predict::transform($html)===$html);
echo "PASS $checks/$checks predictive graph evidence receipt and HTML cases\n";
