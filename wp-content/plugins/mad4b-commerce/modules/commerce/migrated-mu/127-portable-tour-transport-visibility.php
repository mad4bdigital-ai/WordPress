<?php
/** Tenant-native Elementor guard for authored transportation components. Read-only. */
defined('ABSPATH') || exit;
add_filter('elementor/frontend/widget/should_render', static function($render, $widget) {
 if (!$render || !is_object($widget) || !method_exists($widget,'get_name') || $widget->get_name()!=='template') return $render;
 if (is_admin() || isset($_GET['elementor-preview'])) return $render;
 $template_id=(int)$widget->get_settings('template_id');
 if (!$template_id || get_post_status($template_id)!=='publish') return $render;
 $tree=get_post_meta($template_id,'_elementor_data',true);
 if (!is_string($tree) || !str_contains($tree,'booking-component-vehicles')
     || !str_contains($tree,'booking-component-train')
     || !str_contains($tree,'booking-component-air')) return $render;
 $tour=function_exists('shared_presentation_primary_tour_post_v1')?shared_presentation_primary_tour_post_v1():null;
 if (!$tour instanceof WP_Post || $tour->post_status!=='publish') return false;
 if (function_exists('service_channel_allowed') && !service_channel_allowed('transportations','tour_component')) return false;
 foreach (['vehicles'=>['tour_vehicles_transport_status','vehicles_transport_services'],
           'train'=>['tour_train_transport_status','train_transport_services'],
           'air'=>['tour_air_transport_status','air_transport_services']] as $mode=>$fields) {
  $flag_on=((string)get_post_meta($tour->ID,$fields[0],true)==='1');
  $raw=get_post_meta($tour->ID,$fields[1],true);
  if (!$flag_on && empty($raw)) continue;
  $ids=is_array($raw)?$raw:array_filter(array_map('trim',explode(',',(string)$raw)));
  foreach ($ids as $candidate) {
   if (!is_scalar($candidate) || !ctype_digit((string)$candidate)) continue;
   $id=absint($candidate);
   if ($id && get_post_type($id)==='transportations' && get_post_status($id)==='publish'
       && (string)get_post_meta($id,'trans_available_status',true)==='1') return $render;
  }
 }
 return false;
},60,2);
