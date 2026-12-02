<?php
/** Read-only fixture evidence from native currency, language and product APIs. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
require_once ABSPATH.'observer/class-mad4b-scp-presentation-runtime-behavior.php';
add_action('template_redirect',static function(){
 if(!is_singular('product')||!is_readable(ABSPATH.'commerce-ids.json'))return;
 $seed=json_decode(file_get_contents(ABSPATH.'commerce-ids.json'),true);
 $id=get_queried_object_id();
 if(!in_array($id,$seed['products']??[],true))return;
 $p=wc_get_product($id);
 $ctx=MAD4B_SCP_Presentation_Runtime_Behavior::current_context(['width'=>1200,'height'=>900],'fixture-commerce','initial');
 if(!$p||!$ctx['complete'])return;
 $w=$GLOBALS['woocommerce_wpml'];
 $state=['language'=>$ctx['language'],'default_language'=>$ctx['default_language'],'currency'=>$ctx['currency'],'native_currency'=>$w->multi_currency->get_client_currency(),'id'=>$id,'price'=>$p->get_price(),'digest'=>$ctx['context_digest'],'translated_id'=>apply_filters('wpml_object_id',$seed['products']['en'],'product',false,$ctx['language'])];
 header('X-Fixture-Commerce: '.base64_encode(wp_json_encode($state)));
});
