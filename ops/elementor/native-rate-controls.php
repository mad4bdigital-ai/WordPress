<?php
defined('ABSPATH') || exit;
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type()!=='staging') throw new Exception('Staging CLI only');
global $wpdb;
$ids=$wpdb->get_col("SELECT p.ID FROM $wpdb->posts p JOIN $wpdb->postmeta m ON p.ID=m.post_id WHERE p.post_status='publish' AND p.post_type='elementor_library' AND m.meta_key='_elementor_data' AND m.meta_value like '%tour_rates_accordion%' AND m.meta_value like '%jet-smart-filters-date-range%'");
foreach($ids as $id){
 $old=get_post_meta($id,'_elementor_data',true);
 $tree=json_decode($old,false,512,JSON_THROW_ON_ERROR);
 $hits=0;
 $lang=apply_filters('wpml_post_language_details',null,(int)$id)['language_code']??'en';
 $walk=function($nodes)use(&$walk,&$hits,$lang,$old){
  foreach($nodes as $node){
   $children=$node->elements??[];
   $walk($children);
   if(($node->elType??'')!=='container'||count($children)<2)continue;
   $widgets=array_column($children,'widgetType');
   if(count($widgets)!==count($children)||array_pop($widgets)!=='jet-smart-filters-date-range'
       ||array_unique($widgets)!==['jet-smart-filters-select'])continue;
   $selectCount=count($widgets);
   $providers=array_unique(array_map(fn($e)=>$e->settings->query_id??'',$children));
   if(count($providers)!==1||!in_array(reset($providers),['tour_rates','tour_rates_accordion'],true))continue;
   $s=$node->settings;
   $s->css_classes=trim(($s->css_classes??'').' mad4b-native-rates');
   $s->flex_direction='row';$s->flex_direction_mobile='row';$s->flex_wrap='wrap';$s->flex_wrap_mobile='wrap';
   $s->flex_justify_content='flex-start';$s->flex_align_items='center';
   $s->flex_gap=(object)['column'=>'10','row'=>'8','unit'=>'px','size'=>10,'isLinked'=>false];
   $date=array_pop($children);
   $date->settings->_css_classes=trim(($date->settings->_css_classes??'').' mad4b-native-date');
   array_unshift($children,$date);
   foreach($children as $i=>$child){
    $x=$child->settings;
    $x->_element_width='initial';$x->_element_custom_width=(object)['unit'=>'%','size'=>$i?floor(54/$selectCount):27,'sizes'=>[]];
    $x->_flex_size='grow';$x->_element_width_mobile='initial';
    $x->_element_custom_width_mobile=(object)['unit'=>'%','size'=>$i&&$selectCount>1?44:100,'sizes'=>[]];
    if($i)$x->select_width=(object)['unit'=>'%','size'=>100,'sizes'=>[]];
   }
   $make=static function($widget,$settings)use($node,$old){
    $key=substr(md5($node->id.'native-rates-'.$widget),0,7);
    if(str_contains($old,$key))throw new Exception('element ID collision');
    return (object)['id'=>$key,'elType'=>'widget','widgetType'=>$widget,'settings'=>(object)$settings,'elements'=>[],'isInner'=>false];
   };
   $children[]=$make('button',['_css_classes'=>'mad4b-native-apply','text'=>['ar'=>'تطبيق','de'=>'Anwenden','es'=>'Aplicar','fr'=>'Appliquer','it'=>'Applica'][$lang]??'Apply','link'=>['url'=>'#prices'],'_element_width'=>'auto','_element_width_mobile'=>'inherit','align_mobile'=>'justify','size'=>'sm']);
   $children[]=$make('heading',['_css_classes'=>'mad4b-native-help','header_size'=>'p','title'=>['ar'=>'اختر تاريخ السفر لعرض فترات الأسعار المناسبة','de'=>'Reisedaten wählen, um Tarifzeiträume zu filtern','es'=>'Selecciona fechas para filtrar los períodos de tarifa','fr'=>'Choisissez des dates pour filtrer les tarifs','it'=>'Scegli le date per filtrare i periodi tariffari'][$lang]??'Select travel dates to narrow the available rate periods','_element_width'=>'inherit','typography_typography'=>'custom','typography_font_size'=>['unit'=>'px','size'=>12,'sizes'=>[]]]);
   $node->elements=$children;$hits++;
  }
 };
 $walk($tree);
 if($hits===1 && md5($tree[0]->settings->custom_css??'')==='fa7e7462c5d524aa7e9cacd7d39ed3ed')unset($tree[0]->settings->custom_css);
 if($hits!==1)continue;
 WP_CLI::line("candidate $id $lang");
 if(!in_array('apply',$args??[],true))continue;
 $new=wp_json_encode($tree,JSON_THROW_ON_ERROR);
 $backup='_mad4b_before_native_rates_'.hash('sha256',$old);
 if(!add_post_meta($id,$backup,wp_slash($old),true)&&get_post_meta($id,$backup,true)!==$old)throw new Exception('backup');
 if(!update_post_meta($id,'_elementor_data',wp_slash($new),$old)||get_post_meta($id,'_elementor_data',true)!==$new)throw new Exception('write or readback');
 delete_post_meta($id,'_elementor_element_cache');
 clean_post_cache($id);
 \Elementor\Core\Files\CSS\Post::create($id)->update();
 WP_CLI::line("verified $id");
}
