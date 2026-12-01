<?php
/** Execute the production page-receipt validator in an isolated PHP fixture. */
$source = file_get_contents(__DIR__.'/../includes/class-mad4b-scp-content-readiness-alerts.php');
$start = strpos($source, '    private static function browser_page_checks_pass(');
if ($start === false) throw new RuntimeException('validator missing');
$open = strpos($source, '{', $start);
$depth = 0;
$end = null;
for ($i = $open, $length = strlen($source); $i < $length; $i++) {
    if ($source[$i] === '{') $depth++;
    if ($source[$i] === '}' && --$depth === 0) { $end = $i; break; }
}
if ($end === null) throw new RuntimeException('validator malformed');
$method = substr($source, $start, $end-$start+1);
$method = preg_replace('/private static function/', 'public static function', $method, 1);
eval('class BrowserReceiptFixture {'.$method.'}');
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
    $actual=BrowserReceiptFixture::browser_page_checks_pass($packet,$name==='wrong_page'?'https://example.test/other/':$url);
    if ($actual!==$expected) throw new RuntimeException($name.' expected '.var_export($expected,true));
}
echo 'browser-page-receipt-runtime: PASS ('.count($cases).' cases)'.PHP_EOL;
