<?php
// Run through wp eval-file on Central staging with the matching published fixture rates.
defined('WP_CLI') && WP_CLI || exit;
use function MAD4B\CruisePreferences\validate_rooms;
use function MAD4B\CruisePreferences\stage_catalog;
$check=static function($v,$label){echo ($v?'PASS ':'FAIL ').$label."\n";if(!$v)exit(1);};
add_filter('get_post_metadata',$mock=static fn($v,$id,$key)=>$key==='mad4b_stage_preferences'&&in_array($id,[60627,60437])?['lowest']:$v,10,3);
foreach([61150=>3,61140=>3,61110=>4] as $rate=>$n){
 $cat=stage_catalog($rate,'EGP');$check(count($cat['stages'])===$n,"stages $rate");
 $v=['tour'=>$cat['tour'],'rate'=>$rate,'currency'=>'EGP'];
 foreach($cat['stages'] as $k=>$s){
  $check(count($s['items'])>0,$k.' '.count($s['items']));
  $v['rooms'][$k]['double']=[$s['items'][0]['id'],end($s['items'])['id']];
 }
 $d=['no_of_adults'=>'4','no_of_couples'=>'1','mad4b_room_mix_json'=>json_encode(['adults'=>4,'couples'=>1,'double_rooms'=>2,'single_rooms'=>0,'triple_rooms'=>0]),'mad4b_stay_request'=>json_encode($v),'tour_rate_id'=>$rate];
 $res=validate_rooms($d);$check(count($res['rooms'])===2*$n&&!$res['checkout_authorized'],'inquiry rooms');
 $d['datetime']='2025-01-12';$check(validate_rooms($d)===false,'outside season');unset($d['datetime']);
 $d['no_of_adults']=2;$check(validate_rooms($d)===false,'stale room mix');
 $d['no_of_adults']=4;$v['rooms'][$k]['double'][0]=99999999;$d['mad4b_stay_request']=json_encode($v);$check(validate_rooms($d)===false,'foreign property');
}
remove_filter('get_post_metadata',$mock,10);
$check(wp_has_ability('mad4b/stay-eligibility-preview'),'preview registered');
