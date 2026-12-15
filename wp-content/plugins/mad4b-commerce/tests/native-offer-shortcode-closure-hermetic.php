<?php
// Exercise the actual original provider files without the MU bootstrap.
define('ABSPATH', __DIR__.'/');
define('WP_PLUGIN_DIR', dirname(__DIR__,2));
$mode=$argv[1]??'native';
define('MAD4B_COMMERCE_RUNTIME_ENABLED',$mode!=='disabled');
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',$mode==='conflict');
$GLOBALS['shortcode_tags']=[];$GLOBALS['hooks']=[];$GLOBALS['offer']=false;
function add_shortcode($tag,$callback){$GLOBALS['shortcode_tags'][$tag]=$callback;}
function shortcode_exists($tag){return isset($GLOBALS['shortcode_tags'][$tag]);}
function add_action($tag,$callback,$priority=10,$args=1){$GLOBALS['hooks'][]=[$tag,$callback,$priority];}
function did_action($tag){return $GLOBALS['mode']==='late' && $tag==='init'?1:0;}
function shortcode_atts($defaults,$values,$tag=''){return array_replace($defaults,(array)$values);}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function get_option($key,$default=[]){return $key==='global-offers'?['seasonal_templates_enabled'=>true]:$default;}
function global_offer_resolved(){return $GLOBALS['offer'];}
function shared_global_offer_product_badge($atts=[]){return $GLOBALS['offer']?'BADGE':'';}
function do_shortcode($s){return str_starts_with($s,'[global_offer_product_badge')?'BADGE':$s;}
function shared_offer_seasonal_selection(){return ['state'=>'active','rule_index'=>0];}
function shared_offer_seasonal_rules(){return [['season_term_id'=>$GLOBALS['term_id']??3024]];}
function shared_offer_seasonal_visible(){return true;}
function shared_offer_valid_date($date){return true;}
function shared_offer_current_visible_language(){return 'en';}
function get_term($id,$taxonomy){return (object)['term_id'=>$id,'slug'=>$GLOBALS['term_slug']??'winter'];}
function is_wp_error($v){return false;}
function get_term_meta($id,$key,$single){return '';}
function apply_filters($hook,$v,...$args){return $v;}
function get_post_type_archive_link($type){return 'https://example.invalid/tours/';}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return esc_attr($s);}
function esc_url($s){return esc_attr($s);}
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
if($mode!=='missing-badge')add_shortcode('global_offer_product_badge','shared_global_offer_product_badge');
if($mode==='existing'){
 add_shortcode('global_offer_template','legacy_template');
 add_shortcode('shared_season_dynamic_bar','legacy_season');
}
require __DIR__.'/../modules/commerce/native-seasonal-offer-loader.php';
mad4b_commerce_load_native_offer_shortcode_components();
$count=count($GLOBALS['hooks']);
mad4b_commerce_load_native_offer_shortcode_components();
check(count($GLOBALS['hooks'])===$count,'duplicate hook registration');
if(in_array($mode,['disabled','conflict','late'],true)){
 check(!shortcode_exists('global_offer_template')&&!shortcode_exists('shared_season_dynamic_bar'),'inadmissible runtime loaded');
}elseif($mode==='existing'){
 check($GLOBALS['shortcode_tags']['global_offer_template']==='legacy_template'&&$GLOBALS['shortcode_tags']['shared_season_dynamic_bar']==='legacy_season','legacy owner overwritten');
}elseif($mode==='missing-badge'){
 check(!shortcode_exists('global_offer_template'),'missing badge provider admitted');
 check(shortcode_exists('shared_season_dynamic_bar'),'independent seasonal owner lost');
}else{
 check(shortcode_exists('global_offer_template')&&shortcode_exists('shared_season_dynamic_bar'),'native shortcode missing');
 check(shared_global_offer_template_component(['slot'=>'badge'])==='','inactive campaign displayed');
 $GLOBALS['offer']=true;
 check(shared_global_offer_template_component(['slot'=>'badge'])==='BADGE','original fallback lost');
 check(shared_global_offer_template_component(['slot'=>'invalid'])==='','invalid slot accepted');
 $GLOBALS['offer']=false;
 foreach([3024,3884,99999] as $id){
  $GLOBALS['term_id']=$id;
  check(str_contains(shared_seasonal_dynamic_topbar_shortcode(['theme'=>'winter']),'data-season-term="'.$id.'"'),'local term ID ignored');
 }
 $GLOBALS['term_slug']='summer';
 check(shared_seasonal_dynamic_topbar_shortcode(['theme'=>'winter'])==='','wrong seasonal identity accepted');
 check(str_contains(shared_seasonal_dynamic_topbar_shortcode(['theme'=>'summer']),'Summer travel season'),'valid summer rejected');
}
echo "PASS native offer shortcode closure: $mode\n";
