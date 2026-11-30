<?php
define('ABSPATH',__DIR__.'/');
class WP_Error{private $c;function __construct($c,$m='',$d=[]){$this->c=$c;}function get_error_code(){return $this->c;}}
class MAD4B_SCP_Site_Profile{static $status;static function status(){return self::$status;}}
class MAD4B_SCP_Context_Authority{static $asset;static $source;static function asset($id){return self::$asset;}static function source($id){return self::$source;}}
require dirname(__DIR__).'/includes/class-mad4b-scp-google-drive-context.php';
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL ".$msg.PHP_EOL);exit(1);}}
$a=MAD4B_SCP_Context_Authority::class;$s=MAD4B_SCP_Site_Profile::class;$c=MAD4B_SCP_Google_Drive_Context::class;
$site='11111111-2222-4333-8444-555555555555';$sid=str_repeat('a',64);
$asset=['asset_id'=>str_repeat('b',64),'source_id'=>$sid,'file_id'=>'fixture-file','content_hash'=>str_repeat('c',64),'site_uuid'=>$site,'brand_id'=>'fixture','source_mode'=>'governed','content_complete'=>true,'normalization_status'=>'ready'];
$source=['source_id'=>$sid,'site_uuid'=>$site,'brand_id'=>'fixture','external_root_id'=>'fixture-folder','provider'=>'google_drive','mode'=>'governed'];
$a::$asset=$asset;$a::$source=$source;
$status=['site_uuid'=>$site,'authority_ready'=>true,'origin_match'=>true];
foreach([['authority_ready'=>false],['origin_match'=>false],['site_uuid'=>'foreign'],['authority_ready'=>'true']] as $change){
 $s::$status=array_replace($status,$change);$r=$c::exact_review_text_evidence($asset,$source);check($r instanceof WP_Error&&$r->get_error_code()==='mad4b_drive_review_original_binding_invalid','deny site mismatch');
}
$s::$status=$status;
foreach(['file_id'=>'other','content_hash'=>str_repeat('d',64),'source_mode'=>'task_attachment','site_uuid'=>'foreign','brand_id'=>'other'] as $k=>$v){
 $bad=$asset;$bad[$k]=$v;$r=$c::exact_review_text_evidence($bad,$source);check($r instanceof WP_Error&&$r->get_error_code()==='mad4b_drive_review_original_binding_invalid','deny asset '.$k);
}
echo "PASS: actual provider rejects 9 invalid original binding cases before remote read".PHP_EOL;
