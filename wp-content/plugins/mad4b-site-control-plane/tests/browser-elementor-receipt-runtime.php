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
foreach($cases as $name=>[$packet,$expected])if($class::browser_elementor_receipt_fresh($packet,$item,$impact)!==$expected)throw new RuntimeException($name);
echo "browser-elementor-receipt-runtime: PASS (".count($cases)." cases)\n";
