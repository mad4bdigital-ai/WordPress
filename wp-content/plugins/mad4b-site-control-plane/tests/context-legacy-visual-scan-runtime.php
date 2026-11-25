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
