<?php
/** Hermetic test: portable header assets and semantic Elementor slot contract. */
define('ABSPATH', '/tmp/');
define('WPMU_PLUGIN_DIR', '/nonexistent-mu-headers');
class Header_Context_Controls_Manager_Fixture {
    const TAB_ADVANCED = 'advanced';
    const SELECT = 'select';
}
class_alias('Header_Context_Controls_Manager_Fixture', 'Elementor\\Controls_Manager');
class MAD4B_Presentation_Experience {
    const OPTION = 'mad4b-presentation-experience_features_v1';
    public static function asset_path(string $name): string { return dirname(__DIR__).'/src/presentation/assets/'.$name; }
    public static function asset_url(string $name): string { return 'https://tenant.example/plugin-assets/'.$name; }
}
class_alias('stdClass', 'Elementor\\Plugin');
class Header_Context_Element_Fixture {
    public array $sections = [];
    public array $added_controls = [];
    public array $render_attributes = [];
    private array $controls;
    private array $settings;
    private array $raw;
    public function __construct(array $controls=[], array $settings=[], array $raw=[]) {
        $this->controls=$controls;
        $this->settings=$settings;
        $this->raw=$raw;
    }
    public function start_controls_section($id,$args) { $this->sections[]=['id'=>$id,'args'=>$args]; }
    public function get_controls() { return $this->controls; }
    public function add_control($id,$args) { $this->controls[$id]=$args; $this->added_controls[$id]=$args; }
    public function end_controls_section() {}
    public function get_settings($key) { return $this->settings[$key]??''; }
    public function get_data() { return $this->raw; }
    public function add_render_attribute($element,$key,$value) { $this->render_attributes[$element][$key]=$value; }
}
$GLOBALS['hooks'] = [];
$GLOBALS['styles'] = [];
$GLOBALS['scripts'] = [];
$GLOBALS['flags'] = [];
function __($text,$domain=null) { return $text; }
function add_action($hook, $callback, $priority=10) { $GLOBALS['hooks'][$hook][] = [$callback,$priority]; }
function get_option($key,$fallback=[]) { return $GLOBALS['flags']; }
function wp_style_is($handle,$state='registered') { return false; }
function wp_script_is($handle,$state='registered') { return false; }
function wp_enqueue_style($handle,$url,$deps=[],$version='') { $GLOBALS['styles'][$handle] = $url; }
function wp_enqueue_script($handle,$url,$deps=[],$version='',$footer=false) { $GLOBALS['scripts'][$handle] = [$url,$deps]; }
function rest_url($path) { return 'https://tenant.example/subsite/index.php?rest_route=/'. $path; }
function wp_json_encode($value,$flags=0) { return json_encode($value,$flags); }
function wp_add_inline_script($handle,$script,$position='after') { $GLOBALS['inline_routes'][$handle]=[$script,$position]; }
function wp_deregister_style($handle) {}
function wp_deregister_script($handle) {}
require dirname(__DIR__).'/src/presentation/modules/376-mad4b-header-context-assets.php';
if (count($GLOBALS['hooks']['wp_enqueue_scripts']??[]) !== 1) throw new Exception('hook_missing');
$enqueue = $GLOBALS['hooks']['wp_enqueue_scripts'][0][0];
$enqueue();
if (count($GLOBALS['styles']) !== 2 || count($GLOBALS['scripts']) !== 2) throw new Exception('missing_assets');
if ($GLOBALS['scripts']['company-header-market-country-search'][1] !== ['company-header-context-controls']) throw new Exception('dependency_drift');
if (($GLOBALS['inline_routes']['company-header-context-controls'][1]??null)!=='before'
    || !str_contains($GLOBALS['inline_routes']['company-header-context-controls'][0], 'rest_route')
    || !str_contains($GLOBALS['inline_routes']['company-header-context-controls'][0], 'visitor-preferences')) throw new Exception('native_rest_route_missing');

$slots=['topbar','topbar_inner','controls_group','social_icons','currency_switcher','language_switcher','primary_nav','main_row'];
$registration=$GLOBALS['hooks']['elementor/element/after_section_end']??[];
if (count($registration)!==1 || $registration[0][1]!==27) throw new Exception('semantic_control_hook_missing');
$register=$registration[0][0];
$element=new Header_Context_Element_Fixture();
$register($element);
$register($element);
if (count($element->sections)!==1 || !isset($element->added_controls['mad4b_header_slot'])) throw new Exception('semantic_control_registration_missing_or_duplicated');
$control=$element->added_controls['mad4b_header_slot'];
if (($control['default']??null)!=='' || array_keys($control['options']??[])!==array_merge([''],$slots)) throw new Exception('semantic_control_options_drift');
if (($element->sections[0]['args']['tab']??null)!=='advanced') throw new Exception('semantic_control_tab_drift');
$existing=new Header_Context_Element_Fixture(['mad4b_header_slot'=>['type'=>'existing']]);
$register($existing);
if ($existing->sections || $existing->added_controls) throw new Exception('existing_semantic_control_was_replaced');

$render_hooks=$GLOBALS['hooks']['elementor/frontend/before_render']??[];
if (count($render_hooks)!==1 || $render_hooks[0][1]!==105) throw new Exception('semantic_render_hook_missing');
$render=$render_hooks[0][0];
foreach ($slots as $slot) {
    $fixture=new Header_Context_Element_Fixture([],['mad4b_header_slot'=>$slot],['settings'=>['mad4b_header_slot'=>$slot]]);
    $render($fixture);
    if (($fixture->render_attributes['_wrapper']['data-mad4b-header-slot']??null)!==$slot) throw new Exception('semantic_render_attribute_missing:'.$slot);
}
$invalid=new Header_Context_Element_Fixture([],['mad4b_header_slot'=>'unreviewed'],['settings'=>['mad4b_header_slot'=>'unreviewed']]);
$render($invalid);
if ($invalid->render_attributes) throw new Exception('unknown_semantic_slot_emitted');
$missing=new Header_Context_Element_Fixture([],['mad4b_header_slot'=>'primary_nav'],['settings'=>[]]);
$render($missing);
if ($missing->render_attributes) throw new Exception('missing_saved_slot_was_inferred');

$GLOBALS['flags'] = ['header-context-assets'=>false];
$GLOBALS['styles']=[];$GLOBALS['scripts']=[];$enqueue();
if ($GLOBALS['styles'] || $GLOBALS['scripts']) throw new Exception('explicit_disable_not_respected');
echo "HEADER_CONTEXT_ASSETS_TEST:PASS\n";
