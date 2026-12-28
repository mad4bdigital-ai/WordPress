<?php
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Tour_Multi_Stay_Condition', false)
    && class_exists('Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base')) {

 class MAD4B_Tour_Multi_Stay_Condition extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
  public function get_id() { return 'mad4b-tour-is-multi-stay'; }
  public function get_name() { return 'MAD4B: Tour is Multi-Stay (Itinerary Context)'; }
  public function get_group() { return 'mad4b'; }
  public function check($args = array()) {
   $type = !empty($args['type']) ? $args['type'] : 'show';
   $post_id = (int)get_the_ID();
   $is_multi = class_exists('MAD4B_Package_Ops_Control_V1', false)
    ? MAD4B_Package_Ops_Control_V1::is_tour_multi_stay($post_id)
    : false;
   return ($type === 'hide') ? !$is_multi : $is_multi;
  }
  public function is_for_fields() { return false; }
  public function need_value_detect() { return false; }
 }

 class MAD4B_Tour_Single_Stay_Condition extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
  public function get_id() { return 'mad4b-tour-is-single-stay'; }
  public function get_name() { return 'MAD4B: Tour is Single-Stay / Simple (Itinerary Context)'; }
  public function get_group() { return 'mad4b'; }
  public function check($args = array()) {
   $type = !empty($args['type']) ? $args['type'] : 'show';
   $post_id = (int)get_the_ID();
   $is_single = class_exists('MAD4B_Package_Ops_Control_V1', false)
    ? !MAD4B_Package_Ops_Control_V1::is_tour_multi_stay($post_id)
    : true;
   return ($type === 'hide') ? !$is_single : $is_single;
  }
  public function is_for_fields() { return false; }
  public function need_value_detect() { return false; }
 }
}
