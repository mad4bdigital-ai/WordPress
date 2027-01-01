<?php
namespace MAD4B\CruisePreferences;
defined('ABSPATH') || exit;
require_once __DIR__.'/stay-preview-ability.php';

const STAGES='mad4b_stage_preferences';
const FIELD='mad4b_stay_request';
function stage_modes($type){
    return ($type===RATE?['inherit'=>'Use tour setting']:[])+['off'=>'Off','manual'=>'Traveler chooses','lowest'=>'Lowest estimated price','priority'=>'Property menu order','stars'=>'Highest verified star class'];
}
function stage_mode($id){
    $choices=stage_modes(get_post_type($id));
    $v=get_post_meta($id,STAGES,true);
    return isset($choices[$v])?$v:array_key_first($choices);
}
add_action('init',static function(){
    foreach([TOUR,RATE] as $type)register_post_meta($type,STAGES,[
        'type'=>'string','single'=>true,'show_in_rest'=>['schema'=>['type'=>'string','enum'=>array_keys(stage_modes($type))]],
        'sanitize_callback'=>static fn($v)=>is_string($v)&&isset(stage_modes($type)[$v])?$v:array_key_first(stage_modes($type)),
        'auth_callback'=>static fn($ok,$k,$id)=>current_user_can('edit_post',$id)
    ]);
},99);
add_action('add_meta_boxes',static function(){
    add_meta_box('mad4b-stage-preferences','Itinerary accommodation requests',static function($post){
        wp_nonce_field(STAGES,'mad4b_stages_nonce');
        echo '<select name="'.STAGES.'" aria-label="Accommodation suggestions">';
        foreach(stage_modes($post->post_type) as $k=>$label)echo '<option value="'.esc_attr($k).'" '.selected(stage_mode($post->ID),$k,false).'>'.esc_html($label).'</option>';
        echo '</select><p>Uses overnight stages and package level. Single cruise trips use the cruise settings. Requests never authorize checkout.</p>';
    },[TOUR,RATE],'side');
});
add_action('save_post',static function($id,$post){
    if(!in_array($post->post_type,[TOUR,RATE],true)||wp_is_post_revision($id)||wp_is_post_autosave($id)||!current_user_can('edit_post',$id))return;
    $v=$_POST[STAGES]??null;
    if(is_string($v)&&isset(stage_modes($post->post_type)[$v])&&wp_verify_nonce($_POST['mad4b_stages_nonce']??'',STAGES))update_post_meta($id,STAGES,$v);
},20,2);

function estimate($id,$kind,$currency){
    $m=static fn($k)=>get_post_meta($id,'property_'.$k,true);
    if($m('cost_approval_status')!=='approved'||$m('cost_basis')!=='per_person'||!is_callable(['MAD4B_Package_Ops_Control_V1','resolve_property_and_unit_markup']))return [];
    $from=$m('cost_currency');
    $fx=$currency===$from?1:(function_exists('pricing_public_fx_rate')&&$from?(float)pricing_public_fx_rate($from,$currency):0);
    $factor=\MAD4B_Package_Ops_Control_V1::resolve_property_and_unit_markup($id,$kind==='hotel'?'room':'cabin',0,1.2)['factor']??0;
    $prices=[];
    foreach(['single','double','triple'] as $occ){
        $cost=$m($occ.'_cost');
        if(is_numeric($cost)&&$cost>0&&$fx>0&&$factor>0)$prices[$occ]=round($cost*$fx*$factor,4);
    }
    return $prices;
}
function stage_catalog($rate,$currency){
    $tour=(int)get_post_meta($rate,'related_tour_id',true);
    if(get_post_type($rate)!==RATE||!ready($rate)||get_post_type($tour)!==TOUR||get_post_status($tour)!=='publish'||get_post_field('post_password',$tour)||get_post_field('post_password',$rate))return [];
    $policy=stage_mode($rate);
    if($policy==='inherit')$policy=stage_mode($tour);
    if($policy==='off'||dynamic_source($tour)||!function_exists('service_channel_allowed')||!service_channel_allowed('properties','tour_component'))return [];
    foreach([$rate,$tour] as $id)if(get_post_meta($id,'has_properties',true)!=='1')return [];
    $tier=(int)get_post_meta($rate,'related_package_term_id',true);
    $levels=wp_get_object_terms($tour,'package_levels',['fields'=>'ids']);
    if(!$tier||is_wp_error($levels)||!in_array($tier,$levels))return [];
    $projection=get_post_meta($tour,'_mad4b_itinerary_overnight_projection_v1',true);
    $source=get_post_meta($tour,'_mad4b_package_accommodation_source_plan_v1',true);
    $lookup=array_column($source['stages']??[],null,'stage_key');
    $destinations=wp_get_object_terms($tour,'destinations',['fields'=>'ids']);
    if(is_wp_error($destinations)||!$destinations)return [];
    $scope=array_values(array_filter($destinations,static fn($id)=>in_array(get_term_meta($id,'destination_type',true),['state_governorate','city','zone_area'],true)));
    $stages=[];$cache=[];$end=0;
    foreach($projection['stages']??[] as $s){
        $key=$s['stage_key'];$kind=$s['lodging_kind'];$offset=(int)$s['day_offset'];$n=(int)$s['nights'];
        if($offset<$end||$n<1||isset($stages[$key])||!in_array($kind,['hotel','cruise'],true))return [];
        $end=$offset+$n;
        $ref=$lookup[$key]??[];
        if($ref&&($ref['lodging_kind']!==$kind||$ref['destination_key']!==$s['destination_key']||(int)$ref['nights']!==$n||(int)$ref['day_offset']!==$offset))return [];
        $dest=get_term_by('slug',$s['destination_key'],'destinations');
        $did=(int)($ref['destination_term_id']??($dest->term_id??0));
        $where=$kind==='hotel'?array_intersect([$did],$scope):$scope;
        $types=$kind==='hotel'?['hotel']:scope_types($tour);
        if($kind==='cruise'&&!$types&&!get_post_meta($tour,TYPES,true)&&$s['destination_key']==='nile_cruise')$types=['nile-cruise'];
        $hash=md5(wp_json_encode([$where,$types]));
        if(!isset($cache[$hash])){
            $items=[];
            if($where&&$types)foreach(get_posts(['post_type'=>'properties','post_status'=>'publish','has_password'=>false,'numberposts'=>-1,
                'suppress_filters'=>false,'orderby'=>['menu_order'=>'ASC','title'=>'ASC','ID'=>'ASC'],
                'meta_key'=>'prop_use_in_tour_rate_generation','meta_value'=>'1','tax_query'=>[
                    ['taxonomy'=>'destinations','terms'=>array_values($where),'include_children'=>true],
                    ['taxonomy'=>'property-types','field'=>'slug','terms'=>$types,'include_children'=>true],
                    ['taxonomy'=>'package_levels','terms'=>[$tier],'include_children'=>false]
                ]]) as $p){
                $id=$p->ID;
                if(get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!==''||get_post_meta($id,'_mad4b_booking_guard',true)||in_array(get_post_meta($id,'stop_sale',true),['1','true','yes','on'],true))continue;
                $rating=get_post_meta($id,'_mad4b_web_rating_source_v1',true);
                if(is_string($rating))$rating=json_decode($rating,true);
                $items[]=['id'=>$id,'name'=>wp_strip_all_tags($p->post_title),'prices'=>estimate($id,$kind,$currency),'stars'=>(int)($rating['stars']??0)];
            }
            $cache[$hash]=$items;
        }
        $stages[$key]=['kind'=>$kind,'label'=>$kind==='hotel'?($where?get_term_field('name',$did,'destinations'):'Hotel'):'Nile cruise','offset'=>$offset,'nights'=>$n,'items'=>$cache[$hash]];
    }
    if(!$stages)return [];
    return compact('tour','rate','policy','currency','stages')+['checkout_authorized'=>false];
}
function diagnose($rate){
    $p=plan($rate);
    $cat=stage_catalog($rate,'USD');
    $out=['rate_id'=>$rate,'checkout_authorized'=>false,'availability'=>'requires_supplier_confirmation','stages'=>[]];
    if($p)$out['stages']['cruise']=['eligible'=>$p['ids'],'policy'=>$p['policy']];
    foreach($cat['stages']??[] as $key=>$s)$out['stages'][$key]=['eligible'=>array_column($s['items'],'id'),'policy'=>$cat['policy'],'missing_prices'=>array_column(array_filter($s['items'],static fn($v)=>!$v['prices']),'id')];
    if(!$out['stages'])$out['reason']=ready($rate)?'disabled_or_inconsistent_plan':'rate_unavailable';
    return apply_filters('mad4b_stay_preview_diagnostics',$out,$rate);
}
add_action('rest_api_init',static function(){
    register_rest_route('mad4b-pricing/v1','/stay-preferences/(?P<rate>[0-9]+)',[
        'methods'=>'GET','permission_callback'=>'__return_true',
        'args'=>['currency'=>['default'=>'USD','enum'=>['USD','EUR','GBP','EGP']]],
        'callback'=>static function($r){
            $cat=stage_catalog((int)$r['rate'],$r['currency']);
            return new \WP_REST_Response($cat,$cat?200:404,['Cache-Control'=>'no-store']);
        }
    ]);
});
add_action('wp_enqueue_scripts',static function(){
    if(!is_singular(TOUR)||dynamic_source(get_queried_object_id()))return;
    $tour=get_queried_object_id();
    if(stage_mode($tour)==='off'&&!get_posts(['post_type'=>RATE,'fields'=>'ids','numberposts'=>1,'meta_query'=>[['key'=>'related_tour_id','value'=>$tour],['key'=>STAGES,'value'=>['manual','stars','priority','lowest'],'compare'=>'IN']]]))return;
    wp_enqueue_script('mad4b-stay-planner',plugins_url('stay-planner.js',__FILE__),[],filemtime(__DIR__.'/stay-planner.js'),true);
    wp_localize_script('mad4b-stay-planner','Mad4bStayPlanner',['tour'=>$tour,'url'=>rest_url('mad4b-pricing/v1/stay-preferences/')]);
},31);


function arrival($data,$rate){
    $raw=trim((string)($data['datetime']??''));
    if($raw==='')return '';
    if(!preg_match('/^(?:\d{4}-\d{2}-\d{2}|\d{1,2}-[a-zA-Z]{3}-(?:\d{2}|\d{4}))$/D',$raw))return false;
    $d=date_parse($raw);
    if($d['error_count']||$d['warning_count'])return false;
    $ts=strtotime($raw.' UTC');
    $start=(int)get_post_meta($rate,'tour_rate_start_date',true);
    $end=(int)get_post_meta($rate,'tour_rate_end_date',true);
    if(!$ts||$ts<strtotime(gmdate('Y-m-d').' UTC')||($start&&$ts<$start)||($end&&$ts>$end))return false;
    return gmdate('Y-m-d',$ts);
}
function stay_dates($date,$offset,$nights){
    if(!$date)return [];
    $ts=strtotime($date.' UTC')+$offset*DAY_IN_SECONDS;
    return ['checkin'=>gmdate('Y-m-d',$ts),'checkout'=>gmdate('Y-m-d',$ts+$nights*DAY_IN_SECONDS)];
}

function room_counts($data){
    $mix=json_decode((string)($data['mad4b_room_mix_json']??''),true);
    $a=(int)($data['no_of_adults']??0);$c=(int)($data['no_of_couples']??0);
    if($a<1||$c<0||2*$c>$a||($mix['adults']??null)!==$a||($mix['couples']??null)!==$c)return [];
    $counts=[];$capacity=0;
    foreach(['single'=>1,'double'=>2,'triple'=>3] as $occ=>$beds){
        $q=$mix[$occ.'_rooms']??null;
        if(!is_int($q)||$q<0||$q>$a)return [];
        $counts[$occ]=$q;$capacity+=$beds*$q;
    }
    if($capacity!==$a||$counts['double']+$counts['triple']<$c)return [];
    return $counts;
}
function validate_rooms($data){
    $raw=$data[FIELD]??'';
    if($raw==='')return [];
    $v=is_string($raw)?json_decode($raw,true):null;
    if(!is_array($v)||!is_int($v['rate']??null)||empty($v['rooms'])||!is_array($v['rooms'])||!in_array($v['currency']??null,['USD','EUR','EGP','GBP'],true))return false;
    $rate=$v['rate'];$tour=$v['tour']??0;
    $intent=json_decode((string)($data['shared_tour_selection_v2']??''),true);
    foreach([$intent['rate_id']??0,$data['tour_rate_id']??0,$data['mad4b_route_rate_id']??0] as $r)if($r&&(int)$r!==$rate)return false;
    $embed=(int)($data['__fluent_form_embded_post_id']??0);
    if(($embed&&get_post_type($embed)===TOUR&&$embed!==$tour)||(!empty($intent['tour_id'])&&(int)$intent['tour_id']!==$tour)||!empty($intent['stay_stages'])||!empty($data['mad4b_vessel_request']))return false;
    $date=arrival($data,$rate);
    if($date===false)return false;
    $counts=room_counts($data);
    if(!$counts)return false;
    $cat=stage_catalog($rate,$v['currency']);
    if(!$cat||$cat['tour']!==$tour)return false;
    $out=[];$total=0;$complete=true;
    foreach($v['rooms'] as $key=>$groups){
        $s=$cat['stages'][$key]??null;
        if(!$s||!is_array($groups))return false;
        $options=array_column($s['items'],null,'id');
        foreach($groups as $occ=>$ids){
            if(!isset($counts[$occ])||!is_array($ids)||!array_is_list($ids)||count($ids)!==$counts[$occ])return false;
            foreach($ids as $i=>$pid){
                if($pid===0)continue;
                if(!is_int($pid)||!isset($options[$pid]))return false;
                $item=$options[$pid];$price=$item['prices'][$occ]??null;
                $amount=$price?round($price*['single'=>1,'double'=>2,'triple'=>3][$occ]*$s['nights'],2):null;
                if($amount===null)$complete=false;else $total+=$amount;
                $out[]=stay_dates($date,$s['offset'],$s['nights'])+['stage'=>$key,'nights'=>$s['nights'],'occupancy'=>$occ,'room'=>$i+1,'property_id'=>$pid,'name'=>$item['name'],'estimate'=>$amount];
            }
        }
    }
    if(!$out)return false;
    $complete=$complete&&count($out)===count($cat['stages'])*array_sum($counts);
    return ['tour'=>$tour,'rate'=>$rate,'rooms'=>$out,'arrival'=>$date,'adult_stay_estimate'=>$complete?round($total,2):null,'currency'=>$cat['currency'],'checkout_authorized'=>false,'availability'=>'pending_confirmation','children'=>(int)($data['no_of_children']??0),'infants'=>(int)($data['no_of_infants']??0)];
}
add_filter('fluentform/white_listed_fields',static function($keys,$id){
    if((int)$id===6)$keys[]=FIELD;
    return $keys;
},11,2);
add_filter('fluentform/validation_errors',static function($errors,$data,$form){
    if((int)$form->id===6&&validate_rooms($data)===false)$errors['no_of_adults'][]='Please review the accommodation and room allocation.';
    return $errors;
},29,3);
add_filter('fluentform/insert_response_data',static function($data,$id){
    if((int)$id!==6)return $data;
    $request=validate_rooms($data);
    unset($data[FIELD]);
    if($request){
        $data[FIELD]=wp_json_encode($request);
        $lines=['Stay preferences · subject to confirmation'];
        foreach($request['rooms'] as $r)$lines[]=$r['stage'].' · '.$r['occupancy'].' #'.$r['room'].' · '.$r['name'];
        $data['description']=trim(($data['description']??'')."\n".implode("\n",$lines));
    }
    return $data;
},29,2);

// Carry forward only the saved inquiry linked to the order. Never modify totals.
add_action('woocommerce_before_order_object_save',static function($order){
    if(!($order instanceof \WC_Order)||$order->get_meta('_mad4b_stay_request_v1'))return;
    $parent=(int)$order->get_meta('_mad4b_tour_order_id');
    if(!$parent)return;
    $entry=(int)get_post_meta($parent,'_mad4b_ff_entry_id',true);
    if(!$entry||!defined('FLUENTFORM'))return;
    global $wpdb;
    $data=json_decode((string)$wpdb->get_var($wpdb->prepare("SELECT response FROM {$wpdb->prefix}fluentform_submissions WHERE id=%d AND form_id=%d",$entry,(int)apply_filters('mad4b_stay_inquiry_form_id',6))),true);
    foreach([FIELD,'mad4b_vessel_request'] as $field){
        $v=json_decode((string)($data[$field]??''),true);
        if(!empty($v['tour'])&&!empty($v['rate'])&&(int)get_post_meta((int)$v['rate'],'related_tour_id',true)===(int)$v['tour']&&(!empty($v['rooms'])||!empty($v['vessels']))){
            $order->update_meta_data('_mad4b_stay_request_v1',['entry_id'=>$entry,'checkout_authorized'=>false,'request'=>$v]);
            break;
        }
    }
});
