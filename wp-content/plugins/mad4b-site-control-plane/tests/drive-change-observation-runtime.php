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

// Parent metadata is evidence, not an admission. Never follow shortcuts or
// consider an unknown parent proof of exclusion.
$state['folder_parents']=['fixture-folder'=>'fixture-root','fixture-nested'=>'fixture-folder'];
$state['recursive']=true;
$state['seen']['fixture-folder']=true;$state['seen']['fixture-nested']=true;
$cases=[
 ['direct child',['id'=>'new-file','parents'=>['fixture-root'],'mimeType'=>'text/plain'],true,false,'direct_parent_match_count'],
 ['nested historical parent',['id'=>'new-file','parents'=>['fixture-nested'],'mimeType'=>'text/plain'],true,false,'historical_parent_chain_match_count'],
 ['nonrecursive boundary',['id'=>'new-file','parents'=>['fixture-nested'],'mimeType'=>'text/plain'],false,false,'parent_membership_unresolved_count'],
 ['unknown parent',['id'=>'new-file','parents'=>['unknown-folder'],'mimeType'=>'text/plain'],true,false,'parent_membership_unresolved_count'],
 ['mismatched metadata identity',['id'=>'other-file','parents'=>['fixture-root'],'mimeType'=>'text/plain'],true,false,'parent_membership_unresolved_count'],
 ['shortcut',['id'=>'new-file','parents'=>['fixture-root'],'mimeType'=>'application/vnd.google-apps.shortcut'],true,false,'parent_membership_unresolved_count'],
 ['removed file',['id'=>'new-file','parents'=>['fixture-root'],'mimeType'=>'text/plain'],true,true,'parent_membership_unresolved_count'],
 ['multiple parents',['id'=>'new-file','parents'=>['fixture-root','unknown-folder'],'mimeType'=>'text/plain'],true,false,'parent_membership_unresolved_count'],
];
foreach($cases as [$label,$file,$recursive,$removed,$field]){
 $state['recursive']=$recursive;
 $response=['kind'=>'drive#changeList','changes'=>[['fileId'=>'new-file','removed'=>$removed,'file'=>$file]],'newStartPageToken'=>'fixture-terminal'];
 $got=$m->invoke(null,$response,$state);$data=$got->get_error_data();
 if(($data[$field]??null)!==1||$got->get_error_code()!=='mad4b_scan_provider_changed'
  ||$data['outside_source_proven']!==false||$data['selective_rescan_authorized']!==false
  ||$data['inventory_freshness_verified']!==false||strpos(json_encode($data),'new-file')!==false){
  fwrite(STDERR,'FAIL parent observation '.$label.PHP_EOL);exit(1);
 }
 echo 'PASS parent observation '.$label.PHP_EOL;
}
$state['recursive']=true;$state['folder_parents']=['fixture-folder'=>'fixture-nested','fixture-nested'=>'fixture-folder'];
$got=$m->invoke(null,['kind'=>'drive#changeList','changes'=>[['fileId'=>'new-file','file'=>['id'=>'new-file','parents'=>['fixture-folder'],'mimeType'=>'text/plain']]],'newStartPageToken'=>'fixture-terminal'],$state);
if(($got->get_error_data()['parent_membership_unresolved_count']??null)!==1){fwrite(STDERR,"FAIL parent cycle\n");exit(1);}
echo "PASS parent cycle\n";

// Recommendations must distinguish topology from content, never authorize apply.
$state=['root'=>['id'=>'fixture-root'],'seen'=>['fixture-root'=>true,'fixture-folder'=>true,'fixture-doc'=>true],
 'recursive'=>true,'folder_parents'=>['fixture-folder'=>'fixture-root'],'complete'=>true,
 'assets'=>[['file_id'=>'fixture-doc','mimeType'=>'text/plain','parent_folder_id'=>'fixture-folder','content_complete'=>true]]];
$cases=[
 ['root','fixture-root',false,null,'source_root_review'],
 ['known folder','fixture-folder',false,null,'subtree_inventory_review'],
 ['removed folder','fixture-folder',true,null,'subtree_inventory_review'],
 ['removed file','fixture-doc',true,null,'removed_member_review'],
 ['known file missing metadata','fixture-doc',false,null,'membership_review'],
 ['known file unchanged parent','fixture-doc',false,['id'=>'fixture-doc','parents'=>['fixture-folder'],'mimeType'=>'text/plain'],'file_content_review'],
 ['known file moved','fixture-doc',false,['id'=>'fixture-doc','parents'=>['fixture-root'],'mimeType'=>'text/plain'],'membership_review'],
 ['new direct file','new-doc',false,['id'=>'new-doc','parents'=>['fixture-root'],'mimeType'=>'text/plain'],'file_content_review'],
 ['new nested folder','new-folder',false,['id'=>'new-folder','parents'=>['fixture-folder'],'mimeType'=>'application/vnd.google-apps.folder'],'subtree_inventory_review'],
 ['unknown removed','new-doc',true,null,'membership_review'],
 ['new shortcut','new-doc',false,['id'=>'new-doc','parents'=>['fixture-root'],'mimeType'=>'application/vnd.google-apps.shortcut'],'membership_review'],
 ['changed type','fixture-doc',false,['id'=>'fixture-doc','parents'=>['fixture-folder'],'mimeType'=>'application/vnd.google-apps.folder'],'membership_review'],
];
foreach($cases as [$label,$id,$removed,$file,$expected]){
 $change=['fileId'=>$id,'removed'=>$removed];if($file!==null)$change['file']=$file;
 $got=$m->invoke(null,['kind'=>'drive#changeList','changes'=>[$change],'newStartPageToken'=>'fixture-terminal'],$state);
 $data=$got->get_error_data();
 if(($data['impact_review_counts'][$expected]??null)!==1||array_sum($data['impact_review_counts'])!==1
 ||($data['selective_rescan_authorized']??null)!==false||($data['inventory_freshness_verified']??null)!==false
 ||strpos(json_encode($data),$id)!==false){
  fwrite(STDERR,'FAIL impact '.$label.PHP_EOL);exit(1);
 }
 echo 'PASS impact '.$label.PHP_EOL;
}

// Verify the original change feed across bounded pages. No live calls.
if(!method_exists($c,'observe_scan_change_pages')){fwrite(STDERR,"FAIL change page traversal missing\n");exit(1);}
$observe=new ReflectionMethod($c,'observe_scan_change_pages');$observe->setAccessible(true);
$state=['root'=>['id'=>'fixture-root'],'seen'=>['fixture-root'=>true],'recursive'=>true];
$first=['kind'=>'drive#changeList','changes'=>[['fileId'=>'fixture-a']],'nextPageToken'=>'page-two'];
$second=['kind'=>'drive#changeList','changes'=>[['fileId'=>'fixture-b']],'newStartPageToken'=>'terminal-token'];
$pages=['start'=>$first,'page-two'=>$second];$calls=[];
$fetch=static function($token)use(&$pages,&$calls){$calls[]=$token;return $pages[$token]??new WP_Error('fixture_missing_page');};
$got=$observe->invoke(null,'start',$state,$fetch,4);
$data=$got->get_error_data();
if($got->get_error_code()!=='mad4b_scan_provider_changed'||($data['observed_change_count']??null)!==2
 ||($data['change_feed_terminal']??null)!==true||($data['observed_page_count']??null)!==2
 ||$calls!==['start','page-two']||strpos(json_encode($data),'page-two')!==false){
 fwrite(STDERR,"FAIL complete multipage change observation\n");exit(1);
}
echo "PASS complete multipage change observation\n";
$pages=['start'=>['kind'=>'drive#changeList','changes'=>[],'nextPageToken'=>'page-two'],
 'page-two'=>['kind'=>'drive#changeList','changes'=>[],'newStartPageToken'=>'terminal-token']];
$calls=[];$got=$observe->invoke(null,'start',$state,$fetch,4);
if($got!==true||count($calls)!==2){fwrite(STDERR,"FAIL terminal empty after pagination\n");exit(1);}
echo "PASS terminal empty after pagination\n";
$pages=['start'=>$first,'page-two'=>['kind'=>'drive#changeList','changes'=>[],'nextPageToken'=>'start']];
$calls=[];$got=$observe->invoke(null,'start',$state,$fetch,4);
if($got->get_error_code()!=='mad4b_scan_change_response_invalid'||count($calls)!==2){fwrite(STDERR,"FAIL repeated page token\n");exit(1);}
echo "PASS repeated page token\n";
$pages=['start'=>$first,'page-two'=>$second];$calls=[];
$got=$observe->invoke(null,'start',$state,$fetch,1);
if($got->get_error_code()!=='mad4b_scan_change_observation_incomplete'||count($calls)!==1){
 fwrite(STDERR,"FAIL bounded observation never certifies partial feed\n");exit(1);
}
echo "PASS bounded observation never certifies partial feed\n";
$pages=['start'=>$first,'page-two'=>new WP_Error('fixture_network_error')];$calls=[];
$got=$observe->invoke(null,'start',$state,$fetch,4);
if($got->get_error_code()!=='fixture_network_error'){fwrite(STDERR,"FAIL later provider error preserved\n");exit(1);}
echo "PASS later provider error preserved\n";
$pages=['start'=>$first,'page-two'=>array_replace($second,['changes'=>null])];$calls=[];
$got=$observe->invoke(null,'start',$state,$fetch,4);
if($got->get_error_code()!=='mad4b_scan_change_response_invalid'){fwrite(STDERR,"FAIL malformed later page\n");exit(1);}
echo "PASS malformed later page\n";

// A larger feed is observed in batches without retaining raw changed identities.
$pages=[];for($i=0;$i<10;$i++){
 $items=[];for($j=0;$j<25;$j++)$items[]=['fileId'=>'private-file-'.$i.'-'.$j];
 $pages['batch-'.$i]=['kind'=>'drive#changeList','changes'=>$items]+
  ($i===9?['newStartPageToken'=>'private-terminal']:['nextPageToken'=>'batch-'.($i+1)]);
}
$calls=[];$got=$observe->invoke(null,'batch-0',$state,$fetch,8,true);
if(!is_array($got)||($got['contract']??null)!=='mad4b.drive-change-observation-continuation.v1'
 ||($got['summary']['observed_change_count']??null)!==200||count($calls)!==8
 ||strpos(json_encode($got),'private-file-')!==false){
 fwrite(STDERR,"FAIL bounded resumable change summary\n");exit(1);
}
echo "PASS bounded resumable change summary\n";
$state['change_observation']=$got;
$got=$observe->invoke(null,'batch-0',$state,$fetch,8,true);
$data=$got->get_error_data();
if($got->get_error_code()!=='mad4b_scan_provider_changed'||$data['observed_change_count']!==250
 ||$data['observed_page_count']!==10||$data['change_feed_terminal']!==true
 ||$data['selective_rescan_authorized']!==false||count($calls)!==10
 ||strpos(json_encode($data),'batch-')!==false){
 fwrite(STDERR,"FAIL change summary resumes past former total ceiling\n");exit(1);
}
echo "PASS change summary resumes past former total ceiling\n";
$got=$observe->invoke(null,'different-origin',$state,$fetch,8,true);
if(!is_wp_error($got)||$got->get_error_code()!=='mad4b_scan_change_response_invalid'){
 fwrite(STDERR,"FAIL continuation origin mismatch\n");exit(1);
}
echo "PASS continuation origin mismatch\n";
$pages['batch-8']['nextPageToken']='batch-0';
$got=$observe->invoke(null,'batch-0',$state,$fetch,8,true);
if($got->get_error_code()!=='mad4b_scan_change_response_invalid'){
 fwrite(STDERR,"FAIL cycle across batches\n");exit(1);
}
echo "PASS cycle across batches\n";
