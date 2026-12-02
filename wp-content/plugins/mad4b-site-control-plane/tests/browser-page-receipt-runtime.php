<?php
/** Execute the production page-receipt validator in an isolated PHP fixture. */
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-mad4b-scp-content-readiness-alerts.php';
$method=new ReflectionMethod(MAD4B_SCP_Content_Readiness_Alerts::class,'browser_page_checks_pass');
if(PHP_VERSION_ID<80100)$method->setAccessible(true);
$url = 'https://example.test/page/';
$marker = ['page'=>$url,'channel'=>'observer','kind'=>'page_probe_complete','status'=>'passed'];
$good = ['checks'=>[$marker, ['page'=>$url,'channel'=>'javascript','kind'=>'pageerror','status'=>'passed']]];
$cases = [
    'valid'=>[$good,true],
    'empty'=>[['checks'=>[]],false],
    'missing'=>[[],false],
    'failed'=>[['checks'=>[$marker,['page'=>$url,'status'=>'failed']]],false],
    'unknown'=>[['checks'=>[$marker,['page'=>$url,'status'=>'unknown']]],false],
    'mixed_page'=>[['checks'=>[$marker,['page'=>'https://example.test/other/','status'=>'passed']]],false],
    'no_completion'=>[['checks'=>[['page'=>$url,'status'=>'passed']]],false],
    'malformed'=>[['checks'=>[$marker,'invalid']],false],
    'wrong_page'=>[$good,false],
];
foreach ($cases as $name=>[$packet,$expected]) {
    $actual=$method->invoke(null,$packet,$name==='wrong_page'?'https://example.test/other/':$url);
    if ($actual!==$expected) throw new RuntimeException($name.' expected '.var_export($expected,true));
}
echo 'browser-page-receipt-runtime: PASS ('.count($cases).' cases)'.PHP_EOL;
