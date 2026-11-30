<?php
namespace BookingExperience;
if (!defined('ABSPATH')) return;

/**
 * Explicit UI-only product type enrollment. Never modifies WooCommerce product
 * mappings, checkout eligibility, price hooks, inventory or tax calculations.
 */
function booking_experience_type_is_candidate($type) {
 if (!is_string($type) || !post_type_exists($type) || $type==='product') return false;
 $object=get_post_type_object($type);
 if (!$object || !$object->show_ui) return false;
 $blocked=['post','page','attachment','shop_order','shop_order_refund','shop_order_placehold',
  'product_variation','product_variation_placeholder','elementor_library','jet-woo-builder',
  'jet-form-builder','jet-engine-booking','dmcs','tour_bookings','tour_orders','jobs',
  'train_line','stations','drivers','guides','help-center','custom-reviews',
  'elementskit_content','elementskit_template','elementor-hf','e-floating-buttons',
  'availability_source','custom-css-js','elementor_font','elementor_icons','jet-engine',
  'offer-campaign','organization','partner_assignment','rank_math_schema',
  'territory_assignment','transport-com','shared-vehicle-lines'];
 if (in_array($type,$blocked,true)) return false;
 if (str_starts_with($type,'wp_')||str_starts_with($type,'shop_'))return false;
 return (bool)apply_filters('booking_experience_content_type_eligible',true,$type,$object);
}
function booking_experience_candidate_types() {
 $result=[];
 foreach(get_post_types(['show_ui'=>true],'objects') as $type=>$object) {
  if (booking_experience_type_is_candidate($type))$result[$type]=$object->labels->name ?: $type;
 }
 ksort($result);
 return $result;
}
function booking_experience_additional_types() {
 $raw=get_option('booking_experience_additional_post_types',[]);
 if(!is_array($raw))return [];
 return array_values(array_unique(array_filter($raw,static function($type){
  return booking_experience_type_is_candidate($type);
 })));
}
function booking_experience_managed_types() {
 $woo=[];
 $provider='TinySolutions\cptwooint\Helpers\Fns';
 if(function_exists('cptwooint') && class_exists($provider))$woo=$provider::supported_post_types();
 $types=array_values(array_unique(array_merge(['product'],(array)$woo,booking_experience_additional_types())));
 return apply_filters('booking_experience_managed_content_types',$types);
}
function booking_experience_type_is_managed($type) {
 return is_string($type)&&in_array($type,booking_experience_managed_types(),true);
}
function booking_experience_save_extra_types($raw) {
 if(!is_array($raw))return new \WP_Error('booking_experience_types_not_array');
 $result=[];
 foreach($raw as $type) {
  if(!is_string($type)||!booking_experience_type_is_candidate($type))return new \WP_Error('booking_experience_type_disallowed');
  $result[]=$type;
 }
 $result=array_values(array_unique($result));
 sort($result);
 update_option('booking_experience_additional_post_types',$result,false);
 return $result;
}
function booking_experience_render_type_settings() {
 $candidates=booking_experience_candidate_types();
 $extra=booking_experience_additional_types();
 echo '<hr><h3>Extend · Linked product content types</h3>';
 echo '<p>Enables Inquiry / Booking policy and form display on selected content types. Does not register them as saleable WooCommerce products, modify pricing or turn on payments.</p>';
 echo '<input type="hidden" name="booking_experience_types_present" value="1">';
 $provider='TinySolutions\cptwooint\Helpers\Fns';
 $woo=function_exists('cptwooint')&&class_exists($provider)?$provider::supported_post_types():[];
 foreach($candidates as $type=>$name) {
  $cpt_woo=in_array($type,$woo,true);
  $checked=$cpt_woo||in_array($type,$extra,true);
  echo '<p><label>';
  if($cpt_woo) {
   echo '<input type="checkbox" checked disabled>';
   echo ' <strong>'.esc_html($name).'</strong> <code>'.esc_html($type).'</code> — WooCommerce CPT integration active';
  } else {
   echo '<input type="checkbox" name="booking_experience_additional_post_types[]" value="'.esc_attr($type).'" '.checked($checked,true,false).'> ';
   echo '<strong>'.esc_html($name).'</strong> <code>'.esc_html($type).'</code> — forms and policies only';
  }
  echo '</label></p>';
 }
 if(!$candidates)echo '<p>No eligible custom post types registered.</p>';
 echo '<p><small>Reference types such as stations and train lines are intentionally excluded. Rates require their authoritative parent relationship before customer-facing booking.</small></p>';
}
function booking_experience_save_type_request() {
 if(empty($_POST['booking_experience_types_present']))return true;
 if(!is_string($_POST['booking_experience_types_present']))return new \WP_Error('booking_experience_types_marker_invalid');
 $raw=array_key_exists('booking_experience_additional_post_types',$_POST)?$_POST['booking_experience_additional_post_types']:[];
 if(!is_array($raw))return new \WP_Error('booking_experience_types_invalid');
 return booking_experience_save_extra_types(array_map('wp_unslash',$raw));
}
