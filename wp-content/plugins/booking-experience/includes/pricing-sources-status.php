<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;

/** Portable diagnostics inside WooCommerce > Settings > Booking Experience. */
add_action('woocommerce_settings_tabs_booking_experience',static function(){
 if(!current_user_can('manage_woocommerce'))return;
 $sources=[
  'Booking category / Private–Group–Mixed'=>'tour_categories',
  'Travel season'=>'season',
  'Package level'=>'package_levels',
  'Group-size tiers'=>'group-size-tiers'
 ];
 echo '<hr><h2>Extend · Dynamic Pricing taxonomy sources</h2>';
 echo '<p>This panel reads existing Taxonomies. No duplicate terms, prices or checkout settings are created.</p>';
 echo '<table class="widefat striped" style="max-width:970px"><thead><tr><th>Pricing dimension</th><th>Canonical taxonomy</th><th>Available terms</th><th>Authority</th></tr></thead><tbody>';
 foreach($sources as $label=>$taxonomy){
  if(!taxonomy_exists($taxonomy)){$total=0;$state='Not registered';}
  else{
   $terms=get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>false,'fields'=>'ids']);
   $total=is_wp_error($terms)?0:count($terms);
   $state=$total?'Taxonomy registered':'No terms configured';
  }
  echo '<tr><td>'.esc_html($label).'</td><td><code>'.esc_html($taxonomy).'</code></td><td>'.esc_html((string)$total).'</td><td>'.esc_html($state).'</td></tr>';
 }
 echo '</tbody></table>';
 echo '<p><strong>Current pricing integration:</strong> ';
 echo function_exists('shared_product_taxonomy_season_context')
  ?'Booking mode and season eligibility are checked by the Pricing Engine.':'Pricing Engine adapter is not available in this installation.';
 echo '</p>';
 if(function_exists('shared_product_jet_policy_raw')){
  foreach(['shared_package_pricing_rows'=>'Package-level percentages','shared_group_tier_pricing_rows'=>'Group-size tier percentages'] as $field=>$label){
   $raw=shared_product_jet_policy_raw($field);
   $state=is_wp_error($raw)?'Not configured ('.$raw->get_error_code().')':(is_array($raw)?count($raw).' policy rows':'Unsupported policy data');
   echo '<p>'.esc_html($label).': <strong>'.esc_html($state).'</strong></p>';
  }
 }
 echo '<p><small>Private prices require an explicitly approved percentage in the Tour or Tour Rate editor. Season-tagged Rates must be quoted for a matching travel date. These settings do not activate Cart or payments.</small></p>';
},25);
