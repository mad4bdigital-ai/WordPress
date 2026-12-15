<?php
/**
 * Dispatch native WPML Copy policy after the final entity/metadata event.
 * This adapter owns events, not field policies or translation storage.
 */
defined('ABSPATH') || exit;

final class WPML_Meta_ID_Mapper_Event_Sync {
    private $pending = [];
    private $busy = false;

    public function boot() {
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [$this, 'post_meta'], 999, 4);
        }
        foreach (['added_term_meta', 'updated_term_meta', 'deleted_term_meta'] as $hook) {
            add_action($hook, [$this, 'term_meta'], 999, 4);
        }
        add_action('wp_after_insert_post', [$this, 'post_saved'], 999, 4);
        add_action('created_term', [$this, 'term_created'], 999, 3);
        add_action('edited_term', [$this, 'term_saved'], 999, 3);
        add_action('wpml_set_element_language_details', [$this, 'language_linked'], 999, 1);
        add_action('shutdown', [$this, 'flush'], 1000);
    }

    private function enqueue($type, $element, $key = null, $linked = false, $created = false) {
        if ($this->busy || !defined('ICL_SITEPRESS_VERSION') || $element <= 0
            || !preg_match('/^(post|tax)_[a-zA-Z0-9_-]+$/D', $type)) {
            return;
        }
        $index = $type . ':' . (int) $element;
        if (!isset($this->pending[$index])) {
            $this->pending[$index] = ['type' => $type, 'id' => (int) $element,
                'all' => false, 'keys' => [], 'linked' => false, 'created' => false];
        }
        $event = &$this->pending[$index];
        if ($key === null) {
            $event['all'] = true;
        } elseif (is_string($key) && $key !== '') {
            $event['keys'][$key] = true;
        }
        $event['linked'] = $event['linked'] || $linked;
        $event['created'] = $event['created'] || $created;
    }

    private function post_type_for($id) {
        if (wp_is_post_revision($id) || wp_is_post_autosave($id)) {
            return '';
        }
        $post = get_post($id);
        return $post instanceof WP_Post && !in_array($post->post_status, ['trash', 'auto-draft'], true)
            ? 'post_' . $post->post_type : '';
    }

    public function post_meta($meta_ids, $post_id, $key, $value = null) {
        $this->enqueue($this->post_type_for((int) $post_id), (int) $post_id, $key);
    }

    public function term_meta($meta_ids, $term_id, $key, $value = null) {
        $term = get_term((int) $term_id);
        if ($term instanceof WP_Term) {
            $this->enqueue('tax_' . $term->taxonomy, (int) $term->term_taxonomy_id, $key);
        }
    }

    public function post_saved($post_id, $post, $update, $post_before = null) {
        $this->enqueue($this->post_type_for((int) $post_id), (int) $post_id);
    }

    public function term_created($term_id, $tt_id, $taxonomy) {
        $this->enqueue('tax_' . $taxonomy, (int) $tt_id, null, true, true);
    }

    public function term_saved($term_id, $tt_id, $taxonomy) {
        $this->enqueue('tax_' . $taxonomy, (int) $tt_id);
    }

    public function language_linked($args) {
        if (is_array($args) && isset($args['element_type'], $args['element_id'])
            && is_string($args['element_type'])) {
            $this->enqueue($args['element_type'], (int) $args['element_id'], null, true);
        }
    }

    private function family($type, $id) {
        $default = apply_filters('wpml_default_language', null);
        $trid = (int) apply_filters('wpml_element_trid', null, $id, $type);
        if (!$default || !$trid) {
            return null;
        }
        $rows = apply_filters('wpml_get_element_translations', null, $trid, $type);
        if (!is_array($rows) || count($rows) < 2) {
            return null;
        }
        $ids = []; $langs = []; $roots = [];
        foreach ($rows as $row) {
            if (!is_object($row) || empty($row->element_id) || empty($row->language_code)
                || !property_exists($row, 'source_language_code')) {
                return null;
            }
            $member = (int) $row->element_id;
            $lang = (string) $row->language_code;
            if ($member <= 0 || isset($ids[$member]) || isset($langs[$lang])) {
                return null;
            }
            if (strpos($type, 'post_') === 0) {
                if ($this->post_type_for($member) !== $type) {
                    return null;
                }
            } else {
                $taxonomy = substr($type, 4);
                $term = get_term_by('term_taxonomy_id', $member, $taxonomy);
                if (!($term instanceof WP_Term) || $term->taxonomy !== $taxonomy
                    || (int) $term->term_taxonomy_id !== $member) {
                    return null;
                }
            }
            $ids[$member] = true;
            $langs[$lang] = true;
            if ($row->source_language_code === null || $row->source_language_code === '') {
                $roots[] = [$member, $lang];
            }
        }
        return count($roots) === 1 && $roots[0][1] === $default && isset($ids[$id])
            ? ['root' => $roots[0][0], 'trid' => $trid] : null;
    }

    private function term_copy_event($event) {
        if ($event['all']) {
            return true;
        }
        global $sitepress;
        if (!defined('WPML_COPY_CUSTOM_FIELD') || !is_object($sitepress)
            || !method_exists($sitepress, 'core_tm')) {
            return false;
        }
        $factory = $sitepress->core_tm()->settings_factory();
        foreach (array_keys($event['keys']) as $key) {
            if ($factory->term_meta_setting($key)->status() === WPML_COPY_CUSTOM_FIELD) {
                return true;
            }
        }
        return false;
    }

    public function flush() {
        if ($this->busy || !$this->pending) {
            return;
        }
        $this->busy = true;
        $pending = $this->pending;
        $this->pending = [];
        try {
            $jobs = [];
            foreach ($pending as $event) {
                $family = $this->family($event['type'], $event['id']);
                if (!$family || (!$event['linked'] && $event['id'] !== $family['root'])) {
                    continue;
                }
                $term = strpos($event['type'], 'tax_') === 0;
                if ($term && !$this->term_copy_event($event)) {
                    continue;
                }
                $index = $event['type'] . ':' . $family['trid'];
                if (!isset($jobs[$index])) {
                    $jobs[$index] = ['type' => $event['type'], 'root' => $family['root'],
                        'all' => false, 'keys' => [], 'new' => []];
                }
                $job = &$jobs[$index];
                $job['all'] = $job['all'] || $event['all'];
                $job['keys'] += $event['keys'];
                if ($term && $event['created'] && $event['id'] !== $family['root']) {
                    $job['new'][$event['id']] = true;
                }
                unset($job);
            }
            foreach ($jobs as $job) {
                if (strpos($job['type'], 'post_') === 0) {
                    if ($job['all']) {
                        do_action('wpml_sync_all_custom_fields', $job['root']);
                    } else {
                        foreach (array_keys($job['keys']) as $key) {
                            do_action('wpml_sync_custom_field', $job['root'], $key);
                        }
                    }
                } else {
                    global $sitepress;
                    if (!is_object($sitepress) || !class_exists('WPML_Sync_Term_Meta_Action')
                        || !method_exists($sitepress, 'term_translations')) {
                        continue;
                    }
                    // Reuse WPML's Copy/Copy Once implementation; never infer
                    // policies from field names or copy arbitrary metadata.
                    $native_root = $sitepress->term_translations()->get_original_element($job['root']);
                    // WPML returns null for an original term, not its own ID.
                    if ($native_root && (int) $native_root !== $job['root']) {
                        continue;
                    }
                    if ($job['new']) {
                        foreach (array_keys($job['new']) as $target) {
                            if ((int) $sitepress->term_translations()->get_original_element($target) === $job['root']) {
                                (new WPML_Sync_Term_Meta_Action($sitepress, $target, true))->run();
                            }
                        }
                    } else {
                        (new WPML_Sync_Term_Meta_Action($sitepress, $job['root'], false))->run();
                    }
                }
            }
        } finally {
            $this->busy = false;
        }
    }
}
