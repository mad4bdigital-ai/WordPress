<?php
/** Hermetic exact stored-row readback fixture. No database or live writes. */
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
class WP_Error {function __construct(public string $code){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function maybe_unserialize($v){return unserialize($v,['allowed_classes'=>false]);}
$GLOBALS['wpdb']=new class {
 public $postmeta='wp_postmeta';public $termmeta='wp_termmeta';public $rows=[];public $last=[];
 function prepare($sql,...$args){$this->last=[$sql,$args];return $sql;}
 function get_results($sql,$format){return $this->rows;}
};
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-composite-media-adapter.php';
$c=MAD4B_Composite_Media_Adapter_V1::class;
$m=new ReflectionMethod($c,'exact_readback');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$old=serialize([11,12]);$new=serialize([11,12,13]);
foreach(['post','term'] as $kind){
 $target=['kind'=>$kind,'type'=>'fixture','id'=>7];
 foreach([
  ['exact original',[['meta_id'=>'19','meta_value'=>$old]],$old,true],
  ['exact new',[['meta_id'=>'19','meta_value'=>$new]],$new,true],
  ['wrong row',[['meta_id'=>'20','meta_value'=>$new]],$new,false],
  ['wrong bytes',[['meta_id'=>'19','meta_value'=>$old]],$new,false],
  ['missing',[],$new,false],
  ['duplicate',[['meta_id'=>'19','meta_value'=>$new],['meta_id'=>'20','meta_value'=>$new]],$new,false],
 ] as [$label,$rows,$expected,$ok]){
  $GLOBALS['wpdb']->rows=$rows;
  ck($m->invoke(null,$target,'gallery',19,$expected)===$ok,$kind.' '.$label);
 }
 ck(str_contains($GLOBALS['wpdb']->last[0],$kind==='term'?'wp_termmeta':'wp_postmeta')&&$GLOBALS['wpdb']->last[1]===[7,'gallery'],$kind.' exact target lookup');
}
$source=file_get_contents(dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-composite-media-adapter.php');
ck(substr_count($source,'self::exact_readback(')===5,'preflight apply revoke and both rollback paths verify exact bytes');
ck(str_contains($source,"MAD4B_Universal_Media_Apply_V1::signed_media_reviewer()"),'shared original signed admission retained');
