<?php
define('ABSPATH',__DIR__.'/');
function add_action(...$args){}
function check($v,$n){if(!$v)throw new RuntimeException($n);echo "PASS ".$n.PHP_EOL;}
require dirname(__DIR__).'/modules/services/273-mad4b-hub-field-fusion.php';
$c=MAD4B_Hub_Field_Fusion_V1::class;
$raw='[elementor-template id=42]';
$legacy=$c::template_shortcode_observation($raw);
check($legacy['references']===['42']&&$legacy['basis']==='legacy_syntax_candidate','Platform standalone retains advisory reference discovery');
check(!class_exists('MAD4B_SCP_Resource_Dependencies',false),'Platform does not load Site Control Plane');
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-resource-dependencies.php';
class Fixture_Shortcode_Shared_Owner {
 public function shortcode($attrs=[]){throw new RuntimeException('callback execution forbidden');}
}
class_alias('Fixture_Shortcode_Shared_Owner','ElementorPro\Modules\Library\Classes\Shortcode');
$GLOBALS['shortcode_tags']['elementor-template']=[new Fixture_Shortcode_Shared_Owner,'shortcode'];
$raw='[elementor-template id=42 css="true"] [[elementor-template id=43]] [elementor-template id=44 id=45] [elementor-template css=false id=46]';
$shared=$c::template_shortcode_observation($raw);
check($shared['references']===['42','46']&&$shared['basis']==='shared_native_contract','Platform uses exact shared native grammar');
check($shared['references']===array_values(MAD4B_SCP_Resource_Dependencies::native_template_shortcode_refs($raw)),'both consumers return identical typed references');
$GLOBALS['shortcode_tags']['elementor-template']=static function(){throw new RuntimeException('foreign callback');};
check($c::template_shortcode_observation($raw)['references']===[],'shared contract rejection does not fall back to loose syntax');
check($c::template_shortcode_observation(str_repeat('x',262145))['truncated'],'shared input bound is explicit');
$GLOBALS['shortcode_tags']['elementor-template']=[new Fixture_Shortcode_Shared_Owner,'shortcode'];
$many=$c::template_shortcode_observation(str_repeat('[elementor-template id=42] ',41));
check(count($many['references'])===40&&$many['truncated'],'legacy traversal budget explicitly reported');
echo "SHORTCODE_REFERENCE_SHARING: PASS\n";
