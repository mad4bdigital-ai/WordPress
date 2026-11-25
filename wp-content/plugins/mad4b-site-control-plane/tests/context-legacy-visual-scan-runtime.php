<?php
/** Hermetic source scan evidence checks; no WordPress writes or provider calls. */
define('ABSPATH',__DIR__);
class WP_Error {
    private $code;
    public function __construct($code,$message=''){$this->code=$code;}
    public function get_error_code(){return $this->code;}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-brand-context-builder.php';
function check_visual($ok,$why){if(!$ok)throw new RuntimeException($why);echo "PASS ".$why.PHP_EOL;}
$c=MAD4B_SCP_Brand_Context_Builder::class;
$plan=['scan_complete'=>true];
$base=['file_id'=>'fixture','content_complete'=>true,'content_hash'=>str_repeat('a',64)];
$scan=['complete'=>true,'assets'=>[$base]];
check_visual($c::source_scan_apply_admission($plan,$scan)===true,'existing complete text inventory');
foreach([
    ['mimeType'=>'image/svg+xml','normalization_reason'=>'markup_local'],
    ['mimeType'=>'application/vnd.google-apps.drawing','normalization_reason'=>'google_drawing_svg_export'],
] as $visual){
    $scan['assets']=[array_merge($base,$visual)];
    $result=$c::source_scan_apply_admission($plan,$scan);
    check_visual($result instanceof WP_Error && $result->get_error_code()==='mad4b_context_source_scan_asset_unverified','legacy visual markup rejected '.$visual['mimeType']);
}
$scan['assets']=[$base,$base];
check_visual($c::source_scan_apply_admission($plan,$scan) instanceof WP_Error,'duplicate inventory rejected');
$scan=['complete'=>false,'assets'=>[$base]];
check_visual($c::source_scan_apply_admission($plan,$scan) instanceof WP_Error,'incomplete scan rejected');
$scan=['complete'=>true,'assets'=>[array_merge($base,['content_hash'=>'invalid'])]];
check_visual($c::source_scan_apply_admission($plan,$scan) instanceof WP_Error,'invalid digest rejected');

// Exercise the real verified-subset entry against isolated provider and registry fixtures.
function sanitize_text_field($v){return trim(strip_tags($v));}
function absint($v){return abs((int)$v);}
function is_wp_error($v){return $v instanceof WP_Error;}
class MAD4B_SCP_Context_Provider_Gateway {
    public static $scan=[];
    public static function scan_source($id,$continuation){return self::$scan;}
}
class MAD4B_SCP_Context_Authority {
    public static $calls=0,$last=[];
    public static function source($id){return $id==='fixture-source'?['source_id'=>$id]:[];}
    public static function assets(){return [['source_id'=>'fixture-source','file_id'=>'existing','content_hash'=>str_repeat('b',64)]];}
    public static function registry_revision(){return 7;}
    public static function replace_source_assets($id,$assets,$scan){
        ++self::$calls;self::$last=[$id,$assets,$scan];return ['status'=>'partial_scan'];
    }
}
$gateway=MAD4B_SCP_Context_Provider_Gateway::class;
$registry=MAD4B_SCP_Context_Authority::class;
$gateway::$scan=['complete'=>false,'inventory_complete'=>true,'deferred_count'=>1,
    'deferred_files'=>[['file_id'=>'deferred','status'=>'deferred_review_required','content_complete'=>false]],
    'assets'=>[$base]];
function subset_input($c){
    $p=$c::source_scan_plan(['source_id'=>'fixture-source']);
    return ['source_id'=>'fixture-source','confirm_verified_subset'=>'1',
        'expected_plan_sha256'=>$p['plan_sha256'],'expected_provider_inventory_digest'=>$p['provider_inventory_digest'],
        'expected_registry_revision'=>$p['registry_revision']];
}
foreach([
    ['mimeType'=>'image/svg+xml','normalization_reason'=>'markup_local'],
    ['mimeType'=>'application/vnd.google-apps.drawing','normalization_reason'=>'google_drawing_svg_export'],
] as $visual){
    $gateway::$scan['assets']=[array_merge($base,$visual)];
    $result=$c::source_scan_apply_verified_subset(subset_input($c));
    check_visual(is_wp_error($result)&&$result->get_error_code()==='mad4b_scan_partial_asset_unverified'&&$registry::$calls===0,'subset legacy visual rejected before registry '.$visual['mimeType']);
}
$gateway::$scan['assets']=[$base];
$input=subset_input($c);$input['expected_registry_revision']=6;
check_visual(is_wp_error($c::source_scan_apply_verified_subset($input))&&$registry::$calls===0,'subset stale revision rejected');
$input=subset_input($c);unset($input['confirm_verified_subset']);
check_visual(is_wp_error($c::source_scan_apply_verified_subset($input))&&$registry::$calls===0,'subset explicit confirmation remains required');
$result=$c::source_scan_apply_verified_subset(subset_input($c));
check_visual(is_array($result)&&$result['verified_subset_applied']===true&&$result['publication_authorized']===false&&$result['source_scan_complete']===false&&$registry::$calls===1,'verified subset remains partial and nonpublishing');
check_visual($registry::$last[2]['complete']===false&&$registry::$last[2]['partial_scan_requires_complete_rescan']===true&&$registry::$last[2]['deferred_count']===1,'deferred evidence remains attached to registry fixture');
