<?php
/** Render country-aware Elementor homepage headings from live destination terms. */
add_filter('elementor/widget/render_content', static function ($html, $widget) {
 if (!is_front_page() || $widget->get_name() !== 'heading') return $html;
 $id = $widget->get_id();
 if (!in_array($id, ['2215bc5','1bafca1','c9c6162'], true)) return $html;
 $terms = get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'meta_query'=>['relation'=>'AND',['key'=>'destination_type','value'=>'country'],['key'=>'destination_public_status','value'=>'1']]]);
 if (is_wp_error($terms)) return $html;
 $active = array_values(array_filter($terms, static function($term) {
  return in_array((string)get_term_meta($term->term_id,'is_featured',true), ['1','true'], true)
   && (string)get_term_meta($term->term_id,'featured_image',true) !== '';
 }));
 $country = count($active) === 1 ? $active[0]->name : '';
 $titles = [
  '2215bc5' => $country ? 'Top Cities to Visit in '.$country : 'Top Cities to Visit',
  '1bafca1' => $country ? 'Top Attractions in '.$country : 'Top Attractions',
  'c9c6162' => $country ? 'Wonderful Locations in '.$country : 'Wonderful Locations Across Our Destinations',
 ];
 $title = esc_html($titles[$id]);
 return preg_replace('~(<h[1-6]\b[^>]*class="[^"]*elementor-heading-title[^"]*"[^>]*>).*?(</h[1-6]>)~is', '$1'.$title.'$2', $html, 1);
}, 30, 2);

add_filter('elementor/frontend/the_content', static function($content) {
 if (!is_front_page()) return $content;
 $terms=get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'meta_query'=>['relation'=>'AND',['key'=>'destination_type','value'=>'country'],['key'=>'destination_public_status','value'=>'1']]]);
 if (is_wp_error($terms)) return $content;
 $active=array_values(array_filter($terms,static function($t){return in_array((string)get_term_meta($t->term_id,'is_featured',true),['true','1'],true) && (string)get_term_meta($t->term_id,'featured_image',true)!=='';}));
 $country=count($active)===1?$active[0]->name:'';
 $titles=['2215bc5'=>$country?'Top Cities to Visit in '.$country:'Top Cities to Visit','1bafca1'=>$country?'Top Attractions in '.$country:'Top Attractions','c9c6162'=>$country?'Wonderful Locations in '.$country:'Wonderful Locations Across Our Destinations'];
 foreach($titles as $id=>$title) {
  $pattern='~(\bdata-id="'.preg_quote($id,'~').'"[^>]*>\s*<h[1-6]\b[^>]*>).*?(</h[1-6]>)~is';
  $content=preg_replace($pattern,'$1'.esc_html($title).'$2',$content,1);
 }
 return $content;
},99);
