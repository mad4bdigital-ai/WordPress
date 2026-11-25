<?php
/** Pure provider response classification; no remote API call or persisted state. */
define('ABSPATH',__DIR__.'/');
class WP_Error {
 private $code;
 public function __construct($code,$message=''){$this->code=$code;}
 public function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
require dirname(__DIR__).'/includes/class-mad4b-scp-google-drive-context.php';
$c='MAD4B_SCP_Google_Drive_Context';
if(!method_exists($c,'classify_scan_change_response')){fwrite(STDERR,"FAIL original change-response classifier missing\n");exit(1);}
$m=new ReflectionMethod($c,'classify_scan_change_response');$m->setAccessible(true);
$base=['kind'=>'drive#changeList','changes'=>[],'newStartPageToken'=>'fixture-terminal'];
$cases=[
 ['terminal empty',$base,true],
 ['omitted empty collection',['kind'=>'drive#changeList','newStartPageToken'=>'fixture-terminal'],true],
 ['known change',['kind'=>'drive#changeList','changes'=>[['fileId'=>'fixture-file','removed'=>false]],'newStartPageToken'=>'fixture-terminal'],'mad4b_scan_provider_changed'],
 ['known removal',['kind'=>'drive#changeList','changes'=>[['fileId'=>'fixture-file','removed'=>true]],'newStartPageToken'=>'fixture-terminal'],'mad4b_scan_provider_changed'],
 ['empty nonterminal page',['kind'=>'drive#changeList','changes'=>[],'nextPageToken'=>'fixture-next'],'mad4b_scan_change_observation_incomplete'],
 ['malformed change collection',array_replace($base,['changes'=>null]),'mad4b_scan_change_response_invalid'],
 ['unknown change envelope',array_replace($base,['changes'=>[[]]]),'mad4b_scan_change_response_invalid'],
 ['invalid removed flag',array_replace($base,['changes'=>[['fileId'=>'fixture-file','removed'=>'false']]]),'mad4b_scan_change_response_invalid'],
 ['invalid page token',array_replace($base,['nextPageToken'=>false]),'mad4b_scan_change_response_invalid'],
 ['invalid terminal token',array_replace($base,['newStartPageToken'=>'']),'mad4b_scan_change_observation_incomplete'],
 ['missing terminal token',['kind'=>'drive#changeList','changes'=>[]],'mad4b_scan_change_observation_incomplete'],
 ['wrong envelope',array_replace($base,['kind'=>'drive#fileList']),'mad4b_scan_change_response_invalid'],
 ['conflicting tokens',array_replace($base,['nextPageToken'=>'fixture-next']),'mad4b_scan_change_response_invalid'],
 ['provider failure',new WP_Error('fixture_network_error'),'fixture_network_error'],
];
foreach($cases as [$name,$response,$expected]){
 $got=$m->invoke(null,$response);
 $actual=is_wp_error($got)?$got->get_error_code():$got;
 if($actual!==$expected){fwrite(STDERR,"FAIL ".$name.PHP_EOL);exit(1);}
 echo "PASS ".$name.PHP_EOL;
}
