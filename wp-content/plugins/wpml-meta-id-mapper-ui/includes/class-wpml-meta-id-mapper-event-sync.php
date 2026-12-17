<?php
/**
 * Dispatch native WPML Copy policy after the final entity/metadata event.
 * This adapter owns events, not field policies or translation storage.
 */
defined('ABSPATH') || exit;

final class WPML_Meta_ID_Mapper_Event_Sync {
    private const TERM_RECHECK = 'wpml_meta_id_mapper_term_copy_recheck_v1';
    private const POST_RECHECK = 'wpml_meta_id_mapper_post_copy_recheck_v1';
    private const RELATION_RECHECK = 'wpml_meta_id_mapper_relation_recheck_v1';
    private $pending = [];
    private $relation_pending = [];
    private $busy = false;

    private $mapper;

    public function __construct($mapper = null) {
        $this->mapper = $mapper;
    }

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
        add_action('jet-engine/relation/update/after', [$this, 'relation_updated'], 999, 4);
        add_action('jet-engine/relation/delete/after', [$this, 'relation_deleted'], 999, 4);
        add_action('jet-engine/relation/update-all-meta/after', [$this, 'relation_meta_updated'], 999, 4);
        add_action(self::TERM_RECHECK, [$this, 'recover_term_copy'], 10, 5);
        add_action(self::POST_RECHECK, [$this, 'recover_post_copy'], 10, 5);
        add_action(self::RELATION_RECHECK, [$this, 'recover_relation_observation'], 10, 5);
        add_action('shutdown', [$this, 'flush'], 1000);
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('wpml-mapper audit', [$this, 'cli_audit'], [
                'shortdesc' => 'Observe exact multilingual reconciliation scopes without writes.',
                'synopsis' => [['type' => 'assoc', 'name' => 'request', 'optional' => false]],
            ]);
        }
    }

    /**
     * Shared, site-bound audit batch for the existing reconciliation engine.
     * The CLI actor must have the existing administrator read scope.
     * No mutation commands, credential changes, or new authority.
     */
    public function audit_batch(array $request) {
        $report = ['contract' => 'wpml.mapper.audit-batch.v1', 'site' => home_url('/'),
            'state' => 'invalid_request', 'mutation_performed' => false,
            'write_qualified' => false, 'results' => []];
        if (!current_user_can('manage_options')) {
            $report['state'] = 'permission_denied';
            return $report;
        }
        if (($request['site'] ?? null) !== $report['site']
            || !is_array($request['scopes'] ?? null) || !$request['scopes']
            || array_values($request['scopes']) !== $request['scopes']) return $report;
        // Validate the whole request before any provider read.
        foreach ($request['scopes'] as $scope) {
            if (!is_array($scope) || !is_string($scope['kind'] ?? null)) return $report;
            $kind = $scope['kind'];
            if (in_array($kind, ['term', 'post'], true)) {
                $prefix = $kind === 'term' ? 'tax_' : 'post_';
                if (!is_string($scope['type'] ?? null)
                    || !preg_match('/^' . $prefix . '[a-zA-Z0-9_-]+$/D', $scope['type'])
                    || !is_int($scope['id'] ?? null) || $scope['id'] <= 0) return $report;
            } elseif ($kind === 'relation') {
                if (!is_int($scope['id'] ?? null) || $scope['id'] <= 0
                    || !is_string($scope['definition_sha256'] ?? null)
                    || !preg_match('/^[a-f0-9]{64}$/D', $scope['definition_sha256'])) return $report;
                foreach (['source', 'target'] as $side) {
                    if (!is_array($scope[$side] ?? null)) return $report;
                    foreach (['parent', 'child'] as $endpoint) {
                        if (!is_int($scope[$side][$endpoint] ?? null) || $scope[$side][$endpoint] <= 0) return $report;
                    }
                }
            } elseif ($kind !== 'providers') return $report;
        }
        foreach ($request['scopes'] as $index => $scope) {
            $kind = $scope['kind'];
            try {
                if ($kind === 'term') {
                    $result = $this->audit_term_copy_family($scope['type'], $scope['id']);
                } elseif ($kind === 'post') {
                    $result = $this->audit_post_copy_family($scope['type'], $scope['id']);
                } elseif ($kind === 'relation') {
                    $result = $this->audit_relation_metadata_pair($scope['id'], $scope['definition_sha256'], $scope['source'], $scope['target']);
                } else {
                    $result = ['state' => 'provider_inventory_observation',
                        'relations' => WPML_Meta_ID_Mapper_Provider_Schema::relations(),
                        'non_post_storage' => WPML_Meta_ID_Mapper_Provider_Schema::non_post_storage()];
                }
            } catch (Throwable $e) {
                $result = ['state' => 'scope_observation_failed'];
            }
            // Echo only the validated identity, not arbitrary caller data.
            $identity = ['kind' => $kind];
            if ($kind === 'term' || $kind === 'post') {
                $identity += ['type' => $scope['type'], 'id' => $scope['id']];
            } elseif ($kind === 'relation') {
                $identity += ['id' => $scope['id'], 'definition_sha256' => $scope['definition_sha256'],
                    'source' => ['parent' => $scope['source']['parent'], 'child' => $scope['source']['child']],
                    'target' => ['parent' => $scope['target']['parent'], 'child' => $scope['target']['child']]];
            }
            $report['results'][] = ['scope_index' => $index, 'kind' => $kind,
                'scope' => $identity, 'observation' => $result, 'write_qualified' => false];
        }
        // A completed batch is not a successful repair or proof of storage.
        $report['state'] = 'observations_returned';
        return $report;
    }

    /** Read-only JSON command for the site's currently authorized CLI actor. */
    public function cli_audit($args, $assoc) {
        $request = isset($assoc['request']) && is_string($assoc['request'])
            ? json_decode($assoc['request'], true) : null;
        if (!is_array($request)) {
            WP_CLI::error('A JSON request with exact site and audit scopes is required.');
            return;
        }
        $report = $this->audit_batch($request);
        WP_CLI::line(wp_json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($report['state'] !== 'observations_returned') WP_CLI::halt(1);
    }

    // JetEngine emits these actions before its final cache cleanup.
    // Retain scope only, never infer success from an after-hook or its item ID.
    public function relation_updated($parent, $child, $item, $relation) {
        $this->queue_relation('edge_update', $parent, $child, $relation);
    }

    public function relation_deleted($parent, $child, $clear_meta, $relation) {
        $this->queue_relation('edge_delete', $parent, $child, $relation);
    }

    public function relation_meta_updated($parent, $child, $meta, $relation) {
        $this->queue_relation('metadata_update', $parent, $child, $relation);
    }

    private function relation_id($value, $wildcard = false) {
        if ($wildcard && $value === false) return false;
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)
            || (int) $value <= 0 || (string) (int) $value !== (string) $value) return null;
        return (int) $value;
    }

    private function queue_relation($event, $parent, $child, $relation) {
        if ($this->busy || !defined('ICL_SITEPRESS_VERSION') || !function_exists('jet_engine')
            || !is_object($relation) || !is_callable([$relation, 'get_id'])) return;
        $id = $this->relation_id($relation->get_id());
        $parent = $this->relation_id($parent, $event === 'edge_delete');
        $child = $this->relation_id($child, $event === 'edge_delete');
        if ($id === null || $parent === null || $child === null) return;
        $manager = jet_engine()->relations ?? null;
        if (!is_object($manager) || !is_callable([$manager, 'get_active_relations'])
            || $manager->get_active_relations($id) !== $relation) return;
        $key = $id . ':' . ($parent === false ? '*' : $parent) . ':' . ($child === false ? '*' : $child);
        if (!isset($this->relation_pending[$key])) {
            $this->relation_pending[$key] = ['relation_id' => $id, 'parent_id' => $parent,
                'child_id' => $child, 'events' => [], 'instance' => $relation];
        }
        $this->relation_pending[$key]['events'][$event] = true;
        $this->schedule_relation_recheck($id, $parent, $child, $relation);
    }

    private function schedule_relation_recheck($id, $parent, $child, $relation) {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')
            || !class_exists('WPML_Meta_ID_Mapper_Provider_Schema')) return;
        $report = WPML_Meta_ID_Mapper_Provider_Schema::relations();
        $rows = array_column($report['relations'], null, 'relation_id');
        $row = $rows[$id] ?? [];
        $digest = $row['definition_sha256'] ?? null;
        // Never persist a PHP object, raw metadata or a provider write intent.
        if (empty($row['runtime_registered']) || !is_string($digest)
            || !preg_match('/^[a-f0-9]{64}$/D', $digest)) return;
        $args = [home_url('/'), $id, $parent, $child, $digest];
        if (wp_next_scheduled(self::RELATION_RECHECK, $args) !== false) return;
        if (wp_schedule_single_event(time() + 60, self::RELATION_RECHECK, $args) !== true
            && wp_next_scheduled(self::RELATION_RECHECK, $args) === false) {
            do_action('wpml_meta_id_mapper_relation_recovery_required', [
                'state' => 'schedule_unconfirmed', 'relation_id' => $id,
                'parent_id' => $parent, 'child_id' => $child,
                'definition_sha256' => $digest, 'write_qualified' => false,
            ]);
        }
    }

    public function recover_relation_observation($site, $id, $parent, $child, $digest) {
        if ($this->busy || !defined('ICL_SITEPRESS_VERSION') || $site !== home_url('/')
            || $this->relation_id($id) === null || $this->relation_id($parent, true) === null
            || $this->relation_id($child, true) === null || !is_string($digest)
            || !preg_match('/^[a-f0-9]{64}$/D', $digest)
            || !function_exists('jet_engine') || !class_exists('WPML_Meta_ID_Mapper_Provider_Schema')) return;
        $id = (int) $id;
        $parent = $this->relation_id($parent, true);
        $child = $this->relation_id($child, true);
        $report = WPML_Meta_ID_Mapper_Provider_Schema::relations();
        $rows = array_column($report['relations'], null, 'relation_id');
        $row = $rows[$id] ?? [];
        $manager = jet_engine()->relations ?? null;
        $relation = is_object($manager) && is_callable([$manager, 'get_active_relations'])
            ? $manager->get_active_relations($id) : null;
        if (!is_object($relation) || empty($row['runtime_registered'])
            || ($row['definition_sha256'] ?? null) !== $digest) {
            do_action('wpml_meta_id_mapper_relation_recovery_required', [
                'state' => 'definition_or_provider_changed', 'relation_id' => $id,
                'parent_id' => $parent, 'child_id' => $child,
                'definition_sha256' => $digest, 'write_qualified' => false,
            ]);
            return;
        }
        $this->busy = true;
        try {
            $this->flush_relation_observations([[
                'relation_id' => $id, 'parent_id' => $parent, 'child_id' => $child,
                'events' => ['scheduled_recheck' => true], 'instance' => $relation,
            ]]);
        } finally {
            $this->busy = false;
        }
    }

    /**
     * Compare both native read directions after the provider's cache cleanup.
     * Filtered provider reads are evidence, not independent storage proof.
     * Never expand a wildcard deletion into arbitrary edge operations.
     */
    private function observe_relation_edge($relation, $parent, $child) {
        $result = ['state' => 'provider_read_unavailable', 'present' => null];
        if ($parent === false || $child === false) {
            $result['state'] = 'bulk_scope_requires_inventory';
            return $result;
        }
        if (!is_callable([$relation, 'get_children']) || !is_callable([$relation, 'get_parents'])) {
            return $result;
        }
        try {
            $children = $relation->get_children($parent, 'ids');
            $parents = $relation->get_parents($child, 'ids');
            if (!is_array($children) || !is_array($parents)) return $result;
            $normalized = [];
            foreach ([$children, $parents] as $list) {
                $ids = [];
                foreach ($list as $item) {
                    $id = $this->relation_id($item);
                    if ($id === null || isset($ids[$id])) {
                        $result['state'] = 'provider_read_ambiguous';
                        return $result;
                    }
                    $ids[$id] = true;
                }
                $normalized[] = $ids;
            }
            $forward = isset($normalized[0][$child]);
            $reverse = isset($normalized[1][$parent]);
            if ($forward !== $reverse) {
                $result['state'] = 'provider_read_direction_conflict';
                return $result;
            }
            return ['state' => 'provider_directions_agree', 'present' => $forward];
        } catch (Throwable $e) {
            // Do not expose vendor exception details or claim missing edges.
            return $result;
        }
    }

    // A relation may join shared commercial entities or translated content.
    // An ID match alone is not proof that two relation endpoints correspond.
    private function observe_endpoint_pair(array $endpoint, $source, $target) {
        $type = $endpoint['object_type'] ?? '';
        $kind = $endpoint['kind'] ?? '';
        $scope = $endpoint['scope'] ?? '';
        if (!is_int($source) || !is_int($target) || $source <= 0 || $target <= 0
            || !in_array($scope, ['translated', 'shared'], true)) return null;
        if ($kind === 'posts') {
            $element_type = 'post_' . $type;
            if ($this->post_type_for($source) !== $element_type || $this->post_type_for($target) !== $element_type) return null;
            $a = $source; $b = $target;
        } elseif ($kind === 'terms') {
            $element_type = 'tax_' . $type;
            $s = $this->raw_term_identity($source, $type); $t = $this->raw_term_identity($target, $type);
            if (!($s instanceof WP_Term) || !($t instanceof WP_Term)
                || $s->taxonomy !== $type || $t->taxonomy !== $type) return null;
            $a = (int) $s->term_taxonomy_id; $b = (int) $t->term_taxonomy_id;
        } else return null;
        if ($scope === 'shared') return $source === $target ? ['scope' => 'shared'] : null;
        if ($a === $b) return null;
        $family = $this->family($element_type, $a);
        if (!$family || $family['root'] !== $a || !in_array($b, $family['members'], true)
            || $this->family($element_type, $b) !== $family) return null;
        $lang = apply_filters('wpml_element_language_details', null, ['element_id' => $b, 'element_type' => $element_type]);
        if (!is_object($lang) || !is_string($lang->language_code ?? null) || $lang->language_code === ''
            || $lang->language_code === apply_filters('wpml_default_language', null)) return null;
        return ['scope' => 'translated', 'trid' => $family['trid'], 'language' => $lang->language_code];
    }

    /**
     * Read-only comparison of two explicitly supplied relation edges.
     * Differences are observations, not proof of Copy policy or storage drift.
     * Do not expose raw metadata, infer missing edges, or access user/CCT endpoints.
     */
    public function audit_relation_metadata_pair($id, $digest, array $source, array $target) {
        $report = ['contract' => 'wpml.mapper.relation-meta-observation.v1', 'state' => 'identity_unresolved',
            'write_qualified' => false, 'mutation_performed' => false, 'snapshot_atomic' => false,
            'translation_policy_verified' => false, 'physical_storage_verified' => false,
            'fields_checked' => 0, 'differences' => []];
        if (!defined('ICL_SITEPRESS_VERSION') || !is_int($id) || $id <= 0
            || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)
            || !function_exists('jet_engine') || !class_exists('WPML_Meta_ID_Mapper_Provider_Schema')) return $report;
        try {
            $inventory = WPML_Meta_ID_Mapper_Provider_Schema::relations();
            $rows = array_column($inventory['relations'], null, 'relation_id');
            $row = $rows[$id] ?? [];
            if (empty($row['runtime_registered']) || ($row['definition_sha256'] ?? null) !== $digest) return $report;
            $endpoints = [];
            foreach (['parent', 'child'] as $role) {
                $endpoints[$role] = $this->observe_endpoint_pair($row[$role] ?? [], $source[$role] ?? null, $target[$role] ?? null);
                if (!$endpoints[$role]) return $report;
            }
            $langs = array_values(array_unique(array_filter(array_column($endpoints, 'language'))));
            if (count($langs) !== 1) return $report;
            $manager = jet_engine()->relations ?? null;
            $relation = is_object($manager) && is_callable([$manager, 'get_active_relations']) ? $manager->get_active_relations($id) : null;
            $report['state'] = 'provider_read_unavailable';
            if (!is_object($relation) || !is_callable([$relation, 'get_all_meta'])
                || !is_callable([$relation, 'get_meta_fields'])) return $report;
            $report['source_edge'] = $this->observe_relation_edge($relation, $source['parent'], $source['child']);
            $report['target_edge'] = $this->observe_relation_edge($relation, $target['parent'], $target['child']);
            if ($report['source_edge']['present'] !== true || $report['target_edge']['present'] !== true) {
                $report['state'] = 'edge_presence_unresolved';
                return $report;
            }
            $fields = $relation->get_meta_fields();
            if (!is_array($fields)) return $report;
            $keys = [];
            foreach ($fields as $field) {
                $name = is_array($field) ? ($field['name'] ?? null) : null;
                if (!is_string($name) || $name === '' || isset($keys[$name])) {
                    $report['state'] = 'metadata_schema_ambiguous';
                    return $report;
                }
                $keys[$name] = true;
            }
            $a = $relation->get_all_meta($source['parent'], $source['child']);
            $b = $relation->get_all_meta($target['parent'], $target['child']);
            if (!is_array($a) || !is_array($b)) return $report;
            foreach ($keys as $key => $unused) {
                $report['fields_checked']++;
                $has_a = array_key_exists($key, $a); $has_b = array_key_exists($key, $b);
                if ($has_a === $has_b && (!$has_a || $a[$key] === $b[$key])) continue;
                $report['differences'][] = ['meta_key' => $key, 'state' => !$has_b ? 'target_missing_observed' :
                    (!$has_a ? 'target_only_observed' : 'value_difference_observed')];
            }
            $report['unregistered_keys_observed'] = count(array_diff_key($a + $b, $keys));
            $latest = WPML_Meta_ID_Mapper_Provider_Schema::relations();
            $latest_rows = array_column($latest['relations'], null, 'relation_id');
            if (($latest_rows[$id] ?? null) !== $row || $manager->get_active_relations($id) !== $relation
                || $relation->get_meta_fields() !== $fields
                || $this->observe_endpoint_pair($row['parent'], $source['parent'], $target['parent']) !== $endpoints['parent']
                || $this->observe_endpoint_pair($row['child'], $source['child'], $target['child']) !== $endpoints['child']) {
                $report['state'] = 'identity_or_schema_changed_during_observation';
                return $report;
            }
            $report['state'] = 'metadata_observed_policy_review_required';
            return $report;
        } catch (Throwable $e) {
            $report['state'] = 'provider_observation_failed';
            return $report;
        }
    }

    private function flush_relation_observations($pending) {
        if (!$pending || !function_exists('jet_engine')
            || !class_exists('WPML_Meta_ID_Mapper_Provider_Schema')) return;
        $report = WPML_Meta_ID_Mapper_Provider_Schema::relations();
        $definitions = array_column($report['relations'], null, 'relation_id');
        $manager = jet_engine()->relations ?? null;
        if (!is_object($manager) || !is_callable([$manager, 'get_active_relations'])) return;
        foreach ($pending as $event) {
            $id = $event['relation_id'];
            $relation = $event['instance'];
            $row = $definitions[$id] ?? null;
            if (!$row || empty($row['runtime_registered']) || $manager->get_active_relations($id) !== $relation) continue;
            unset($event['instance']);
            $event['events'] = array_keys($event['events']);
            $event['definition_sha256'] = $row['definition_sha256'] ?? null;
            $event['definition_state'] = $row['state'];
            $event['contract'] = 'wpml.mapper.relation-event-observation.v1';
            $event['scope'] = ($event['parent_id'] === false || $event['child_id'] === false) ? 'bulk' : 'exact_edge';
            $event['state'] = 'RECONCILIATION_REVIEW_REQUIRED';
            $event['mutation_performed'] = false;
            $event['write_qualified'] = false;
            $event['edge_readback_verified'] = false;
            $event['provider_edge_observation'] = $this->observe_relation_edge($relation, $event['parent_id'], $event['child_id']);
            // No raw metadata, no expansion of wildcard deletes and no writes.
            // Native storage/policy owners must qualify the final state separately.
            do_action('wpml_meta_id_mapper_relation_review_required', $event);
        }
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

    /**
     * Use the existing site's native persistent scheduler. Retain only
     * a source-family identity and field key, never an old field value.
     * Recovery re-evaluates current Copy policy, never Copy Once.
     */
    private function schedule_term_copy_recheck($type, $id, $key) {
        if ($this->busy || !defined('ICL_SITEPRESS_VERSION') || !is_string($key) || $key === ''
            || !function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) return;
        if (!$this->term_copy_event(['all' => false, 'keys' => [$key => true]])) return;
        $family = $this->family($type, $id);
        if (!$family || $family['root'] !== $id) return;
        $args = [home_url('/'), $type, $id, $family['trid'], $key];
        if (wp_next_scheduled(self::TERM_RECHECK, $args) !== false) return;
        if (wp_schedule_single_event(time() + 60, self::TERM_RECHECK, $args) !== true
            && wp_next_scheduled(self::TERM_RECHECK, $args) === false) {
            do_action('wpml_meta_id_mapper_term_recovery_required', [
                'state' => 'schedule_unconfirmed', 'element_type' => $type,
                'source_element_id' => $id, 'trid' => $family['trid'],
                'meta_key' => $key, 'write_qualified' => false,
            ]);
        }
    }

    public function recover_term_copy($site, $type, $id, $trid, $key) {
        if ($this->busy || !defined('ICL_SITEPRESS_VERSION') || $site !== home_url('/')
            || !is_string($type) || !preg_match('/^tax_[a-zA-Z0-9_-]+$/D', $type)
            || !is_int($id) || $id <= 0 || !is_int($trid) || $trid <= 0
            || !is_string($key) || $key === '') return;
        $family = $this->family($type, $id);
        if (!$family || $family['root'] !== $id || $family['trid'] !== $trid) return;
        if (!$this->term_copy_event(['all' => false, 'keys' => [$key => true]])) return;
        global $sitepress;
        if (!is_object($sitepress) || !class_exists('WPML_Sync_Term_Meta_Action')
            || !method_exists($sitepress, 'term_translations')) return;
        $native_root = $sitepress->term_translations()->get_original_element($id);
        if ($native_root && (int) $native_root !== $id) return;
        $this->busy = true;
        try {
            // Native WPML remains the owner of Copy semantics.
            // This invocation is not a storage verification receipt.
            (new WPML_Sync_Term_Meta_Action($sitepress, $id, false))->run();
        } finally {
            $this->busy = false;
        }
    }

    // The native Copy action still evaluates its own effective field policy.
    // The persisted preference is only a conservative recovery precondition.
    private function configured_post_copy($key) {
        if (!defined('WPML_COPY_CUSTOM_FIELD') || !is_string($key) || $key === '') return false;
        $settings = get_option('icl_sitepress_settings', []);
        $value = $settings['translation-management']['custom_fields_translation'][$key] ?? null;
        return (is_int($value) || is_string($value))
            && (string) $value === (string) WPML_COPY_CUSTOM_FIELD;
    }

    private function schedule_post_copy_recheck($type, $id, $key) {
        if ($this->busy || !defined('ICL_SITEPRESS_VERSION') || !$this->configured_post_copy($key)
            || !function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) return;
        $family = $this->family($type, $id);
        if (!$family || $family['root'] !== $id) return;
        $args = [home_url('/'), $type, $id, $family['trid'], $key];
        if (wp_next_scheduled(self::POST_RECHECK, $args) !== false) return;
        if (wp_schedule_single_event(time() + 60, self::POST_RECHECK, $args) !== true
            && wp_next_scheduled(self::POST_RECHECK, $args) === false) {
            do_action('wpml_meta_id_mapper_post_recovery_required', [
                'state' => 'schedule_unconfirmed', 'element_type' => $type,
                'source_element_id' => $id, 'trid' => $family['trid'],
                'meta_key' => $key, 'write_qualified' => false,
            ]);
        }
    }

    public function recover_post_copy($site, $type, $id, $trid, $key) {
        if ($this->busy || !defined('ICL_SITEPRESS_VERSION') || $site !== home_url('/')
            || !is_string($type) || !preg_match('/^post_[a-zA-Z0-9_-]+$/D', $type)
            || !is_int($id) || $id <= 0 || !is_int($trid) || $trid <= 0
            || !$this->configured_post_copy($key)) return;
        $family = $this->family($type, $id);
        if (!$family || $family['root'] !== $id || $family['trid'] !== $trid) return;
        if (!has_action('wpml_sync_custom_field')) {
            do_action('wpml_meta_id_mapper_post_recovery_required', [
                'state' => 'native_copy_action_unavailable', 'element_type' => $type,
                'source_element_id' => $id, 'trid' => $trid,
                'meta_key' => $key, 'write_qualified' => false,
            ]);
            return;
        }
        $this->busy = true;
        try {
            do_action('wpml_sync_custom_field', $id, $key);
        } finally {
            $this->busy = false;
        }
    }

    public function post_meta($meta_ids, $post_id, $key, $value = null) {
        $id = (int) $post_id;
        $type = $this->post_type_for($id);
        $this->enqueue($type, $id, $key);
        if ($type !== '') $this->schedule_post_copy_recheck($type, $id, $key);
    }

    public function term_meta($meta_ids, $term_id, $key, $value = null) {
        $term = $this->raw_term_identity((int) $term_id);
        if ($term instanceof WP_Term) {
            $type = 'tax_' . $term->taxonomy;
            $id = (int) $term->term_taxonomy_id;
            $this->enqueue($type, $id, $key);
            $this->schedule_term_copy_recheck($type, $id, $key);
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

    // WPML's get_term/get_term_by filters can substitute the current-language
    // term. Identity checks must not use those presentation-layer lookups.
    private function raw_term_identity($term_id, $taxonomy = null) {
        if (!is_int($term_id) || $term_id <= 0 || !is_callable(['WP_Term', 'get_instance'])) return null;
        try {
            $term = WP_Term::get_instance($term_id, $taxonomy);
            return $term instanceof WP_Term && (int) $term->term_id === $term_id
                && (int) $term->term_taxonomy_id > 0 && is_string($term->taxonomy)
                && $term->taxonomy !== '' && ($taxonomy === null || $term->taxonomy === $taxonomy)
                ? $term : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function raw_term_for_ttid($ttid, $taxonomy) {
        global $sitepress;
        if (!is_int($ttid) || $ttid <= 0 || !is_object($sitepress)
            || !is_callable([$sitepress, 'term_translations'])) return null;
        try {
            $provider = $sitepress->term_translations();
            if (!is_object($provider) || !is_callable([$provider, 'adjust_term_id_for_ttid'])) return null;
            $mapped = $provider->adjust_term_id_for_ttid($ttid);
            if ((!is_int($mapped) && !(is_string($mapped) && ctype_digit($mapped))) || (int) $mapped <= 0) return null;
            $term = $this->raw_term_identity((int) $mapped, $taxonomy);
            return $term && (int) $term->term_taxonomy_id === $ttid ? $term : null;
        } catch (Throwable $e) {
            return null;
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
        $ids = []; $langs = []; $roots = []; $term_ids = [];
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
            } elseif (strpos($type, 'tax_') === 0) {
                $term = $this->raw_term_for_ttid($member, substr($type, 4));
                if (!$term || in_array((int) $term->term_id, $term_ids, true)) return null;
                $term_ids[$member] = (int) $term->term_id;
            } else {
                return null;
            }
            $ids[$member] = true;
            $langs[$lang] = true;
            if ($row->source_language_code === null || $row->source_language_code === '') {
                $roots[] = [$member, $lang];
            }
        }
        return count($roots) === 1 && $roots[0][1] === $default && isset($ids[$id])
            ? ['root' => $roots[0][0], 'trid' => $trid, 'members' => array_keys($ids)]
                + ($term_ids ? ['term_ids' => $term_ids] : []) : null;
    }

    /**
     * Read-only post Copy observation. Configured preference is not proof
     * of effective native policy, and unknown filters are never executed
     * to simulate a write. No report contains source or target values.
     */
    public function audit_post_copy_family($type, $id) {
        $report = ['contract' => 'wpml.mapper.post-copy-drift.v1',
            'state' => 'family_unresolved', 'write_qualified' => false,
            'mutation_performed' => false, 'snapshot_atomic' => false,
            'effective_policy_verified' => false,
            'fields_checked' => 0, 'comparisons' => 0, 'issues' => [], 'holds' => [],
            'storage_readback' => 'unavailable', 'repair_candidate' => 'not_qualified'];
        if (!defined('ICL_SITEPRESS_VERSION') || !is_string($type)
            || !preg_match('/^post_[a-zA-Z0-9_-]+$/D', $type)
            || !is_int($id) || $id <= 0) return $report;
        $family = $this->family($type, $id);
        if (!$family) return $report;
        $report['trid'] = $family['trid'];
        $report['source_element_id'] = $family['root'];
        $report['member_count'] = count($family['members']);
        $report['state'] = 'mapper_unavailable';
        if (!($this->mapper instanceof WPML_Meta_ID_Mapper_UI)
            || !class_exists('WPML_Meta_ID_Mapper_Provider_Schema')) return $report;
        try {
            $post_type = substr($type, 5);
            $schema = WPML_Meta_ID_Mapper_Provider_Schema::fields($post_type);
            $settings = get_option('icl_sitepress_settings', []);
            $preferences = $settings['translation-management']['custom_fields_translation'] ?? null;
            if (!is_array($preferences) || !defined('WPML_COPY_CUSTOM_FIELD')) {
                $report['state'] = 'configured_policy_unavailable';
                return $report;
            }
            $keys = []; $languages = []; $stored_rows = []; $storage_complete = true;
            $report['state'] = 'metadata_observation_unavailable';
            foreach ($family['members'] as $member) {
                $rows = get_post_meta($member);
                if (!is_array($rows)) return $report;
                foreach ($rows as $key => $values) {
                    if (!is_string($key) || $key === '' || !is_array($values)) return $report;
                    $keys[$key] = true;
                }
                $stored = $this->read_storage_rows('post', $member);
                if ($stored === null) {
                    $storage_complete = false;
                } else {
                    foreach ($rows as &$values) {
                        foreach ($values as $value) {
                            if (!is_string($value)) {
                                $report['state'] = 'metadata_representation_unresolved';
                                return $report;
                            }
                        }
                        sort($values, SORT_STRING);
                    }
                    unset($values);
                    ksort($rows, SORT_STRING);
                    if ($rows !== $stored) {
                        $report['state'] = 'storage_readback_conflict';
                        $report['storage_readback'] = 'conflict';
                        return $report;
                    }
                    $stored_rows[$member] = $stored;
                }
                $details = apply_filters('wpml_element_language_details', null, [
                    'element_id' => $member, 'element_type' => $type,
                ]);
                if (!is_object($details) || !is_string($details->language_code ?? null)
                    || $details->language_code === '') return $report;
                $languages[$member] = $details->language_code;
            }
            if (count(array_unique($languages)) !== count($languages)
                || $languages[$family['root']] !== apply_filters('wpml_default_language', null)) {
                $report['state'] = 'family_language_conflict';
                return $report;
            }
            foreach (array_keys($keys) as $key) {
                $preference = $preferences[$key] ?? null;
                if ((!is_string($preference) && !is_int($preference))
                    || (string) $preference !== (string) WPML_COPY_CUSTOM_FIELD) continue;
                $report['fields_checked']++;
                $source = get_post_meta($family['root'], $key, false);
                if (is_string($source) && ($stored_rows[$family['root']][$key] ?? null) === [$source]) $source = [$source];
                if (!is_array($source)) return $report;
                if (isset($stored_rows[$family['root']]) && !$this->post_meta_values_match_storage($source, $stored_rows[$family['root']][$key] ?? [])) {
                    $report['state'] = 'storage_readback_conflict';
                    $report['storage_readback'] = 'conflict';
                    return $report;
                }
                foreach ($family['members'] as $member) {
                    if ($member === $family['root']) continue;
                    $target = get_post_meta($member, $key, false);
                    if (is_string($target) && ($stored_rows[$member][$key] ?? null) === [$target]) $target = [$target];
                    if (!is_array($target)) return $report;
                    if (isset($stored_rows[$member]) && !$this->post_meta_values_match_storage($target, $stored_rows[$member][$key] ?? [])) {
                        $report['state'] = 'storage_readback_conflict';
                        $report['storage_readback'] = 'conflict';
                        return $report;
                    }
                    $projection = $this->mapper->inspect_post_copy_projection(
                        $post_type, $key, $source, $languages[$member], $schema
                    );
                    $base = ['target_element_id' => $member, 'meta_key' => $key,
                        'projection' => $projection['state']];
                    if (!isset($projection['values'])) {
                        $report['holds'][] = $base;
                        continue;
                    }
                    // Compare metadata-row multisets without destroying
                    // the internal shape or order of a serialized array.
                    $expected = array_map('serialize', $projection['values']);
                    $actual = array_map('serialize', $target);
                    sort($expected, SORT_STRING);
                    sort($actual, SORT_STRING);
                    $report['comparisons']++;
                    if ($expected !== $actual) {
                        $report['issues'][] = $base + ['state' => !$target ? 'target_missing' :
                            (!$source ? 'target_only' : 'value_divergent')];
                    }
                }
            }
            $latest = get_option('icl_sitepress_settings', []);
            if ($this->family($type, $id) !== $family
                || ($latest['translation-management']['custom_fields_translation'] ?? null) !== $preferences
                || WPML_Meta_ID_Mapper_Provider_Schema::fields($post_type) !== $schema) {
                $report['state'] = 'identity_or_policy_changed_during_observation';
                return $report;
            }
            if ($storage_complete) {
                foreach ($stored_rows as $member => $snapshot) {
                    if ($this->read_storage_rows('post', $member) !== $snapshot) {
                        $report['state'] = 'storage_changed_during_observation';
                        $report['storage_readback'] = 'conflict';
                        return $report;
                    }
                }
                // A physical match does not prove effective WPML policy or
                // qualify a write to provider-owned custom storage.
                $report['storage_readback'] = 'api_and_storage_agree';
            }
            $report['state'] = !$report['fields_checked'] ? 'no_configured_copy_fields_observed' :
                ($report['holds'] ? 'partial_projection_observation' :
                ($report['issues'] ? 'copy_difference_observed' : 'no_copy_difference_observed'));
            return $report;
        } catch (Throwable $e) {
            $report['state'] = 'provider_observation_failed';
            return $report;
        }
    }

    /**
     * Scope-limited, read-only drift evidence for a native WPML term family.
     * Compare the persisted Copy representation, not translated text or
     * inferred reference IDs. A missing value and an empty value differ.
     * No scheduling, metadata mutation or raw value export.
     */
    private function post_meta_values_match_storage(array $values, array $stored) {
        if (!function_exists('maybe_serialize')) return false;
        $encoded = [];
        foreach ($values as $value) {
            if (!is_string($value) && !is_array($value)) return false;
            $raw = maybe_serialize($value);
            if (!is_string($raw)) return false;
            $encoded[] = $raw;
        }
        sort($encoded, SORT_STRING);
        return $encoded === $stored;
    }

    private function read_term_storage_rows($term_id) {
        return $this->read_storage_rows('term', $term_id);
    }

    private function read_storage_rows($kind, $id) {
        global $wpdb;
        if (!is_object($wpdb) || !defined('ARRAY_A') || !in_array($kind, ['post', 'term'], true)
            || !is_callable([$wpdb, 'prepare']) || !is_callable([$wpdb, 'get_results'])) return null;
        $table = $kind === 'post' ? ($wpdb->postmeta ?? null) : ($wpdb->termmeta ?? null);
        if (!is_string($table) || !preg_match('/^[a-zA-Z0-9_]+$/D', $table)) return null;
        $column = $kind === 'post' ? 'post_id' : 'term_id';
        $query = $wpdb->prepare("SELECT meta_key, meta_value FROM {$table} WHERE {$column} = %d", $id);
        if (!is_string($query) || $query === '') return null;
        $rows = $wpdb->get_results($query, ARRAY_A);
        if (!is_array($rows) || !empty($wpdb->last_error)) return null;
        $out = [];
        foreach ($rows as $row) {
            if (!is_string($row['meta_key'] ?? null) || $row['meta_key'] === ''
                || !array_key_exists('meta_value', $row)
                || (!is_string($row['meta_value']) && !($kind === 'term' && $row['meta_value'] === null))) return null;
            $out[$row['meta_key']][] = $row['meta_value'];
        }
        foreach ($out as &$values) sort($values, SORT_STRING);
        unset($values);
        ksort($out, SORT_STRING);
        return $out;
    }

    /**
     * WPML's public term sync action is family-wide: its field-level sync is
     * private and can remove target rows. Qualify its exact native footprint
     * before issuing a missing-only review preview. This is not a write lock.
     */
    private function observe_native_term_copy_scope($sitepress, $factory, array $family, array $term_ids, array $observed_policies) {
        $result = ['state' => 'native_scope_unavailable', 'copy_policies' => []];
        $provider = $sitepress->term_translations();
        if (!is_object($provider) || !is_callable([$provider, 'get_element_translations'])
            || !is_callable([$provider, 'adjust_term_id_for_ttid'])
            || !is_callable([$factory, 'get_term_meta_keys'])) return $result;
        $targets = $provider->get_element_translations($family['root'], false, true);
        $keys = $factory->get_term_meta_keys();
        if (!is_array($targets) || !is_array($keys)) return $result;
        $native_ids = [];
        foreach ($targets as $target) {
            if ((!is_int($target) && !(is_string($target) && ctype_digit($target)))
                || (int) $target <= 0 || isset($native_ids[(int) $target])) return $result;
            $native_ids[(int) $target] = true;
        }
        // Some native versions include the source itself; it is a no-op
        // target, but its term-ID mapping still needs to agree.
        unset($native_ids[$family['root']]);
        $expected = array_values(array_diff($family['members'], [$family['root']]));
        $actual = array_keys($native_ids);
        sort($expected, SORT_NUMERIC);
        sort($actual, SORT_NUMERIC);
        if ($actual !== $expected) {
            $result['state'] = 'native_translation_scope_conflict';
            return $result;
        }
        foreach ($term_ids as $ttid => $term_id) {
            $mapped = $provider->adjust_term_id_for_ttid($ttid);
            if ((!is_int($mapped) && !(is_string($mapped) && ctype_digit($mapped))) || (int) $mapped !== $term_id) {
                $result['state'] = 'native_term_id_mapping_conflict';
                return $result;
            }
        }
        $policies = [];
        foreach ($keys as $key) {
            if (!is_string($key) || $key === '' || isset($policies[$key])) return $result;
            $setting = $factory->term_meta_setting($key);
            if (!is_object($setting) || !is_callable([$setting, 'status'])) return $result;
            $status = $setting->status();
            if (!is_int($status)) return $result;
            $policies[$key] = $status;
        }
        foreach ($observed_policies as $key => $status) {
            if (($status === WPML_COPY_CUSTOM_FIELD && !array_key_exists($key, $policies))
                || (array_key_exists($key, $policies) && $policies[$key] !== $status)) {
                $result['state'] = 'native_copy_field_scope_conflict';
                return $result;
            }
        }
        ksort($policies, SORT_STRING);
        return ['state' => 'native_scope_observed', 'copy_policies' => $policies];
    }

    public function audit_term_copy_family($type, $id) {
        $report = ['contract' => 'wpml.mapper.term-copy-drift.v1',
            'state' => 'family_unresolved', 'write_qualified' => false,
            'mutation_performed' => false, 'snapshot_atomic' => false,
            'fields_checked' => 0, 'comparisons' => 0, 'issues' => [],
            'storage_readback' => 'unavailable', 'repair_candidate' => 'not_qualified'];
        if (!defined('ICL_SITEPRESS_VERSION') || !is_string($type)
            || !preg_match('/^tax_[a-zA-Z0-9_-]+$/D', $type)
            || !is_int($id) || $id <= 0) return $report;
        $family = $this->family($type, $id);
        if (!$family) return $report;
        $report['trid'] = $family['trid'];
        $report['source_element_id'] = $family['root'];
        $report['member_count'] = count($family['members']);
        global $sitepress;
        $report['state'] = 'provider_policy_unavailable';
        if (!defined('WPML_COPY_CUSTOM_FIELD') || !is_object($sitepress)
            || !is_callable([$sitepress, 'core_tm']) || !is_callable([$sitepress, 'term_translations'])) return $report;
        try {
            $native_root = $sitepress->term_translations()->get_original_element($family['root']);
            if ($native_root && (int) $native_root !== $family['root']) {
                $report['state'] = 'provider_root_conflict';
                return $report;
            }
            $factory = $sitepress->core_tm()->settings_factory();
            if (!is_object($factory) || !is_callable([$factory, 'term_meta_setting'])) return $report;
            $snapshots = []; $keys = []; $storage_complete = true; $term_ids = []; $nullable = false;
            $report['state'] = 'metadata_observation_unavailable';
            foreach ($family['members'] as $member) {
                $term = $this->raw_term_for_ttid($member, substr($type, 4));
                if (!$term || (int) $term->term_id !== $family['term_ids'][$member]) return $report;
                $rows = get_term_meta((int) $term->term_id);
                if (!is_array($rows)) return $report;
                $snapshots[$member] = [];
                $stored = $this->read_term_storage_rows((int) $term->term_id);
                foreach ($rows as $key => $values) {
                    if (!is_string($key) || $key === '' || !is_array($values) || !$values) return $report;
                    // Preserve a single physical SQL NULL, including WordPress's empty-string view.
                    if (($stored[$key] ?? []) === [null] && ($values === [null] || $values === [''])) {
                        $nullable = true;
                        $values = [null];
                    } else {
                        foreach ($values as $value) if (!is_string($value)) return $report;
                    }
                    // Meta-row order is not a Copy semantic; multiplicity is.
                    sort($values, SORT_STRING);
                    $snapshots[$member][$key] = $values;
                    $keys[$key] = true;
                }
                ksort($snapshots[$member], SORT_STRING);
                $term_ids[$member] = (int) $term->term_id;
                if ($nullable) $report['nullable_storage_observed'] = true;
                if ($stored === null) $storage_complete = false;
                elseif ($stored !== $snapshots[$member]) {
                    $report['storage_readback'] = 'conflict';
                    $report['state'] = 'storage_readback_conflict';
                    return $report;
                }
            }
            $report['state'] = 'provider_policy_unavailable';
            $copy = []; $policies = [];
            foreach (array_keys($keys) as $key) {
                $setting = $factory->term_meta_setting($key);
                if (!is_object($setting) || !is_callable([$setting, 'status'])) return $report;
                $status = $setting->status();
                if (!is_int($status)) return $report;
                $policies[$key] = $status;
                if ($status === WPML_COPY_CUSTOM_FIELD) $copy[] = $key;
            }
            sort($copy, SORT_STRING);
            foreach ($copy as $key) {
                $source = $snapshots[$family['root']][$key] ?? null;
                $report['fields_checked']++;
                foreach ($family['members'] as $member) {
                    if ($member === $family['root']) continue;
                    $target = $snapshots[$member][$key] ?? null;
                    $report['comparisons']++;
                    if ($source === $target) continue;
                    $report['issues'][] = ['target_element_id' => $member, 'meta_key' => $key,
                        'state' => $target === null ? 'target_missing' :
                            ($source === null ? 'target_only' : 'value_divergent')];
                }
            }
            $current = $this->family($type, $id);
            if ($current !== $family) {
                $report['state'] = 'family_changed_during_observation';
                return $report;
            }
            foreach ($policies as $key => $status) {
                if ($factory->term_meta_setting($key)->status() !== $status) {
                    $report['state'] = 'policy_changed_during_observation';
                    return $report;
                }
            }
            if ($storage_complete) {
                foreach ($term_ids as $member => $term_id) {
                    if ($this->read_term_storage_rows($term_id) !== $snapshots[$member]) {
                        $report['storage_readback'] = 'conflict';
                        $report['state'] = 'storage_changed_during_observation';
                        return $report;
                    }
                }
                $report['storage_readback'] = 'api_and_storage_agree';
                // This is a family-wide native Copy review candidate only.
                // Do not infer authority or a safe destructive operation.
                $missing_only = !$nullable && !empty($report['issues']);
                foreach ($report['issues'] as $issue) {
                    if ($issue['state'] !== 'target_missing'
                        || count($snapshots[$family['root']][$issue['meta_key']] ?? []) !== 1) $missing_only = false;
                }
                foreach ($family['members'] as $member) {
                    if ($member !== $family['root'] && (int) $sitepress->term_translations()->get_original_element($member) !== $family['root']) $missing_only = false;
                }
                // Independently compare the public WPML action's translation
                // and configured-field footprint, not just the observed rows.
                $native_scope = $this->observe_native_term_copy_scope($sitepress, $factory, $family, $term_ids, $policies);
                $report['native_scope'] = $native_scope['state'];
                $missing_only = $missing_only && $native_scope['state'] === 'native_scope_observed';
                if ($missing_only) $report['repair_candidate'] = 'missing_only_native_copy_review';
                // Bind the complete observed family, including non-Copy rows.
                // HMAC avoids publishing guessable hashes of private values.
                if (function_exists('wp_salt')) {
                    $salt = wp_salt('auth');
                    if (is_string($salt) && $salt !== '') {
                        ksort($policies, SORT_STRING);
                        ksort($term_ids, SORT_NUMERIC);
                        $identity = ['site' => home_url('/'), 'type' => $type,
                            'trid' => $family['trid'], 'source_element_id' => $family['root'],
                            'term_ids' => $term_ids, 'policies' => $policies,
                            'native_scope' => $native_scope];
                        ksort($snapshots, SORT_NUMERIC);
                        $fingerprint = static function ($rows) use ($identity, $salt) {
                            foreach ($rows as &$fields) ksort($fields, SORT_STRING);
                            unset($fields);
                            return hash_hmac('sha256', serialize([$identity, $rows]), $salt);
                        };
                        $report['observed_state_hmac'] = $fingerprint($snapshots);
                        if ($missing_only) {
                            $expected = $snapshots;
                            foreach ($report['issues'] as $issue) {
                                $expected[$issue['target_element_id']][$issue['meta_key']] =
                                    $snapshots[$family['root']][$issue['meta_key']];
                            }
                            $report['repair_preview'] = [
                                'contract' => 'wpml.mapper.term-missing-preview.v1',
                                'site' => home_url('/'), 'type' => $type,
                                'source_element_id' => $family['root'], 'trid' => $family['trid'],
                                'operations' => $report['issues'],
                                'observed_state_hmac' => $report['observed_state_hmac'],
                                'expected_state_hmac' => $fingerprint($expected),
                                'write_qualified' => false, 'mutation_performed' => false,
                            ];
                            $report['repair_preview']['preview_hmac'] = hash_hmac('sha256', serialize($this->canonical_preview($report['repair_preview'])), $salt);
                        }
                    }
                }
            }
            $report['state'] = !$copy ? 'no_copy_fields_observed' :
                ($report['issues'] ? 'copy_drift_observed' : 'no_copy_drift_observed');
            return $report;
        } catch (Throwable $e) {
            $report['state'] = 'provider_observation_failed';
            return $report;
        }
    }

    /**
     * Compare a previously observed plan against a fresh independent read.
     * This verifies the expected family state, not who performed a write.
     */
    private function canonical_preview($value) {
        if (!is_array($value)) return $value;
        if (array_values($value) !== $value) ksort($value, SORT_STRING);
        foreach ($value as &$item) $item = $this->canonical_preview($item);
        unset($item);
        return $value;
    }

    public function verify_term_missing_preview(array $preview) {
        $result = ['contract' => 'wpml.mapper.term-missing-verification.v1',
            'state' => 'invalid_preview', 'write_qualified' => false,
            'mutation_performed' => false, 'execution_verified' => false];
        if (!current_user_can('manage_options')) {
            $result['state'] = 'permission_denied';
            return $result;
        }
        if (($preview['contract'] ?? null) !== 'wpml.mapper.term-missing-preview.v1'
            || ($preview['site'] ?? null) !== home_url('/')
            || ($preview['write_qualified'] ?? null) !== false
            || ($preview['mutation_performed'] ?? null) !== false
            || !is_string($preview['type'] ?? null)
            || !is_int($preview['source_element_id'] ?? null) || $preview['source_element_id'] <= 0
            || !is_int($preview['trid'] ?? null) || $preview['trid'] <= 0
            || !is_array($preview['operations'] ?? null) || !$preview['operations']) return $result;
        foreach (['observed_state_hmac', 'expected_state_hmac'] as $key) {
            if (!is_string($preview[$key] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $preview[$key])) return $result;
        }
        $signature = $preview['preview_hmac'] ?? null;
        unset($preview['preview_hmac']);
        if (!is_string($signature) || !function_exists('wp_salt')) return $result;
        $salt = wp_salt('auth');
        if (!is_string($salt) || $salt === '' || !hash_equals(hash_hmac('sha256', serialize($this->canonical_preview($preview)), $salt), $signature)) return $result;
        $audit = $this->audit_term_copy_family($preview['type'], $preview['source_element_id']);
        if (($audit['source_element_id'] ?? null) !== $preview['source_element_id']
            || ($audit['trid'] ?? null) !== $preview['trid']
            || ($audit['storage_readback'] ?? null) !== 'api_and_storage_agree'
            || ($audit['native_scope'] ?? null) !== 'native_scope_observed'
            || !is_string($audit['observed_state_hmac'] ?? null)) {
            $result['state'] = 'independent_readback_unresolved';
            return $result;
        }
        if (hash_equals($preview['expected_state_hmac'], $audit['observed_state_hmac'])
            && $audit['state'] === 'no_copy_drift_observed') {
            $result['state'] = 'expected_family_state_observed';
        } elseif (hash_equals($preview['observed_state_hmac'], $audit['observed_state_hmac'])) {
            $result['state'] = 'original_family_state_observed';
        } else {
            $result['state'] = 'family_state_changed';
        }
        return $result;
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
        if ($this->busy || (!$this->pending && !$this->relation_pending)) {
            return;
        }
        $this->busy = true;
        $pending = $this->pending;
        $this->pending = [];
        $relation_pending = $this->relation_pending;
        $this->relation_pending = [];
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
                        'all' => false, 'keys' => [], 'new' => [], 'sync_existing' => false];
                }
                $job = &$jobs[$index];
                $job['all'] = $job['all'] || $event['all'];
                $job['keys'] += $event['keys'];
                if ($term && $event['created'] && $event['id'] !== $family['root']) {
                    $job['new'][$event['id']] = true;
                } elseif ($term) {
                    $job['sync_existing'] = true;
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
                    // Creation and a source update may occur in the same
                    // import/request. Copy must reach existing translations;
                    // Copy Once remains limited to the newly created members.
                    if ($job['sync_existing']) {
                        (new WPML_Sync_Term_Meta_Action($sitepress, $job['root'], false))->run();
                    }
                    if ($job['new']) {
                        foreach (array_keys($job['new']) as $target) {
                            if ((int) $sitepress->term_translations()->get_original_element($target) === $job['root']) {
                                (new WPML_Sync_Term_Meta_Action($sitepress, $target, true))->run();
                            }
                        }
                    }
                }
            }
            $this->flush_relation_observations($relation_pending);
        } finally {
            $this->busy = false;
        }
    }
}
