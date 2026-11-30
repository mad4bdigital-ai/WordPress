<?php
/** WP-CLI integration test: wp eval-file tests/test_destination_taxonomy_query_fix.php */
if (!defined('ABSPATH')) { exit(1); }
if (!function_exists('mad4b_destination_taxonomy_query_fix')) { throw new RuntimeException('Destination query fix is not loaded'); }
$checked = [];
foreach (['continent','country','state_governorate','city','zone_area','place_attraction'] as $type) {
    $terms = get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'number'=>0,'suppress_filter'=>true]);
    if (is_wp_error($terms)) { throw new RuntimeException($terms->get_error_message()); }
    $found = false;
    foreach ($terms as $term) {
        if (get_term_meta($term->term_id, 'destination_type', true) !== $type) { continue; }
        global $wpdb;
        $duplicates = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE t.slug=%s AND tt.taxonomy=%s", $term->slug, 'destinations'));
        if ($duplicates > 1) continue;
        $ancestors = array_reverse(get_ancestors($term->term_id, 'destinations', 'taxonomy'));
        $slugs = [];
        foreach ($ancestors as $id) { $parent = get_term($id, 'destinations'); if (!$parent || is_wp_error($parent)) { continue 2; } $slugs[] = $parent->slug; }
        $slugs[] = $term->slug;
        $full = implode('/', $slugs);
        $result = mad4b_destination_taxonomy_query_fix(['destination'=>$full]);
        if (isset($result['destination']) || (int)($result['tax_query'][0]['terms'][0] ?? 0) !== (int)$term->term_id) { throw new RuntimeException("Failed $type: $full"); }
        if (count($slugs)>1) {
            $short = implode('/', array_slice($slugs,-2));
            $result = mad4b_destination_taxonomy_query_fix(['destination'=>$short]);
            if (isset($result['destination'])) { throw new RuntimeException("Short path failed: $short"); }
            $bad = mad4b_destination_taxonomy_query_fix(['destination'=>'invalid-parent/'.$term->slug]);
            if (($bad['error'] ?? '') !== '404' || isset($bad['destination'])) { throw new RuntimeException("Invalid parent not rejected: $type"); }
        }
        $checked[] = "$type:$term->term_id";
        $found = true;
        break;
    }
    if (!$found) { echo "NO_SAMPLE $type\n"; }
}
echo 'PASS '.implode(' ', $checked)."\n";

// WPML regression: discover translated terms dynamically, without site-specific IDs.
if (has_filter('wpml_element_language_code')) {
    $original_language = apply_filters('wpml_current_language', null);
    $languages = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
    $languages = is_array($languages) ? array_keys($languages) : [];
    $by_slug = [];
    foreach ($languages as $language) {
        do_action('wpml_switch_language', $language);
        $terms_for_language = get_terms(['taxonomy' => 'destinations', 'hide_empty' => false, 'number' => 0]);
        if (is_wp_error($terms_for_language)) throw new RuntimeException($terms_for_language->get_error_message());
        foreach ($terms_for_language as $term) $by_slug[$term->slug][$term->term_id] = $term;
    }
    $checked_languages = [];
    $shared_checked = 0;
    foreach ($languages as $language) {
        do_action('wpml_switch_language', $language);
        foreach ($by_slug as $slug => $candidates) {
            $matches = [];
            foreach ($candidates as $term) {
                $term_language = apply_filters('wpml_element_language_code', null, [
                    'element_id' => $term->term_taxonomy_id, 'element_type' => 'tax_destinations',
                ]);
                if ($term_language === $language) $matches[] = $term;
            }
            if (count($matches) !== 1) continue;
            $term = $matches[0];
            $ancestors = array_reverse(get_ancestors($term->term_id, 'destinations', 'taxonomy'));
            $parts = [];
            foreach ($ancestors as $ancestor_id) {
                $parent = get_term($ancestor_id, 'destinations');
                if (!$parent || is_wp_error($parent)) continue 2;
                $parts[] = $parent->slug;
            }
            $parts[] = $slug;
            $result = mad4b_destination_taxonomy_query_fix(['destination' => implode('/', $parts)]);
            if (isset($result['destination']) || (int)($result['tax_query'][0]['terms'][0] ?? 0) !== (int)$term->term_id) {
                throw new RuntimeException("WPML destination query failed: $language/$slug");
            }
            $checked_languages[$language] = true;
            if (count($candidates) > 1 && count($parts) === 1) {
                $short_result = mad4b_destination_taxonomy_query_fix(['destination' => $slug]);
                if ((int)($short_result['tax_query'][0]['terms'][0] ?? 0) !== (int)$term->term_id) {
                    throw new RuntimeException("Shared slug locale mismatch: $language/$slug");
                }
                $shared_checked++;
            }
            echo "WPML_PASS $language:{$term->term_id}\n";
            break;
        }
    }
    if ($original_language) do_action('wpml_switch_language', $original_language);
    foreach ($languages as $language) {
        if (!isset($checked_languages[$language])) echo "NO_SAMPLE WPML:$language\n";
    }
    echo "SHARED_SLUG_CHECKED $shared_checked\n";
}
