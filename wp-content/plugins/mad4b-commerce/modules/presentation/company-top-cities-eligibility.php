<?php
/** Source-first public destination eligibility for JetEngine Query 288. */
if (!defined('ABSPATH')) exit;
add_filter('jet-engine/query-builder/query/items', static function($items,$query) {
    if (!is_object($query) || (int)($query->id ?? 0)!==288 || ($query->query_type ?? '')!=='terms' || !is_array($items)) return $items;
    static $has_published = [];
    $eligible = [];
    foreach ($items as $term) {
        if (!($term instanceof WP_Term) || $term->taxonomy!=='destinations') continue;
        $id=(int)$term->term_id;
        if (!filter_var(get_term_meta($id,'is_public',true),FILTER_VALIDATE_BOOLEAN)) continue;
        if (!filter_var(get_term_meta($id,'is_featured',true),FILTER_VALIDATE_BOOLEAN)) continue;
        if (!get_term_meta($id,'featured_image',true) && !get_term_meta($id,'thumbnail_id',true)) continue;
        if (!array_key_exists($id,$has_published)) {
            $probe = new WP_Query([
                'post_type'=>'tours-and-activities', 'post_status'=>'publish',
                'posts_per_page'=>1, 'fields'=>'ids', 'no_found_rows'=>true,
                'ignore_sticky_posts'=>true, 'update_post_meta_cache'=>false,
                'update_post_term_cache'=>false, 'cache_results'=>true,
                'tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[$id],'include_children'=>true]],
            ]);
            $has_published[$id]=!empty($probe->posts);
        }
        if ($has_published[$id]) $eligible[]=$term;
    }
    return $eligible;
}, 40, 2);

if (!function_exists('mad4b_homepage_destination_active')) {
    function mad4b_homepage_destination_active($term) {
        if (!$term instanceof WP_Term || $term->taxonomy !== 'destinations') return false;
        $values = get_term_meta($term->term_id, 'destination_public_status', false);
        // Explicit local state is authoritative, including disabled or empty values.
        if ($values) return $values === array('1');
        $default = apply_filters('wpml_default_language', null);
        if (!is_string($default) || $default === '') return false;
        global $wpdb;
        $table = $wpdb->prefix . 'icl_translations';
        $row = $wpdb->get_results($wpdb->prepare("SELECT trid,language_code FROM `{$table}` WHERE element_type='tax_destinations' AND element_id=%d", $term->term_taxonomy_id), ARRAY_A);
        if (count($row) !== 1 || $row[0]['language_code'] === $default) return false;
        $peers = $wpdb->get_results($wpdb->prepare("SELECT tt.term_id,tt.parent FROM `{$table}` w JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=w.element_id AND tt.taxonomy='destinations' WHERE w.element_type='tax_destinations' AND w.trid=%d AND w.language_code=%s", $row[0]['trid'], $default), ARRAY_A);
        if (count($peers) !== 1) return false;
        $anchor = WP_Term::get_instance((int) $peers[0]['term_id'], 'destinations');
        if (!$anchor instanceof WP_Term || $anchor->term_id === $term->term_id) return false;
        $role = get_term_meta($term->term_id, 'destination_type', false);
        if (count($role) !== 1 || $role !== get_term_meta($anchor->term_id, 'destination_type', false)) return false;
        // An inherited state requires equivalent parent identity, not just a label.
        if ((int)$term->parent !== 0 || (int)$anchor->parent !== 0) {
            if (!(int)$term->parent || !(int)$anchor->parent) return false;
            $a=WP_Term::get_instance((int)$term->parent,'destinations');
            $b=WP_Term::get_instance((int)$anchor->parent,'destinations');
            if (!$a instanceof WP_Term || !$b instanceof WP_Term) return false;
            $g=$wpdb->get_results($wpdb->prepare("SELECT element_id,trid,language_code FROM `{$table}` WHERE element_type='tax_destinations' AND element_id IN (%d,%d)",$a->term_taxonomy_id,$b->term_taxonomy_id),ARRAY_A);
            $by=array_column($g,null,'element_id');
            $x=$by[$a->term_taxonomy_id]??null;$y=$by[$b->term_taxonomy_id]??null;
            if (!$x || !$y || $x['trid']!==$y['trid'] || $x['language_code']!==$row[0]['language_code'] || $y['language_code']!==$default) return false;
        }
        return get_term_meta($anchor->term_id, 'destination_public_status', false) === array('1');
    }
}
if (!function_exists('mad4b_homepage_destination_is_eligible')) {
    function mad4b_homepage_destination_is_eligible($term_id, $require_featured = true) {
        $term = WP_Term::get_instance((int) $term_id, 'destinations');
        if (!$term instanceof WP_Term || is_wp_error($term)) return false;
        if (!mad4b_homepage_destination_active($term)) return false;
        if ($require_featured && !in_array((string) get_term_meta($term->term_id, 'is_featured', true), array('true', '1'), true)) return false;
        // Accept the canonical continent -> country -> descendants hierarchy,
        // and the legacy country-root hierarchy without relaxing activation.
        $seen = array();
        $current = $term;
        $country_found = false;
        while ($current instanceof WP_Term && !is_wp_error($current)) {
            $id = (int) $current->term_id;
            if (isset($seen[$id])) return false;
            $seen[$id] = true;
            if (!mad4b_homepage_destination_active($current)) return false;
            $role = (string) get_term_meta($id, 'destination_type', true);
            if ($country_found && $role !== 'continent') return false;
            if (!$country_found && $role === 'continent') return false;
            if ($role === 'country') $country_found = true;
            if ((int) $current->parent === 0) return $country_found && in_array($role, array('country', 'continent'), true);
            $current = WP_Term::get_instance((int) $current->parent, 'destinations');
        }
        return false;
    }
}


/** Semantic home-term policy. Apply before pagination and only to explicitly named home queries. */
if (!function_exists('mad4b_home_term_has_local_image')) {
 function mad4b_home_term_has_local_image($term_id) {
  $values=get_term_meta($term_id,'featured_image',false);
  if (count($values)!==1 || !is_scalar($values[0])) return false;
  $v=trim((string)$values[0]);$upload=wp_get_upload_dir();$base=realpath($upload['basedir']);
  if (!$base || $v==='') return false;
  if (ctype_digit($v) && (int)$v>0) {
   if (!wp_attachment_is_image((int)$v)) return false;
   $path=realpath((string)get_attached_file((int)$v));
  } else {
   $p=wp_parse_url($v);$b=wp_parse_url($upload['baseurl']);
   if (!is_array($p)||!is_array($b)||!in_array(strtolower($p['scheme']??''),['http','https'],true)||strcasecmp($p['host']??'',$b['host']??'')!==0||isset($p['user'])||isset($p['pass'])) return false;
   $prefix=rtrim(rawurldecode($b['path']??''),'/').'/';$up=rawurldecode($p['path']??'');
   if (strpos($up,$prefix)!==0) return false;
   $path=realpath($base.'/'.substr($up,strlen($prefix)));
  }
  if (!$path||strpos($path,$base.DIRECTORY_SEPARATOR)!==0||!is_file($path)||filesize($path)<=0) return false;
  return strpos((string)(wp_check_filetype($path)['type']??''),'image/')===0;
 }
}
add_action('jet-engine/query-builder/query/after-query-setup', static function($q) {
 if (($q->query_type??'')!=='terms'||!is_array($q->final_query??null))return;
 $scope=['mad4b-home-attractions-static'=>'place_attraction','mad4b-home-zones-static'=>'zone_area'];
 $role=$scope[$q->query_id??'']??null;
 if (!$role||array_values((array)($q->final_query['taxonomy']??[]))!==['destinations'])return;
 $q->final_query['_mad4b_home_featured_role']=$role;
}, 1001);
add_action('pre_get_terms', static function($q) {
 $role=$q->query_vars['_mad4b_home_featured_role']??null;
 if (!in_array($role,['place_attraction','zone_area'],true)||array_values((array)($q->query_vars['taxonomy']??[]))!==['destinations'])return;
 // Run an unpaginated native term census with WPML's configured language policy.
 // No recursive opt-in marker on the census query.
 $probe=new WP_Term_Query(['taxonomy'=>['destinations'],'hide_empty'=>(bool)($q->query_vars['hide_empty']??false),'meta_query'=>[
  ['key'=>'destination_type','value'=>$role,'compare'=>'='],
  ['key'=>'destination_public_status','value'=>'1','compare'=>'='],
  ['key'=>'is_featured','value'=>['true','1'],'compare'=>'IN'],
 ]]);
 $ids=[];
 foreach((array)$probe->terms as $term) {
  if (!$term instanceof WP_Term || !mad4b_homepage_destination_is_eligible($term->term_id) || !mad4b_home_term_has_local_image($term->term_id))continue;
  $ids[]=(int)$term->term_id;
 }
 $existing=$q->query_vars['include']??[];
 if ($existing)$ids=array_values(array_intersect($ids,wp_parse_id_list($existing)));
 $q->query_vars['include']=$ids?:[0];
}, 31);
