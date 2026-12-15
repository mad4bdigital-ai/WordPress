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
