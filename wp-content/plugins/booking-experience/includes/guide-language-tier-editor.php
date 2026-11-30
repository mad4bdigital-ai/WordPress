<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Optional classification on the existing guide-languages terms. */
add_action('guide-languages_edit_form_fields',static function($term){
 if(!current_user_can('manage_categories'))return;
 $tier=pricing_preset_language_tier($term->term_id);
 echo '<tr class="form-field"><th scope="row"><label for="booking_pricing_language_tier">Pricing tier (optional)</label></th><td>';
 echo '<input type="text" maxlength="40" pattern="[a-z0-9_-]+" id="booking_pricing_language_tier" name="booking_pricing_language_tier" value="'.esc_attr($tier).'">';
 wp_nonce_field('booking_pricing_language_tier_'.$term->term_id,'booking_pricing_language_tier_nonce');
 echo '<p class="description">Optional tier code for this existing Guide Language, such as standard or specialist. No currency or percentage is added automatically. Leave blank to inherit the original pricing.</p></td></tr>';
});
add_action('edited_guide-languages',static function($term_id){
 if(!current_user_can('manage_categories'))return;
 $nonce=$_POST['booking_pricing_language_tier_nonce']??'';
 if(!is_string($nonce)||!wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)),'booking_pricing_language_tier_'.$term_id))return;
 $raw=$_POST['booking_pricing_language_tier']??'';
 if(!is_string($raw))return;
 $tier=sanitize_key(wp_unslash($raw));
 if($tier!==''&&!preg_match('/^[a-z0-9_-]{1,40}$/D',$tier))return;
 if($tier==='')delete_term_meta($term_id,'_booking_experience_pricing_tier');
 else update_term_meta($term_id,'_booking_experience_pricing_tier',$tier);
},20);
