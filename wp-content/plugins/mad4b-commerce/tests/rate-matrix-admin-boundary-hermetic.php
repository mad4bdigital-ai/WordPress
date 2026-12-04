<?php
/** Observe the existing rate matrix registration and save guards using in-memory doubles only. */
define('ABSPATH',__DIR__);
$mode=$argv[1]??'commerce';
if(!in_array($mode,['commerce','presentation','disabled'],true))exit(3);
if($mode==='commerce')define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
if($mode==='presentation')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
$GLOBALS['hooks']=[];$GLOBALS['writes']=[];$GLOBALS['allowed']=false;$GLOBALS['nonce_ok']=false;
function add_action($name,$fn,$priority=10,$count=1){$GLOBALS['hooks'][$name][]=[$fn,$priority,$count];}
function apply_filters($name,$value){return $value;}
function sanitize_text_field($s){return trim($s);}
function wp_unslash($s){return $s;}
function wp_verify_nonce($s,$action){return $GLOBALS['nonce_ok']&&$s==='fixture-nonce'&&$action==='shared_product_rate_matrix_save';}
function current_user_can($ability,$id){return $GLOBALS['allowed']&&$ability==='edit_post'&&$id===31;}
function delete_post_meta($id,$key){$GLOBALS['writes'][]=['delete',$id,$key];}
function update_post_meta($id,$key,$value){$GLOBALS['writes'][]=['update',$id,$key,$value];}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function ck($condition,$label){if(!$condition)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$root=dirname(__DIR__).'/legacy-mu-tree/shared-product-core/pricing/';
require $root.'strategy-registry.php';
require $root.'strategy-evaluators.php';
if($mode!=='commerce'){
 ck(!$GLOBALS['hooks'],'no matrix administration registered outside Commerce');
 ck(!$GLOBALS['writes'],'no in-memory writes');
 exit(0);
}
ck(count($GLOBALS['hooks']['save_post_tour-rates']??[])===1,'one original save hook');
ck(count($GLOBALS['hooks']['add_meta_boxes_tour-rates']??[])===1,'one original editor hook');
[$save,$priority,$count]=$GLOBALS['hooks']['save_post_tour-rates'][0];
ck($priority===20&&$count===2,'original hook signature');
$valid=json_encode(['schema'=>1,'strategy'=>'rate_occupancy','currency'=>'USD']);
$case=static function($name,$post,$nonce,$allowed,$id=31)use($save){
 $_POST=$post;$GLOBALS['nonce_ok']=$nonce;$GLOBALS['allowed']=$allowed;$GLOBALS['writes']=[];
 $save($id,(object)['ID'=>$id]);ck(!$GLOBALS['writes'],$name);
};
$case('missing nonce refuses save',['shared_product_rate_matrix'=>$valid],true,true);
$case('invalid nonce refuses save',['shared_product_matrix_nonce'=>'fixture-nonce','shared_product_rate_matrix'=>$valid],false,true);
$case('missing edit capability refuses save',['shared_product_matrix_nonce'=>'fixture-nonce','shared_product_rate_matrix'=>$valid],true,false);
$case('different post capability refuses save',['shared_product_matrix_nonce'=>'fixture-nonce','shared_product_rate_matrix'=>$valid],true,true,32);
$case('invalid schema refuses save',['shared_product_matrix_nonce'=>'fixture-nonce','shared_product_rate_matrix'=>'{"schema":2}'],true,true);
$case('unknown strategy refuses save',['shared_product_matrix_nonce'=>'fixture-nonce','shared_product_rate_matrix'=>'{"schema":1,"strategy":"unknown","currency":"USD"}'],true,true);
$case('invalid currency refuses save',['shared_product_matrix_nonce'=>'fixture-nonce','shared_product_rate_matrix'=>'{"schema":1,"strategy":"rate_occupancy","currency":"usd"}'],true,true);
$case('oversized payload refuses save',['shared_product_matrix_nonce'=>'fixture-nonce','shared_product_rate_matrix'=>str_repeat('x',60001)],true,true);
echo 'RATE_MATRIX_ADMIN_BOUNDARY_PASS (isolated denials only; not runtime certification)'.PHP_EOL;
