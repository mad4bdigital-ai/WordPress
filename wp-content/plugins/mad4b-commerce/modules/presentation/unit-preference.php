<?php
namespace MAD4B\CruisePreferences;
defined('ABSPATH') || exit;

const ROOM_FIELD='mad4b_unit_preference';
function review_unit($data){
    global $wpdb;
    $raw=$data[ROOM_FIELD]??'';
    if($raw==='')return [];
    $v=is_string($raw)?json_decode($raw,true):null;
    if(!is_array($v)||!function_exists('shared_form6_stay_stage'))return false;
    foreach(['tour','rate','property','unit'] as $key)if(!is_int($v[$key]??null)||$v[$key]<1)return false;
    $tour=$v['tour'];$rate=$v['rate'];$pid=$v['property'];$uid=$v['unit'];$key=$v['stage']??null;
    if(!is_string($key)||!ready($rate)||get_post_type($rate)!==RATE||get_post_type($tour)!==TOUR||get_post_status($tour)!=='publish')return false;
    $stage=shared_form6_stay_stage($tour,$rate,$key,$pid);
    if(is_wp_error($stage)||($stage['price_policy']??'')!=='inquiry')return false;
    $embed=(int)($data['__fluent_form_embded_post_id']??0);
    if($embed&&get_post_type($embed)===TOUR&&$embed!==$tour)return false;
    $intent=json_decode((string)($data['shared_tour_selection_v2']??''),true);
    if(!empty($intent['tour_id'])&&(int)$intent['tour_id']!==$tour)return false;
    foreach([$intent['rate_id']??0,$data['tour_rate_id']??0,$data['mad4b_route_rate_id']??0] as $r)if($r&&(int)$r!==$rate)return false;
    foreach((array)($intent['stay_stages']??[]) as $row)if(($row['stage_key']??'')===$key&&((int)$row['property_id']!==$pid||(!empty($row['unit_id'])&&(int)$row['unit_id']!==$uid)))return false;
    if(!empty($data['mad4b_vessel_request'])){
        $ships=json_decode((string)$data['mad4b_vessel_request'],true);
        if(($ships['rate']??0)!==$rate||!in_array($pid,(array)($ships['ids']??[]),true))return false;
    }
    $unit=get_post($uid);
    if(!$unit||$unit->post_type!=='units'||$unit->post_status!=='publish'||$unit->post_password)return false;
    if(!in_array(get_post_meta($uid,'unit_available',true),['1','yes','true','on'],true)||
       !in_array(get_post_meta($uid,'unit_readiness',true),['web_researched_review','validated'],true))return false;
    foreach([$uid,$pid] as $id)if(in_array(get_post_meta($id,'stop_sale',true),['1','yes','true','on'],true)||get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')return false;
    $rel=(int)apply_filters('mad4b_stay_unit_relation',223);
    $parents=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT parent_object_id FROM {$wpdb->prefix}jet_rel_default WHERE rel_id=%d AND child_object_id=%d",$rel,$uid));
    if(array_map('intval',$parents)!==[$pid]||arrival($data,$rate)===false)return false;
    return compact('tour','rate')+['stage'=>$key,'property'=>$pid,'unit'=>$uid,'name'=>wp_strip_all_tags($unit->post_title),'checkout_authorized'=>false,'status'=>'request_only'];
}
add_filter('fluentform/white_listed_fields',static function($keys,$id){
    if((int)$id===6)$keys[]=ROOM_FIELD;
    return $keys;
},12,2);
add_filter('fluentform/validation_errors',static function($errors,$data,$form){
    if((int)$form->id===6&&review_unit($data)===false)$errors['no_of_adults'][]='Please review the room preference for this stay.';
    return $errors;
},28,3);
add_filter('fluentform/insert_response_data',static function($data,$id){
    if((int)$id!==6)return $data;
    $request=review_unit($data);
    unset($data[ROOM_FIELD]);
    if($request){
        $data[ROOM_FIELD]=wp_json_encode($request);
        $data['description']=trim(($data['description']??'')."\nRoom request · ".$request['name'].' (#'.$request['unit'].') · Subject to confirmation');
    }
    return $data;
},28,2);

add_action('rest_api_init',static function(){
    register_rest_route('mad4b-pricing/v1','/unit-preference',[
        'methods'=>'GET','permission_callback'=>'__return_true',
        'callback'=>static function($r){
            $value=[];
            foreach(['tour','rate','property','unit'] as $key)$value[$key]=absint($r->get_param($key));
            $value['stage']=sanitize_key($r->get_param('stage')??'');
            foreach(['tour','rate','property'] as $key)if(get_post_status($value[$key])!=='publish'||get_post_field('post_password',$value[$key]))return new \WP_REST_Response([],404);
            $request=review_unit([ROOM_FIELD=>wp_json_encode($value)]);
            return new \WP_REST_Response($request?:[],$request?200:404,['Cache-Control'=>'no-store']);
        }
    ]);
});
