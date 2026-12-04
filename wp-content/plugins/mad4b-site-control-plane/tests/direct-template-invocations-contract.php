<?php
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
require_once dirname(__DIR__) . '/includes/class-mad4b-scp-resource-dependencies.php';
function dti_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS {$label}\n";}
$source = <<<'SRC'
<?php
\Elementor\Plugin::instance()->frontend->get_builder_content_for_display(123, true);
$frontend->get_builder_content('456');
$frontend->get_builder_content_for_display($template_id, true);
$frontend->get_builder_content_for_display(resolve_template_id());
$frontend->ordinary_method(789);
// $frontend->get_builder_content_for_display(999);
$frontend->get_builder_content_for_display(0);
do_shortcode('[elementor-template id="321"]');
do_shortcode('[elementor-template css="true" id="654"]');
do_shortcode('[elementor-template id="' . $template_id . '"]');
do_shortcode($shortcode_payload);
SRC;
$r=MAD4B_SCP_Resource_Dependencies::parse_direct_template_invocations($source);
dti_check($r['parse_complete']===true,'literal invocation source tokenized completely');
dti_check($r['recognized_calls']===9,'only direct render method calls recognized');
dti_check(array_column($r['invocations'],'template_id')===[123,456,321,654],'integer and quoted literal template IDs discovered');
dti_check(count($r['dynamic_invocations'])===5,'variable and computed template IDs retained as unresolved invocations');
dti_check($r['dynamic_invocations'][0]['line']===4&&$r['dynamic_invocations'][1]['line']===5&&$r['dynamic_invocations'][2]['line']===8&&$r['dynamic_invocations'][3]['line']===11&&$r['dynamic_invocations'][4]['line']===12,'dynamic source line evidence retained');
dti_check(MAD4B_SCP_Resource_Dependencies::parse_direct_template_invocations(str_repeat('x',2097153))['parse_complete']===false,'oversized source fails closed');
$multi = MAD4B_SCP_Resource_Dependencies::parse_direct_template_invocations(<<<'MULTI'
<?php
do_shortcode('[elementor-template id="123"] [elementor-template css="true" id="456"] [elementor-template id="123"]');
MULTI
);
dti_check(array_column($multi['invocations'],'template_id')===[123,456,123],'multiple and repeated shortcode IDs retained in order');
echo "DIRECT_TEMPLATE_INVOCATIONS: PASS\n";
