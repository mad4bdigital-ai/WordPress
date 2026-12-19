<?php
/** Dynamically loaded only after JetEngine's visibility Base is registered. */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Nile_Property_Board_Visibility_Condition',false)){
class MAD4B_Nile_Property_Board_Visibility_Condition extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
 public function get_id(){return MAD4B_Nile_Board_Property_Inheritance_V1::CONDITION;}
 public function get_name(){return 'MAD4B: Cruise Property Has Board Types';}
 public function get_group(){return 'posts';}
 public function need_value_detect(){return false;}
 public function is_for_fields(){return false;}
 public function check($args=[]){
  $tour=function_exists('jet_engine')
    ?absint(jet_engine()->listings->data->get_current_object_id()):0;
  if(!$tour||get_post_type($tour)!=='tours-and-activities')return false;
  $has=!empty(MAD4B_Nile_Board_Property_Inheritance_V1::resolve($tour)['terms']);
  return ($args['type']??'show')==='hide'?!$has:$has;
 }
}
}
