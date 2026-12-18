<?php
/**
 * Governed REST & WP Abilities layer for Dynamic Field Mapping and
 * CAS-protected Dynamic Field Writes over MAD4B_Cost_Source_Registry_V1.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Dynamic_Field_Mapping_REST_V1', false)):
final class MAD4B_Dynamic_Field_Mapping_REST_V1 {
    public const NS = 'mad4b-commerce/v1';

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'register_routes']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
    }

    public static function manageable(): bool {
        return class_exists('MAD4B_Cost_Source_Registry_V1', false)
            ? MAD4B_Cost_Source_Registry_V1::manageable()
            : (current_user_can('manage_options') && current_user_can('commerce_manage_pricing'));
    }

    public static function register_routes(): void {
        register_rest_route(self::NS, '/dynamic-field-mappings', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [self::class, 'rest_list'], 'permission_callback' => [self::class, 'manageable']],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [self::class, 'rest_upsert'], 'permission_callback' => [self::class, 'manageable']],
        ]);
        register_rest_route(self::NS, '/dynamic-field-mappings/schema', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [self::class, 'rest_schema'],
            'permission_callback' => [self::class, 'manageable'],
            'args' => ['kind' => ['required' => true, 'type' => 'string'], 'slug' => ['required' => true, 'type' => 'string']],
        ]);
        register_rest_route(self::NS, '/dynamic-field-mappings/(?P<key>[a-zA-Z0-9_:-]+)', [
            'methods' => WP_REST_Server::DELETABLE,
            'callback' => [self::class, 'rest_delete'],
            'permission_callback' => [self::class, 'manageable'],
        ]);
        register_rest_route(self::NS, '/dynamic-field-mappings/write', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [self::class, 'rest_write'],
            'permission_callback' => [self::class, 'manageable'],
        ]);
    }

    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        foreach ([
            'mad4b-commerce/list-dynamic-field-mappings' => ['List Dynamic Field Mappings', [self::class, 'list_mappings']],
            'mad4b-commerce/inspect-dynamic-field-schema' => ['Inspect Dynamic Field Schema', static fn(array $in) => self::inspect_schema((string)($in['kind'] ?? ''), (string)($in['slug'] ?? ''))],
            'mad4b-commerce/upsert-dynamic-field-mapping' => ['Upsert Dynamic Field Mapping', static fn(array $in) => self::upsert_mapping($in)],
            'mad4b-commerce/write-mapped-dynamic-fields' => ['Write Mapped Dynamic Fields', static fn(array $in) => self::write_mapped_fields($in)],
        ] as $name => [$label, $cb]) {
            wp_register_ability($name, ['label' => $label, 'execute_callback' => $cb, 'permission_callback' => [self::class, 'manageable']]);
        }
    }

    public static function list_mappings(): array {
        if (!class_exists('MAD4B_Cost_Source_Registry_V1', false)) {
            return ['status' => 'registry_unavailable', 'mappings' => [], 'legacy_warnings' => []];
        }
        $all = MAD4B_Cost_Source_Registry_V1::mappings();
        $warnings = [];
        foreach ($all as $key => $entry) {
            if (empty($entry['field_map']) || empty($entry['schema_fingerprint'])) {
                $warnings[] = [
                    'key' => $key,
                    'kind' => $entry['kind'] ?? '',
                    'slug' => $entry['slug'] ?? '',
                    'missing_field_map' => empty($entry['field_map']),
                    'missing_schema_fingerprint' => empty($entry['schema_fingerprint']),
                ];
            }
        }
        return ['status' => 'ok', 'count' => count($all), 'mappings' => $all, 'legacy_warnings' => $warnings];
    }

    public static function inspect_schema(string $kind, string $slug) {
        if (!class_exists('MAD4B_Cost_Source_Registry_V1', false)) {
            return new WP_Error('registry_unavailable', 'Cost Source Registry is not loaded.', ['status' => 503]);
        }
        $schema = MAD4B_Cost_Source_Registry_V1::schema($kind, $slug);
        if (is_wp_error($schema)) {
            return new WP_Error($schema->get_error_code(), $schema->get_error_message() ?: $schema->get_error_code(), ['status' => 422]);
        }
        return ['status' => 'ok', 'kind' => $kind, 'slug' => $slug, 'schema' => $schema];
    }

    public static function upsert_mapping(array $input) {
        if (!self::manageable()) return new WP_Error('forbidden', 'Dynamic field mapping management denied.', ['status' => 403]);
        if (!class_exists('MAD4B_Cost_Source_Registry_V1', false)) return new WP_Error('registry_unavailable', 'Cost Source Registry is not loaded.', ['status' => 503]);
        $validated = MAD4B_Cost_Source_Registry_V1::validate($input);
        if (is_wp_error($validated)) return new WP_Error($validated->get_error_code(), $validated->get_error_message() ?: $validated->get_error_code(), ['status' => 422]);
        $key = MAD4B_Cost_Source_Registry_V1::mappingKey($validated);
        return self::mutate_registry(static function (array $all) use ($key, $validated) {
            if (count($all) >= 250 && !isset($all[$key])) return new WP_Error('registry_limit_reached', 'Maximum mappings reached (250).', ['status' => 422]);
            $all[$key] = $validated;
            return $all;
        }, ['status' => 'saved', 'key' => $key, 'mapping' => $validated]);
    }

    public static function delete_mapping(string $key) {
        if (!self::manageable()) return new WP_Error('forbidden', 'Dynamic field mapping management denied.', ['status' => 403]);
        if (!class_exists('MAD4B_Cost_Source_Registry_V1', false)) return new WP_Error('registry_unavailable', 'Cost Source Registry is not loaded.', ['status' => 503]);
        if (!MAD4B_Cost_Source_Registry_V1::validKey($key)) return new WP_Error('invalid_mapping_key', 'Invalid mapping key.', ['status' => 422]);
        return self::mutate_registry(static function (array $all) use ($key) {
            if (!isset($all[$key])) return new WP_Error('mapping_not_found', 'Dynamic field mapping not found.', ['status' => 404]);
            unset($all[$key]);
            return $all;
        }, ['status' => 'deleted', 'key' => $key]);
    }

    private static function mutate_registry(callable $mutator, array $okPayload) {
        global $wpdb;
        $lock = 'mad4b_cost_source_registry_v1';
        $hasDb = isset($wpdb) && method_exists($wpdb, 'get_var');
        if ($hasDb && (int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock)) !== 1) {
            return new WP_Error('registry_busy', 'Registry lock is currently held.', ['status' => 409]);
        }
        try {
            $all = get_option(MAD4B_Cost_Source_Registry_V1::OPTION, []);
            if (!is_array($all)) return new WP_Error('registry_corrupt', 'Registry option requires repair.', ['status' => 500]);
            $next = $mutator($all);
            if (is_wp_error($next)) return $next;
            update_option(MAD4B_Cost_Source_Registry_V1::OPTION, $next, false);
            if (get_option(MAD4B_Cost_Source_Registry_V1::OPTION, []) !== $next) {
                return new WP_Error('registry_readback_mismatch', 'Registry readback mismatch.', ['status' => 500]);
            }
            return $okPayload;
        } finally {
            if ($hasDb) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public static function write_mapped_fields(array $input) {
        if (!self::manageable()) return new WP_Error('forbidden', 'Dynamic field write denied.', ['status' => 403]);
        if (!class_exists('MAD4B_Cost_Source_Registry_V1', false)) return new WP_Error('registry_unavailable', 'Cost Source Registry is not loaded.', ['status' => 503]);
        $mappingKey = (string)($input['mapping_key'] ?? '');
        $objectId = (int)($input['object_id'] ?? 0);
        $objectType = (string)($input['object_type'] ?? 'post');
        $fields = $input['fields'] ?? null;
        $expected = is_array($input['expected'] ?? null) ? $input['expected'] : [];
        $dryRun = !empty($input['dry_run']);
        if ($objectId <= 0 || !in_array($objectType, ['post', 'term'], true) || !is_array($fields) || $fields === []) {
            return new WP_Error('invalid_write_payload', 'mapping_key, object_id, object_type (post|term), and non-empty fields are required.', ['status' => 422]);
        }
        $mappings = MAD4B_Cost_Source_Registry_V1::mappings();
        if (!isset($mappings[$mappingKey])) return new WP_Error('mapping_not_found', 'Registered dynamic field mapping not found.', ['status' => 404]);
        $mapping = $mappings[$mappingKey];
        if ($objectType === 'post') {
            if (($mapping['kind'] ?? '') !== 'post_type' || get_post_type($objectId) !== ($mapping['slug'] ?? '') || !current_user_can('edit_post', $objectId)) {
                return new WP_Error('object_scope_mismatch', 'Post does not match mapping post_type or edit capability denied.', ['status' => 403]);
            }
        } elseif (($mapping['kind'] ?? '') !== 'taxonomy' || !current_user_can('edit_term', $objectId)) {
            return new WP_Error('object_scope_mismatch', 'Term does not match mapping taxonomy or edit capability denied.', ['status' => 403]);
        }
        $allowed = [];
        if (!empty($mapping['field_map']) && is_array($mapping['field_map'])) {
            foreach ($mapping['field_map'] as $sem => $meta) {
                $path = is_array($meta) ? (string)($meta['path'] ?? '') : '';
                if ($path !== '' && strpos($path, '.') === false && MAD4B_Cost_Source_Registry_V1::validKey($path)) $allowed[$sem] = $path;
            }
        } else {
            foreach (['amount' => 'amount_field', 'currency' => 'currency_field', 'unit' => 'basis_field'] as $sem => $legacy) {
                $path = (string)($mapping[$legacy] ?? '');
                if ($path !== '' && strpos($path, '.') === false && MAD4B_Cost_Source_Registry_V1::validKey($path)) $allowed[$sem] = $path;
            }
        }
        $plan = [];
        foreach ($fields as $sem => $val) {
            if (!is_string($sem) || !isset($allowed[$sem])) return new WP_Error('unmapped_semantic_field', 'Unmapped semantic field: ' . (string)$sem, ['status' => 422]);
            if (!is_scalar($val) && $val !== null) return new WP_Error('invalid_field_value', 'Mapped field values must be scalar.', ['status' => 422]);
            $mk = $allowed[$sem];
            $cur = $objectType === 'post' ? get_post_meta($objectId, $mk, true) : get_term_meta($objectId, $mk, true);
            if (array_key_exists($sem, $expected) && (string)$cur !== (string)$expected[$sem]) {
                return new WP_Error('cas_conflict', 'Optimistic CAS mismatch on: ' . $sem, ['status' => 409, 'semantic' => $sem, 'meta_key' => $mk, 'expected' => (string)$expected[$sem], 'actual' => (string)$cur]);
            }
            $plan[$sem] = ['meta_key' => $mk, 'previous' => $cur, 'next' => $val === null ? '' : (string)$val];
        }
        $readback = [];
        if (!$dryRun) {
            foreach ($plan as $sem => $step) {
                if ($objectType === 'post') { update_post_meta($objectId, $step['meta_key'], $step['next']); $readback[$sem] = get_post_meta($objectId, $step['meta_key'], true); }
                else { update_term_meta($objectId, $step['meta_key'], $step['next']); $readback[$sem] = get_term_meta($objectId, $step['meta_key'], true); }
                if ((string)$readback[$sem] !== (string)$step['next']) return new WP_Error('write_readback_mismatch', 'Readback failed on: ' . $sem, ['status' => 500]);
            }
        }
        return ['status' => $dryRun ? 'dry_run_ok' : 'written', 'dry_run' => $dryRun, 'mapping_key' => $mappingKey, 'schema_fingerprint' => (string)($mapping['schema_fingerprint'] ?? ''), 'object_type' => $objectType, 'object_id' => $objectId, 'plan' => $plan, 'readback' => $readback];
    }

    public static function rest_list(): WP_REST_Response { return new WP_REST_Response(self::list_mappings(), 200); }
    public static function rest_schema(WP_REST_Request $req) { $r = self::inspect_schema((string)$req->get_param('kind'), (string)$req->get_param('slug')); return is_wp_error($r) ? $r : new WP_REST_Response($r, 200); }
    public static function rest_upsert(WP_REST_Request $req) { $p = $req->get_json_params(); $r = self::upsert_mapping(is_array($p) ? $p : $req->get_params()); return is_wp_error($r) ? $r : new WP_REST_Response($r, 200); }
    public static function rest_delete(WP_REST_Request $req) { $r = self::delete_mapping((string)$req->get_param('key')); return is_wp_error($r) ? $r : new WP_REST_Response($r, 200); }
    public static function rest_write(WP_REST_Request $req) { $p = $req->get_json_params(); $r = self::write_mapped_fields(is_array($p) ? $p : $req->get_params()); return is_wp_error($r) ? $r : new WP_REST_Response($r, 200); }
}
MAD4B_Dynamic_Field_Mapping_REST_V1::boot();
endif;
