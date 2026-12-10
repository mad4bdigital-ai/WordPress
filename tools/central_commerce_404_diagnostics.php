<?php
/** Read-only WordPress CLI diagnostic for commerce route resolution. */
if (!defined('ABSPATH')) exit(2);
$ids = ['cart'=>(int)get_option('woocommerce_cart_page_id'),'checkout'=>(int)get_option('woocommerce_checkout_page_id')];
$out=['schema'=>'mad4b-commerce-404-diagnostics-v1','pages'=>[],'request_filters'=>[]];
foreach ($ids as $kind=>$id) {
  $post=get_post($id);
  $query=new WP_Query(['page_id'=>$id]);
  $out['pages'][$kind]=['id'=>$id,'status'=>$post->post_status??null,'slug'=>$post->post_name??null,'url'=>get_permalink($id),'query_found'=>(int)$query->found_posts,'query_404'=>(bool)$query->is_404,'wc_resolved'=>(int)apply_filters('woocommerce_get_'.$kind.'_page_id',$id)];
}
foreach (['pre_get_posts','parse_request','wp','template_redirect','pre_handle_404'] as $hook) {
  global $wp_filter;
  $entries=[];
  foreach (($wp_filter[$hook]->callbacks??[]) as $priority=>$callbacks) foreach ($callbacks as $callback) {
    try {
      $fn=$callback['function'];$ref=is_array($fn)?new ReflectionMethod($fn[0],$fn[1]):new ReflectionFunction($fn);
      $file=(string)$ref->getFileName();
      if (str_contains($file,'/mu-plugins/')||str_contains($file,'/plugins/mad4b-'))$entries[]=['priority'=>(int)$priority,'file'=>str_replace(WP_CONTENT_DIR.'/','',$file),'line'=>$ref->getStartLine()];
    }catch(Throwable $e){}
  }
  $out['request_filters'][$hook]=$entries;
}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
