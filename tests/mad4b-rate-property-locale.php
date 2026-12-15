<?php
define('ABSPATH',__DIR__);
function add_filter(...$args){}
function get_post_type($id){return $id===1?'tour-rates':'properties';}
function get_post_meta($id,$key,$single){return ['related_tour_id'=>2,'related_properties_id'=>3,'_mad4b_package_accommodation_source_plan_v1'=>['stages'=>[['lodging_kind'=>'hotel','stage_key'=>'stay']]]][$key]??'';}
function apply_filters($hook,$id,...$args){
 if($hook==='wpml_current_language')return $GLOBALS['lang'];
 if($args!==['destinations',false,'en'])throw new Exception('wrong taxonomy');
 return [710=>710,1696=>710,630=>60][$id]??null;
}
function wp_get_object_terms(...$args){return $GLOBALS['terms'];}
function is_wp_error($value){return false;}
class MAD4B_Package_Stage_Rate_Guard_V1{
 static function applies($id){return true;}
 static function canonicalTour($id){return 2;}
 static function stageScope(...$args){return ['status'=>'mapped','accepted_term_ids'=>[710]];}
}
require __DIR__.'/../wp-content/mu-plugins/mad4b-package-rate-component-contract-v1.php';
foreach(['en'=>[[710],true],'de'=>[[1696],true],'fr'=>[[630],false],'es'=>[[999],false],'ar'=>[[],false]] as $lang=>[$terms,$valid]){
 $scope=MAD4B_Package_Rate_Component_Contract_V1::ratePropertyScope(1);
 if($scope['verified_geo']!==$valid||($terms&&!$valid&&$scope['status']!=='destination_mismatch')||$scope['all_stays_verified'])throw new Exception($lang);
}
echo "PASS 5 locale cases\n";
