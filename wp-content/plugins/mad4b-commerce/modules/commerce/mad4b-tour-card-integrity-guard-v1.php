<?php
/**
 * MAD4B Tour Card Integrity Guard v1.
 * Automatic runtime prevention so future tour saves, term assignments, or WPML
 * translations cannot drop duration-options/destinations or leave active tour
 * destination terms unpublished (destination_public_status != 1).
 * Site-neutral, re-entrancy guarded, PHP 7.4+ compatible.
 */
defined('ABSPATH') || exit;

final class MAD4B_Tour_Card_Integrity_Guard_V1 {
    const CONTRACT = 'mad4b.tour-card-integrity-guard.v1';
    const POST_TYPE = 'tours-and-activities';
    const DEST_TAX = 'destinations';
    const DUR_TAX = 'duration-options';
    const DEST_PUB_META = 'destination_public_status';

    private static $guarding = false;

    public static function boot() {
        add_action('set_object_terms', array(self::class, 'on_set_object_terms'), 25, 6);
        add_action('save_post_tours-and-activities', array(self::class, 'on_save_tour'), 30, 3);
        if (function_exists('add_filter')) {
            add_filter('mad4b_scp_card_integrity_schema', array(self::class, 'provide_scp_schema'), 10, 2);
        }
    }

    /**
     * Activate destination_public_status = '1' on every attached destination term
     * and its taxonomy ancestors so JetEngine tour_related_gov never returns
     * "No data was found" on published tour cards.
     *
     * @param int[] $term_ids
     * @return int[] Term IDs updated.
     */

    public static function provide_scp_schema($schema, $cfg = array()) {
        if (!is_array($schema)) {
            $schema = array();
        }
        $pts = isset($schema['post_types']) && is_array($schema['post_types']) ? $schema['post_types'] : array();
        if (!in_array(self::POST_TYPE, $pts, true)) {
            $pts[] = self::POST_TYPE;
        }
        $schema['post_types']              = $pts;
        $schema['destination_taxonomy']    = self::DEST_TAX;
        $schema['duration_taxonomy']       = self::DUR_TAX;
        $schema['price_meta']              = 'start_price';
        $schema['destination_public_meta'] = self::DEST_PUB_META;
        return $schema;
    }

    public static function ensure_destination_terms_published(array $term_ids) {
        if (!function_exists('get_term_meta') || !function_exists('update_term_meta')) {
            return array();
        }
        $to_check = array();
        foreach ($term_ids as $tid) {
            $tid = (int) $tid;
            if ($tid < 1) {
                continue;
            }
            $to_check[$tid] = true;
            if (function_exists('get_ancestors')) {
                $ancs = get_ancestors($tid, self::DEST_TAX, 'taxonomy');
                if (is_array($ancs)) {
                    foreach ($ancs as $aid) {
                        $aid = (int) $aid;
                        if ($aid > 0) {
                            $to_check[$aid] = true;
                        }
                    }
                }
            }
        }

        $updated = array();
        foreach (array_keys($to_check) as $tid) {
            if ((string) get_term_meta($tid, self::DEST_PUB_META, true) !== '1') {
                update_term_meta($tid, self::DEST_PUB_META, '1');
                $updated[] = (int) $tid;
            }
        }
        return $updated;
    }

    /**
     * Resolve WPML default-language source tour ID and target post language.
     *
     * @param int $post_id
     * @return array{source_id:int,target_lang:string}
     */
    public static function resolve_wpml_source($post_id) {
        $post_id = (int) $post_id;
        if ($post_id < 1 || !function_exists('has_filter') || !has_filter('wpml_object_id')) {
            return array('source_id' => 0, 'target_lang' => '');
        }
        $default_lang = (string) apply_filters('wpml_default_language', null);
        if ($default_lang === '') {
            return array('source_id' => 0, 'target_lang' => '');
        }
        $src_id = (int) apply_filters('wpml_object_id', $post_id, self::POST_TYPE, false, $default_lang);
        if ($src_id < 1 || $src_id === $post_id) {
            return array('source_id' => 0, 'target_lang' => '');
        }
        $target_lang = '';
        if (has_filter('wpml_post_language_details')) {
            $details = apply_filters('wpml_post_language_details', null, $post_id);
            if (is_array($details) && !empty($details['language_code'])) {
                $target_lang = (string) $details['language_code'];
            }
        }
        return array('source_id' => $src_id, 'target_lang' => $target_lang);
    }

    /**
     * Inherit missing taxonomy terms from the WPML default-language source tour.
     *
     * @param int    $post_id
     * @param string $taxonomy
     * @return int[] Applied term IDs (empty if no change needed).
     */
    public static function inherit_missing_terms_from_wpml_source($post_id, $taxonomy) {
        $post_id = (int) $post_id;
        if ($post_id < 1 || !function_exists('wp_get_object_terms') || !function_exists('wp_set_object_terms')) {
            return array();
        }
        if (function_exists('taxonomy_exists') && !taxonomy_exists($taxonomy)) {
            return array();
        }
        $current = wp_get_object_terms($post_id, $taxonomy, array('fields' => 'ids'));
        if (is_array($current) && !empty($current)) {
            return array();
        }

        $wpml = self::resolve_wpml_source($post_id);
        if ($wpml['source_id'] < 1) {
            return array();
        }
        $src_terms = wp_get_object_terms($wpml['source_id'], $taxonomy, array('fields' => 'ids'));
        if (!is_array($src_terms) || empty($src_terms)) {
            return array();
        }

        $mapped = array();
        foreach ($src_terms as $stid) {
            $stid = (int) $stid;
            if ($stid < 1) {
                continue;
            }
            $tid = $stid;
            if ($wpml['target_lang'] !== '' && has_filter('wpml_object_id')) {
                $tr = (int) apply_filters('wpml_object_id', $stid, $taxonomy, true, $wpml['target_lang']);
                if ($tr > 0) {
                    $tid = $tr;
                }
            }
            $mapped[$tid] = $tid;
        }
        $mapped = array_values($mapped);
        if (empty($mapped)) {
            return array();
        }

        $prev = self::$guarding;
        self::$guarding = true;
        try {
            wp_set_object_terms($post_id, $mapped, $taxonomy, false);
        } finally {
            self::$guarding = $prev;
        }
        return $mapped;
    }

    public static function on_set_object_terms($object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids) {
        if (self::$guarding || (string) $taxonomy !== self::DEST_TAX) {
            return;
        }
        $post_id = (int) $object_id;
        if ($post_id < 1 || !function_exists('get_post') || !function_exists('wp_get_object_terms')) {
            return;
        }
        $post = get_post($post_id);
        if (!$post || !isset($post->post_type) || $post->post_type !== self::POST_TYPE || $post->post_status !== 'publish') {
            return;
        }
        $attached = wp_get_object_terms($post_id, self::DEST_TAX, array('fields' => 'ids'));
        if (is_array($attached) && !empty($attached)) {
            self::ensure_destination_terms_published($attached);
        }
    }

    public static function on_save_tour($post_id, $post = null, $update = false) {
        if (self::$guarding) {
            return;
        }
        $post_id = (int) $post_id;
        if ($post_id < 1) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (function_exists('wp_is_post_revision') && wp_is_post_revision($post_id)) {
            return;
        }
        if (!$post && function_exists('get_post')) {
            $post = get_post($post_id);
        }
        if (!$post || !isset($post->post_type) || $post->post_type !== self::POST_TYPE || $post->post_status !== 'publish') {
            return;
        }

        self::inherit_missing_terms_from_wpml_source($post_id, self::DUR_TAX);
        self::inherit_missing_terms_from_wpml_source($post_id, self::DEST_TAX);

        if (function_exists('wp_get_object_terms')) {
            $attached = wp_get_object_terms($post_id, self::DEST_TAX, array('fields' => 'ids'));
            if (is_array($attached) && !empty($attached)) {
                self::ensure_destination_terms_published($attached);
            }
        }
    }
}

add_action('plugins_loaded', array(MAD4B_Tour_Card_Integrity_Guard_V1::class, 'boot'), 42);
