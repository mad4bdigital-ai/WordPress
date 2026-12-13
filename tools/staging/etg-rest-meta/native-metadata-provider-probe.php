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
    if ($after === $before) continue;
    $key = $field['name'];
    $rest = $object->get_rest_schema($after);
    $schema = is_array($rest) ? ($rest['schema'] ?? ['type'=>$after]) : ['type'=>$after];
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE p.post_type=%s AND m.meta_key=%s", $subtype, $key
    ), ARRAY_A);
    if ($wpdb->last_error) throw new RuntimeException('Metadata read failed');
    $shapes = [];
    $invalid = 0;
    // get_col() calls get_var(), which converts empty strings to null.
    // Preserve the exact SQL value; never coalesce missing and null.
    foreach ($rows as $row) {
        if (!array_key_exists('meta_value', $row)) throw new RuntimeException('Missing metadata column');
        $raw = $row['meta_value'];
        $value = maybe_unserialize($raw);
        $shape = is_array($value) ? (empty($value) ? 'empty_array' : (array_is_list($value) ? 'list' : 'map')) : ($value === '' ? 'empty_string' : gettype($value));
        $shapes[$shape] = ($shapes[$shape] ?? 0) + 1;
        if (is_wp_error(rest_validate_value_from_schema($value, $schema, 'metadata'))) $invalid++;
    }
    $changed[] = ['subtype'=>$subtype,'field'=>$key,'before'=>$before,'after'=>$after,'schema'=>$schema,'rows'=>count($rows),'shapes'=>$shapes,'validation_failures'=>$invalid];
}
echo wp_json_encode(['scanned'=>$scanned,'changed'=>$changed], JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT), PHP_EOL;
