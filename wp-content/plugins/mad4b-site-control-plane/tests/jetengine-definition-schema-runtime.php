<?php
// Execute in a loaded WordPress runtime using wp eval-file; no definition writes.
if ( ! defined( 'ABSPATH' ) ) exit(1);
if ( ! class_exists( 'MAD4B_SCP_JetEngine_Definition_Schema' ) ) require_once dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-jetengine-definition-schema.php';
function je_schema_assert($test,$message) { if (!$test) throw new RuntimeException($message); echo "PASS $message\n"; }
$schema = MAD4B_SCP_JetEngine_Definition_Schema::discover();
je_schema_assert(!is_wp_error($schema) && count($schema['field_types']) > 0, 'native registry captured');
je_schema_assert(in_array('name',$schema['editor_control_keys']['field'],true) && in_array('key',$schema['editor_control_keys']['option'],true) && in_array('operator',$schema['editor_control_keys']['condition'],true), 'native rendered control bindings captured');
$control = static function(){ echo "<cx-vui-input @input=\"setFieldProp( 'qa_extension_setting', \\$event )\"></cx-vui-input>"; };
add_action('jet-engine/meta-boxes/templates/fields/controls',$control);
try {
    $s=MAD4B_SCP_JetEngine_Definition_Schema::discover();
    je_schema_assert(in_array('qa_extension_setting',$s['editor_control_keys']['field'],true) && $s['schema_sha256']!==$schema['schema_sha256'], 'extension control discovered without static key list');
} finally { remove_action('jet-engine/meta-boxes/templates/fields/controls',$control); }
$fields = array();
foreach ($schema['field_types'] as $item) {
	$fields[] = array('name'=>'qa_'.str_replace('-','_',$item['value']), 'title'=>'QA', 'type'=>$item['value'], 'object_type'=>'field', 'options'=>array(), 'repeater-fields'=>array());
}
$preview = MAD4B_SCP_JetEngine_Definition_Schema::validate(array('schema_sha256'=>$schema['schema_sha256'],'fields'=>$fields));
je_schema_assert(!is_wp_error($preview) && $preview['valid'] && count($preview['native_normalized'])===count($fields) && !$preview['write_qualified'], 'all discovered types previewed without write qualification: '.count($fields));
$plugin = static function($c){$c['field_types'][]=array('value'=>'qa-extension-type','label'=>'QA Extension','skip_repeater'=>true);return $c;};
add_filter('jet-engine/meta-fields/config',$plugin,100);
try {
	$extended=MAD4B_SCP_JetEngine_Definition_Schema::discover();
	je_schema_assert(in_array('qa-extension-type',array_column($extended['field_types'],'value'),true) && $extended['schema_sha256']!==$schema['schema_sha256'],'future provider type discovered and schema fingerprint changes');
	$f=array('name'=>'qa_ext','title'=>'QA','type'=>'qa-extension-type');
	$p=MAD4B_SCP_JetEngine_Definition_Schema::validate(array('schema_sha256'=>$extended['schema_sha256'],'fields'=>array($f)));
	je_schema_assert(!is_wp_error($p)&&$p['valid'],'extension type accepted for structural preview');
	$r=array('name'=>'qa_repeater','title'=>'QA','type'=>'repeater','repeater-fields'=>array($f));
	$p=MAD4B_SCP_JetEngine_Definition_Schema::validate(array('schema_sha256'=>$extended['schema_sha256'],'fields'=>array($r)));
	je_schema_assert(!is_wp_error($p)&&!$p['valid'],'extension repeater constraint respected');
} finally { remove_filter('jet-engine/meta-fields/config',$plugin,100); }
$p=MAD4B_SCP_JetEngine_Definition_Schema::validate(array('schema_sha256'=>$extended['schema_sha256'],'fields'=>array($f)));
je_schema_assert(is_wp_error($p)&&$p->get_error_code()==='jetengine_schema_stale','removed provider invalidates fingerprint');
$p=MAD4B_SCP_JetEngine_Definition_Schema::validate(array('schema_sha256'=>$schema['schema_sha256'],'fields'=>array($f)));
je_schema_assert(!is_wp_error($p)&&!$p['valid'],'unregistered type rejected');
$p=MAD4B_SCP_JetEngine_Definition_Schema::validate(array('schema_sha256'=>$schema['schema_sha256'],'fields'=>array($fields[0],$fields[0])));
je_schema_assert(!is_wp_error($p)&&!$p['valid'],'duplicate identity rejected');
