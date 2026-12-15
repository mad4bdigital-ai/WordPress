<?php
/** Loaded after the JetEngine condition Base is available. */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Nile_Itinerary_Visibility_Source',false)){
class MAD4B_Nile_Itinerary_Visibility_Source extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
 public function get_id(){return 'mad4b-nile-itinerary-available';}
 public function get_name(){return 'MAD4B: Tour Itinerary Source Available';}
 public function get_group(){return 'posts';}
 public function need_value_detect(){return false;}
 public function is_for_fields(){return false;}
 public function check($args=[]){$tour=MAD4B_Nile_Program_Itinerary_Bridge_V1::current_tour();
  $available=$tour&&(MAD4B_Nile_Program_Itinerary_Bridge_V1::audit($tour)['available']??false);
  return ($args['type']??'show')==='hide'?!$available:$available;
 }
}
class MAD4B_Nile_Itinerary_Visibility_Program extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
 public function get_id(){return 'mad4b-nile-itinerary-program';}
 public function get_name(){return 'MAD4B: Linked Cruise Program Preferred';}
 public function get_group(){return 'posts';}
 public function need_value_detect(){return false;}
 public function is_for_fields(){return false;}
 public function check($args=[]){$tour=MAD4B_Nile_Program_Itinerary_Bridge_V1::current_tour();
  $yes=$tour&&(MAD4B_Nile_Program_Itinerary_Bridge_V1::audit($tour)['prefer_program']??false);
  return ($args['type']??'show')==='hide'?!$yes:$yes;
 }
}
class MAD4B_Nile_Itinerary_Visibility_Legacy extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
 public function get_id(){return 'mad4b-nile-itinerary-legacy';}
 public function get_name(){return 'MAD4B: Tour Itinerary Only If No Preferred Program';}
 public function get_group(){return 'posts';}
 public function need_value_detect(){return false;}
 public function is_for_fields(){return false;}
 public function check($args=[]){$tour=MAD4B_Nile_Program_Itinerary_Bridge_V1::current_tour();
  $yes=$tour&&!(MAD4B_Nile_Program_Itinerary_Bridge_V1::audit($tour)['prefer_program']??false);
  return ($args['type']??'show')==='hide'?!$yes:$yes;
 }
}
}
