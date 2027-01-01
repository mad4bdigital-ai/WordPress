<?php
namespace MAD4B\CruisePreferences;
defined('ABSPATH') || exit;

const KEY = 'mad4b_cruise_selection_mode';
const SOURCE = 'mad4b_cruise_property_source';
const SOURCES = ['linked'=>'Existing rate settings','tree'=>'Dynamic by destination, eligibility and level'];

const TYPES='mad4b_cruise_property_types';
function vessel_types(){
    static $list;
    if(isset($list))return $list;
    $root=get_term_by('slug','cruise','property-types');
    if(!$root)return [];
    $terms=get_terms(['taxonomy'=>'property-types','child_of'=>$root->term_id,'hide_empty'=>false]);
    return $list=is_wp_error($terms)?[]:wp_list_pluck($terms,'name','slug');
}

const MAP='mad4b_cruise_property_type_ids';
function type_ids(){
    $root=get_term_by('slug','cruise','property-types');
    if(!$root)return [];
    $terms=get_terms(['taxonomy'=>'property-types','child_of'=>$root->term_id,'hide_empty'=>false]);
    return is_wp_error($terms)?[]:wp_list_pluck($terms,'name','term_id');
}
add_action('init',static function(){
    register_term_meta('tour-types',MAP,['type'=>'array','single'=>true,
        'show_in_rest'=>['schema'=>['type'=>'array','items'=>['type'=>'integer']]],
        'sanitize_callback'=>static fn($v)=>array_values(array_unique(array_filter(array_map('absint',(array)$v)))),
        'auth_callback'=>static fn($ok,$key,$id)=>current_user_can('edit_term',$id)]);
},99);
add_action('tour-types_edit_form_fields',static function($term){
    echo '<tr class="form-field"><th>Eligible vessel types</th><td>';
    wp_nonce_field(MAP,'mad4b_map_nonce');
    $saved=(array)get_term_meta($term->term_id,MAP,true);
    foreach(type_ids() as $id=>$name)echo '<label style="display:block"><input name="'.MAP.'[]" type="checkbox" value="'.(int)$id.'" '.checked(in_array($id,$saved),true,false).'> '.esc_html($name).'</label>';
    echo '<p>Includes descendants. More specific tour types take priority. A tour can override these settings.</p></td></tr>';
});
add_action('edited_tour-types',static function($id){
    if(!isset($_POST['mad4b_map_nonce'])||!wp_verify_nonce($_POST['mad4b_map_nonce'],MAP)||!current_user_can('edit_term',$id))return;
    $ids=array_values(array_intersect(array_keys(type_ids()),array_map('absint',(array)($_POST[MAP]??[]))));
    if($ids)update_term_meta($id,MAP,$ids);else delete_term_meta($id,MAP);
});
function scope_types($tour){
    $choices=vessel_types();
    $custom=get_post_meta($tour,TYPES,true);
    if(is_array($custom)&&$custom)return array_values(array_intersect(array_keys($choices),$custom));
    $terms=get_the_terms($tour,'tour-types');
    if(!$terms||is_wp_error($terms))return [];
    $lang=apply_filters('wpml_default_language',null);
    $selected=[];$parents=[];
    foreach($terms as $t){
        $id=(int)apply_filters('wpml_object_id',$t->term_id,'tour-types',true,$lang);
        $anc=get_ancestors($id,'tour-types','taxonomy');
        $parents=array_merge($parents,$anc);
        $mapped=get_term_meta($t->term_id,MAP,true);
        if(!$mapped)$mapped=get_term_meta($id,MAP,true);
        if($mapped)$selected[$id]=(array)$mapped;
    }
    $ids=[];
    foreach(array_diff_key($selected,array_flip($parents)) as $links)foreach($links as $pid){
        $type=get_term((int)$pid,'property-types');
        if($type instanceof \WP_Term && isset($choices[$type->slug]))$ids[]=$type->slug;
    }
    return array_values(array_unique($ids));
}

const TOUR = 'tours-and-activities';
const RATE = 'tour-rates';

const POLICY='mad4b_cruise_default_policy';
function policies($type){
    return ($type===RATE?['inherit'=>'Use tour setting']:[])+['manual'=>'Let the traveler choose','lowest'=>'Lowest cabin price for selected occupancy','priority'=>'Property menu order','stars'=>'Highest verified star class'];
}
function policy($id){
    $choices=policies(get_post_type($id));
    $value=get_post_meta($id,POLICY,true);
    return isset($choices[$value])?$value:array_key_first($choices);
}
function resolved_policy($tour,$rate){
    $value=policy($rate);
    return $value==='inherit'?policy($tour):$value;
}


// Resolve the guest-facing label from the property, including taxonomy descendants.
function stay_kind($id){
    $terms=get_the_terms((int)$id,'property-types');
    if(!$terms||is_wp_error($terms))return 'stay';
    $kinds=[];
    foreach($terms as $term){
        $parents=get_ancestors($term->term_id,'property-types','taxonomy');
        $root=$parents?get_term(end($parents),'property-types'):$term;
        if(!$root instanceof \WP_Term)continue;
        $slug=$root->slug;
        if(has_filter('wpml_object_id')){
            $default=apply_filters('wpml_default_language',null);
            $origin=apply_filters('wpml_object_id',$root->term_id,'property-types',true,$default);
            if($origin && $origin!=$root->term_id){
                $original=get_term((int)$origin,'property-types');
                if($original instanceof \WP_Term)$slug=$original->slug;
            }
        }
        if(in_array($slug,['cruise','hotel'],true))$kinds[$slug]=1;
    }
    return count($kinds)===1?array_key_first($kinds):'stay';
}
function stay_group($ids){
    $types=array_unique(array_map(__NAMESPACE__.'\\stay_kind',array_values((array)$ids)));
    return count($types)===1?reset($types):'stay';
}
function stay_words($kind){
    $lang=substr((string)apply_filters('wpml_current_language',get_locale()),0,2);
    $copy=[
        'en'=>['cruise'=>['Choose this cruise ship','Cruise ship options','Cruise ship preferences'],'hotel'=>['Choose this hotel','Hotel options','Hotel preferences'],'stay'=>['Choose this accommodation','Accommodation options','Accommodation preferences'],'Selected · Remove','Lowest price selected · Remove','Subject to confirmation'],
        'ar'=>['cruise'=>['اختر هذه الباخرة','خيارات البواخر','البواخر المفضلة'],'hotel'=>['اختر هذا الفندق','خيارات الفنادق','الفنادق المفضلة'],'stay'=>['اختر مكان الإقامة هذا','خيارات الإقامة','تفضيلات الإقامة'],'تم الاختيار · إلغاء','تم اختيار الأقل سعرًا · إلغاء','يخضع للتأكيد'],
        'fr'=>['cruise'=>['Choisir ce bateau','Bateaux proposés','Bateaux préférés'],'hotel'=>['Choisir cet hôtel','Hôtels proposés','Hôtels préférés'],'stay'=>['Choisir cet hébergement','Hébergements proposés','Hébergements préférés'],'Sélectionné · Retirer','Tarif le plus bas · Retirer','Sous réserve de confirmation'],
        'es'=>['cruise'=>['Elegir este barco','Barcos disponibles','Barcos preferidos'],'hotel'=>['Elegir este hotel','Opciones de hotel','Hoteles preferidos'],'stay'=>['Elegir este alojamiento','Opciones de alojamiento','Alojamiento preferido'],'Seleccionado · Quitar','Precio más bajo · Quitar','Sujeto a confirmación'],
        'de'=>['cruise'=>['Dieses Schiff wählen','Schiffsauswahl','Bevorzugte Schiffe'],'hotel'=>['Dieses Hotel wählen','Hotelauswahl','Bevorzugte Hotels'],'stay'=>['Diese Unterkunft wählen','Unterkünfte','Bevorzugte Unterkünfte'],'Ausgewählt · Entfernen','Günstigster Preis · Entfernen','Vorbehaltlich Bestätigung'],
        'it'=>['cruise'=>['Scegli questa nave','Opzioni di crociera','Navi preferite'],'hotel'=>['Scegli questo hotel','Opzioni hotel','Hotel preferiti'],'stay'=>['Scegli questa struttura','Opzioni di soggiorno','Preferenze di soggiorno'],'Selezionato · Rimuovi','Prezzo più basso · Rimuovi','Da confermare']
    ];
    $row=$copy[$lang]??$copy['en'];
    return ['choose'=>$row[$kind][0],'group'=>$row[$kind][1],'summary'=>$row[$kind][2],'remove'=>$row[0],'lowest'=>$row[1],'confirm'=>$row[2]];
}
function stay_label($ids){return stay_words(stay_group($ids))['group'];}
function stay_copy($ids){
    $kinds=[];
    foreach($ids as $id)$kinds[$id]=stay_kind($id);
    return ['kinds'=>$kinds,'words'=>['stay'=>stay_words('stay'),'hotel'=>stay_words('hotel'),'cruise'=>stay_words('cruise')]];
}


function modes($type) {
    return ($type === RATE ? ['inherit'=>'Use tour setting'] : []) +
        ['display'=>'Display only', 'single'=>'One vessel', 'party'=>'Multiple vessels by cabin count'];
}
function setting($id) {
    $type = get_post_type($id);
    $value = get_post_meta($id, KEY, true);
    return isset(modes($type)[$value]) ? $value : ($type === RATE ? 'inherit' : 'display');
}
add_action('init', static function(){
    register_post_meta(TOUR,TYPES,['single'=>true,'type'=>'array','show_in_rest'=>['schema'=>['type'=>'array','items'=>['type'=>'string']]],
        'sanitize_callback'=>static fn($v)=>array_values(array_unique(array_filter(array_map('sanitize_key',(array)$v)))),
        'auth_callback'=>static fn($ok,$k,$id)=>current_user_can('edit_post',$id)]);
    register_post_meta(TOUR,SOURCE,['single'=>true,'type'=>'string','show_in_rest'=>['schema'=>['type'=>'string','enum'=>array_keys(SOURCES)]],
        'sanitize_callback'=>static fn($v)=>is_string($v)&&isset(SOURCES[$v])?$v:'linked',
        'auth_callback'=>static fn($ok,$k,$id)=>current_user_can('edit_post',$id)]);
    foreach ([TOUR,RATE] as $type) {
        register_post_meta($type,POLICY,[
            'type'=>'string','single'=>true,'show_in_rest'=>['schema'=>['type'=>'string','enum'=>array_keys(policies($type))]],
            'sanitize_callback'=>static fn($v)=>is_string($v)&&isset(policies($type)[$v])?$v:array_key_first(policies($type)),
            'auth_callback'=>static fn($ok,$k,$id)=>current_user_can('edit_post',$id)
        ]);
        register_post_meta($type, KEY, [
            'type'=>'string','single'=>true,'show_in_rest'=>['schema'=>['type'=>'string','enum'=>array_keys(modes($type))]],
            'sanitize_callback'=>static fn($v)=>is_string($v) && isset(modes($type)[$v]) ? $v : array_key_first(modes($type)),
            'auth_callback'=>static fn($ok,$k,$id)=>current_user_can('edit_post',$id)
        ]);
    }
},99);
add_action('add_meta_boxes',static function(){
    add_meta_box('mad4b-cruise-choice','Nile cruise preferences',static function($post){
        wp_nonce_field(KEY,'mad4b_cruise_nonce');
        if($post->post_type===TOUR){
            echo '<label for="'.SOURCE.'">Vessel source</label><br><select style="max-width:100%" id="'.SOURCE.'" name="'.SOURCE.'">';
            foreach(SOURCES as $value=>$label)echo '<option value="'.$value.'" '.selected(get_post_meta($post->ID,SOURCE,true),$value,false).'>'.esc_html($label).'</option>';
            echo '</select><p>Vessel types · leave unchecked to inherit tour classification and its children.</p>';
            $saved=(array)get_post_meta($post->ID,TYPES,true);
            foreach(vessel_types() as $slug=>$name)echo '<label style="display:block"><input type="checkbox" name="'.TYPES.'[]" value="'.esc_attr($slug).'" '.checked(in_array($slug,$saved,true),true,false).'> '.esc_html($name).'</label>';
        }
        echo '<label for="'.POLICY.'">Default cruise ship</label><br><select style="max-width:100%" name="'.POLICY.'" id="'.POLICY.'">';
        foreach(policies($post->post_type) as $value=>$label)
            echo '<option value="'.$value.'" '.selected(policy($post->ID),$value,false).'>'.esc_html($label).'</option>';
        echo '</select><p>Lowest price requires a priced option. Ties follow listing order. Travelers can change or remove the suggestion.</p>';
        echo '<label for="'.KEY.'">Vessel selection</label><br><select style="max-width:100%" name="'.KEY.'" id="'.KEY.'">';
        foreach(modes($post->post_type) as $value=>$label)
            echo '<option value="'.$value.'" '.selected(setting($post->ID),$value,false).'>'.esc_html($label).'</option>';
        echo '</select><p>Uses each rate’s eligible vessels. Requests are subject to confirmation. One preference per cabin in the current room mix.</p>';
    },[TOUR,RATE],'side');
});
function save_settings($id,$post){
    if(!in_array($post->post_type,[TOUR,RATE],true) || wp_is_post_revision($id) || wp_is_post_autosave($id)
       || !isset($_POST['mad4b_cruise_nonce'],$_POST[KEY]) || !wp_verify_nonce($_POST['mad4b_cruise_nonce'],KEY)
       || !current_user_can('edit_post',$id)) return;
    if($post->post_type===TOUR && isset($_POST[SOURCE]) && is_string($_POST[SOURCE]) && isset(SOURCES[$_POST[SOURCE]]))update_post_meta($id,SOURCE,$_POST[SOURCE]);
    if($post->post_type===TOUR && isset($_POST[SOURCE])){
        $chosen=array_values(array_intersect(array_keys(vessel_types()),(array)($_POST[TYPES]??[])));
        if($chosen)update_post_meta($id,TYPES,$chosen);else delete_post_meta($id,TYPES);
    }
    if(isset($_POST[POLICY]) && is_string($_POST[POLICY]) && isset(policies($post->post_type)[$_POST[POLICY]]))
        update_post_meta($id,POLICY,$_POST[POLICY]);
    $v=sanitize_key(wp_unslash($_POST[KEY]));
    if(isset(modes($post->post_type)[$v]))update_post_meta($id,KEY,$v);
}
foreach([TOUR,RATE] as $type)add_action('save_post_'.$type,__NAMESPACE__.'\\save_settings',15,2);

function dynamic_source($tour){
    return $tour>0 && get_post_meta($tour,SOURCE,true)==='tree'
        && get_post_meta($tour,'tour_mode',true)==='tour'
        && !has_term(['package','packages','tour-packages','egypt-tour-packages','egypt-packages'],'tour-types',$tour);
}
function candidates($tour,$rate,$linked){
    if(!dynamic_source($tour))return $linked;
    $multi=function_exists('BookingExperience\\tour_stay_has_multiple')?\BookingExperience\tour_stay_has_multiple($rate):get_post_meta($rate,'has_multiple_accommodation_stages',true)==='1';
    if($multi)return $linked;
    if(get_post_status($tour)!=='publish' || (int)get_post_meta($rate,'related_tour_id',true)!==$tour ||
       get_post_meta($tour,'has_properties',true)!=='1' || get_post_meta($rate,'has_properties',true)!=='1' ||
       !function_exists('service_channel_allowed') || !service_channel_allowed('properties','tour_component'))return [];
    $tier=(int)get_post_meta($rate,'related_package_term_id',true);
    return by_tier($tour,$tier);
}
function by_tier($tour,$tier){
    if(!dynamic_source($tour)||get_post_status($tour)!=='publish'||get_post_meta($tour,'has_properties',true)!=='1'
        || !function_exists('service_channel_allowed') || !service_channel_allowed('properties','tour_component'))return [];
    if(!$tier)return [];
    $levels=wp_get_object_terms($tour,'package_levels',['fields'=>'ids']);
    if(is_wp_error($levels)||!in_array((int)$tier,array_map('intval',$levels),true))return [];
    $terms=get_the_terms($tour,'destinations');
    if(!$terms||is_wp_error($terms))return [];
    $scope=[];
    foreach($terms as $term){
        $kind=get_term_meta($term->term_id,'destination_type',true);
        if(in_array($kind,['state_governorate','city','zone_area'],true))$scope[]=$term->term_id;
    }
    if(!$scope)return [];
    $specific=scope_types($tour);
    if(!$specific)return [];
    $tax=[
        ['taxonomy'=>'destinations','terms'=>$scope,'include_children'=>true],
        ['taxonomy'=>'property-types','field'=>'slug','terms'=>$specific,'include_children'=>true],
        ['taxonomy'=>'package_levels','terms'=>[$tier],'include_children'=>false]
    ];
    $query=['post_type'=>'properties','post_status'=>'publish','has_password'=>false,'numberposts'=>-1,
        'suppress_filters'=>false,'orderby'=>['menu_order'=>'ASC','title'=>'ASC','ID'=>'ASC'],'tax_query'=>$tax,
        'meta_query'=>[['key'=>'prop_use_in_tour_rate_generation','value'=>'1']]];
    $ids=[];
    foreach(get_posts($query) as $p){
        if(get_post_meta($p->ID,'_booking_experience_qa_pricing_fixture',true)!=='')continue;
        $ids[]=$p->ID;
    }
    return $ids;
}
function mode($tour,$rate){
    $v=setting($rate);
    return $v==='inherit'?setting($tour):$v;
}
function ready($rate){
    $m=static fn($key)=>get_post_meta($rate,$key,true);
    return get_post_status($rate)==='publish' && $m('avilabile_status')==='1'
        && !in_array($m('stop_sale'),['1','yes','true','on'],true) && !$m('_mad4b_booking_guard')
        && (!$m('tour_rate_end_date') || (int)$m('tour_rate_end_date')>=strtotime(gmdate('Y-m-d').' UTC'))
        && (!$m('has_allotment_inevntory') || (int)$m('inevntory_quantity')>(int)$m('sold_allotment'));
}
function plan($rate){
    if(!ready($rate)||!function_exists('BookingExperience\\tour_stay_rate_plan'))return [];
    $p=\BookingExperience\tour_stay_rate_plan($rate);
    if(is_wp_error($p)||($p['mode']??'')!=='simple_or'||($p['price_policy']??'')!=='inquiry')return [];
    $tour=(int)$p['tour_id'];
    $mode=mode($tour,$rate);
    if($mode==='display'||!dynamic_source($tour))return [];
    $rank=[];
    $policy=resolved_policy($tour,$rate);
    if(in_array($policy,['stars','priority'],true))foreach($p['properties'] as $id){
        $stars=get_post_meta($id,'_mad4b_web_rating_source_v1',true);
        if(is_string($stars))$stars=json_decode($stars,true);
        $rank[$id]=$policy==='stars'?(int)($stars['stars']??0):-(int)get_post_field('menu_order',$id);
    }
    return ['rank'=>$rank,'tour'=>$tour,'mode'=>$mode,'policy'=>resolved_policy($tour,$rate),'ids'=>array_map('intval',$p['properties'])];
}
add_action('elementor/frontend/widget/before_render',static function($widget){
    if($widget->get_name()!=='jet-listing-grid'||!str_contains((string)$widget->get_settings('_css_classes'),'booking-choice-list')||!function_exists('jet_engine'))return;
    $o=jet_engine()->listings->data->get_current_object();
    $r=$o instanceof \WP_Post?$o->ID:get_the_ID();
    if(get_post_type($r)!==RATE)return;
    $m=mode((int)get_post_meta($r,'related_tour_id',true),$r);
    if($m==='display')return;
    $p=plan($r);
    if($p)$widget->add_render_attribute('_wrapper','data-vessel-config',wp_json_encode(['rate'=>$r]+$p+stay_copy($p['ids'])));
},30);
add_action('wp_enqueue_scripts',static function(){
    if(!is_singular(TOUR)||!in_array(get_post_meta(get_queried_object_id(),SOURCE,true),['tree'],true))return;
    wp_enqueue_script('mad4b-vessel-preferences',plugins_url('vessel-preferences.js',__FILE__),[],filemtime(__DIR__.'/vessel-preferences.js'),true);
},30);

add_filter('fluentform/white_listed_fields',static function($keys,$id){
    if((int)$id===6)$keys[]='mad4b_vessel_request';
    return $keys;
},10,2);
function selection($data){
    $raw=$data['mad4b_vessel_request']??'';
    if($raw==='')return [];
    $v=is_string($raw)?json_decode($raw,true):null;
    if(!is_array($v)||!is_int($v['rate']??null)||!is_array($v['ids']??null)||!$v['ids'])return false;
    $rate=$v['rate'];
    $p=plan($rate);
    if(!$p||($v['tour']??0)!==$p['tour'])return false;
    $embedded=(int)($data['__fluent_form_embded_post_id']??0);
    if($embedded && get_post_type($embedded)===TOUR && $embedded!==$p['tour'])return false;
    $intent=json_decode((string)($data['shared_tour_selection_v2']??''),true);
    foreach([$data['tour_rate_id']??0,$data['mad4b_route_rate_id']??0,$intent['rate_id']??0] as $r)if($r && (int)$r!==$rate)return false;
    if(!empty($intent['tour_id'])&&(int)$intent['tour_id']!==$p['tour'])return false;
    foreach((array)($intent['stay_stages']??[]) as $stay){
        if(($stay['stage_key']??'')!=='simple'||!in_array((int)($stay['property_id']??0),$v['ids'],true))return false;
    }
    $a=(int)($data['no_of_adults']??0);
    $couples=(int)($data['no_of_couples']??0);
    if($a<1||$couples<0||2*$couples>$a)return false;
    $limit=1;
    if($p['mode']==='party' && count($v['ids'])>1){
        if(!room_counts($data))return false;
        $mix=json_decode((string)($data['mad4b_room_mix_json']??''),true);
        if(($mix['adults']??null)!==$a||($mix['couples']??null)!==$couples)return false;
        foreach(['single_rooms','double_rooms','triple_rooms'] as $k)if(!is_int($mix[$k]??null)||$mix[$k]<0||$mix[$k]>$a)return false;
        $s=$mix['single_rooms'];$d=$mix['double_rooms'];$t=$mix['triple_rooms'];
        $capacity=$s+2*$d+3*$t;
        if($d+$t<$couples || $s>1 || $capacity<$a || $capacity>$a+(!empty($mix['shared_solo'])?2:0))return false;
        $limit=min($a-$couples,$s+$d+$t);
    }
    if(count($v['ids'])>$limit)return false;
    $names=[];
    foreach($v['ids'] as $id){
        if(!is_int($id)||!in_array($id,$p['ids'],true)||isset($names[$id]))return false;
        $names[$id]=sanitize_text_field(get_the_title($id)).' (#'.$id.')';
    }
    $date=arrival($data,$rate);
    if($date===false)return false;
    $counts=room_counts($data);
    $allocation=[];
    if($counts){
        $i=0;
        foreach($counts as $occ=>$q)for($j=0;$j<$q;$j++){
            $allocation[]=['occupancy'=>$occ,'cabin'=>$j+1,'property_id'=>$v['ids'][$i++%count($names)]];
        }
    }
    return ['tour'=>$p['tour'],'rate'=>$rate,'vessels'=>$names,'allocation'=>$allocation,'arrival'=>$date,'availability'=>'pending_confirmation','checkout_authorized'=>false];
}
add_filter('fluentform/validation_errors',static function($errors,$data,$form){
    if((int)$form->id===6 && selection($data)===false)$errors['no_of_adults'][]='Please review the selected vessels, rate and cabin count.';
    return $errors;
},30,3);
add_filter('fluentform/insert_response_data',static function($data,$id){
    if((int)$id!==6)return $data;
    $value=selection($data);
    unset($data['mad4b_vessel_request']);
    if($value){
        $data['mad4b_vessel_request']=wp_json_encode($value);
        $data['description']=trim(($data['description']??'')."\n".stay_words(stay_group(array_keys($value["vessels"])))["summary"]." (subject to confirmation), rate #".$value['rate'].': '.implode(', ',$value['vessels']));
    }
    return $data;
},30,2);


require_once __DIR__.'/stay-planner.php';

require_once __DIR__.'/unit-preference.php';
