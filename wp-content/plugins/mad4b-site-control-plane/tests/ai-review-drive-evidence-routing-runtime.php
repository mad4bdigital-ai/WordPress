<?php
define('ABSPATH',__DIR__.'/');
class WP_Error {private $code;function __construct($c,$m='',$d=[]){$this->code=$c;}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
class MAD4B_SCP_Context_Authority{
 static $asset;static $source;static $revision=12;static $fingerprint;
 static function asset($id){return self::$asset;}
 static function source($id){return self::$source;}
 static function review_queue(){return ['registry_revision'=>self::$revision,'authority_manifest_fingerprint'=>self::$fingerprint];}
}
class MAD4B_SCP_Google_Drive_Context{
 static $evidence;static $during=null;
 static function exact_review_text_evidence($a,$s){if(self::$during)call_user_func(self::$during);return self::$evidence;}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-ai-review-lifecycle.php';
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL ".$msg.PHP_EOL);exit(1);}}
$a=MAD4B_SCP_Context_Authority::class;$d=MAD4B_SCP_Google_Drive_Context::class;$c=MAD4B_SCP_AI_Review_Lifecycle::class;
$id=str_repeat('a',64);$sid=str_repeat('b',64);$body='Exact indexed review fixture.';$hash=hash('sha256',$body);
$asset=['source_mode'=>'governed','source_id'=>$sid,'content_hash'=>$hash,'title'=>'Review','category'=>'editorial'];
$source=['provider'=>'google_drive','last_scan_generation'=>'fixture-generation'];
$proof=['contract'=>'mad4b.google-drive-exact-review-evidence.v1','asset_id'=>$id,'source_id'=>$sid,'normalized_text'=>$body,'content_hash'=>$hash,'source_generation'=>'fixture-generation','mime_type'=>'text/plain','read_only'=>true,'mutation_performed'=>false,'publication_authorized'=>false];
$a::$asset=$asset;$a::$source=$source;$a::$fingerprint=str_repeat('c',64);$d::$evidence=$proof;
$r=$c::exact_media_evidence($id);
check(is_array($r)&&$r['normalized_text']===$body&&$r['expected_registry_revision']===12&&!$r['publication_authorized']&&!$r['mutation_performed'],'exact provider evidence');
foreach(['asset_id'=>'other','source_id'=>'other','source_generation'=>'other','normalized_text'=>'changed','content_hash'=>str_repeat('d',64),'read_only'=>false,'publication_authorized'=>true,'mutation_performed'=>true,'contract'=>'wrong'] as $k=>$v){
 $d::$evidence=$proof;$d::$evidence[$k]=$v;$r=$c::exact_media_evidence($id);
 check(is_wp_error($r)&&$r->get_error_code()==='mad4b_ai_evidence_provider_binding_invalid','deny changed '.$k);
}
$d::$evidence=$proof;
foreach(['revision','fingerprint','asset','source'] as $k){
 $a::$revision=12;$a::$fingerprint=str_repeat('c',64);$a::$asset=$asset;$a::$source=$source;
 $d::$during=static function()use($k,$a){if($k==='revision')++$a::$revision;elseif($k==='fingerprint')$a::$fingerprint=str_repeat('e',64);elseif($k==='asset')$a::$asset['title']='changed';else $a::$source['last_scan_generation']='changed';};
 $r=$c::exact_media_evidence($id);check(is_wp_error($r)&&$r->get_error_code()==='mad4b_ai_evidence_registry_changed','deny registry '.$k);
}
echo "PASS: exact Drive routing, non-authorizing evidence and registry drift (14 cases)".PHP_EOL;
