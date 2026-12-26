<?php
/** Isolated checks of exact asset/approval binding. No mutation or site identity. */
define('ABSPATH',__DIR__);
function add_filter(...$a){}
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php';
$c=MAD4B_Universal_Media_Apply_V1::class;
$bytes=new ReflectionMethod($c,'reviewed_asset_bytes_match');
$review=new ReflectionMethod($c,'term_review_matches');
if(PHP_VERSION_ID<80100){$bytes->setAccessible(true);$review->setAccessible(true);}
$sha=hash('sha256','reviewed');
ck($bytes->invoke(null,'reviewed',$sha),'exact bytes');
ck(!$bytes->invoke(null,'changed',$sha),'changed source rejected');
ck(!$bytes->invoke(null,false,$sha),'read failure rejected');
ck(!$bytes->invoke(null,'reviewed','invalid'),'invalid sha rejected');
$scope=hash('sha256','asset scope');$key=$c::REVIEW_OPTION.$scope;
$asset=['sha256'=>$sha];$actor=['site_uuid'=>'site','agent_public_id'=>'agent'];
$approved=['contract'=>'mad4b.media.reviewed-asset.v1','status'=>'approved','expires_at'=>time()+60,'agent_public_id'=>'agent','site_uuid'=>'site','asset_sha256'=>$sha,'asset_contract_sha256'=>$scope];
ck($review->invoke(null,$approved,$asset,$actor,$key),'exact review');
foreach(['contract'=>'wrong','status'=>'applied','expires_at'=>time()-1,'agent_public_id'=>'other','site_uuid'=>'other','asset_sha256'=>str_repeat('b',64),'asset_contract_sha256'=>str_repeat('c',64)] as $field=>$value){
 ck(!$review->invoke(null,array_replace($approved,[$field=>$value]),$asset,$actor,$key),'reject '.$field);
}
$source=file_get_contents(dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php');
ck(str_contains($source,"self::reviewed_asset_bytes_match("),'upload rechecks reviewed bytes');
ck(str_contains($source,"hash_file('sha256',\$attached_file)"),'stored binary rechecked');
ck(str_contains($source,"MAD4B_SCP_Host_Agent_Bridge::active()"),'signed admission unchanged');
if($prefix===''){
 ck(str_contains($source,"\$receipt['scope_sha256']"),'source import scope binding');
 ck(str_contains($source,"\$receipt['contract']"),'source import contract binding');
}
