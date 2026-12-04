<?php
/**
 * MAD4B Provider Field Intelligence v1
 *
 * Read-only capability, storage, translation and use-case discovery.
 * Discover actual provider fields rather than assuming configured integrations
 * from plugin names. No values, secrets, permissions or writes are inferred.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Provider_Field_Intelligence {
    const CONTRACT='mad4b.provider-field-intelligence.v1';
    const LIMIT=500;
    const OBSERVED_LIMIT=350;

    private static function valid($key):bool {
        return is_string($key) && strlen($key)<=120
            && preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/D',$key)===1
            && !preg_match('/(password|secret|token|credentials?|private_key|auth_nonce|session_key)/i',$key);
    }
    private static function row($key):array {
        return [
            'key'=>$key,'provider'=>'wordpress_observed',
            'sources'=>[], 'declared'=>false,
            'observed_records'=>0,'storage'=>'post_meta',
            'field_type'=>'unknown','value_format'=>'unknown',
            'rest_exposed'=>false,'wpml_translation'=>'unconfigured',
            'wpml_translation_source'=>'not_declared',
            'translation_is_approved'=>false,
            'is_media_field'=>false,'is_seo_field'=>false,
            'media_visual_review_required'=>false,
            'authorizes_edit'=>false,'authorizes_translation_write'=>false,
        ];
    }
    private static function classify(array &$r):void {
        $key=$r['key'];
        if(0===strpos($key,'rank_math_') && $r['provider']==='wordpress_observed')
            $r['provider']='rank_math_observed';
        if(0===strpos($key,'_elementor_') && $r['provider']==='wordpress_observed')
            $r['provider']='elementor_observed';
        $r['is_seo_field']=0===strpos($key,'rank_math_') ||
            in_array($key,['_yoast_wpseo_title','_yoast_wpseo_metadesc'],true);
        $r['is_media_field']=in_array($r['field_type'],['media','gallery','image'],true)
            ||(bool)preg_match('/(?:^|_)(?:image|gallery|thumbnail|hero|photo|logo|icon|cover)(?:_|$)/i',$key)
            ||$key==='_thumbnail_id' ||$key==='_wp_attachment_image_alt';
        $r['media_visual_review_required']=$r['is_media_field']
            && !in_array($key,['_wp_attachment_image_alt'],true);
        $r['suggested_handling']=$r['is_media_field']
            ?($key==='_wp_attachment_image_alt'?'localized_alt_text_review':
                'verify_asset_identity_and_image_subject_per_locale')
            :($r['is_seo_field']?'localized_seo_copy_review':'according_to_provider_contract');
    }
    private static function wpml():array {
        $mode_map=[];
        $sitepress=$GLOBALS['sitepress']??null;
        if(is_object($sitepress) && method_exists($sitepress,'get_custom_fields_translation_settings')){
            foreach([0=>'ignore',1=>'copy',2=>'translate',3=>'copy_once'] as $flag=>$mode){
                $entries=$sitepress->get_custom_fields_translation_settings($flag);
                if(!is_array($entries))continue;
                foreach(array_slice($entries,0,1500) as $k){
                    if(self::valid($k))$mode_map[$k]=[
                        'mode'=>$mode,'source'=>'wpml_effective_configuration'];
                }
            }
        }
        $settings=(array)get_option('icl_sitepress_settings',[]);
        $attachment_setting=(int)($settings['custom_posts_sync_option']['attachment']??0);
        $langs=apply_filters('wpml_active_languages',null,['skip_missing'=>0]);
        $languages=is_array($langs)?array_keys($langs):[];
        $settings_mode=(array)($settings['custom_fields_translation']??[]);
        return [
            'available'=>is_object($sitepress),
            'attachment_translatable_configured'=>$attachment_setting===1,
            'attachment_translatable_value'=>$attachment_setting,
            'field_preferences'=>$mode_map,
            'declared_preferences_count'=>count($mode_map),
            'languages'=>array_slice($languages,0,20),
            'raw_field_settings_count'=>count($settings_mode),
        ];
    }
    /** Project the platform-owned schema contract into the legacy SCP response.
     * Discovery ownership remains in MAD4B Platform; SCP only enriches it with
     * site-level observed inventory, WPML preferences and custom-storage notes.
     */
    private static function nested_schema(array $children):array {
        $out=['state'=>'complete','items'=>[],'ambiguous_count'=>0];
        foreach($children as $child){
            if(!is_array($child)||!is_string($child['path']??null)){$out['state']='partial';continue;}
            $path=explode('.',$child['path']);
            $item=['name'=>(string)($child['key']??end($path)),'path'=>$path,
                'field_type'=>(string)($child['field_type']??'unknown'),
                'independent_storage'=>false,'children'=>[]];
            if(!empty($child['children'])){
                $nested=self::nested_schema($child['children']);$item['children']=$nested['items'];
                if(($child['children_state']??'complete')!=='complete'||$nested['state']!=='complete')$out['state']='partial';
                $out['ambiguous_count']+=$nested['ambiguous_count'];
            }elseif(($child['children_state']??'complete')!=='complete')$out['state']='partial';
            $out['items'][]=$item;
        }
        return $out;
    }
    private static function declared_schema(array &$fields,$object,$subtype):array {
        $empty=['available'=>false,'context_found'=>false,'field_count'=>0,'context_basis'=>'platform_service_unavailable',
            'definition_limit_reached'=>false,'nested_definition_incomplete'=>false];
        if(!class_exists('MAD4B_Field_Mapping_Discovery_V1',false))
            return ['complete'=>false,'jet'=>$empty,'reasons'=>['platform_field_mapping_service_unavailable']];
        $kind=$object==='term'?'taxonomy':'post_type';
        $schema=MAD4B_Field_Mapping_Discovery_V1::discover($kind,$subtype);
        if(is_wp_error($schema))return ['complete'=>false,'jet'=>$empty,'reasons'=>[$schema->get_error_code()]];
        foreach($schema['fields'] as $definition){
            $key=$definition['key']??null;if(!self::valid($key))continue;
            if(!isset($fields[$key]))$fields[$key]=self::row($key);
            $r=&$fields[$key];$source=$definition['source']??'wordpress_registered_meta';
            $r['provider']=$source==='jetengine_meta_box'?'jetengine':'wordpress_registered';
            $r['declared']=true;$r['field_type']=sanitize_key((string)($definition['field_type']??'unknown'));
            $r['rest_exposed']=!empty($definition['show_in_rest']);
            $r['storage']=$definition['storage']??($object==='term'?'term_meta':'post_meta');
            $r['sources'][$source]=true;
            if($source==='jetengine_meta_box'){
                $r['sources']['jetengine_registered_fields']=true;
                $r['jetengine_field_id']=absint($definition['field_id']??0);
                $r['jetengine_object_type']='field';
                $r['value_format']=sanitize_key((string)($definition['value_format']??'unknown'));
                $r['nested_field_names']=[];
                $children=(array)($definition['children']??[]);
                foreach($children as $child)if(is_array($child))$r['nested_field_names'][]=$child['key']??'';
                if(($definition['kind']??'')==='repeater'){
                    $nested=self::nested_schema($children);
                    $nested['ambiguous_count']=(int)($definition['children_ambiguous_count']??0);
                    if(($definition['children_state']??'complete')!=='complete')$nested['state']='partial';
                    $r['nested_field_observation']=$nested;
                }elseif($children||($definition['children_state']??'complete')==='non_repeater_review')
                    $r['nested_field_observation']=['state'=>'non_repeater_review','items'=>[],'ambiguous_count'=>0];
            }
            unset($r);
        }
        $jetDefinition=(array)($schema['jetengine']??[]);
        $jet=['available'=>!empty($jetDefinition['available']),
            'context_found'=>!empty($jetDefinition['context_found']),
            'field_count'=>count(array_filter($schema['fields'],static fn($f)=>($f['source']??'')==='jetengine_meta_box')),
            'context_basis'=>$jetDefinition['context_basis']??'unavailable',
            'definition_limit_reached'=>in_array('jetengine_definition_limit',$schema['incomplete_reasons'],true),
            'nested_definition_incomplete'=>in_array('nested_field_definition_incomplete',$schema['incomplete_reasons'],true)];
        return ['complete'=>!in_array('wordpress_meta_registry_unavailable',$schema['incomplete_reasons'],true),
            'jet'=>$jet,'reasons'=>$schema['incomplete_reasons'],'schema'=>$schema];
    }
    /** Native registered column membership is a configuration candidate,
     * not evidence that a table or a particular record exists. */
    private static function custom_storage($object,$subtype):array {
        $out=['state'=>'unavailable','columns'=>[]];
        if($object!=='post')return ['state'=>'not_applicable','columns'=>[]];
        $class='Jet_Engine\CPT\Custom_Tables\Manager';
        if(!class_exists($class,false)||!is_callable([$class,'instance']))return $out;
        try{
            $stores=$class::instance()->storages??null;
            if(!is_array($stores))return $out;
            $matched=[];
            foreach($stores as $store){
                if(!is_array($store))return $out;
                if(($store['object_type']??null)==='post'&&($store['object_slug']??null)===$subtype)$matched[]=$store;
            }
            if(!$matched)return ['state'=>'no_registered_store','columns'=>[]];
            if(count($matched)!==1||!is_array($matched[0]['fields']??null))
                return ['state'=>'ambiguous','columns'=>[]];
            $columns=[];
            foreach($matched[0]['fields'] as $column){
                if(!is_string($column))return ['state'=>'ambiguous','columns'=>[]];
                // Only exact keys can be correlated; no normalization guesses.
                if(self::valid($column))$columns[$column]=true;
            }
            return ['state'=>'registered','columns'=>$columns];
        }catch(Throwable $e){return $out;}
    }
    private static function observed(array &$fields,$object,$subtype):array {
        global $wpdb;
        $stats=['complete'=>false,'observed_keys'=>0,'limit'=>self::OBSERVED_LIMIT];
        if($object==='term'){
            // WordPress taxonomy relationship is only available through terms.
            $sql=$wpdb->prepare(
                "SELECT m.meta_key, COUNT(*) AS c FROM {$wpdb->termmeta} m
                 JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=m.term_id
                 WHERE tt.taxonomy=%s GROUP BY m.meta_key
                 ORDER BY m.meta_key LIMIT %d",$subtype,self::OBSERVED_LIMIT+1);
        }else{
            $sql=$wpdb->prepare(
                "SELECT m.meta_key, COUNT(*) AS c FROM {$wpdb->postmeta} m
                 JOIN {$wpdb->posts} p ON p.ID=m.post_id
                 WHERE p.post_type=%s AND p.post_status NOT IN ('trash','auto-draft')
                 GROUP BY m.meta_key ORDER BY m.meta_key LIMIT %d",
                 $subtype,self::OBSERVED_LIMIT+1);
        }
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if(!is_array($rows)||!empty($wpdb->last_error))return $stats;
        $stats['complete']=count($rows)<=self::OBSERVED_LIMIT;
        foreach(array_slice($rows,0,self::OBSERVED_LIMIT) as $one){
            $name=$one['meta_key']??null;
            if(!self::valid($name))continue;
            if(!isset($fields[$name]))$fields[$name]=self::row($name);
            $fields[$name]['observed_records']=min(10000000,(int)$one['c']);
            $fields[$name]['sources']['database_key_inventory']=true;
            $stats['observed_keys']++;
        }
        return $stats;
    }
    private static function extensions(array &$fields,$context):array {
        $extra=apply_filters('mad4b/provider_field_intelligence/adapters',[],$context);
        $count=0;
        if(!is_array($extra))return ['accepted'=>0,'status'=>'invalid_adapter_collection','complete'=>false];
        $complete=count($extra)<=8;
        foreach(array_slice($extra,0,8,true) as $provider=>$definitions){
            if(!is_string($provider)||
                !preg_match('/^[a-z][a-z0-9_-]{1,60}$/D',$provider)
                ||!is_array($definitions))continue;
            if(count($definitions)>120)$complete=false;
            foreach(array_slice($definitions,0,120,true) as $key=>$info){
                if(!self::valid($key)||!is_array($info))continue;
                if(!isset($fields[$key]))$fields[$key]=self::row($key);
                $r=&$fields[$key];
                if($r['provider']==='wordpress_observed')$r['provider']=$provider;
                $r['sources']['provider_extension_'.$provider]=true;
                // Extension metadata provides a typed observation, not a
                // higher privilege than canonical WP/JetEngine declarations.
                if(!$r['declared']&&in_array($info['field_type']??'',
                    ['text','textarea','select','number','date','media','gallery','image','repeater'],true)){
                    $r['field_type']=$info['field_type'];
                }
                $count++;
                unset($r);
            }
        }
        return ['accepted'=>$count,'status'=>'discovery_only','complete'=>$complete];
    }
    public static function discover($input=[]){
        if(!is_array($input)||array_diff(array_keys($input),['object','subtype','role','only_media','limit']))
            return new WP_Error('mad4b_provider_fields_invalid_input','Only bounded discovery parameters allowed.');
        // Resolve only the requested registered object. The generic default is
        // WordPress post, never a company-specific content model.
        $object=$input['object']??'post';
        $subtype=$input['subtype']??($object==='term'?'category':'post');
        if(!is_string($object)||!is_string($subtype)||!in_array($object,['post','term'],true)
            ||!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,65}$/D',$subtype)
            ||(isset($input['limit'])&&!is_int($input['limit']))
            ||(isset($input['only_media'])&&!is_bool($input['only_media'])))
            return new WP_Error('mad4b_provider_fields_invalid_input','Invalid discovery parameter type or shape.');
        // Schema discovery is local, bounded and read-only. Site enrollment is
        // useful provenance when present, but it is not an admission requirement
        // for enumerating registered field definitions. No record values or
        // mutation capabilities are exposed by this method.
        $site=class_exists('MAD4B_SCP_Site_Profile',false)
            ?MAD4B_SCP_Site_Profile::status():[];
        $siteVerified=!empty($site['site_uuid'])&&!empty($site['origin_match'])
            &&!empty($site['environment_match'])&&!empty($site['deployment_binding_match']);
        $siteUuid=$siteVerified?(string)$site['site_uuid']:null;
        $identityState=$siteVerified?'verified':'unbound_or_unverified';
        $role_observation=null;
        if(array_key_exists('role',$input)){
            if($object!=='post'||isset($input['subtype'])||!is_string($input['role']))
                return new WP_Error('mad4b_provider_fields_invalid_input','Choose exactly one post role or subtype.');
            if(!is_callable(['MAD4B_SCP_Content_Experience_Profiles','observe_content_role']))
                return new WP_Error('mad4b_provider_fields_role_unavailable','Content role provider unavailable.');
            $role_observation=MAD4B_SCP_Content_Experience_Profiles::observe_content_role($input['role']);
            if(($role_observation['state']??null)!=='CONFIGURED_ROLE_OBSERVED')
                return new WP_Error('mad4b_provider_fields_role_unavailable','No registered enabled public content type for this role.');
            $subtype=$role_observation['post_type'];
        }
        if(($object==='post'&&!post_type_exists($subtype))
            ||($object==='term'&&!taxonomy_exists($subtype)))
            return new WP_Error('mad4b_provider_fields_unknown_object','Exact registered object is required.');
        $limit=max(1,min(self::LIMIT,$input['limit']??self::LIMIT));
        $fields=[];
        $declared=self::declared_schema($fields,$object,$subtype);
        $coreComplete=$declared['complete'];
        $jet=$declared['jet'];
        $observed=self::observed($fields,$object,$subtype);
        $custom=self::custom_storage($object,$subtype);
        $extensions=self::extensions($fields,['object'=>$object,'subtype'=>$subtype,
            'site_uuid'=>$siteUuid,'site_identity_state'=>$identityState]);
        $wpml=self::wpml();
        foreach($fields as $key=>&$row){
            $pref=$wpml['field_preferences'][$key]??null;
            if($pref){
                $row['wpml_translation']=$pref['mode'];
                $row['wpml_translation_source']=$pref['source'];
            }
            $row['storage']=$object==='term'?'term_meta':'post_meta';
            $row['observed_storage']=$row['storage'];
            $row['storage_mode_candidate']=$row['storage'];
            $row['storage_verified']=false;
            if($object==='post'&&$custom['state']==='registered'&&isset($custom['columns'][$key]))
                $row['storage_mode_candidate']='custom_meta_columns';
            elseif($object==='post'&&$custom['state']==='ambiguous')
                $row['storage_mode_candidate']='unresolved';
            self::classify($row);
            $row['sources']=array_keys($row['sources']);
        }
        unset($row);
        $all_count=count($fields);
        ksort($fields,SORT_STRING);
        if(!empty($input['only_media']))$fields=array_filter($fields,
            static fn($r)=>!empty($r['is_media_field']));
        $filtered_count=count($fields);
        $fields=array_slice(array_values($fields),0,$limit);
        $counts=['total'=>$all_count,'filtered'=>$filtered_count,
            'returned'=>count($fields),'fields_with_explicit_translation_mode'=>0,
            'media_fields'=>0,'seo_fields'=>0,'jetengine_fields'=>0];
        foreach($fields as $field){
            if($field['wpml_translation']!=='unconfigured')$counts['fields_with_explicit_translation_mode']++;
            if($field['is_media_field'])$counts['media_fields']++;
            if($field['is_seo_field'])$counts['seo_fields']++;
            if($field['provider']==='jetengine')$counts['jetengine_fields']++;
        }
        unset($wpml['field_preferences']);
        $incomplete=[];
        if(!$coreComplete)$incomplete[]='wordpress_definition_incomplete';
        foreach($declared['reasons']??[] as $reason)if(!in_array($reason,$incomplete,true))$incomplete[]=$reason;
        if($jet['available']&&!$jet['context_found'])$incomplete[]='jetengine_context_unresolved';
        if($jet['definition_limit_reached'])$incomplete[]='jetengine_definition_limit';
        if($jet['nested_definition_incomplete'])$incomplete[]='nested_definition_incomplete';
        if(!$observed['complete'])$incomplete[]='conventional_inventory_incomplete';
        if(!$extensions['complete'])$incomplete[]='extension_inventory_incomplete';
        if(in_array($custom['state'],['registered','ambiguous'],true)||($jet['available']&&$custom['state']==='unavailable'))
            $incomplete[]='custom_storage_inventory_unverified';
        if(count($fields)!==$filtered_count)$incomplete[]='response_limit';
        return [
            'contract'=>self::CONTRACT,'site_uuid'=>$siteUuid,
            'site_identity'=>['state'=>$identityState,'enrollment_required'=>false],
            'environment'=>$siteVerified?(string)($site['environment']??''):'unknown',
            'object'=>$object,'subtype'=>$subtype,'role_observation'=>$role_observation,
            'schema_fingerprint'=>$declared['schema']['schema_fingerprint']??null,
            'schema_contract'=>$declared['schema']['contract']??null,
            'providers'=>[
                'wordpress_meta_registry'=>true,
                'jetengine'=>$jet,
                'wpml'=>$wpml,
                'rank_math_present'=>defined('RANK_MATH_VERSION')
                    ||class_exists('RankMath',false),
                'elementor_present'=>defined('ELEMENTOR_VERSION'),
                'provider_extensions'=>$extensions,
            ],
            'observed_inventory'=>$observed,
            'custom_storage_observation'=>['state'=>$custom['state'],'physical_inventory_verified'=>false],
            'fields'=>$fields,'counts'=>$counts,
            'enumeration_complete'=>!$incomplete,
            'enumeration_incomplete_reasons'=>$incomplete,
            'discovery_read_only'=>true,'mutations_performed'=>false,
            'translation_changes_authorized'=>false,
            'seo_changes_authorized'=>false,
            'physical_media_copied'=>false,
        ];
    }
    /**
     * Exact WPML family SEO/media gap assessment. Never manufacture alt text
     * or duplicate media binaries; a localized alt must describe the image,
     * not merely repeat the tour keyword.
     */
    public static function locale_media_audit($post_id):array {
        $post_id=absint($post_id);
        $post=$post_id?get_post($post_id):null;
        if(!$post ||!post_type_exists($post->post_type))
            return ['contract'=>'mad4b.locale-media-audit.v1',
                'complete'=>false,'error'=>'post_not_found'];
        $site=class_exists('MAD4B_SCP_Site_Profile',false)
            ?MAD4B_SCP_Site_Profile::status():[];
        if(empty($site['site_uuid'])||empty($site['origin_match']))
            return ['contract'=>'mad4b.locale-media-audit.v1',
                'complete'=>false,'error'=>'site_identity_unverified'];
        $trid=apply_filters('wpml_element_trid',null,$post_id,
            'post_'.$post->post_type);
        $set=$trid?apply_filters('wpml_get_element_translations',[],$trid,
            'post_'.$post->post_type):[];
        if(!is_array($set)||!$set)
            $set=['und'=> (object)['element_id'=>$post_id,'language_code'=>'und']];
        $prefs=self::wpml();
        $rows=[];
        $missing=0;$seen=0;$group_ids=[];
        foreach(array_slice($set,0,15) as $translation){
            if(!is_object($translation))continue;
            $id=(int)($translation->element_id??0);
            $lang=sanitize_key((string)($translation->language_code??'und'));
            if($id<1||!get_post($id))continue;
            $aid=get_post_thumbnail_id($id);
            $alt=$aid?trim((string)get_post_meta($aid,'_wp_attachment_image_alt',true)):'';
            $alt_missing=$aid>0 && $alt==='';
            if($alt_missing)$missing++;
            $seen++;
            $asset_file=$aid?get_attached_file($aid):'';
            $asset_trid=$aid?apply_filters('wpml_element_trid',null,$aid,'post_attachment'):null;
            if($asset_trid)$group_ids[(int)$asset_trid]=true;
            $seo_title=(string)get_post_meta($id,'rank_math_title',true);
            $seo_description=(string)get_post_meta($id,'rank_math_description',true);
            $rows[]=[
                'language'=>$lang,'post_id'=>$id,'featured_attachment_id'=>$aid,
                'featured_asset_exists'=>$aid>0&&is_file((string)$asset_file),
                'attachment_wpml_translation_group'=>$asset_trid?(int)$asset_trid:null,
                'featured_alt_present'=>!$alt_missing&&$alt!=='',
                'featured_alt_length'=>mb_strlen($alt),
                'rank_math_title_present'=>trim($seo_title)!=='',
                'rank_math_description_present'=>trim($seo_description)!=='',
                'gallery_meta_present'=>(string)get_post_meta($id,'gallery',true)!=='',
            ];
        }
        return [
            'contract'=>'mad4b.locale-media-audit.v1','complete'=>true,
            'site_uuid'=>$site['site_uuid'],
            'source_post_id'=>$post_id,'post_type'=>$post->post_type,
            'languages_with_posts'=>$seen,'featured_alt_missing'=>$missing,
            'featured_attachment_translation_groups'=>count($group_ids),
            'wpml_attachment_translatable'=>$prefs['attachment_translatable_configured'],
            'wpml_alt_translation_mode'=>$prefs['field_preferences']['_wp_attachment_image_alt']['mode']??'unconfigured',
            'rank_math_title_translation_mode'=>$prefs['field_preferences']['rank_math_title']['mode']??'unconfigured',
            'rank_math_description_translation_mode'=>$prefs['field_preferences']['rank_math_description']['mode']??'unconfigured',
            'locales'=>$rows,
            'seo_action'=>'describe_verified_original_photo_in_each_language_and_use_localized_rank_math_metadata',
            'photo_subject_verified'=>false,'alt_text_generated'=>false,
            'translation_data_written'=>false,'media_binary_duplicated'=>false,
        ];
    }
    public static function media_field_names($subtype):array {
        $r=self::discover(['object'=>'post','subtype'=>$subtype,
            'only_media'=>true,'limit'=>self::LIMIT]);
        if(is_wp_error($r))return [];
        $wanted=[];
        foreach($r['fields'] as $field){
            if(!$field['is_media_field']||$field['key']==='_thumbnail_id')continue;
            // Only recorded author-managed fields; hidden analytics/media internals
            // are not permitted to enter the gallery mutation pipeline.
            if(!empty($field['declared']) && $field['provider']==='jetengine'
                && in_array($field['field_type'],['media','gallery','image'],true))
                $wanted[]=$field['key'];
        }
        return array_slice(array_values(array_unique($wanted)),0,40);
    }
    public static function cli($args,$assoc){
        if($args)WP_CLI::error('Use --post-type=... or --taxonomy=... only.');
        $only_media=!empty($assoc['media-only']);
        $argkeys=array_keys($assoc);
        if(array_diff($argkeys,['post-type','taxonomy','role','media-only','limit']))
            WP_CLI::error('Unsupported argument.');
        $object=isset($assoc['taxonomy'])?'term':'post';
        $subtype=(string)($assoc['taxonomy']??$assoc['post-type']??'post');
        $input=['object'=>$object,'subtype'=>$subtype,'only_media'=>$only_media,'limit'=>(int)($assoc['limit']??self::LIMIT)];
        if(isset($assoc['role'])){
            if(isset($assoc['post-type'])||isset($assoc['taxonomy']))WP_CLI::error('Choose one role, post type or taxonomy.');
            unset($input['subtype']);$input['role']=$assoc['role'];
        }
        $r=self::discover($input);
        if(is_wp_error($r))WP_CLI::error($r->get_error_code());
        WP_CLI::line(wp_json_encode($r,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
    public static function rest_route():void {
        register_rest_route('mad4b/v1','/provider-fields',[
            'methods'=>'GET',
            'permission_callback'=>static fn()=>current_user_can('manage_options'),
            'callback'=>static function($request){
                $input=[
                    'object'=>$request['object']??'post',
                    'subtype'=>$request['subtype']??null,
                    'only_media'=>filter_var($request['only_media']??false,FILTER_VALIDATE_BOOLEAN),
                    'limit'=>(int)($request['limit']??self::LIMIT),
                ];
                if(isset($request['role']))$input['role']=$request['role'];
                $r=self::discover($input);
                return is_wp_error($r)?$r:rest_ensure_response($r);
            },
        ]);
    }
}
add_action('rest_api_init',[MAD4B_SCP_Provider_Field_Intelligence::class,'rest_route']);
if(defined('WP_CLI')&&WP_CLI&&class_exists('WP_CLI'))
    WP_CLI::add_command('mad4b fields',[MAD4B_SCP_Provider_Field_Intelligence::class,'cli']);
