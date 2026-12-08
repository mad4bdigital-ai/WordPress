<?php
/** Plugin Name: MAD4B Nile Program Dynamic Cache Guard. Version: 1.0.1 */
defined('ABSPATH') || exit;
add_filter('get_post_metadata',static function($value,$id,$key,$single){
 static $reading=false,$templates=[];
 if($value!==null||$reading||!$single||$key!=='_elementor_element_cache')return $value;
 $id=(int)$id;
 if(get_post_type($id)!=='elementor_library')return $value;
 if(!isset($templates[$id])){
  $markup=(string)get_post_meta($id,'_elementor_data',true);
  $templates[$id]=str_contains($markup,'program_tax_itinerary')
    &&str_contains($markup,'jet_engine_query_id_toggles');
 }
 if(!$templates[$id]||!class_exists('MAD4B_Nile_Program_Itinerary_Bridge_V1',false))return $value;
 $tour=MAD4B_Nile_Program_Itinerary_Bridge_V1::current_tour();
 if(!$tour||empty(MAD4B_Nile_Program_Itinerary_Bridge_V1::audit($tour)['prefer_program']))return $value;
 $reading=true;
 try{$cache=(string)get_post_meta($id,$key,true);}
 finally{$reading=false;}
 if($cache==='')return $value;
 $json=json_decode($cache,true);
 $content=(string)($json['value']['content']??'');
 return is_array($json)&&!str_contains($content,'[elementor-element ')?'':$value;
},90,4);
