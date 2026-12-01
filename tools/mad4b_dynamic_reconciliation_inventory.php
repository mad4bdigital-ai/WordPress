<?php
/** Run via wp eval-file; streams JSONL, no fixed CPT, taxonomy, term, or meta key lists. */
if (!defined('ABSPATH')) { fwrite(STDERR, "WordPress bootstrap required\n"); exit(2); }
function mad4b_inventory_emit($kind, $data) {
    echo wp_json_encode(array('kind'=>$kind, 'data'=>$data), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
}
global $wpdb;
$translation_table=$wpdb->prefix.'icl_translations';
$has_translations=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$translation_table))===$translation_table;
$GLOBALS['mad4b_inventory_translation_table']=$translation_table;
$GLOBALS['mad4b_inventory_has_translations']=$has_translations;
function mad4b_inventory_language($element_id,$element_type) {
    global $wpdb;
    if (empty($GLOBALS['mad4b_inventory_has_translations'])) return null;
    $translation_table=$GLOBALS['mad4b_inventory_translation_table'];
    return $wpdb->get_var($wpdb->prepare("SELECT language_code FROM `{$translation_table}` WHERE element_id=%d AND element_type=%s LIMIT 1",$element_id,$element_type));
}
$types = get_post_types(array(), 'objects');
$taxonomies = get_taxonomies(array(), 'objects');
foreach ($types as $type) {
    mad4b_inventory_emit('post_type', array('name'=>$type->name, 'hierarchical'=>(bool)$type->hierarchical, 'public'=>(bool)$type->public));
}
foreach ($taxonomies as $tax) {
    mad4b_inventory_emit('taxonomy', array('name'=>$tax->name, 'hierarchical'=>(bool)$tax->hierarchical, 'object_type'=>$tax->object_type));
    $offset = 0;
    do {
        $terms = get_terms(array('taxonomy'=>$tax->name, 'hide_empty'=>false, 'number'=>250, 'offset'=>$offset, 'suppress_filter'=>true));
        if (is_wp_error($terms)) { mad4b_inventory_emit('error', array('scope'=>'taxonomy', 'name'=>$tax->name, 'message'=>$terms->get_error_message())); break; }
        foreach ($terms as $term) {
            mad4b_inventory_emit('term', array('taxonomy'=>$tax->name,'term_id'=>(int)$term->term_id,'parent'=>(int)$term->parent,'slug'=>$term->slug,'name'=>$term->name,'language'=>mad4b_inventory_language($term->term_taxonomy_id,'tax_'.$tax->name)));
            $meta = get_metadata('term', $term->term_id);
            foreach ((array)$meta as $key=>$values) {
                mad4b_inventory_emit('meta', array('owner_type'=>'term','owner_id'=>(int)$term->term_id,'taxonomy'=>$tax->name,'key'=>$key,'value_count'=>count((array)$values),'value_hash'=>hash('sha256', wp_json_encode($values))));
            }
        }
        $offset += count($terms);
    } while (count($terms) === 250);
}
foreach ($types as $type) {
    $page = 1;
    do {
        $q = new WP_Query(array('post_type'=>$type->name,'post_status'=>array_keys(get_post_stati()),'posts_per_page'=>250,'paged'=>$page,'fields'=>'ids','no_found_rows'=>true,'suppress_filters'=>true,'orderby'=>'ID','order'=>'ASC'));
        $ids = $q->posts;
        foreach ($ids as $id) {
            $post = get_post($id);
            if (!$post) continue;
            mad4b_inventory_emit('post', array('post_type'=>$post->post_type,'post_id'=>(int)$id,'parent'=>(int)$post->post_parent,'slug'=>$post->post_name,'status'=>$post->post_status,'language'=>mad4b_inventory_language($id,'post_'.$post->post_type)));
            $meta = get_metadata('post', $id);
            foreach ((array)$meta as $key=>$values) {
                mad4b_inventory_emit('meta', array('owner_type'=>'post','owner_id'=>(int)$id,'post_type'=>$post->post_type,'key'=>$key,'value_count'=>count((array)$values),'value_hash'=>hash('sha256', wp_json_encode($values))));
            }
            foreach (get_object_taxonomies($post->post_type) as $taxonomy) {
                $assigned = wp_get_object_terms($id,$taxonomy,array('fields'=>'ids'));
                if (is_wp_error($assigned)) { mad4b_inventory_emit('error',array('scope'=>'relation','post_id'=>(int)$id,'taxonomy'=>$taxonomy)); continue; }
                foreach ($assigned as $term_id) mad4b_inventory_emit('relation',array('post_id'=>(int)$id,'taxonomy'=>$taxonomy,'term_id'=>(int)$term_id));
            }
        }
        $page++;
    } while (count($ids) === 250);
}

mad4b_inventory_emit('complete', array('post_types'=>count($types),'taxonomies'=>count($taxonomies),'wpml_language_available'=>$has_translations));
