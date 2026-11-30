<?php
if (!defined('ABSPATH')) exit;
/** Canonical taxonomy term calendar: yearly recurring dates, no guessed boundaries. */
final class Travel_Season_Calendar {
 private const FIELDS=['season_start_month','season_start_day','season_end_month','season_end_day','season_cross_year','season_priority','season_enabled'];
 public static function canonical_term($term_id) {
  $term=get_term(absint($term_id),'season');if(!$term||is_wp_error($term))return new WP_Error('etg_season_missing','Unknown season');
  $id=apply_filters('wpml_object_id',$term->term_id,'season',false,apply_filters('wpml_default_language','en'));
  return $id?absint($id):$term->term_id;
 }
 public static function get_config($term_id) {
  $canonical=self::canonical_term($term_id);if(is_wp_error($canonical))return $canonical;
  $data=['canonical_term_id'=>$canonical];foreach(self::FIELDS as $key)$data[$key]=get_term_meta($canonical,$key,true);
  return $data;
 }
 public static function validate($cfg) {
  if(!is_array($cfg))return new WP_Error('etg_season_invalid','Expected config');
  foreach(['season_start_month','season_start_day','season_end_month','season_end_day'] as $key)if(!isset($cfg[$key])||!ctype_digit((string)$cfg[$key]))return new WP_Error('etg_season_unconfigured','Calendar boundaries not configured');
  $sm=(int)$cfg['season_start_month'];$sd=(int)$cfg['season_start_day'];$em=(int)$cfg['season_end_month'];$ed=(int)$cfg['season_end_day'];
  if(!checkdate($sm,$sd,2028)||!checkdate($em,$ed,2028))return new WP_Error('etg_season_bad_date','Invalid month/day');
  $cross=($em*100+$ed)<($sm*100+$sd);
  if($cross!==in_array((string)($cfg['season_cross_year']??''),['1','true','on'],true))return new WP_Error('etg_season_cross_year_mismatch','Cross-year flag differs from boundaries');
  return true;
 }
 public static function contains($term_id,$date) {
  $cfg=self::get_config($term_id);if(is_wp_error($cfg))return $cfg;
  $v=self::validate($cfg);if(is_wp_error($v))return $v;
  if(!in_array((string)$cfg['season_enabled'],['1','true','on'],true))return false;
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$d||$d->format('Y-m-d')!==$date)return new WP_Error('etg_season_date_invalid','Invalid target date');
  $n=(int)$d->format('md');$s=(int)$cfg['season_start_month']*100+(int)$cfg['season_start_day'];$e=(int)$cfg['season_end_month']*100+(int)$cfg['season_end_day'];
  return $s<=$e?($n>=$s&&$n<=$e):($n>=$s||$n<=$e);
 }
}

if (!class_exists('ETG_Season_Calendar',false)) { class_alias(Travel_Season_Calendar::class,'ETG_Season_Calendar'); }
