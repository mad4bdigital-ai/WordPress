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
                'input_schema'=>['type'=>'object','required'=>['mode'],'additionalProperties'=>false,
                    'properties'=>[
                        'post_id'=>['type'=>'integer','minimum'=>1],
                        'term_id'=>['type'=>'integer','minimum'=>1],
                        'provider'=>['type'=>'string','enum'=>array_merge(array_keys(self::configuration_planners()),['relation','options','cct'])],
                        'input'=>['type'=>'object','additionalProperties'=>true],
                        'field'=>['type'=>'string','minLength'=>1],
                        'mode'=>['type'=>'string','enum'=>['add','remove','quick_editable','set','configuration_preview','native']],
                        'value'=>['type'=>['array','string','integer','number','boolean','object']],
                        'revision'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$'],
                    ]],
                'output_schema'=>['type'=>'object'],
                'permission_callback'=>[self::class,'allowed'],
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

    private static function configuration_planners(): array {
        // Existing provider plans are read/preview contracts, never write delegates.
        return ['definition'=>'jetengine/definition-plan','query'=>'jetengine/query-plan',
            'query_batch'=>'jetengine/query-batch-plan','listing'=>'jetengine/listing-plan',
            'settings'=>'jetengine/settings-plan','glossary_store'=>'jetengine/glossary-store-plan'];
    }

    public static function allowed($a): bool {
        if (!is_array($a) || !current_user_can('manage_options')) return false;
        if (in_array($a['mode']??null,['configuration_preview','native'],true))
            return !isset($a['post_id']) && !isset($a['term_id']);
        if (isset($a['term_id']))
            return !isset($a['post_id']) && ($a['mode']??null)==='set' && current_user_can('edit_term',$a['term_id']);
        return isset($a['post_id']) && current_user_can('edit_post',$a['post_id']);
    }

    private static function native(array $a) {
        $bad=new WP_Error('unsupported_native_field','Unsupported native field or resource',['status'=>400]);
        $in=$a['input']??[];
        $op=$a['provider']??'';
        if (!is_array($in) || isset($a['field']) || isset($a['value']) || !function_exists('jet_engine')) return $bad;
        if ($op==='query') {
            // A native query operation owns its own expected hash, receipts and permissions.
            if (isset($a['revision']) || empty($in['expected_args_sha256'])) return $bad;
            $ability=wp_get_ability('jetengine/update-existing-query');
            if (!$ability) return $bad;
            $result=$ability->execute($in);
            return is_wp_error($result)?$result:['provider'=>$op,'result'=>$result];
        }
        $key=$in['key']??'';
        $slug=$in['slug']??'';
        $id=$in['id']??0;
        $value=$in['value']??null;
        if (!is_string($key)||!is_string($slug)||!is_int($id)||$id<0) return $bad;
        $definition=[];
        if ($op==='relation') {
            $parent=$in['parent']??0;
            $child=$in['child']??0;
            if (!$id || !is_int($parent)||!is_int($child)||min($parent,$child)<1||!is_bool($value)) return $bad;
            $rel=jet_engine()->relations->get_active_relations($id);
            if (!is_object($rel)||$rel->get_args('type')!=='many_to_many') return $bad;
            foreach (['parent_object'=>$parent,'child_object'=>$child] as $side=>$post) {
                $type=get_post_type($post);
                if (!$type||$rel->get_args($side)!=='posts::'.$type||!current_user_can('edit_post',$post)) return $bad;
                $definition[]=$rel->get_args($side);
            }
            $read=static fn()=>in_array($child,array_map('intval',$rel->get_children($parent,'ids')),true);
            $write=static fn()=> $value?$rel->update($parent,$child):$rel->delete_rows($parent,$child,true);
        } else {
            if (!$slug||!$key||$key[0]==='_'||str_starts_with($key,'cct_')) return $bad;
            if ($op==='options') {
                $page=jet_engine()->options_pages->registered_pages[$slug]??null;
                if (!$page||!current_user_can($page->page['capability']??'manage_options')) return $bad;
                $definition=$page->get_prepared_fields()[$key]??[];
                $read=static fn()=>$page->get($key,null);
                $write=static fn()=>$page->update_options([$key=>$value],false,true);
            } elseif ($op==='cct' && $id && class_exists(\Jet_Engine\Modules\Custom_Content_Types\Module::class)) {
                $type=\Jet_Engine\Modules\Custom_Content_Types\Module::instance()->manager->get_content_types($slug);
                if (!$type||!$type->user_has_access()) return $bad;
                $definition=$type->get_formatted_fields()[$key]??[];
                $item=(array)$type->get_db()->get_item($id);
                if ((int)($item['_ID']??0)!==$id||!array_key_exists($key,$item)||empty($item['cct_status'])) return $bad;
                $read=static fn()=>((array)$type->get_db()->get_item($id))[$key]??null;
                $write=static fn()=>$type->get_item_handler()->update_item(['_ID'=>$id,'cct_status'=>$item['cct_status'],$key=>$value]);
            } else return $bad;
            if (!is_string($value)||!in_array($definition['type']??'', ['text','textarea'],true)
                || !empty($definition['is_required']) && trim($value)==='') return $bad;
            $valueClean=$definition['type']==='text'?sanitize_text_field($value):sanitize_textarea_field($value);
            if ($value!==$valueClean) return $bad;
        }
        $before=$read();
        $hash=hash('sha256',wp_json_encode([home_url(),$op,$in,$before,$definition,$item??null],JSON_THROW_ON_ERROR));
        $out=['provider'=>$op,'revision'=>$hash,'changed'=>$before!==$value,'applied'=>false];
        if (!isset($a['revision'])) return $out;
        if (!hash_equals($hash,$a['revision'])) return new WP_Error('field_changed','Preview again',['status'=>409]);
        if (!$out['changed']) return $out;
        $result=$write();
        if (is_wp_error($result)) return $result;
        if ($read()!==$value) return new WP_Error('readback_failed','Check native storage before retrying',['status'=>409]);
        $out['applied']=true;
        return $out;
    }

    public static function run($a) {
        global $wpdb;
        $bad = new WP_Error('unsupported_field','Unsupported field, value or operation',['status'=>400]);
        if (!self::allowed($a)) return $bad;
        $mode = $a['mode']??'';
        if ($mode==='native') return self::native($a);
        if ($mode==='configuration_preview') {
            $name=self::configuration_planners()[$a['provider']??'']??null;
            if (!$name || !is_array($a['input']??null) || isset($a['revision']) || isset($a['field']) || isset($a['value'])) return $bad;
            $ability=wp_get_ability($name);
            if (!$ability) return new WP_Error('provider_unavailable','Native configuration planner unavailable',['status'=>503]);
            $plan=$ability->execute($a['input']);
            if (is_wp_error($plan)) return $plan;
            return ['provider'=>$name,'plan'=>$plan,'applied'=>false,'preview_only'=>true];
        }
        if (!is_string($a['field']??null) || $a['field']==='' || isset($a['provider']) || isset($a['input'])) return $bad;
        $key = $a['field'];
        $value = $a['value'] ?? null;
        $meta_type=isset($a['term_id'])?'term':'post';
        if ($meta_type==='term') {
            $object=get_term($a['term_id']);
            if (!$object || is_wp_error($object)) return $bad;
            $type=$object->taxonomy;
            $id=$object->term_id;
        } else {
            $object=get_post($a['post_id']);
            if (!$object) return $bad;
            $type=$object->post_type;
            $id=$object->ID;
        }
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
            $registered = array_merge(get_registered_meta_keys($meta_type),get_registered_meta_keys($meta_type,$type));
            if ($mode!=='set' || empty($registered[$key]['show_in_rest'])
                || !current_user_can('edit_'.$meta_type.'_meta',$id,$key) || is_protected_meta($key,$meta_type) || $value===null) return $bad;
            $obj = $meta_type==='term'?get_taxonomy($type):get_post_type_object($type);
            if (!$obj || !$obj->show_in_rest) return $bad;
            $rest_meta = $meta_type==='term'?new WP_REST_Term_Meta_Fields($type):new WP_REST_Post_Meta_Fields($type);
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
        $revision = hash('sha256',serialize([home_url(),$meta_type,$id,$type,$key,$mode,$before,$after,$row->meta_fields??null,$schema_revision??null]));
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
return ['id'=>'field-edit','label'=>'Native field editing','version'=>'1.3.0','default_enabled'=>true,
    'dependencies'=>[],'boot'=>[MAD4B_Field_Edit::class,'boot']];
