<?php
/**
 * Read-only projection of native JetEngine post-field definitions.
 * Field names and reference types come from the registered provider, not
 * from naming conventions or a second metadata configuration.
 */
defined('ABSPATH') || exit;

final class WPML_Meta_ID_Mapper_Provider_Schema {
    public static function fields($post_type) {
        if (!is_string($post_type) || $post_type === '' || !function_exists('jet_engine')) return [];
        $engine = jet_engine();
        $provider = $engine->meta_boxes ?? null;
        if (!is_object($provider) || !is_callable([$provider, 'get_meta_fields_for_object'])) return [];
        $definitions = $provider->get_meta_fields_for_object($post_type);
        if (!is_array($definitions)) return [];
        $groups = [];
        foreach ($definitions as $field) {
            if (!is_array($field) || !is_string($field['name'] ?? null) || $field['name'] === '') continue;
            $groups[$field['name']][] = $field;
        }
        $out = [];
        foreach ($groups as $key => $matches) {
            if (count($matches) !== 1) {
                $out[$key] = ['state' => 'ambiguous_definition'];
                continue;
            }
            $field = $matches[0];
            if (($field['object_type'] ?? 'field') !== 'field') continue;
            $type = $field['type'] ?? null;
            $row = ['state' => 'provider_definition_observed', 'field_type' => $type];
            if (class_exists('MAD4B_JetEngine_Choice_Storage_Codec_V1')) {
                $row['storage_format'] = MAD4B_JetEngine_Choice_Storage_Codec_V1::format($field);
            }
            if ($type === 'posts') {
                $types = $field['search_post_type'] ?? null;
                $multiple = filter_var($field['is_multiple'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if (!is_array($types) || count($types) !== 1 || !is_string(reset($types))
                    || !post_type_exists(reset($types)) || $multiple === null) {
                    $row['state'] = 'reference_schema_unresolved';
                } else {
                    $row['reference_type'] = reset($types);
                    $row['multiple'] = $multiple;
                    $translated = apply_filters('wpml_is_translated_post_type', null, $row['reference_type']);
                    $row['reference_scope'] = $translated === true ? 'translated' :
                        ($translated === false ? 'shared' : 'unknown');
                    $row['state'] = $translated === true ? 'typed_reference_candidate' :
                        ($translated === false ? 'shared_reference_preserve' : 'reference_scope_unresolved');
                }
            } elseif ($type === 'repeater') {
                $row['state'] = 'structured_provider_review';
                $row['separate_projection'] = filter_var($field['repeater_save_separate'] ?? false,
                    FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            }
            // Configuration is reported separately from effective native policy.
            // Do not authorize writes from this option or a field name.
            $out[$key] = $row;
        }
        return $out;
    }

    /**
     * Native relation definitions are not translation instructions.
     * Inventory every definition; unknown/inherited/structured contracts
     * remain reviewable and cannot admit edge writes.
     */
    public static function relations() {
        $report = ['state' => 'provider_unavailable', 'relations' => [],
            'mutation_performed' => false, 'write_qualified' => false];
        if (!function_exists('jet_engine')) return $report;
        $manager = jet_engine()->relations ?? null;
        $data = is_object($manager) ? ($manager->data ?? null) : null;
        if (!is_object($data) || !is_callable([$data, 'get_raw'])
            || !is_callable([$manager, 'get_active_relations'])) return $report;
        $rows = $data->get_raw();
        if (!is_array($rows)) return $report;
        $report['state'] = 'definition_inventory_observed';
        $groups = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_scalar($row['id'] ?? null)
                || !ctype_digit((string) $row['id']) || (int) $row['id'] < 1) {
                $report['state'] = 'definition_inventory_incomplete';
                continue;
            }
            $groups[(string) (int) $row['id']][] = $row;
        }
        foreach ($groups as $id => $matches) {
            $row = ['relation_id' => (int) $id, 'state' => 'definition_ambiguous',
                'event_contract_verified' => false, 'write_qualified' => false];
            if (count($matches) !== 1) {
                $report['relations'][] = $row;
                continue;
            }
            $raw = $matches[0];
            $args = self::decode_definition($raw['args'] ?? null);
            $fields = self::decode_definition($raw['meta_fields'] ?? []);
            if ($args === null || $fields === null || array_values($fields) !== $fields) {
                $row['state'] = 'definition_encoding_unresolved';
                $report['relations'][] = $row;
                continue;
            }
            $row['definition_sha256'] = hash('sha256', serialize($raw));
            $row['parent'] = self::relation_endpoint($args['parent_object'] ?? null);
            $row['child'] = self::relation_endpoint($args['child_object'] ?? null);
            $row['cardinality'] = is_string($args['type'] ?? null) ? $args['type'] : null;
            $row['storage_mode'] = empty($args['db_table']) ? 'shared' : 'dedicated';
            $row['relation_meta_field_count'] = count($fields);
            $row['inherited'] = !empty($args['parent_rel']);
            $row['runtime_registered'] = is_object($manager->get_active_relations((int) $id));
            $known = !in_array('unresolved', [$row['parent']['scope'], $row['child']['scope']], true);
            $row['state'] = !$row['runtime_registered'] ? 'runtime_relation_unavailable' :
                (!$known ? 'endpoint_scope_unresolved' :
                ($row['inherited'] || $fields ? 'dependency_or_metadata_review_required' :
                'translation_policy_review_required'));
            $report['relations'][] = $row;
        }
        return $report;
    }

    /**
     * Discover non-post storage without assuming a WPML post-meta policy.
     * Options and CCT definitions are local provider identities, not
     * translation groups. Do not read option values or commercial rows.
     */
    public static function non_post_storage() {
        $report = ['contract' => 'wpml.mapper.non-post-storage.v1',
            'mutation_performed' => false, 'write_qualified' => false, 'providers' => []];
        if (!function_exists('jet_engine')) return $report;
        $cct = 'Jet_Engine\\Modules\\Custom_Content_Types\\Module';
        $managers = ['options_page' => jet_engine()->options_pages ?? null,
            'content_type' => class_exists($cct, false) ? ($cct::instance()->manager ?? null) : null];
        foreach ($managers as $kind => $manager) {
            $inventory = ['state' => 'provider_unavailable', 'resources' => []];
            $data = is_object($manager) ? ($manager->data ?? null) : null;
            if (!is_object($data) || !is_callable([$data, 'get_raw'])) {
                $report['providers'][$kind] = $inventory;
                continue;
            }
            $rows = $data->get_raw();
            if (!is_array($rows)) {
                $report['providers'][$kind] = $inventory;
                continue;
            }
            $inventory['state'] = 'definition_inventory_observed';
            $groups = []; $slugs = [];
            foreach ($rows as $raw) {
                $id = is_array($raw) ? ($raw['id'] ?? null) : null;
                if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id)
                    || (int) $id <= 0 || (string) (int) $id !== (string) $id) {
                    $inventory['state'] = 'definition_inventory_incomplete';
                    continue;
                }
                $groups[(int) $id][] = $raw;
                if (is_string($raw['slug'] ?? null)) $slugs[$raw['slug']] = ($slugs[$raw['slug']] ?? 0) + 1;
            }
            foreach ($groups as $id => $matches) {
                $row = ['resource_id' => $id, 'state' => 'definition_ambiguous',
                    'translation_policy_verified' => false, 'physical_storage_verified' => false,
                    'write_qualified' => false];
                $raw = $matches[0];
                $slug = $raw['slug'] ?? null;
                if (count($matches) !== 1 || !is_string($slug) || $slug === '' || $slugs[$slug] !== 1) {
                    $inventory['resources'][] = $row;
                    continue;
                }
                $row['slug'] = $slug;
                $row['definition_sha256'] = hash('sha256', serialize($raw));
                $args = self::decode_definition($raw['args'] ?? null);
                $fields = self::decode_definition($raw['meta_fields'] ?? null);
                if ($args === null || $fields === null || array_values($fields) !== $fields) {
                    $row['state'] = 'definition_encoding_unresolved';
                    $inventory['resources'][] = $row;
                    continue;
                }
                $row['fields'] = [];
                $names = [];
                foreach ($fields as $field) {
                    if (!is_array($field)) { $row['state'] = 'field_schema_unresolved'; break; }
                    if (($field['object_type'] ?? 'field') !== 'field') continue;
                    $name = $field['name'] ?? null;
                    $type = $field['type'] ?? null;
                    if (!is_string($name) || $name === '' || !is_string($type) || $type === '' || isset($names[$name])) {
                        $row['state'] = 'field_schema_unresolved';
                        break;
                    }
                    $names[$name] = true;
                    $row['fields'][] = ['name' => $name, 'type' => $type,
                        'translation_policy' => 'unresolved'];
                }
                if ($row['state'] === 'field_schema_unresolved') {
                    $inventory['resources'][] = $row;
                    continue;
                }
                $row['state'] = 'storage_policy_review_required';
                if ($kind === 'options_page') {
                    $mode = $args['storage_type'] ?? null;
                    $row['storage_mode'] = $mode === 'default' ? 'grouped_option' :
                        ($mode === 'separate' ? 'separate_options' : 'unresolved');
                    $row['option_prefix_configured'] = !empty($args['option_prefix']);
                    if ($row['storage_mode'] === 'unresolved') $row['state'] = 'storage_mode_unresolved';
                } else {
                    $row['storage_mode'] = 'cct_columns';
                    $instance = is_callable([$manager, 'get_content_type_by_id'])
                        ? $manager->get_content_type_by_id($id) : null;
                    $row['runtime_registered'] = is_object($instance);
                    $row['native_db_available'] = is_object($instance) && isset($instance->db) && is_object($instance->db);
                    $row['related_post_type'] = is_string($args['related_post_type'] ?? null)
                        ? $args['related_post_type'] : null;
                    $row['single_post_enabled'] = filter_var($args['has_single'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if (!$row['runtime_registered'] || !$row['native_db_available']) $row['state'] = 'runtime_storage_unavailable';
                }
                $inventory['resources'][] = $row;
            }
            $report['providers'][$kind] = $inventory;
        }
        return $report;
    }

    private static function decode_definition($value) {
        if (is_string($value)) {
            $value = is_serialized($value)
                ? unserialize($value, ['allowed_classes' => false])
                : json_decode($value, true);
        }
        return is_array($value) ? $value : null;
    }

    private static function relation_endpoint($token) {
        $row = ['scope' => 'unresolved'];
        if (!is_string($token) || !preg_match('/^(posts|terms)::([a-zA-Z0-9_-]+)$/D', $token, $parts)) return $row;
        $type = $parts[2];
        if ($parts[1] === 'posts') {
            if (!post_type_exists($type)) return $row;
            $translated = apply_filters('wpml_is_translated_post_type', null, $type);
        } else {
            if (!taxonomy_exists($type)) return $row;
            $translated = apply_filters('wpml_is_translated_taxonomy', null, $type);
        }
        return ['kind' => $parts[1], 'object_type' => $type,
            'scope' => $translated === true ? 'translated' :
                ($translated === false ? 'shared' : 'unresolved')];
    }

    public static function configured_copy_candidate($post_type, $key) {
        $rows = self::fields($post_type);
        $row = $rows[$key] ?? [];
        if (($row['state'] ?? null) !== 'typed_reference_candidate' || !defined('WPML_COPY_CUSTOM_FIELD')) return null;
        $settings = get_option('icl_sitepress_settings', []);
        $preference = $settings['translation-management']['custom_fields_translation'][$key] ?? null;
        if ((!is_string($preference) && !is_int($preference))
            || (string) $preference !== (string) WPML_COPY_CUSTOM_FIELD) return null;
        return $row;
    }
}
