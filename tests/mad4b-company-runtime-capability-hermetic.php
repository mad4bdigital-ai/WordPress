<?php
/** Capability snapshot proves per-site policies do not become write grants. */
declare(strict_types=1);
$mode = $argv[1] ?? 'presentation';
$policy = $argv[2] ?? 'inquiry_only';
if (!in_array($mode, ['commerce','presentation','disabled','conflict'], true)) exit(3);
define('ABSPATH', '/');
if ($mode === 'commerce' || $mode === 'conflict') define('MAD4B_COMMERCE_RUNTIME_ENABLED', true);
if ($mode === 'presentation' || $mode === 'conflict') define('MAD4B_PRESENTATION_RUNTIME_ENABLED', true);
function get_option($name, $default = false) { return $GLOBALS['test_policy'] ?? $default; }
function tour_component_structured_price_value() { return 'From 120 USD'; }
function tour_component_price_evidence() { return ['amount'=>120]; }
$GLOBALS['shortcode_tags']=[];
$GLOBALS['test_hooks']=[];
$GLOBALS['test_shortcode_adds']=0;
function add_action($hook,$callback,$priority=10){$GLOBALS['test_hooks'][$hook][$priority][]=$callback;}
function shortcode_exists($tag){return isset($GLOBALS['shortcode_tags'][$tag]);}
function add_shortcode($tag,$callback){$GLOBALS['test_shortcode_adds']++;$GLOBALS['shortcode_tags'][$tag]=$callback;}
function get_post_type($id){return 'fixture-invalid';}
function is_admin(){return false;}
$GLOBALS['test_policy'] = $policy;
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
$active=in_array($mode,['commerce','presentation'],true);
$existing=static function(){return 'existing';};
if($policy==='request_to_book'){$GLOBALS['shortcode_tags']['travel_dynamic_tour_price']=$existing;$GLOBALS['shortcode_tags']['etg_dynamic_tour_price']=$existing;}
if($policy==='instant_booking')$GLOBALS['shortcode_tags']['travel_dynamic_tour_price']=$existing;
$before=$GLOBALS['shortcode_tags'];
$loader=MAD4B_Company_Runtime_Capability_Contract_V1::class;
$first=$loader::load_presentation_ui(25);
$hooks=$GLOBALS['test_hooks'];
$second=$loader::load_presentation_ui(25);
$providerPass=$first===($active?'symbols_available':'not_applicable')
 && $second===($active?'existing_symbol_owner':'not_applicable') && $hooks===$GLOBALS['test_hooks'];
if($active && $first==='symbols_available'){
 $callbacks=$GLOBALS['test_hooks']['init']??[];ksort($callbacks);
 foreach($callbacks as $group)foreach($group as $cb)$cb();
 $providerPass=$providerPass && function_exists('shared_lab_tour_price_resolve_uncached')
  && shared_lab_tour_price_resolve_uncached(1)===['status'=>'unavailable','reason'=>'invalid_tour']
  && $GLOBALS['test_shortcode_adds']===2-count($before);
 foreach($before as $tag=>$cb)$providerPass=$providerPass && $GLOBALS['shortcode_tags'][$tag]===$cb;
 foreach(['travel_dynamic_tour_price','etg_dynamic_tour_price'] as $tag)$providerPass=$providerPass && shortcode_exists($tag);
 ob_start();foreach($GLOBALS['test_hooks']['wp_head']??[] as $group)foreach($group as $cb)$cb();$css=ob_get_clean();
 $providerPass=$providerPass && (str_contains($css,'lab-tour-price-presentation-v1')===(count($before)<2));
}else if(!$active){$providerPass=$providerPass && !$hooks && !function_exists('shared_lab_tour_price_resolve');}
$s=MAD4B_Company_Runtime_Capability_Contract_V1::snapshot();
$active=in_array($mode, ['commerce','presentation'], true);
$expectedMode=$mode==='conflict'?'conflict_hold':$mode;
$effective=in_array($policy,['inquiry_only','request_to_book','instant_booking'],true)?$policy:'inquiry_only';
$pass=$providerPass && $s['runtime_mode']===$expectedMode && $s['booking_policy']===$effective
 && $s['readiness']['native_price_display']===$active
 && $s['readiness']['public_indicative_quote']===$active
 && $s['intents']['request_candidate']===($active && $effective!=='inquiry_only')
 && $s['intents']['instant_candidate']===($active && $effective==='instant_booking')
 && $s['intents']['request_authorized']===false
 && $s['intents']['instant_authorized']===false
 && $s['execution_authority']['granted_by_this_contract']===false
 && $s['price_data_written']===false && $s['booking_created']===false;
echo json_encode(['mode'=>$mode,'policy'=>$policy,'passed'=>$pass,'snapshot'=>$s],JSON_UNESCAPED_SLASHES),"\n";
exit($pass?0:1);
