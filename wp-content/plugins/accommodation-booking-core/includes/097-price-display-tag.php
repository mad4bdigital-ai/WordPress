<?php
if(!defined('ABSPATH'))return;
/** Brand-neutral display contract; unavailable unit is never assumed to be nightly. */
function abk_price_display($amount,$unit,$currency='USD',$prefix=''){
 $choices=abk_price_unit_choices();
 if(is_wp_error($choices))return $choices;
 if(!is_string($unit)||!isset($choices['values'][$unit]))return new WP_Error('price_display_unit_unresolved');
 if(!is_numeric($amount)||!is_finite((float)$amount)||(float)$amount<0)return new WP_Error('price_display_amount_invalid');
 if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/',$currency))return new WP_Error('price_display_currency_invalid');
 $label=$choices['values'][$unit];
 return trim($prefix.' '.number_format_i18n((float)$amount,2).' '. $currency.' / '.preg_replace('/^Per\s+/i','',$label));
}
function abk_price_display_from_rate($rate_id){
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 if(get_post_type($rate_id)!==$map['rate_post_type'])return new WP_Error('price_display_rate_required');
 return abk_price_display(abk_meta($rate_id,'base_amount'),abk_meta($rate_id,'price_unit'),abk_meta($rate_id,'currency'));
}
add_shortcode('abk_price',function($atts){
 if(function_exists('service_visible_in_current_page')&&!service_visible_in_current_page('properties'))return '';
 $a=shortcode_atts(['rate_id'=>0],is_array($atts)?$atts:[],'abk_price');
 $id=absint($a['rate_id']);if(!$id)$id=get_the_ID();if(!$id)return '';
 $r=abk_price_display_from_rate($id);
 return is_wp_error($r)?'':esc_html($r);
});
add_action('elementor/dynamic_tags/register',function($manager){
 if(!class_exists('\Elementor\Core\DynamicTags\Tag'))return;
 if(!class_exists('ABK_Price_Display_Tag')){
 class ABK_Price_Display_Tag extends \Elementor\Core\DynamicTags\Tag {
  public function get_name(){return 'abk-price-display';}
  public function get_title(){return 'Accommodation: Price with Unit';}
  public function get_group(){return 'site';}
  public function get_categories(){return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY];}
  protected function register_controls(){
   $this->add_control('rate_id',['label'=>'Property Rate ID (0 = current post)','type'=>\Elementor\Controls_Manager::NUMBER,'default'=>0,'min'=>0]);
  }
  public function render(){
   if(function_exists('service_visible_in_current_page')&&!service_visible_in_current_page('properties'))return;
   $id=absint($this->get_settings('rate_id'));if(!$id)$id=get_the_ID();
   $r=abk_price_display_from_rate($id);
   if(!is_wp_error($r))echo esc_html($r);
  }
 }
 }
 if(method_exists($manager,'register'))$manager->register(new ABK_Price_Display_Tag());
 elseif(method_exists($manager,'register_tag'))$manager->register_tag(new ABK_Price_Display_Tag());
});
