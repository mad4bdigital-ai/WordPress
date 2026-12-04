<?php
namespace Elementor {
 class Plugin {public static $instance;}
}
namespace {
 define('ABSPATH',__DIR__);
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-readiness-alerts.php';
 function wp_json_encode($value){return json_encode($value);}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
 class Point {
  function __construct(private int $value,private string $direction){}
  function get_value(){return $this->value;}
  function get_direction(){return $this->direction;}
 }
 class Breakpoints {
  function get_active_breakpoints(){return ['custom'=>new Point(700,'max'),'wide'=>new Point(1600,'min')];}
 }
 \Elementor\Plugin::$instance=(object)['breakpoints'=>new Breakpoints];
 $c='MAD4B_SCP_Browser_Context_Coverage';
 $plan=$c::native_plan();
 check($plan['complete']&&array_column($plan['viewports'],'width')===[700,701,1280,1599,1600],'native inclusive boundaries');
 check(!$c::from_breakpoints(['broken'=>['value'=>700,'direction'=>'unknown']])['complete'],'invalid native breakpoint');
 $changed=$c::from_breakpoints(['custom'=>['value'=>701,'direction'=>'max']]);
 check($changed['digest']!==$plan['digest'],'plan identity changes');
 $page='https://example.test/page/';$scope=$c::page_scope($page,$plan);
 $now=time();$requested=$now-60;$first=$plan['viewports'][0];$second=$plan['viewports'][1];
 $device=$c::device($first);
 $packet=['recheck'=>['viewport'=>$first,'viewport_digest'=>$plan['digest']],
  'component_instances'=>['contract'=>'mad4b.presentation-component-observation.v1','context'=>['viewport'=>$first,'phase'=>'initial_observation']],
  'checks'=>[['page'=>$page,'device'=>$device]]];
 check($c::receipt_device($packet,$page,$plan)===$device,'exact viewport');
 check($c::receipt_device($packet,$page,$changed)===null,'stale plan');
 $bad=$packet;$bad['checks'][0]['device']=$c::device($second);
 check($c::receipt_device($bad,$page,$plan)===null,'mixed device');
 $item=$c::record([], $page,$device,$plan,$scope,gmdate('c',$now-20),true);
 check(!$c::page_covered($item['observed_contexts'],$page,$plan,$requested),'single sample insufficient');
 foreach(array_slice($plan['viewports'],1) as $view)$item=$c::record($item,$page,$c::device($view),$plan,$scope,gmdate('c',$now-15),true);
 check($c::page_covered($item['observed_contexts'],$page,$plan,$requested),'matrix complete');
 $item=$c::record($item,$page,$device,$plan,$scope,gmdate('c',$now-10),false);
 check(!$c::page_covered($item['observed_contexts'],$page,$plan,$requested),'new failure revokes pass');
 foreach([$now-20,$now-10] as $time)check($c::record($item,$page,$device,$plan,$scope,gmdate('c',$time),true)===$item,'stale or contradictory pass rejected');
 $item=$c::record($item,$page,$device,$plan,$scope,gmdate('c',$now-5),true);
 check($c::page_covered($item['observed_contexts'],$page,$plan,$requested),'new pass restores coverage');
 $next=$c::record($item,$page,$device,$plan,'new-scope',gmdate('c',$now),true);
 check(count($next['observed_contexts'])===1,'scope invalidation');
 check(!$c::page_covered($item['observed_contexts'],$page,$plan,$now),'pre-generation evidence rejected');
 $future=$item['observed_contexts'];
 $future[$c::key($page,$device)]['captured_at']=gmdate('c',$now+301);
 check(!$c::page_covered($future,$page,$plan,$requested),'future receipt not accepted');
 $foreign=$packet;$foreign['checks'][0]['page']='https://example.test/other/';
 check($c::receipt_device($foreign,$page,$plan)===null,'foreign page receipt rejected');
 $wrongPhase=$packet;$wrongPhase['component_instances']['context']['phase']='interaction';
 check($c::receipt_device($wrongPhase,$page,$plan)===null,'interaction not initial viewport receipt');

 class FixtureDB {
  function prepare($sql,...$args){return $sql;}
  function get_var($sql){return 1;}
 }
 function get_current_blog_id(){return 1;}
 function get_option($key,$default=[]){return $GLOBALS['fixture_options'][$key]??$default;}
 function update_option($key,$value,$autoload=false){$GLOBALS['fixture_options'][$key]=$value;return true;}
 function get_permalink($id){return 'https://example.test/page/';}
 function get_post_status($id){return 'publish';}
 $GLOBALS['wpdb']=new FixtureDB;
 $owner='MAD4B_SCP_Content_Readiness_Alerts';
 $GLOBALS['fixture_options'][$owner::BROWSER_QUEUE]=['job'=>['generation'=>'g1','requested_at'=>gmdate('c',$requested),'reason'=>'public_content_changed','object_id'=>12]];
 $ack=new ReflectionMethod($owner,'ack_browser_recheck');
 $make=static function($view,$at,$passed=true,$complete=true)use($plan,$scope,$page){
  return ['recheck'=>['key'=>'job','generation'=>'g1','page'=>$page,'scope_digest'=>$scope,'viewport_digest'=>$plan['digest'],'viewport'=>$view],
    'captured_at'=>gmdate('c',$at),
    'component_instances'=>['contract'=>'mad4b.presentation-component-observation.v1','complete'=>$complete,'context'=>['viewport'=>$view,'phase'=>'initial_observation']],
    'checks'=>[['page'=>$page,'device'=>MAD4B_SCP_Browser_Context_Coverage::device($view),'channel'=>'observer','kind'=>'page_probe_complete','status'=>$passed?'passed':'failed']]];
 };
 check($ack->invoke(null,$make($first,$now-20)),'first viewport acknowledged');
 check(isset(get_option($owner::BROWSER_QUEUE)['job']),'single viewport leaves job open');
 check(!$ack->invoke(null,$make($first,$now-10,false)),'failure recorded');
 check(!$ack->invoke(null,$make($first,$now-20)),'older receipt not acknowledged');
 check(!$ack->invoke(null,$make($first,$now-10)),'contradictory receipt not acknowledged');
 foreach(array_slice($plan['viewports'],1) as $view)check($ack->invoke(null,$make($view,$now-8)),'other context accepted');
 check(isset(get_option($owner::BROWSER_QUEUE)['job']),'failed context prevents closure');
 check(!$ack->invoke(null,$make($first,$now-7,true,false)),'partial observation not acknowledged');
 check($ack->invoke(null,$make($first,$now-5)),'corrected viewport acknowledged');
 check(!isset(get_option($owner::BROWSER_QUEUE)['job']),'complete matrix closes actual job');
 echo "BROWSER_CONTEXT_COVERAGE: PASS boundaries, exact context, stale receipts, failure precedence and scope invalidation\n";
 $semantic=['mobile'=>['value'=>680,'direction'=>'max'],
  'mobile_extra'=>['value'=>810,'direction'=>'max'],
  'tablet'=>['value'=>1100,'direction'=>'max'],
  'tablet_extra'=>['value'=>1260,'direction'=>'max'],
  'widescreen'=>['value'=>1700,'direction'=>'min']];
 $limits=$c::responsive_limits($semantic);
 check($limits['mobile_max']===810&&$limits['tablet_max']===1260,'active semantic families');
 check($limits['mobile_query']==='(max-width:810px)'&&$limits['tablet_query']==='(max-width:1260px)','native query limits');
 check($limits['breakpoint_digest']===$c::from_breakpoints($semantic)['digest'],'same native matrix identity');
 $basic=$semantic;unset($basic['mobile_extra'],$basic['tablet_extra']);
 $limits=$c::responsive_limits($basic);
 check($limits['mobile_max']===680&&$limits['tablet_max']===1100,'disabled extra devices excluded');
 check($c::responsive_limits(['custom'=>['value'=>700,'direction'=>'max']])===null,'no invented semantic mapping');
 $wrong=$semantic;$wrong['tablet']['direction']='min';
 check($c::responsive_limits($wrong)===null,'wrong direction rejected');
 $wrong=$semantic;$wrong['tablet']['value']=700;
 check($c::responsive_limits($wrong)===null,'overlapping family boundaries rejected');
 check($c::native_responsive_limits()===null,'unknown active family remains unresolved');
 $expected=$c::responsive_limits($semantic);
 \Elementor\Plugin::$instance->breakpoints=new class($semantic){
  function __construct(private array $points){}
  function get_active_breakpoints(){return array_map(static fn($p)=>new Point($p['value'],$p['direction']),$this->points);}
 };
 check($c::native_responsive_limits()===$expected,'native manager feeds semantic projection');
 echo "RESPONSIVE_LIMITS: PASS 9\n";
 $critical=$c::native_mobile_critical_css_plan();
 check($critical['qa_widths']===[320,390,414,680,681],'native mobile edges and baseline widths');
 check($critical['capture_widths']===$critical['qa_widths'],'capture and QA plan parity');
 check($critical['authorizing']===false&&$critical['performance_certified']===false,'planning not certification');
 $narrow=$c::native_mobile_critical_css_plan(599);
 check($narrow['qa_widths']===[320,390,414,599,600,680,681],'narrow cap and native edges');
 check($narrow['digest']!==$critical['digest'],'cap change invalidates plan identity');
 check($c::native_mobile_critical_css_plan(810)===null,'mobile extra not automatically qualified');
 check($c::native_mobile_critical_css_plan(479)===null,'unsupported narrow cap rejected');
 $newPoints=$semantic;$newPoints['tablet']['value']=1120;
 check($c::mobile_critical_css_plan($newPoints)['digest']!==$critical['digest'],'other native breakpoint drift changes plan identity');
 $legacy=['mobile'=>['value'=>767,'direction'=>'max'],'tablet'=>['value'=>1024,'direction'=>'max']];
 check($c::mobile_critical_css_plan($legacy)['qa_widths']===[320,390,414,767,768],'default native QA coverage retained');
 echo "CRITICAL_CSS_VIEWPORT_PLAN: PASS 9\n";
 echo "PASS native hermetic assertions complete\n";
}
