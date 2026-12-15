<?php
/** Exact native LiteSpeed Guest Vary response compatibility, not a cache policy. */
defined('ABSPATH')||exit;
final class MAD4B_LSC_Guest_Error_Handling_V1 {
 public static function boot():void {
  // LiteSpeed GUI inserts its original inline script at priority 8.
  add_filter('litespeed_buffer_finalize',[__CLASS__,'transform'],9,1);
 }
 public static function transform($html){
  if(!is_string($html)||!defined('LSCWP_V')||!defined('LSWCP_PLUGIN_URL'))return $html;
  $path=wp_parse_url(LSWCP_PLUGIN_URL.'guest.vary.php',PHP_URL_PATH);
  if(!is_string($path)||!preg_match('~^/(?:[A-Za-z0-9_-]+/)*guest\.vary\.php$~D',$path))return $html;
  // Exact reviewed script, including its native no-optimize wrapper. An
  // updated provider or ambiguous markup is left entirely untouched.
  $original=<<<'JS'
var litespeed_vary=document.cookie.replace(/(?:(?:^|.*;\s*)_lscache_vary\s*\=\s*([^;]*).*$)|^.*$/,"$1");litespeed_vary||(sessionStorage.getItem("litespeed_reloaded")?console.log("LiteSpeed: skipping guest vary reload (already reloaded this session)"):fetch("litespeed_url",{method:"POST",cache:"no-cache",redirect:"follow"}).then(e=>e.json()).then(e=>{console.log(e),e.hasOwnProperty("reload")&&"yes"==e.reload&&(sessionStorage.setItem("litespeed_docref",document.referrer),sessionStorage.setItem("litespeed_reloaded","1"),window.location.reload(!0))}));
JS;
  $fixed=substr($original,0,-4).'}).catch(()=>{console.warn("LiteSpeed: guest vary negotiation failed") }));';
  $old='<script data-no-optimize="1">'.str_replace('litespeed_url',$path,$original).'</script>';
  if(substr_count($html,$old)!==1)return $html;
  $new='<script data-no-optimize="1">'.str_replace('litespeed_url',$path,$fixed).'</script>';
  return str_replace($old,$new,$html);
 }
}
MAD4B_LSC_Guest_Error_Handling_V1::boot();
