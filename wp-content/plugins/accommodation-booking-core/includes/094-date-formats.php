<?php
if(!defined('ABSPATH'))return;
/** Display-only localization: rate/storage ISO dates remain unchanged. */
function abk_display_date_settings(){
 $v=get_option('abk-date-formats',[]);
 if(!is_array($v))$v=[];
 return [
  'mode'=>in_array($v['display_mode']??'fixed',['browser','fixed'],true)?($v['display_mode']??'fixed'):'fixed',
  'calendar'=>in_array($v['display_calendar']??'auto',['auto','gregory','islamic','persian','buddhist'],true)?($v['display_calendar']??'auto'):'auto',
  'format'=>in_array($v['display_date_format']??'Y-m-d',['Y-m-d','d/m/Y','m/d/Y','d.m.Y'],true)?($v['display_date_format']??'Y-m-d'):'Y-m-d'
 ];
}
function abk_wpml_display_locale(){
 $language=apply_filters('wpml_current_language',null);
 if(!is_string($language)||!preg_match('/^[a-zA-Z]{2,3}(?:[-_][a-zA-Z0-9]{2,8})*$/',$language))$language=determine_locale();
 return str_replace('_','-',$language);
}
function abk_render_display_date($iso){
 $iso=(string)$iso;
 $date=DateTimeImmutable::createFromFormat('!Y-m-d',$iso);
 if(!$date||$date->format('Y-m-d')!==$iso)return '';
 $config=abk_display_date_settings();
 return '<time class="abk-localized-date" datetime="'.esc_attr($iso).'">'.esc_html($date->format($config['format'])).'</time>';
}
add_action('wp_enqueue_scripts',static function(){
 wp_enqueue_script('abk-localized-dates',plugins_url('assets/localized-dates.js',dirname(__FILE__)),[],ABK_CORE_VERSION,true);
 wp_add_inline_script('abk-localized-dates','window.abkDateDisplay='.wp_json_encode(array_merge(abk_display_date_settings(),['siteLocale'=>abk_wpml_display_locale()])).';','before');
});

/** Semantic JetEngine meta date adapter. Explicit field keys only, no guessing. */
add_shortcode('abk_date_meta', static function($atts){
 $a=shortcode_atts(['key'=>'','post_id'=>'0','prefix'=>'','suffix'=>''],$atts,'abk_date_meta');
 $key=(string)$a['key'];
 if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,100}$/',$key))return '';
 $post=absint($a['post_id'])?:get_the_ID();
 if(!$post)return '';
 $raw=get_post_meta($post,$key,true);
 if(!is_scalar($raw))return '';
 $render=abk_render_display_date((string)$raw);
 if(!$render)return '';
 return '<span class="abk-date-meta">'.esc_html((string)$a['prefix']).$render.esc_html((string)$a['suffix']).'</span>';
});
