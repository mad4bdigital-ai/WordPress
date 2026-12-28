<?php
/** Source-first public destination eligibility for the governorate terms query. */
if (!defined('ABSPATH')) exit;
add_filter('jet-engine/query-builder/query/items', static function($items,$query) {
    if (!is_object($query) || ($query->query_id ?? '')!=='state_governorate' || ($query->query_type ?? '')!=='terms' || !is_array($items)) return $items;
    if (isset($query->final_query['taxonomy']) && array_values((array)$query->final_query['taxonomy'])!==['destinations'])return $items;
    static $has_published = [];
    $eligible = [];
    $observe=count($items)<=1000&&function_exists('has_action')&&has_action('mad4b/native_query_policy/transformation');
    $decisions=[];
    foreach ($items as $term) {
        if($observe)$decisions[]=false;
        if (!($term instanceof WP_Term) || $term->taxonomy!=='destinations') continue;
        $id=(int)$term->term_id;
        if (!mad4b_homepage_destination_is_eligible($id)) continue;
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
        if ($has_published[$id]) {
            $eligible[]=$term;
            if($observe)$decisions[count($decisions)-1]=true;
        }
    }
    if($observe){
        try{do_action('mad4b/native_query_policy/transformation',$query,'destination_featured_tour_eligibility.v1',$items,$eligible,$decisions);}catch(Throwable $e){}
    }
    return $eligible;
}, 40, 2);

if (!function_exists('mad4b_homepage_featured_terms_args')) {
    function mad4b_homepage_featured_terms_args(array $args, array $types = array()) {
        $args['taxonomy'] = array('destinations');
        $meta = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : array();
        if (strtoupper((string)($meta['relation']??''))==='OR') $meta=[$meta];
        $meta['relation'] = 'AND';
        if ($types) $meta[] = array('key' => 'destination_type', 'value' => array_values($types), 'compare' => 'IN');
        $meta[] = array('key' => 'destination_public_status', 'value' => '1', 'compare' => '=');
        $meta[] = array('key' => 'is_featured', 'value' => array('true', '1'), 'compare' => 'IN');
        $args['meta_query'] = $meta;
        return $args;
    }
}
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
 $scope=['mad4b-home-attractions-static'=>'place_attraction','mad4b-home-zones-static'=>'zone_area','mad4b-home-authorized-states-cities'=>'states_cities'];
 $role=$scope[$q->query_id??'']??null;
 if (!$role||array_values((array)($q->final_query['taxonomy']??[]))!==['destinations'])return;
 $q->final_query['_mad4b_home_featured_role']=$role;
}, 1001);
add_action('pre_get_terms', static function($q) {
 $role=$q->query_vars['_mad4b_home_featured_role']??null;
 if (!in_array($role,['place_attraction','zone_area','states_cities'],true)||array_values((array)($q->query_vars['taxonomy']??[]))!==['destinations'])return;
 // Run an unpaginated native term census with WPML's configured language policy.
 // No recursive opt-in marker on the census query.
 $probe=new WP_Term_Query(['taxonomy'=>['destinations'],'hide_empty'=>(bool)($q->query_vars['hide_empty']??false),'meta_query'=>[
  ['key'=>'destination_type','value'=>$role==='states_cities'?['state_governorate','city']:$role,'compare'=>$role==='states_cities'?'IN':'='],
  ['key'=>'destination_public_status','value'=>'1','compare'=>'='],
  ['key'=>'is_featured','value'=>['true','1'],'compare'=>'IN'],
 ]]);
 $ids=[];
 foreach((array)$probe->terms as $term) {
  if (!$term instanceof WP_Term || !mad4b_homepage_destination_is_eligible($term->term_id) || !mad4b_home_term_has_local_image($term->term_id))continue;
  $ids[]=(int)$term->term_id;
 }
 $allowed=$ids;$existing=$q->query_vars['include']??[];
 $prior=wp_parse_id_list($existing);
    if ($existing!==[] && $existing!=='' && $existing!==null && $existing!==false)
        $ids=array_values(array_intersect($ids,$prior));
    $ids=array_values(array_diff($ids,wp_parse_id_list($q->query_vars['exclude']??[])));
    $q->query_vars['include']=$ids?:[0];
 if(function_exists('has_action')&&has_action('mad4b/native_wp_policy/scope')){
  try{do_action('mad4b/native_wp_policy/scope',$q,'home_destination_include.v1',$prior,$allowed,$q->query_vars['include']);}catch(Throwable $e){}
 }
}, 31);

/** Canonical archive relationship scope; numeric Query Builder IDs are site-local. */
if (!function_exists('mad4b_destination_related_scope')) {
    function mad4b_destination_related_scope($term, string $mode): array {
        if (!$term instanceof WP_Term || $term->taxonomy !== 'destinations') return [];
        $role = static function($t) { return (string)get_term_meta($t->term_id, 'destination_type', true); };
        $path = []; $seen = []; $cursor = $term;
        while ($cursor instanceof WP_Term && $cursor->taxonomy === 'destinations') {
            $id = (int)$cursor->term_id;
            if (isset($seen[$id])) return [];
            $seen[$id] = true; $path[] = $cursor;
            if (!(int)$cursor->parent) break;
            $cursor = WP_Term::get_instance((int)$cursor->parent, 'destinations');
            if (!$cursor instanceof WP_Term) return [];
        }
        if (!mad4b_homepage_destination_is_eligible($term->term_id, false)) return [];
        $ancestor = static function($kind) use ($path, $role) {
            foreach ($path as $p) if ($role($p) === $kind) return $p;
            return null;
        };
        $parts = explode(':', $mode, 2);
        $relation = $parts[0]; $kind = $parts[1] ?? '';
        if (!in_array($kind, ['country','state_governorate','city','zone_area','place_attraction'], true)) return [];
        $anchor = null; $exclude = [(int)$term->term_id];
        switch ($relation) {
            case 'descendants': $anchor = $term; break;
            case 'siblings':
                $anchor = (int)$term->parent ? WP_Term::get_instance((int)$term->parent, 'destinations') : null;
                break;
            case 'same_city':
                $anchor = $ancestor('city'); break;
            case 'same_governorate':
                $anchor = $ancestor('state_governorate'); break;
            case 'same_country':
                $anchor = $ancestor('country'); break;
            case 'other_countries':
                $anchor = $ancestor('continent');
                break;
            default: return [];
        }
        // Exclude an ancestor at the same target level, except for descendant/region discovery.
        if ($relation !== 'descendants' && $relation !== 'siblings' && $kind !== 'place_attraction') {
            $peer = $ancestor($kind);
            if ($peer) $exclude[] = (int)$peer->term_id;
        }
        // Other destinations are eligible countries across every continent,
        // including a valid legacy country root. WPML owns language selection.
        if ($relation === 'other_countries') {
            if ($kind !== 'country' || !$ancestor('country')) return [];
            $children = get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'fields'=>'ids',
                'meta_query'=>[['key'=>'destination_type','value'=>'country','compare'=>'=']]]);
        } else {
            if (!$anchor instanceof WP_Term) return [];
            $children = get_term_children((int)$anchor->term_id, 'destinations');
        }
        if (is_wp_error($children) || !is_array($children)) return [];
        $ids = [];
        foreach ($children as $id) {
            $id = (int)$id;
            if (in_array($id, $exclude, true)) continue;
            $candidate = WP_Term::get_instance($id, 'destinations');
            if (!$candidate instanceof WP_Term || $candidate->taxonomy !== 'destinations' || $role($candidate) !== $kind) continue;
            if ($relation === 'siblings' && (int)$candidate->parent !== (int)$anchor->term_id) continue;
            if ($mode === 'same_governorate:place_attraction' && in_array((int)$term->term_id, array_map('intval', get_ancestors($id, 'destinations','taxonomy')), true)) continue;
            if (!mad4b_homepage_destination_is_eligible($id) || !mad4b_home_term_has_local_image($id)) continue;
            $ids[$id] = $id;
        }
        return array_values($ids);
    }
}
add_action('jet-engine/query-builder/query/after-query-setup', static function($q) {
    if (($q->query_type ?? '') !== 'terms' || !is_array($q->final_query ?? null)
        || array_values((array)($q->final_query['taxonomy'] ?? [])) !== ['destinations']) return;
    $prefix = 'mad4b-destination-related-';
    $key = (string)($q->query_id ?? '');
    if (strpos($key, $prefix) !== 0) return;
    $mode = str_replace('--', ':', substr($key, strlen($prefix)));
    $current = is_tax('destinations') ? get_queried_object() : null;
    $ids = mad4b_destination_related_scope($current, $mode);
    $allowed=$ids;
    $existing = $q->final_query['include'] ?? [];
    $prior=wp_parse_id_list($existing);
    if ($existing!==[] && $existing!=='' && $existing!==null && $existing!==false)
        $ids=array_values(array_intersect($ids,$prior));
    $ids=array_values(array_diff($ids,wp_parse_id_list($q->final_query['exclude']??[])));
    $q->final_query['include']=$ids?:[0];
    if(function_exists('has_action')&&has_action('mad4b/native_query_policy/include_scope')){
        try{do_action('mad4b/native_query_policy/include_scope',$q,'destination_related_scope.v1',$prior,$allowed,$q->final_query['include']);}catch(Throwable $e){}
    }
}, 1002);

/** Keep the archive constraint independent from the user's facet group.
 * A queried destination ID must never become a star, board or property-type ID.
 */
if (!function_exists('mad4b_property_archive_scope_args')) {
    function mad4b_property_archive_scope_args(array $args, array $dynamic, $context): array {
        $rows = []; $has_unresolved_context = false;
        foreach ((array)($args['tax_query'] ?? []) as $row) {
            if (!is_array($row)) continue;
            $macro = $dynamic['tax_query'][$row['_id'] ?? '']['terms'] ?? null;
            if (is_string($macro) && preg_match('/^%queried_term%(?:\{|$)/', $macro)) {
                if (!empty($row['terms'])) $has_unresolved_context = true;
                continue;
            }
            if (($row['taxonomy'] ?? '') === 'destinations' && ($row['operator'] ?? 'IN') === 'IN') {
                $row['include_children'] = true;
                unset($row['exclude_children']);
            }
            $rows[] = $row;
        }
        if ($context instanceof WP_Term) {
            $taxonomy = get_taxonomy($context->taxonomy);
            if (!$taxonomy || !in_array('properties', (array)$taxonomy->object_type, true)
                || (int)$context->term_id <= 0) {
                $args['post__in'] = [0];
            } else {
                // JetEngine's custom clause is ANDed with the existing OR facet group.
                $scope = ['taxonomy'=>$context->taxonomy,'field'=>'term_id',
                    'terms'=>[(int)$context->term_id],'operator'=>'IN','custom'=>true];
                if ($context->taxonomy === 'destinations') {
                    $scope['include_children'] = true;
                    if (!mad4b_homepage_destination_is_eligible($context->term_id, false)) $args['post__in'] = [0];
                }
                $rows[] = $scope;
            }
        } elseif ($has_unresolved_context) {
            // A nonempty macro with no typed term is ambiguous: never widen the archive.
            $args['post__in'] = [0];
        }
        $args['tax_query'] = $rows;
        return $args;
    }
}
add_action('jet-engine/query-builder/query/after-query-setup', static function($q) {
    if (($q->query_id ?? '') !== 'property_query_archive' || ($q->query_type ?? '') !== 'posts'
        || !is_array($q->final_query ?? null) || array_values((array)($q->final_query['post_type'] ?? [])) !== ['properties']) return;
    $context = get_queried_object();
    $q->final_query = mad4b_property_archive_scope_args($q->final_query, (array)($q->dynamic_query ?? []), $context);
}, 1003);

/** Resolve a canonical tour classification by its stable semantic slug and actual WPML family.
 * Numeric IDs and the set of enabled languages are intentionally not configuration.
 */
if (!function_exists('mad4b_tour_type_family_ids')) {
    function mad4b_tour_type_family_ids(string $slug): array {
        global $wpdb;
        if ($slug === '' || !taxonomy_exists('tour-types')) return [];
        $anchors = $wpdb->get_results($wpdb->prepare(
            "SELECT t.term_id,tt.term_taxonomy_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE tt.taxonomy='tour-types' AND t.slug=%s", $slug), ARRAY_A);
        if (count((array)$anchors) !== 1) return [];
        $anchor = $anchors[0];
        $default = apply_filters('wpml_default_language', null);
        if (!is_string($default) || $default === '') {
            return defined('ICL_SITEPRESS_VERSION') ? [] : [(int)$anchor['term_id']];
        }
        $table = $wpdb->prefix . 'icl_translations';
        $groups = $wpdb->get_results($wpdb->prepare(
            "SELECT trid FROM `{$table}` WHERE element_type='tax_tour-types' AND element_id=%d", (int)$anchor['term_taxonomy_id']), ARRAY_A);
        if (count((array)$groups) !== 1 || (int)$groups[0]['trid'] <= 0) return [];
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT tt.term_id,tt.term_taxonomy_id,w.language_code FROM {$wpdb->term_taxonomy} tt JOIN `{$table}` w ON w.element_id=tt.term_taxonomy_id AND w.element_type='tax_tour-types' WHERE tt.taxonomy='tour-types' AND w.trid=%d", (int)$groups[0]['trid']), ARRAY_A);
        $ids = []; $langs = [];
        foreach ((array)$rows as $row) {
            $lang = (string)$row['language_code']; $id = (int)$row['term_id'];
            if ($lang === '' || $id <= 0 || isset($langs[$lang]) || isset($ids[$id])) return [];
            $langs[$lang] = true; $ids[$id] = $id;
        }
        if (!isset($langs[$default]) || !isset($ids[(int)$anchor['term_id']])) return [];
        return array_values($ids);
    }
}
add_action('jet-engine/query-builder/query/after-query-setup', static function($q) {
    if (($q->query_id ?? '') !== 'mad4b-home-featured-combined-tours' || ($q->query_type ?? '') !== 'posts'
        || !is_array($q->final_query ?? null) || array_values((array)($q->final_query['post_type'] ?? [])) !== ['tours-and-activities']) return;
    $ids = mad4b_tour_type_family_ids('combined-tours');
    // Identify the stored classification clause, not an unrelated interactive facet.
    $base = array_values(array_filter((array)($q->query['tax_query'] ?? []), static function($row) {
        return is_array($row) && ($row['taxonomy'] ?? '') === 'tour-types' && ($row['operator'] ?? 'IN') === 'IN';
    }));
    if (count($base) !== 1 || !isset($base[0]['_id']) || !$ids) {
        $q->final_query['post__in'] = [0]; return;
    }
    $rows = [];
    foreach ((array)($q->final_query['tax_query'] ?? []) as $row) {
        if (!is_array($row)) continue;
        if (($row['taxonomy'] ?? '') === 'tour-types' && ($row['_id'] ?? null) === $base[0]['_id']) continue;
        $rows[] = $row;
    }
    $rows[] = ['taxonomy'=>'tour-types','field'=>'term_id','terms'=>$ids,'operator'=>'IN','include_children'=>false,'custom'=>true];
    $q->final_query['tax_query'] = $rows;
}, 1004);

/** Resolve a nested tour's geographic memberships through the native taxonomy.
 * Infer ancestors only; never infer a visit to a child or sibling.
 */
if (!function_exists('mad4b_tour_destination_scope')) {
    function mad4b_tour_destination_scope($tour, string $role): array {
        if (!$tour instanceof WP_Post || $tour->post_type !== 'tours-and-activities'
            || (int)$tour->ID <= 0 || !in_array($role, ['country','state_governorate','city','zone_area','place_attraction'], true)) return [];
        $terms = wp_get_object_terms((int)$tour->ID, 'destinations');
        if (!is_array($terms) || is_wp_error($terms)) return [];
        $ids = [];
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term || $term->taxonomy !== 'destinations') continue;
            // Validate the exact attached term and its ancestry, not an ID from another object type.
            if (!mad4b_homepage_destination_is_eligible($term->term_id, false)) {
                // An approved country may have a continent without legacy publication metadata.
                if ($role !== 'country' || !function_exists('native_destination_approved')
                    || get_term_meta($term->term_id, 'destination_type', true) !== 'country'
                    || !$term->parent || metadata_exists('term', $term->parent, 'destination_public_status')
                    || get_term_meta($term->parent, 'destination_type', true) !== 'continent'
                    || !mad4b_homepage_destination_active($term)) continue;
                $lang = (string) apply_filters('wpml_current_language', null);
                if (!$lang || !in_array((int)$term->term_id, array_map('intval', array_column(native_destination_approved($lang), 'translated_id')), true)) continue;
            }
            $seen = [];
            while ($term instanceof WP_Term && $term->taxonomy === 'destinations') {
                $id = (int)$term->term_id;
                if (isset($seen[$id])) break;
                $seen[$id] = true;
                if (get_term_meta($id, 'destination_type', true) === $role) $ids[$id] = $id;
                if (!(int)$term->parent) break;
                $term = WP_Term::get_instance((int)$term->parent, 'destinations');
            }
        }
        return array_values($ids);
    }
}
if (!function_exists('mad4b_tour_destination_query_args')) {
    function mad4b_tour_destination_query_args(array $args, $context, string $role, ?array &$scope_evidence=null): array {
        $ids = mad4b_tour_destination_scope($context, $role);
        $allowed=$ids;$existing=$args['include']??[];$prior=wp_parse_id_list($existing);
        if ($existing!==[] && $existing!=='' && $existing!==null && $existing!==false)
            $ids=array_values(array_intersect($ids,$prior));
        $ids=array_values(array_diff($ids,wp_parse_id_list($args['exclude']??[])));
        $scope_evidence=['prior'=>$prior,'allowed'=>$allowed];
        // The exact object membership has already been resolved; native object_ids would exclude ancestors.
        unset($args['object_ids']);
        $args['include'] = $ids ?: [0];
        return $args;
    }
}
add_action('jet-engine/query-builder/query/after-query-setup', static function($q) {
    $roles = ['single_tour_attraction'=>'place_attraction','single_tour_zones'=>'zone_area',
        'single_tour_city'=>'city','single_tour_government'=>'state_governorate','single_tour_countries'=>'country'];
    $role = $roles[$q->query_id ?? ''] ?? null;
    if (!$role || ($q->query_type ?? '') !== 'terms' || !is_array($q->final_query ?? null)
        || array_values((array)($q->final_query['taxonomy'] ?? [])) !== ['destinations']) return;
    $context = null;
    if (function_exists('jet_engine')) {
        $data = jet_engine()->listings->data ?? null;
        if (is_object($data) && is_callable([$data,'get_current_object'])) $context = $data->get_current_object();
    }
    if ($context === null && is_singular('tours-and-activities')) $context = get_queried_object();
    // Only the nested tour card can substitute a public country for a missing region.
    if ($role === 'state_governorate' && $context instanceof WP_Post
        && $context->post_type === 'tours-and-activities'
        && !mad4b_tour_destination_scope($context, $role)
        && mad4b_tour_destination_scope($context, 'country')) {
        foreach (($q->final_query['meta_query'] ?? []) as $key => $clause) {
            if (is_array($clause) && ($clause['key'] ?? '') === 'destination_type'
                && ($clause['value'] ?? '') === $role && ($clause['compare'] ?? '=') === '=') {
                $q->final_query['meta_query'][$key]['value'] = 'country';
                $role = 'country';
                break;
            }
        }
    }
    $evidence=null;
    $q->final_query = mad4b_tour_destination_query_args($q->final_query, $context, $role,$evidence);
    if(is_array($evidence)&&function_exists('has_action')&&has_action('mad4b/native_query_policy/include_scope')){
        try{do_action('mad4b/native_query_policy/include_scope',$q,'tour_destination_ancestor_scope.v1',$evidence['prior'],$evidence['allowed'],$q->final_query['include']);}catch(Throwable $e){}
    }
}, 1005);

/** Canonical Nile Cruise child classifications, with native WPML language filtering. */
if (!function_exists('mad4b_nile_cruise_children')) {
    function mad4b_nile_cruise_children(): array {
        $family = mad4b_tour_type_family_ids('nile-cruises');
        if (!$family) return [];
        $terms = get_terms(['taxonomy'=>'tour-types','hide_empty'=>false,'hierarchical'=>false]);
        if (!is_array($terms) || is_wp_error($terms)) return [];
        $ids = [];
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term || $term->taxonomy !== 'tour-types'
                || !in_array((int)$term->parent, $family, true)) continue;
            $probe = new WP_Query(['post_type'=>'tours-and-activities','post_status'=>'publish',
                'posts_per_page'=>1,'fields'=>'ids','no_found_rows'=>true,
                'ignore_sticky_posts'=>true,'update_post_meta_cache'=>false,'update_post_term_cache'=>false,
                'tax_query'=>[['taxonomy'=>'tour-types','field'=>'term_id','terms'=>[(int)$term->term_id],'include_children'=>true]]]);
            if (!empty($probe->posts)) $ids[] = (int)$term->term_id;
        }
        if (empty($ids)) {
            $parents = get_terms(['taxonomy'=>'tour-types','include'=>$family,'hide_empty'=>false,'hierarchical'=>false]);
            if (is_array($parents) && !is_wp_error($parents)) {
                foreach ($parents as $parent) {
                    if (!$parent instanceof WP_Term || $parent->taxonomy !== 'tour-types') continue;
                    $probe = new WP_Query(['post_type'=>'tours-and-activities','post_status'=>'publish',
                        'posts_per_page'=>1,'fields'=>'ids','no_found_rows'=>true,
                        'ignore_sticky_posts'=>true,'update_post_meta_cache'=>false,'update_post_term_cache'=>false,
                        'tax_query'=>[['taxonomy'=>'tour-types','field'=>'term_id','terms'=>[(int)$parent->term_id],'include_children'=>true]]]);
                    if (!empty($probe->posts)) $ids[] = (int)$parent->term_id;
                }
            }
        }
        return array_values(array_unique($ids));
    }
}
add_action('jet-engine/query-builder/query/after-query-setup', static function($q) {
    if (!is_array($q->final_query ?? null)) return;
    if (($q->query_id ?? '') === 'mad4b-nile-cruise-child-types' && ($q->query_type ?? '') === 'terms'
        && array_values((array)($q->final_query['taxonomy'] ?? [])) === ['tour-types']) {
        $ids = mad4b_nile_cruise_children();
        if (!empty($q->final_query['include'])) $ids = array_values(array_intersect($ids, wp_parse_id_list($q->final_query['include'])));
        unset($q->final_query['child_of'], $q->final_query['parent'], $q->final_query['object_ids']);
        $q->final_query['hide_empty'] = false;
        $q->final_query['include'] = $ids ?: [0];
        return;
    }
    if (($q->query_id ?? '') !== 'mad4b-nile-cruise-type-count' || ($q->query_type ?? '') !== 'posts'
        || array_values((array)($q->final_query['post_type'] ?? [])) !== ['tours-and-activities']) return;
    $data = function_exists('jet_engine') ? (jet_engine()->listings->data ?? null) : null;
    $term = is_object($data) && is_callable([$data,'get_current_object']) ? $data->get_current_object() : null;
    $family = mad4b_tour_type_family_ids('nile-cruises');
    if (!$term instanceof WP_Term || $term->taxonomy !== 'tour-types'
        || (!in_array((int)$term->parent,$family,true) && !in_array((int)$term->term_id,$family,true))) {
        $q->final_query['post__in'] = [0]; return;
    }
    $base = (array)($q->query['tax_query'] ?? []);
    if (count($base)!==1 || ($base[0]['taxonomy']??'')!=='tour-types' || !isset($base[0]['_id'])) {
        $q->final_query['post__in'] = [0]; return;
    }
    $rows = [];
    foreach ((array)($q->final_query['tax_query'] ?? []) as $row) {
        if (!is_array($row)) continue;
        if (($row['taxonomy']??'')==='tour-types' && ($row['_id']??null)===$base[0]['_id']) continue;
        $rows[]=$row;
    }
    $rows[]=['taxonomy'=>'tour-types','field'=>'term_id','terms'=>[(int)$term->term_id],'operator'=>'IN','include_children'=>true,'custom'=>true];
    $q->final_query['tax_query']=$rows;
},1006);
