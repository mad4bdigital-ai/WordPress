<?php
/** Pure provider response classification; no remote API call or persisted state. */
define('ABSPATH',__DIR__.'/');
class WP_Error {
 private $code;private $data;
 public function __construct($code,$message='',$data=[]){$this->code=$code;$this->data=$data;}
 public function get_error_data(){return $this->data;}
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

// Internal provider passes the sealed inventory it already verifies.
// Unknown IDs may be additions or moves: absence never means outside scope.
$state=['root'=>['id'=>'fixture-root'],'seen'=>['fixture-root'=>true,'fixture-child'=>true],
 'complete'=>true];
foreach([
 ['fixture-root','observed_root_count'],
 ['fixture-child','observed_member_count'],
 ['fixture-new','unresolved_membership_count'],
] as [$id,$field]){
 $response=['kind'=>'drive#changeList','changes'=>[['fileId'=>$id,'removed'=>false]],'newStartPageToken'=>'fixture-terminal'];
 $got=$m->invoke(null,$response,$state);
 $data=$got->get_error_data();
 if($got->get_error_code()!=='mad4b_scan_provider_changed'||($data[$field]??null)!==1
  ||($data['outside_source_proven']??null)!==false||($data['selective_rescan_authorized']??null)!==false
  ||strpos(json_encode($data),$id)!==false||strpos(json_encode($data),'fixture-terminal')!==false){
   fwrite(STDERR,'FAIL exact membership evidence '.$field.PHP_EOL);exit(1);
 }
 echo 'PASS exact membership evidence '.$field.PHP_EOL;
}
$response=['kind'=>'drive#changeList','changes'=>[['fileId'=>'fixture-child','removed'=>true]],'nextPageToken'=>'fixture-more'];
$got=$m->invoke(null,$response,$state);
$data=$got->get_error_data();
if(($data['observed_member_count']??null)!==1||($data['removed_count']??null)!==1
 ||($data['change_feed_terminal']??null)!==false||($data['inventory_freshness_verified']??null)!==false){
 fwrite(STDERR,"FAIL removed member and nonterminal feed remain blocked\n");exit(1);
}
echo "PASS removed member and nonterminal feed remain blocked\n";
