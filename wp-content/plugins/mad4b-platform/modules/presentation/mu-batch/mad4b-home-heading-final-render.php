<?php
/** Resolve homepage heading text after Elementor has finished rendering. */
add_action('template_redirect', static function () {
 if (!is_front_page() || is_admin() || wp_doing_ajax()) return;
 ob_start(static function ($html) {
  $terms=get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'meta_query'=>['relation'=>'AND',['key'=>'destination_type','value'=>'country'],['key'=>'destination_public_status','value'=>'1']]]);
  if (is_wp_error($terms)) return $html;
  $active=array_values(array_filter($terms,static function($t) {
   return in_array((string)get_term_meta($t->term_id,'is_featured',true),['1','true'],true) && (string)get_term_meta($t->term_id,'featured_image',true)!=='';
  }));
  $country=count($active)===1?$active[0]->name:'';
  $titles=['2215bc5'=>$country?'Top Cities to Visit in '.$country:'Top Cities to Visit', '1bafca1'=>$country?'Top Attractions in '.$country:'Top Attractions', 'c9c6162'=>$country?'Wonderful Locations in '.$country:'Wonderful Locations Across Our Destinations'];
  foreach ($titles as $id=>$title) {
   $pattern='~(<div\b(?=[^>]*\bdata-id="'.preg_quote($id,'~').'")[^>]*>\s*<h[1-6]\b[^>]*>).*?(</h[1-6]>)~is';
   $html=preg_replace($pattern,'$1'.esc_html($title).'$2',$html,1);
  }
  return $html;
 });
}, 0);
