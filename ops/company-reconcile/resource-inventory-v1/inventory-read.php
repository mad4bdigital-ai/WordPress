<?php
/** Fixed, read-only inventory probe; use through enrolled WP-CLI readers. */
// Export structural field identity only. Defaults and company values stay on site.
function mad4b_inventory_definition_array($raw) {
    if (is_string($raw)) {
        $raw = is_serialized($raw) ? unserialize($raw, ['allowed_classes' => false]) : json_decode($raw, true);
    }
    return is_array($raw) ? $raw : null;
}
function mad4b_inventory_field_types($raw) {
    $raw = mad4b_inventory_definition_array($raw);
    if ($raw === null) return null;
    $fields = [];
    $walk = static function($rows, $prefix, $depth) use (&$walk, &$fields) {
        if (!is_array($rows) || $depth > 12) return false;
        foreach ($rows as $field) {
            if (!is_array($field) || !is_string($field['name'] ?? null) ||
                $field['name'] === '' || !is_string($field['type'] ?? null) ||
                $field['type'] === '' || count($fields) >= 10000) return false;
            $key = $prefix.str_replace(['~','/'], ['~0','~1'], $field['name']);
            if (array_key_exists($key, $fields)) return false;
            $fields[$key] = $field['type'];
            if (isset($field['repeater-fields']) &&
                !$walk($field['repeater-fields'], $key.'/', $depth+1)) return false;
        }
        return true;
    };
    if (!$walk($raw, '', 0)) return null;
    ksort($fields);
    return (object)$fields;
}
/** Stored option-source declarations, not resolved choices or saved values. */
function mad4b_inventory_option_sources($raw): ?array {
    $raw=mad4b_inventory_definition_array($raw);if($raw===null)return null;
    $out=[];$visited=0;
    $identifier=static fn($v)=>is_string($v)&&preg_match('/^[A-Za-z0-9_.:-]{1,200}$/D',$v)?$v:null;
    $id=static fn($v)=>(is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]{0,17}$/D',(string)$v)?(string)$v:null;
    $walk=static function($rows,$prefix,$depth)use(&$walk,&$out,&$visited,$identifier,$id){
        if(!is_array($rows)||$depth>12)return false;
        foreach($rows as $field){
            if(++$visited>10000||!is_array($field))return false;
            $name=$field['name']??null;if(!is_string($name)||$name==='')continue;
            $key=$prefix.str_replace(['~','/'],['~0','~1'],$name);
            $source=$identifier($field['options_source']??null);
            $legacy=!isset($field['options_source'])&&!empty($field['options_from_glossary'])&&$id($field['glossary_id']??null)!==null;
            if($source!==null||$legacy||in_array($field['type']??null,['select','checkbox','radio'],true)){
                if(isset($out[$key]))return false;
                $out[$key]=['source'=>$legacy?'glossary':$source,'source_state'=>$legacy?'LEGACY_GLOSSARY':($source!==null?'DECLARED':'UNSPECIFIED'),
                    'field_type'=>$identifier($field['type']??null),
                    'manual_option_count'=>is_array($field['options']??null)?count($field['options']):null,
                    'shared_source'=>$identifier($field['shared_source']??null),
                    'glossary_id'=>$id($field['glossary_id']??null),'query_id'=>$id($field['query_id']??null),
                    'taxonomy'=>$identifier($field['taxonomy']??null),'return_value'=>$identifier($field['return_value']??null),
                    'query_value_field'=>$identifier($field['query_value_field']??null),'query_label_field'=>$identifier($field['query_label_field']??null),
                    'configuration_keys'=>array_values(array_filter(array_keys($field),static fn($k)=>is_string($k)&&preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$k))),
                    'effective_options_verified'=>false];
            }
            if(isset($field['repeater-fields'])&&!$walk($field['repeater-fields'],$key.'/', $depth+1))return false;
        }return true;
    };
    if(!$walk($raw,'',0))return null;ksort($out);return $out;
}
function mad4b_inventory_jet_families(array $rows): array {
    $families = [];
    foreach ($rows as $row) {
        $status = (string)($row['status'] ?? '');
        $family = match($status) {
            'publish' => 'post_type',
            'page' => 'options_page',
            'query' => 'query',
            'relation' => 'relation',
            'content-type' => 'content_type',
            'glossary'=>'glossary', 'built-in'=>'built_in_post_type',
            'data-store'=>'data_store', 'rest-api-endpoint'=>'rest_api_endpoint',
            default => 'unclassified:'.$status
        };
        $labels = mad4b_inventory_definition_array($row['labels'] ?? null);
        $args = mad4b_inventory_definition_array($row['args'] ?? null);
        $identity = in_array($family, ['post_type','options_page','content_type'], true)
            ? ($row['slug'] ?? null)
            : (in_array($family,['query','glossary'],true) ? ($labels['name'] ?? null)
                : ($family === 'relation' ? ($args['name'] ?? null) : null));
        $local_id=$row['id']??null;unset($row['id']);
        $families[$family][] = [
            'local_id'=>(is_int($local_id)||is_string($local_id))&&preg_match('/^[1-9][0-9]{0,17}$/D',(string)$local_id)?(string)$local_id:null,
            'native_status'=>$status,
            'option_sources'=>$family==='glossary'?null:mad4b_inventory_option_sources($row['meta_fields']??null),
            'glossary_option_count'=>$family==='glossary'&&is_array($options=mad4b_inventory_definition_array($row['meta_fields']??null))?count($options):null,
            'identity'=>is_string($identity) && trim($identity)!=='' ? $identity : null,
            'identity_kind'=>in_array($family,['post_type','options_page','content_type'],true)?'slug':'candidate_label_only',
            'field_types'=>mad4b_inventory_field_types($row['meta_fields']??null),
            'definition_sha256'=>hash('sha256',wp_json_encode($row))
        ];
    }
    ksort($families);
    return $families;
}
// Field and layout kinds come from the installed definitions, including extension types.
function mad4b_inventory_box_coverage(array $box): array {
    $args = $box['args'] ?? [];
    $kind = $args['object_type'] ?? null;
    $selectors = [];
    foreach (['allowed_post_type', 'allowed_tax', 'allowed_user_screens'] as $key) {
        $items = $args[$key] ?? null;
        if (!is_array($items) || count(array_filter($items, 'is_string')) !== count($items)) continue;
        $items = array_values(array_unique($items));
        sort($items, SORT_STRING);
        $selectors[$key] = $items;
    }
    $counts = []; $roles = []; $nested = 0; $visited = 0; $complete = true;
    $walk = static function($rows, $depth) use (&$walk, &$counts, &$roles, &$nested, &$visited, &$complete) {
        if (!is_array($rows) || $depth > 12) { $complete = false; return; }
        foreach ($rows as $row) {
            if (++$visited > 10000) { $complete = false; return; }
            if (!is_array($row)) { $complete = false; continue; }
            $role = $row['object_type'] ?? 'field';
            if (!is_string($role) || $role === '') { $complete = false; continue; }
            $roles[$role] = 1 + ($roles[$role] ?? 0);
            if ($role === 'field') {
                $type = $row['type'] ?? null;
                if (is_string($type) && $type !== '') {
                    $counts[$type] = 1 + ($counts[$type] ?? 0);
                    if ($depth > 0) ++$nested;
                } else { $complete = false; }
            }
            if (isset($row['repeater-fields'])) $walk($row['repeater-fields'], $depth + 1);
        }
    };
    $walk(mad4b_inventory_definition_array($box['meta_fields'] ?? null), 0);
    ksort($counts); ksort($roles);
    return ['object_type'=>is_string($kind) ? $kind : null, 'declared_selectors'=>(object)$selectors,
            'field_type_counts'=>(object)$counts, 'editor_role_counts'=>(object)$roles,
            'nested_fields'=>$nested, 'field_scan_complete'=>$complete];
}
function mad4b_inventory_meta_boxes($raw): ?array {
    if (!is_array($raw)) return null;
    $out=[];
    foreach ($raw as $box) {
        if (!is_array($box)) return null;
        $name=$box['args']['name']??null;
        $out[]=['identity'=>is_string($name)&&trim($name)!==''?$name:null,
            'identity_kind'=>'candidate_label_only',
            'coverage'=>mad4b_inventory_box_coverage($box),
            'option_sources'=>mad4b_inventory_option_sources($box['meta_fields']??null),
            'field_types'=>mad4b_inventory_field_types($box['meta_fields']??null),
            'definition_sha256'=>hash('sha256',wp_json_encode($box))];
    }
    return $out;
}
function mad4b_inventory_fluent_fields($raw): ?object {
    $form=mad4b_inventory_definition_array($raw);
    if (!is_array($form['fields']??null)) return null;
    $out=[];$visited=0;
    $walk=static function($rows,$prefix,$depth) use (&$walk,&$out,&$visited) {
        if (!is_array($rows)||$depth>12) return false;
        foreach ($rows as $row) {
            if (++$visited>10000 || !is_array($row)) return false;
            $element=$row['element']??null;
            if (!is_string($element)||$element==='') return false;
            $name=$row['attributes']['name']??null;
            if (is_string($name)&&$name!=='') {
                $key=$prefix.str_replace(['~','/'],['~0','~1'],$name);
                if (isset($out[$key])) return false;
                $out[$key]=$element;
            } else {
                $key=$prefix;
            }
            if (isset($row['columns'])) {
                if (!is_array($row['columns'])) return false;
                foreach ($row['columns'] as $column) {
                    if (!is_array($column)||!$walk($column['fields']??null,$prefix,$depth+1)) return false;
                }
            }
            if (isset($row['fields']) && !$walk($row['fields'],$key===$prefix?$prefix:$key.'/',$depth+1)) return false;
        }
        return true;
    };
    if (!$walk($form['fields'],'',0)) return null;
    ksort($out);
    return (object)$out;
}
// Do not evaluate dynamic tags or read the values they reference.
function mad4b_inventory_elementor_bindings($raw): ?array {
    $data=mad4b_inventory_definition_array($raw);
    if ($data===null) return null;
    $tags=[];$widgets=[];$references=[];$unknown=0;$visited=0;
    $walk=static function($value,$depth) use (&$walk,&$tags,&$widgets,&$references,&$unknown,&$visited) {
        if (++$visited>200000||$depth>60) return false;
        if (!is_array($value)) return true;
        if (is_string($value['widgetType']??null)&&$value['widgetType']!=='')
            $widgets[$value['widgetType']]=true;
        if (isset($value['__dynamic__'])) {
            if (!is_array($value['__dynamic__'])) return false;
            foreach ($value['__dynamic__'] as $text) {
                if (!is_string($text)) {$unknown++;continue;}
                $n=preg_match_all('/\[elementor-tag\b[^\]]*\]/',$text,$matches);
                if (!$n) {$unknown++;continue;}
                foreach ($matches[0] as $tag) {
                    if (!preg_match('/\bname="([a-zA-Z0-9_.-]+)"/',$tag,$name)||
                        !preg_match('/\bsettings="([^"]*)"/',$tag,$settings)) {$unknown++;continue;}
                    $tags[$name[1]]=true;
                    $cfg=json_decode(urldecode($settings[1]),true);
                    if (!is_array($cfg)) {$unknown++;continue;}
                    $key=match($name[1]) {
                        'jet-post-custom-field'=>'meta_field',
                        'jet-term-field'=>($cfg['term_field']??'')==='meta_field'?'meta_field':null,
                        'jet-post-custom-image'=>'img_field',
                        'jet-options-page'=>'option_field',
                        default=>null
                    };
                    // Only identifier-shaped references, no raw tag settings or fallback text.
                    $ref=$key!==null?($cfg[$key]??null):null;
                    if ($key!==null&&is_string($ref)&&preg_match('/^[A-Za-z0-9_.:\/\-]{1,200}$/D',$ref)) {
                        $tax=$cfg['taxonomy']??null;
                        $edge=['tag'=>$name[1],'field'=>$ref,
                            'taxonomy'=>is_string($tax)&&preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$tax)?$tax:null];
                        $references[wp_json_encode($edge)]=$edge;
                    } else {$unknown++;}
                }
            }
        }
        foreach ($value as $k=>$child) if ($k!=='__dynamic__'&&is_array($child)&&!$walk($child,$depth+1)) return false;
        return true;
    };
    if (!$walk($data,0)) return null;
    ksort($tags);ksort($widgets);ksort($references);
    return ['tags'=>array_keys($tags),'widgets'=>array_keys($widgets),
        'candidate_references'=>array_values($references),'unresolved_tag_count'=>$unknown];
}
function mad4b_inventory_theme_conditions($raw): ?array {
    if (!is_array($raw)) return null;
    $out=[];
    foreach ($raw as $condition) {
        if (!is_string($condition)||$condition==='') return null;
        $parts=explode('/',$condition);
        if (count($parts)>4||!in_array($parts[0],['include','exclude'],true)) return null;
        $out[]=['kind'=>$parts[0],'scope'=>$parts[1]??'','subscope'=>$parts[2]??'',
            'local_target_present'=>isset($parts[3])&&$parts[3]!=='',
            'raw_sha256'=>hash('sha256',$condition)];
    }
    usort($out,static fn($a,$b)=>strcmp($a['raw_sha256'],$b['raw_sha256']));
    return $out;
}
/** Reflect registered objects only; no constructor, callback or get_name invocation. */
function mad4b_inventory_registered_providers(array $registry): array {
    $roots=[];
    foreach (['wp-content/plugins'=>'WP_PLUGIN_DIR','wp-content/mu-plugins'=>'WPMU_PLUGIN_DIR'] as $prefix=>$constant) {
        if (defined($constant) && ($root=realpath(constant($constant)))!==false) $roots[$prefix]=$root.DIRECTORY_SEPARATOR;
    }
    $result=[];$digests=[];
    foreach ($registry as $name=>$provider) {
        if (!is_string($name)||$name==='') continue;
        $row=['state'=>'UNRESOLVED_PROVIDER'];
        if (is_array($provider)) {
            $instance=$provider['instance']??null;$declared=$provider['class']??null;
            if (is_object($instance)&&is_string($declared)&&strcasecmp(get_class($instance),$declared)!==0) {
                $result[$name]=['state'=>'REGISTRY_CLASS_CONFLICT'];continue;
            }
            $provider=is_object($instance)?$instance:$declared;
        }
        $class=is_object($provider)?get_class($provider):(is_string($provider)&&class_exists($provider,false)?$provider:null);
        if ($class!==null) {
            try {
                $reflection=new ReflectionClass($class);$file=$reflection->getFileName();
                $real=is_string($file)?realpath($file):false;
                $row['class']=strtolower($reflection->getName());
                if ($real!==false) foreach($roots as $prefix=>$root) {
                    if (!str_starts_with($real,$root)) continue;
                    if (!isset($digests[$real])) {
                        $body=is_file($real)&&is_readable($real)&&filesize($real)<=8388608?file_get_contents($real):false;
                        $digests[$real]=is_string($body)?sha1('blob '.strlen($body).chr(0).$body):null;
                    }
                    $row+=['source_path'=>$prefix.'/'.str_replace(DIRECTORY_SEPARATOR,'/',substr($real,strlen($root))),'git_blob_candidate'=>$digests[$real]];
                    $row['state']=$digests[$real]!==null?'REFLECTED_SOURCE':'SOURCE_BYTES_UNAVAILABLE';break;
                }
            } catch(Throwable $e) { $row['state']='REFLECTION_UNAVAILABLE'; }
        }
        $result[$name]=$row;
    }
    ksort($result);return $result;
}
/** Observe the existing provider callbacks without calling any of them. */
function mad4b_inventory_option_source_providers(): ?array {
    global $wp_filter;
    $hook=$wp_filter['jet-engine/meta-fields/field-options']??null;
    if(!is_object($hook)||!is_array($hook->callbacks??null))return null;
    $result=[];
    foreach($hook->callbacks as $priority=>$callbacks) foreach($callbacks as $entry) {
        $fn=$entry['function']??null;
        try {
            $source=null;$symbol=null;$providerClass=null;
            if(is_array($fn)&&is_object($fn[0]??null)&&is_string($fn[1]??null)){
                $r=new ReflectionMethod($fn[0],$fn[1]);$symbol=strtolower(get_class($fn[0]).'::'.$fn[1]);
                $source=get_object_vars($fn[0])['source_name']??null;
                $providerClass=mad4b_inventory_registered_providers(['provider'=>$fn[0]])['provider']??null;
            }elseif($fn instanceof Closure){$r=new ReflectionFunction($fn);}
            elseif(is_string($fn)&&function_exists($fn)){$r=new ReflectionFunction($fn);$symbol=strtolower($fn);}
            elseif(is_array($fn)&&is_string($fn[0]??null)&&class_exists($fn[0],false)&&is_string($fn[1]??null)){
                $r=new ReflectionMethod($fn[0],$fn[1]);$symbol=strtolower($fn[0].'::'.$fn[1]);
            }else{ $result[]=['state'=>'UNRESOLVED_CALLBACK','priority'=>$priority];continue; }
            $file=$r->getFileName();$real=is_string($file)?realpath($file):false;$path=null;$blob=null;$selectors=[];
            if($real!==false)foreach(['wp-content/plugins'=>'WP_PLUGIN_DIR','wp-content/mu-plugins'=>'WPMU_PLUGIN_DIR'] as $prefix=>$constant){
                $root=defined($constant)?realpath(constant($constant)):false;
                if($root===false||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))continue;
                $path=$prefix.'/'.str_replace(DIRECTORY_SEPARATOR,'/',substr($real,strlen($root)+1));
                $body=is_file($real)&&is_readable($real)&&filesize($real)<=8388608?file_get_contents($real):false;
                if(is_string($body)){
                    $blob=sha1('blob '.strlen($body).chr(0).$body);
                    // Narrow lexical guard evidence. Never evaluate callbacks or infer exclusive ownership.
                    $slice=implode("\n",array_slice(explode("\n",$body),$r->getStartLine()-1,$r->getEndLine()-$r->getStartLine()+1));
                    $tokens=token_get_all('<?php '.$slice);$clean='';
                    foreach($tokens as $token)if(!is_array($token)||!in_array($token[0],[T_COMMENT,T_DOC_COMMENT,T_WHITESPACE],true))$clean.=is_array($token)?$token[1]:$token;
                    preg_match_all("~\\\$[A-Za-z_][A-Za-z0-9_]*\\[['\"]options_source['\"]\\](?:\\?\\?['\"]['\"]\\))?(!==|===|!=|==)['\"]([A-Za-z0-9_-]+)['\"]~",$clean,$matches);
                    $selectors=array_values(array_unique($matches[2]??[]));
                }break;
            }
            $result[]=['state'=>$blob!==null?'REFLECTED_SOURCE':'CALLBACK_SOURCE_UNAVAILABLE',
                'priority'=>$priority,'accepted_args'=>$entry['accepted_args']??null,'symbol'=>$symbol,
                'source_name'=>is_string($source)&&preg_match('/^[A-Za-z0-9_-]+$/D',$source)?$source:null,
                'selector_candidates'=>$selectors,'source_path'=>$path,'git_blob_candidate'=>$blob,
                'declaring_method_class'=>$r instanceof ReflectionMethod?strtolower($r->getDeclaringClass()->getName()):null,
                'provider_class_source'=>$providerClass,
                'start_line'=>$r->getStartLine(),'end_line'=>$r->getEndLine(),'callback_executed'=>false];
        }catch(Throwable $e){$result[]=['state'=>'REFLECTION_UNAVAILABLE','priority'=>$priority];}
    }return $result;
}
global $wpdb;require_once ABSPATH.'wp-admin/includes/plugin.php';$plugins=[];foreach(get_plugins() as $name=>$p){$plugins[$name]=['version'=>$p['Version'],'active'=>is_plugin_active($name)];}$pts=[];foreach(get_post_types([], 'objects') as $k=>$p){if(!$p->_builtin)$pts[$k]=['public'=>$p->public,'hierarchical'=>$p->hierarchical,'show_in_rest'=>$p->show_in_rest];}$tax=[];foreach(get_taxonomies([], 'objects') as $k=>$t){if(!$t->_builtin){$types=$t->object_type;sort($types);$tax[$k]=['object_types'=>$types,'hierarchical'=>$t->hierarchical,'public'=>$t->public];}}$tables=[];foreach($wpdb->get_col('SHOW TABLES') as $t){if(strpos($t,$wpdb->prefix)!==0)continue;$key=substr($t,strlen($wpdb->prefix));if(!preg_match('/^(jet_|jetengine_|jet_cct_|icl_)/',$key))continue;if(!preg_match('/^[A-Za-z0-9_]+$/D',$t))continue;$cols=$wpdb->get_results('SHOW COLUMNS FROM `'.$t.'`',ARRAY_A);$tables[$key]=array_map(static function($r){return [$r['Field'],$r['Type'],$r['Null'],$r['Key']];},$cols);}$templates=[];$rows=$wpdb->get_results("SELECT ID,post_name,post_status FROM {$wpdb->posts} WHERE post_type IN ('elementor_library','jet-engine','jet-smart-filters','jet-form-builder') AND post_status IN ('publish','draft') ORDER BY ID LIMIT 1501",ARRAY_A);if(count($rows)>1500)WP_CLI::error('bounded resource inventory exceeded');foreach($rows as $row){$id=(int)$row['ID'];$p=get_post($id);$kind=get_post_meta($id,'_elementor_template_type',true);$lang=apply_filters('wpml_element_language_code',null,['element_id'=>$id,'element_type'=>'post_'.$p->post_type]);$data=get_post_meta($id,'_elementor_data',true);$bindings=$p->post_type==='elementor_library'?mad4b_inventory_elementor_bindings($data):null;$conditions=$p->post_type==='elementor_library'?(metadata_exists('post',$id,'_elementor_conditions')?mad4b_inventory_theme_conditions(get_post_meta($id,'_elementor_conditions',true)):[]):null;$templates[]=['elementor_bindings'=>$bindings,'theme_conditions'=>$conditions,'id'=>$id,'slug'=>$row['post_name'],'type'=>$p->post_type,'kind'=>$kind,'lang'=>$lang,'status'=>$row['post_status'],'data_bytes'=>is_string($data)?strlen($data):0,'data_sha256'=>is_string($data)?hash('sha256',$data):null];}$languages=[];if(isset($GLOBALS['sitepress'])&&is_callable([$GLOBALS['sitepress'],'get_active_languages']))$languages=array_keys($GLOBALS['sitepress']->get_active_languages());sort($languages);$options=$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'jet\\_%' OR option_name LIKE 'jetengine%' OR option_name LIKE 'elementor\\_%' ORDER BY option_name LIMIT 1001");if(count($options)>1000)WP_CLI::error('option inventory exceeded');$options=array_values(array_filter($options,static function($k){return !preg_match('/token|secret|key|license|password|credential|cache|transient|session|log/i',$k);}));$jet=[];$jet_families=null;foreach(['jet_post_types','jet_taxonomies'] as $name){$jet[$name]=null;if(!isset($tables[$name]))continue;$cols=array_column($tables[$name],0);$allowed=array_values(array_intersect(['id','slug','status','object_type','labels','args','meta_fields'],$cols));if(!in_array('slug',$allowed,true))continue;$rows=$wpdb->get_results('SELECT '.implode(',',array_map(static function($k){return '`'.$k.'`';},$allowed)).' FROM `'.$wpdb->prefix.$name.'` LIMIT 501',ARRAY_A);if(count($rows)>500)WP_CLI::error('definition inventory exceeded');$jet[$name]=[];if($name==='jet_post_types'&&in_array('status',$allowed,true))$jet_families=(object)mad4b_inventory_jet_families($rows);foreach($rows as $row){$slug=$row['slug'];$local_id=$row['id']??null;unset($row['slug'],$row['id']);$jet[$name][]=['slug'=>$slug,'local_id'=>$local_id===null?null:(string)$local_id,'option_sources'=>mad4b_inventory_option_sources($row['meta_fields']??null),'field_types'=>mad4b_inventory_field_types($row['meta_fields']??null),'definition_sha256'=>hash('sha256',wp_json_encode($row))];}}
// Read only native form definitions. Never query submissions or form metadata values.
$ff=null;
$ff_table=$wpdb->prefix.'fluentform_forms';
if (in_array($ff_table,$wpdb->get_col('SHOW TABLES'),true) &&
    preg_match('/^[A-Za-z0-9_]+$/D',$ff_table)) {
    $ff_rows=$wpdb->get_results('SELECT title,status,form_fields FROM '.$ff_table.' ORDER BY id LIMIT 501',ARRAY_A);
    if (is_array($ff_rows)&&count($ff_rows)<=500&&$wpdb->last_error==='') {
        $ff=[];
        foreach ($ff_rows as $row) {
            $ff[]=['identity'=>is_string($row['title']??null)&&trim($row['title'])!==''?$row['title']:null,
                'identity_kind'=>'candidate_label_only','status'=>$row['status']??null,
                'field_types'=>mad4b_inventory_fluent_fields($row['form_fields']??null),
                'definition_sha256'=>hash('sha256',wp_json_encode($row))];
        }
    }
}
$boxes=mad4b_inventory_meta_boxes(get_option('jet_engine_meta_boxes',null));
$widgets=null;$widget_providers=null;if(class_exists('Elementor\Plugin')){$manager=\Elementor\Plugin::$instance->widgets_manager??null;if(is_object($manager)&&is_callable([$manager,'get_widget_types'])){$widget_registry=$manager->get_widget_types();$widgets=array_keys($widget_registry);sort($widgets);$widget_providers=mad4b_inventory_registered_providers($widget_registry);}}
$tags=null;$tag_providers=null;
if(class_exists('Elementor\Plugin')){
    $manager=\Elementor\Plugin::$instance->dynamic_tags??null;
    if(is_object($manager)&&is_callable([$manager,'get_tags'])){
        $tag_registry=$manager->get_tags();$tags=array_keys($tag_registry);sort($tags);$tag_providers=mad4b_inventory_registered_providers($tag_registry);
    }
}
$translatable=[];$settings=get_option('icl_sitepress_settings',[]);foreach(['custom_posts_sync_option','taxonomies_sync_option'] as $name){$v=$settings[$name]??null;$translatable[$name]=is_array($v)?array_filter($v,'is_scalar'):null;}
$field_policy=$settings['translation-management']['custom_fields_translation']??null;
$translatable['custom_fields_translation']=is_array($field_policy)?(object)array_filter($field_policy,static fn($v)=>is_int($v)||is_string($v)&&ctype_digit($v)):null;
$design_policy=get_option('mad4b_wpml_design_auto_sync_enabled_v1','yes');
$translatable['mad4b_design_auto_sync']=in_array($design_policy,['yes','no'],true)?$design_policy:null;
$definitions=[];foreach(['jet_engine_meta_boxes','jet_engine_modules','elementor_cpt_support','elementor_disabled_elements'] as $name){$v=get_option($name,null);$definitions[$name]=$v===null?null:['sha256'=>hash('sha256',wp_json_encode($v)),'count'=>is_array($v)?count($v):null];}
$resource_meta=[];foreach(['jet-engine','jet-smart-filters','jet-form-builder','elementor_library'] as $type){$query=$wpdb->prepare("SELECT DISTINCT m.meta_key FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE p.post_type=%s ORDER BY m.meta_key LIMIT 501",$type);$keys=$wpdb->get_col($query);if(count($keys)>500)WP_CLI::error('resource meta inventory exceeded');$resource_meta[$type]=array_values(array_filter($keys,static function($k){return !preg_match('/token|secret|password|credential|license|session|log/i',$k);}));}
echo wp_json_encode(['contract'=>'mad4b.company.resource.inventory.readonly.v1','site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'profile_digest'=>MAD4B_SCP_Site_Profile::profile_digest(),'enrolled'=>MAD4B_SCP_Site_Profile::site_urls_match_enrollment(),'origin'=>untrailingslashit(home_url()),'environment'=>wp_get_environment_type(),'plugins'=>$plugins,'theme'=>get_stylesheet(),'post_types'=>$pts,'taxonomies'=>$tax,'definition_tables'=>$tables,'resources'=>$templates,'languages'=>$languages,'default_language'=>apply_filters('wpml_default_language',null),'definition_option_names'=>$options,'jet_definitions'=>$jet,'jet_definition_families'=>$jet_families,'option_source_providers'=>mad4b_inventory_option_source_providers(),'jet_meta_boxes'=>$boxes,'fluent_form_definitions'=>$ff,'registered_widgets'=>$widgets,'registered_dynamic_tags'=>$tags,'registered_widget_providers'=>$widget_providers,'registered_dynamic_tag_providers'=>$tag_providers,'wpml_translation_policy'=>$translatable,'selected_definition_options'=>$definitions,'resource_meta_keys'=>$resource_meta]);