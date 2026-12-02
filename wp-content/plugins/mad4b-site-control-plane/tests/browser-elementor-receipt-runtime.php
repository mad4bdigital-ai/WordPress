<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-mad4b-scp-content-readiness-alerts.php';
$class='MAD4B_SCP_Content_Readiness_Alerts';
$now=time();
$item=['generation'=>'g','requested_at'=>gmdate('c',$now-60)];
$impact=['scope_digest'=>'digest'];
$input=['recheck'=>['generation'=>'g','scope_digest'=>'digest'],'captured_at'=>gmdate('c',$now),
 'elementor_evidence'=>['contract'=>'mad4b.elementor-location-evidence.v1','rendered_at'=>gmdate('c',$now-10),
 'locations'=>['header'=>['expected'=>[10],'printed'=>[10],'complete'=>true]]],
 'checks'=>[['channel'=>'elementor','kind'=>'elementor_location_template_parity','component'=>'header','status'=>'passed']]];
$cases=['valid'=>[$input,true]];
foreach(['generation'=>'old','scope_digest'=>'old'] as $key=>$value){$x=$input;$x['recheck'][$key]=$value;$cases[$key]=[$x,false];}
foreach(['old_cache'=>gmdate('c',$now-61),'future'=>gmdate('c',$now+1),'invalid'=>'bad'] as $key=>$value){$x=$input;$x['elementor_evidence']['rendered_at']=$value;$cases[$key]=[$x,false];}
$x=$input;unset($x['elementor_evidence']);$cases['missing']=[$x,false];
$x=$input;$x['elementor_evidence']['locations']=[];$cases['empty']=[$x,false];
$x=$input;$x['elementor_evidence']['locations']['header']['complete']=false;$cases['incomplete']=[$x,false];
$x=$input;$x['checks']=[];$cases['missing_check']=[$x,false];
$x=$input;$x['checks'][0]['status']='failed';$cases['failed_check']=[$x,false];
$x=$input;$x['elementor_evidence']['locations']['footer']=$x['elementor_evidence']['locations']['header'];$cases['missing_location_check']=[$x,false];
$x=$input;$x['elementor_evidence']['locations']['header']['expected']=[];$x['elementor_evidence']['locations']['header']['printed']=[];$cases['valid_empty']=[$x,true];
$x=$input;$x['elementor_evidence']['locations']['header']['printed']=[];$cases['inconsistent_native_print']=[$x,false];
$x=$input;$x['elementor_evidence']['locations']['header']['expected']=[10,10];$cases['duplicate_native_ids']=[$x,false];
$x=$input;$x['elementor_evidence']['locations']['header']['expected']=['10'];$cases['untyped_native_ids']=[$x,false];
if($class::browser_elementor_receipt_fresh($input,$item,$impact+['elementor_condition_inventory'=>['documents'=>[['location'=>'footer']]]]))throw new RuntimeException('missing required location');
foreach($cases as $name=>[$packet,$expected])if($class::browser_elementor_receipt_fresh($packet,$item,$impact)!==$expected)throw new RuntimeException($name);
echo "browser-elementor-receipt-runtime: PASS (".count($cases)." cases)\n";

function is_admin(){return false;}
function is_preview(){return false;}
function is_feed(){return false;}
function is_404(){return false;}
function add_action($name,$callback,$priority=10,$argc=1){$GLOBALS['hooks'][$name]=$callback;}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
class BrowserLocationsManagerFixture {
 public function get_locations(){return ['header'=>[],'footer'=>[],'empty'=>[],'selected'=>[]];}
 public function get_documents_for_location($location){return [];}
 public function is_printed($location,$id){return false;}
}
class BrowserConditionsManagerFixture {
 public function get_documents_for_location($location){
  if($location==='header')throw new RuntimeException('native selection failed');
  if($location==='selected')return [77=>new stdClass];
  return [];
 }
}
class BrowserThemeModuleFixture {
 public static function instance(){return new self;}
 public function get_locations_manager(){return new BrowserLocationsManagerFixture;}
 public function get_conditions_manager(){return new BrowserConditionsManagerFixture;}
}
class_alias('BrowserThemeModuleFixture','ElementorPro\Modules\ThemeBuilder\Module');
$class::browser_register_frontend_locations();
$manager=new BrowserLocationsManagerFixture;
foreach(['header','footer'] as $location){
 ($GLOBALS['hooks']['elementor/theme/before_do_'.$location])($manager);
 ($GLOBALS['hooks']['elementor/theme/after_do_'.$location])($manager);
}
ob_start();$class::browser_emit_frontend_locations();$html=ob_get_clean();
preg_match('~<script[^>]*>(.*)</script>~s',$html,$matches);
$marker=json_decode($matches[1]??'',true);
if(($marker['locations']['header']['complete']??null)!==false||($marker['locations']['footer']['complete']??null)!==true)
 throw new RuntimeException('native error must remain unresolved while confirmed empty is complete');
if(($marker['locations']['empty']['complete']??null)!==true||
 ($marker['locations']['empty']['invocation']??null)!=='not_required_empty_selection'||
 ($marker['locations']['selected']['complete']??null)!==false||
 ($marker['locations']['selected']['expected']??null)!==[])
 throw new RuntimeException('uninvoked empty selection vs selected but unobserved');
echo "browser-elementor-native-selection: PASS failure, proven empty and uninvoked selected location\n";
