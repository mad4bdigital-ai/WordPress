<?php
/** Reusable rate selection actions, limited to single-tour context. */
if (!defined('ABSPATH') || !defined('SHARED_PRODUCT_LAB_ONLY') || !SHARED_PRODUCT_LAB_ONLY) return;
/** Buttons are rendered inside both original listing-item Elementor layouts. */
function shared_product_rate_selection_actions_markup(){
 global $wp_the_query;
 $rate=(int)get_the_ID();
 $tour_page=$wp_the_query instanceof WP_Query && $wp_the_query->is_singular('tours-and-activities') && get_post_type($wp_the_query->get_queried_object_id())==='tours-and-activities';
 if (wp_doing_ajax()) {
  $tour_page=false;
  if(($_REQUEST['action']??'')==='jet_smart_filters' && function_exists('jet_smart_filters')
      && class_exists('Shared_Product_Presentation_Context_v1',false)){
   $request=jet_smart_filters()->data->get_request();
   $provider=$request['provider']??'';
   $settings=$request['settings']??null;
   if(in_array($provider,['jet-engine/tour_rates','jet-engine/tour_rates_accordion'],true)
       && is_array($settings) && is_string($settings['jsf_signature']??null) && $settings['jsf_signature']!==''){
    $signature=$settings['jsf_signature'];unset($settings['jsf_signature']);
    $render=jet_smart_filters()->render;
    $expected=$render->create_signature($render->prepare_provider_settings_for_signature($settings,'jet-engine'));
    $tour_id=absint($settings['queried_id']??0);
    if(hash_equals($expected,$signature) && get_post_status($tour_id)==='publish'){
     $binding=Shared_Product_Presentation_Context_v1::resolve_referer($tour_id,(string)wp_get_referer(),(string)($_SERVER['HTTP_HOST']??''));
     if(!empty($binding['ok']) && $provider==='jet-engine/'.$binding['provider_id']
         && (int)($settings['custom_query_id']??0)===(int)$binding['query_id']
         && (int)($settings['lisitng_id']??0)===(int)$binding['listing_id']
         && ($settings['_element_id']??'')===$binding['provider_id']){
      $parent=function_exists('shared_form6_verified_rate_parent_v1')
       ?shared_form6_verified_rate_parent_v1($tour_id,$rate)
       :((int)get_post_meta($rate,'related_tour_id',true)===$tour_id?$tour_id:0);
      $tour_page=$parent>0 && get_post_status($rate)==='publish'
       && function_exists('shared_product_eligible_tour_rate_ids')
       && in_array($rate,shared_product_eligible_tour_rate_ids($parent),true);
     }
    }
   }
  }
 }
 if (!$tour_page || get_post_type($rate)!=='tour-rates') return '';
 // Source of the visual package tier is the attached Tour Rate term, not
 // a frontend text badge. Unknown tiers remain neutral.
 $term_id=absint(get_post_meta($rate,'related_package_term_id',true));
 $term=$term_id?get_term($term_id,'package_levels'):null;
 $tier=($term instanceof WP_Term&&!is_wp_error($term))?sanitize_title($term->name):'';
 $tone=$tier==='gold'?'gold':'default';
 return '<div class="rate-select-actions" data-rate-actions="'.esc_attr($rate).'" data-rate-tier="'.esc_attr($tone).'">'
 .'<button type="button" class="rate-choose-rate-for-preview" data-rate-booking-rate-id="'.esc_attr($rate).'" aria-pressed="false">Select</button>'
 .'<button type="button" class="rate-remove-rate-preview" data-rate-remove-rate-id="'.esc_attr($rate).'" aria-label="Deselect package" title="Deselect package" hidden><span class="rate-accordion-remove-icon" aria-hidden="true">×</span><span class="rate-native-selected-label" aria-hidden="true">Selected</span></button>'
 .'</div>';
}
add_shortcode('rate_select_actions','shared_product_rate_selection_actions_markup');

// Ensure frontend & JSF tour-rates queries only return published rates (even for logged-in admins),
// matching shared_product_eligible_tour_rate_ids() and preventing unselectable draft cards.
add_action('pre_get_posts', static function($query): void {
 if (!($query instanceof WP_Query)) return;
 if (is_admin() && !wp_doing_ajax()) return;
 if (wp_doing_ajax() && !in_array((string)($_REQUEST['action'] ?? ''), ['jet_smart_filters', 'jet_engine_ajax', 'jet_engine_elementor'], true)) return;
 $pt = $query->get('post_type');
 $is_rate_query = ($pt === 'tour-rates') || (is_array($pt) && count($pt) === 1 && reset($pt) === 'tour-rates');
 if (!$is_rate_query) return;
 $query->set('post_status', ['publish']);
}, 20);


add_action('wp_footer',static function(){if(!is_singular('tours-and-activities'))return; ?>
<script id="rate-selection-actions-handler">(function(){if(window.rateSelectionActionsReady)return;window.rateSelectionActionsReady=true;document.addEventListener('click',function(e){const button=e.target.closest('[data-rate-booking-rate-id],[data-rate-remove-rate-id]');if(!button)return;const group=button.closest('[data-rate-actions]');if(!group)return;const remove=button.hasAttribute('data-rate-remove-rate-id');const rateId=remove?button.dataset.rateRemoveRateId:button.dataset.rateBookingRateId;document.dispatchEvent(new CustomEvent('rate-selection-request',{detail:{rateId,remove}}));});})();</script>
<?php },40);
