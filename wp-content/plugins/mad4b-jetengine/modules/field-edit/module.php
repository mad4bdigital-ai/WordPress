<?php
defined('ABSPATH') || exit;

final class MAD4B_Field_Edit {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', static function () {
            wp_register_ability_category('mad4b-fields', ['label'=>'MAD4B Fields','description'=>'Native field editing']);
        });
        add_action('wp_abilities_api_init', static function () {
            wp_register_ability('mad4b/edit-field', [
                'label'=>'Edit a native field',
                'description'=>'Preview a change first. For apply, supply the revision from preview. Taxonomy add preserves other links.',
                'category'=>'mad4b-fields',
                'input_schema'=>['type'=>'object','required'=>['post_id','field','mode'],'additionalProperties'=>false,
                    'properties'=>[
                        'post_id'=>['type'=>'integer','minimum'=>1],
                        'field'=>['type'=>'string','minLength'=>1],
                        'mode'=>['type'=>'string','enum'=>['add','remove','quick_editable','set']],
                        'value'=>['type'=>['array','string','integer','number','boolean','object']],
                        'revision'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                    ]],
                'output_schema'=>['type'=>'object'],
                'permission_callback'=>static fn($a)=>current_user_can('manage_options') && current_user_can('edit_post',$a['post_id']),
                'execute_callback'=>[self::class,'run'],
                'meta'=>['show_in_rest'=>true,'mcp'=>['public'=>true,'type'=>'tool']],
            ]);
        });
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b field-edit', static function ($args) {
                $input = json_decode($args[0] ?? '', true);
                if (!is_array($input)) WP_CLI::error('Expected JSON object');
                $result = wp_get_ability('mad4b/edit-field')->execute($input);
                if (is_wp_error($result)) WP_CLI::error($result->get_error_message());
                WP_CLI::line(wp_json_encode($result));
            });
        }
    }

    public static function run($a) {
        global $wpdb;
        $post = get_post($a['post_id']);
        $key = $a['field'];
        $mode = $a['mode'];
        $value = $a['value'] ?? null;
        $bad = new WP_Error('unsupported_field','Unsupported field, value or operation',['status'=>400]);
        if (!$post || !current_user_can('manage_options') || !current_user_can('edit_post',$post->ID)) return $bad;
        $type = $post->post_type;
        $id = $post->ID;
        $conflict = new WP_Error('field_changed','Preview again before applying',['status'=>409]);
        if ($mode === 'add' || $mode === 'remove') {
            $tax = get_taxonomy($key);
            if (!$tax || !$tax->show_in_rest || !is_object_in_taxonomy($type,$key)
                || !current_user_can($tax->cap->assign_terms) || !is_array($value) || !$value) return $bad;
            foreach ($value as $term) {
                if (!is_int($term) || $term < 1 || !term_exists($term,$key) || !current_user_can('assign_term',$term)) return $bad;
            }
            $before = wp_get_object_terms($id,$key,['fields'=>'ids']);
            if (is_wp_error($before)) return $before;
            $before = array_map('intval',$before);
            sort($before);
            $after = $mode === 'add' ? array_unique(array_merge($before,$value)) : array_diff($before,$value);
            sort($after);
            $write = static fn()=> $mode === 'add' ? wp_add_object_terms($id,$value,$key) : wp_remove_object_terms($id,$value,$key);
        } elseif ($mode === 'quick_editable') {
            // Only patch a single existing field flag. Preserve the rest of the JetEngine definition.
            if (!is_bool($value) || !current_user_can('manage_options')) return $bad;
            $table = $wpdb->prefix.'jet_post_types';
            $rows = $wpdb->get_results($wpdb->prepare("SELECT id,meta_fields FROM $table WHERE slug=%s AND status='publish'",$type));
            if (count($rows)!==1) return $bad;
            $row = $rows[0];
            $fields = maybe_unserialize($row->meta_fields);
            if (!is_array($fields)) return $bad;
            $matches = array_keys(array_filter($fields,static fn($f)=>($f['name']??null)===$key));
            if (count($matches)!==1) return $bad;
            $i = $matches[0];
            $field = $fields[$i];
            if ($value && !in_array($field['type']??'', ['text','textarea','number','date','time','datetime-local','select','radio','switcher','colorpicker'],true)) return $bad;
            $before = !empty($field['quick_editable']);
            $after = $value;
            $fields[$i]['quick_editable'] = $value;
            $write = static fn()=> $wpdb->query($wpdb->prepare("UPDATE $table SET meta_fields=%s WHERE id=%d AND BINARY meta_fields=%s",maybe_serialize($fields),$row->id,$row->meta_fields))===1;
        } else {
            // Discover the exact WordPress REST meta schema, including globally
            // registered fields, collection fields and native REST aliases.
            $registered = array_merge(get_registered_meta_keys('post'),get_registered_meta_keys('post',$type));
            if ($mode!=='set' || empty($registered[$key]['show_in_rest'])
                || !current_user_can('edit_post_meta',$id,$key) || is_protected_meta($key,'post') || $value===null) return $bad;
            $obj = get_post_type_object($type);
            if (!$obj || !$obj->show_in_rest) return $bad;
            $rest_meta = new WP_REST_Post_Meta_Fields($type);
            $rest_args = $registered[$key]['show_in_rest'];
            $rest_name = is_array($rest_args) ? ($rest_args['name']??$key) : $key;
            $schema = $rest_meta->get_field_schema()['properties'][$rest_name]??null;
            if (!is_array($schema) || !empty($schema['readonly'])) return $bad;
            $valid = rest_validate_value_from_schema($value,$schema,$rest_name);
            if (is_wp_error($valid)) return $valid;
            $after = rest_sanitize_value_from_schema($value,$schema,$rest_name);
            if (is_wp_error($after)) return $after;
            $route = '/'.($obj->rest_namespace ?: 'wp/v2').'/'.($obj->rest_base ?: $type).'/'.$id;
            $request = new WP_REST_Request('POST',$route);
            $request->set_body_params(['meta'=>[$rest_name=>$after]]);
            $before = $rest_meta->get_value($id,$request)[$rest_name]??null;
            $schema_revision = [$rest_name,$schema];
            $write = static function () use ($request) {
                $response = rest_do_request($request);
                return $response->is_error() ? $response->as_error() : true;
            };
        }
        $revision = hash('sha256',serialize([home_url(),$id,$type,$key,$mode,$before,$after,$row->meta_fields??null,$schema_revision??null]));
        $out = ['field'=>$key,'mode'=>$mode,'revision'=>$revision,'changed'=>$before!==$after,'applied'=>false];
        if (!isset($a['revision'])) return $out;
        if (!hash_equals($revision,$a['revision'])) return $conflict;
        if ($before===$after) return $out;
        $result = $write();
        if (is_wp_error($result)) return $result;
        if (!$result) return $conflict;
        $out['applied'] = true;
        return $out;
    }
}
return ['id'=>'field-edit','label'=>'Native field editing','version'=>'1.1.0','default_enabled'=>true,
    'dependencies'=>[],'boot'=>[MAD4B_Field_Edit::class,'boot']];
