<?php
// Read-only WP-CLI staging probe. The runner must insert the exact candidate
// filter at the marker below; never install the candidate on the site.
if ( ! defined('WP_CLI') || ! WP_CLI || wp_get_environment_type() !== 'staging' ) {
    throw new RuntimeException('Staging WP-CLI required');
}
if ( ! class_exists('Jet_Engine_Rest_Post_Meta') || ! function_exists('jet_engine') ) {
    throw new RuntimeException('Native JetEngine REST provider unavailable');
}
global $wpdb;
$reflection = new ReflectionClass('Jet_Engine_Rest_Post_Meta');
$provider = function($field, $subtype) use ($reflection) {
    $object = $reflection->newInstanceWithoutConstructor();
    $object->field = $field;
    $object->object_subtype = $subtype;
    return $object;
};
rest_get_server();
$records = [];
foreach (get_post_types([], 'names') as $subtype) {
    foreach (jet_engine()->meta_boxes->get_fields_for_context('post_type', $subtype) as $field) {
        if (!is_array($field) || empty($field['name']) || empty($field['show_in_rest'])) continue;
        $object = $provider($field, $subtype);
        $records[] = [$subtype, $field, $object->get_field_type()];
    }
}
// INSERT_EXACT_CANDIDATE_FILTER
$changed = [];
$scanned = count($records);
foreach ($records as [$subtype, $field, $before]) {
    $object = $provider($field, $subtype);
    $after = $object->get_field_type();
    $key = $field['name'];
    $registered = get_registered_meta_keys('post', $subtype)[$key] ?? [];
    if ($after === $before && ($registered['type'] ?? null) === $before) continue;
    $rest = $object->get_rest_schema($after);
    $schema = is_array($rest) ? ($rest['schema'] ?? []) : [];
    $schema['type'] ??= $after;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE p.post_type=%s AND m.meta_key=%s", $subtype, $key
    ), ARRAY_A);
    if ($wpdb->last_error) throw new RuntimeException('Metadata read failed');
    $shapes = [];
    $invalid = 0;
    $current_schema = $registered['show_in_rest']['schema'] ?? ['type'=>$registered['type'] ?? null];
    $current_schema['type'] ??= $registered['type'] ?? null;
    $projections = [];
    $normalized_invalid = 0;
    $projection_differences = 0;
    $callback = $registered['show_in_rest']['prepare_callback'] ?? null;
    $callback_kind = is_callable($callback) ? 'custom' : 'wordpress_default';
    $legacy_scalar_projection = [];
    // get_col() calls get_var(), which converts empty strings to null.
    // Preserve the exact SQL value; never coalesce missing and null.
    foreach ($rows as $row) {
        if (!array_key_exists('meta_value', $row)) throw new RuntimeException('Missing metadata column');
        $raw = $row['meta_value'];
        $value = maybe_unserialize($raw);
        $shape = is_array($value) ? (empty($value) ? 'empty_array' : (array_is_list($value) ? 'list' : 'map')) : ($value === '' ? 'empty_string' : gettype($value));
        $shapes[$shape] = ($shapes[$shape] ?? 0) + 1;
        if (is_wp_error(rest_validate_value_from_schema($value, $schema, 'metadata'))) $invalid++;
        $old = WP_REST_Meta_Fields::prepare_value($value, null, ['single'=>true,'schema'=>$current_schema]);
        $new = WP_REST_Meta_Fields::prepare_value($value, null, ['single'=>true,'schema'=>$schema]);
        if ($old !== $new) $projection_differences++;
        $normalized = $value === null && $after === 'array' ? [] : $new;
        $kind = gettype($old).'->'.gettype($new);
        $projections[$kind] = ($projections[$kind] ?? 0) + 1;
        if (is_wp_error(rest_validate_value_from_schema($normalized, $schema, 'metadata'))) $normalized_invalid++;
        if (is_string($value)) {
            $shape = is_array($new) ? (count($new) === 1 ? 'one_item' : (count($new) === 0 ? 'empty' : 'multiple_items')) : gettype($new);
            $legacy_scalar_projection[$shape] = ($legacy_scalar_projection[$shape] ?? 0) + 1;
        }
    }
    $changed[] = ['subtype'=>$subtype,'field'=>$key,'before'=>$before,'after'=>$after,'schema'=>$schema,'rows'=>count($rows),'shapes'=>$shapes,'validation_failures'=>$invalid,'registered_type'=>$registered['type']??null,'registered_rest_schema'=>$current_schema,'default_projection_types'=>$projections,'legacy_scalar_projection'=>$legacy_scalar_projection,'null_to_empty_projection_failures'=>$normalized_invalid,'default_projection_differences'=>$projection_differences,'registered_prepare_callback'=>$callback_kind,'schema_equal'=>$schema==$current_schema];
}
echo wp_json_encode(['scanned'=>$scanned,'changed'=>$changed], JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT), PHP_EOL;
