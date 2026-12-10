<?php
/** Content Readiness browser impact; original facade methods preserved. */
defined('ABSPATH') || exit;
trait MAD4B_SCP_Content_Readiness_Browser_Impact_Trait {
    private static function browser_active_languages() {
        return has_filter('wpml_object_id')!==false?apply_filters('wpml_active_languages',null,['skip_missing'=>0]):[];
    }
    /** A bounded, deterministic inventory of public URLs. Never imply completeness from a partial page. */
    public static function browser_impact_candidates($id, $cursor=0, $limit=100):array {
        if(!current_user_can('manage_options'))return ['pages'=>[],'complete'=>false,'blockers'=>['permission_denied']];
        $id=absint($id);$cursor=max(0,(int)$cursor);$limit=max(1,min(250,(int)$limit));
        // One immutable inventory per template in this PHP request. Cursor reads and
        // acknowledgement checks must not rescan the whole database repeatedly.
        // Never persist this across requests: published content may change meanwhile.
        static $request_snapshots=[];
        if(isset($request_snapshots[$id])){
            $snapshot=$request_snapshots[$id];$total=$snapshot['total'];
            $snapshot['pages']=array_slice($snapshot['all_pages'],$cursor,$limit);
            unset($snapshot['all_pages']);
            $snapshot['cursor']=$cursor;
            $snapshot['next_cursor']=$cursor+$limit<$total?$cursor+$limit:null;
            return $snapshot;
        }
        $urls=[];$blockers=[];$nodes=[];$conditions=[];$elementor_inventory=[];$dependency_snapshot=null;$direct_invocation_candidates=[];$direct_invocation_inventory=[];$direct_invocation_dynamic_sites=[];
        $viewport_plan=MAD4B_SCP_Browser_Context_Coverage::native_plan();
        if(!$viewport_plan['complete'])$blockers[]='native_viewport_plan_unavailable';
        $add=static function($url)use(&$urls){if(is_string($url)&&$url!=='')$urls[$url]=$url;};
        $add(home_url('/'));
        // Resolve WPML languages once per inventory, not once for every post and term.
        // A missing language registry must not silently certify translated coverage.
        $wpml_enabled=has_filter('wpml_object_id')!==false;
        $languages=self::browser_active_languages();
        if($wpml_enabled&&(!is_array($languages)||!$languages))$blockers[]='wpml_language_inventory_unavailable';
        if(!is_array($languages))$languages=[];
        // Resolve each language homepage explicitly; active_languages['url']
        // refers to the current request and is not necessarily the homepage.
        foreach($languages as $language_code=>$language){
            if(!is_string($language_code)||$language_code===''){
                $blockers[]='wpml_language_code_invalid';
                continue;
            }
            $language_home=apply_filters('wpml_permalink',home_url('/'),$language_code,true);
            if(!is_string($language_home)||$language_home===''){
                $blockers[]='wpml_language_home_unavailable:'.sanitize_key($language_code);
                continue;
            }
            $add($language_home);
        }
        $types=get_post_types(['public'=>true],'objects');
        foreach($types as $type){
            if(!is_post_type_viewable($type))continue;
            // Elementor Library documents are template definitions, not public routes,
            // even when an administrator context makes the post type viewable.
            if($type->name==='elementor_library')continue;
            // Native provider definitions are not standalone public page routes.
            if(MAD4B_SCP_Content_Readiness_Alerts::browser_is_definition_post_type($type->name))continue;
            if(!empty($type->has_archive)){
                $archive_link=get_post_type_archive_link($type->name);
                if(!is_string($archive_link)||$archive_link==='')$blockers[]='public_archive_link_resolution_failed:'.$type->name;
                else $add($archive_link);
            }
            // Enumerate every published public object in deterministic, bounded SQL pages.
            $last_post_id=0;
            do{
                // Keyset pagination avoids increasingly expensive OFFSET scans on large sites.
                // Query the canonical posts table without language filtering; WPML URLs
                // are expanded explicitly below.
                global $wpdb;
                $posts=$wpdb->get_col($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT 250",
                    $type->name,$last_post_id
                ));
                if(!is_array($posts)||$wpdb->last_error){$blockers[]='public_content_inventory_failed:'.$type->name;break;}
                if($posts&&((int)reset($posts)<=$last_post_id||(int)end($posts)<=$last_post_id)){$blockers[]='public_content_inventory_nonprogress:'.$type->name;break;}
                if($posts)$last_post_id=(int)end($posts);
                foreach($posts as $post_id){
                    $permalink=$type->name==='elementor_library'||empty($type->publicly_queryable)
                        ?get_permalink($post_id)
                        :MAD4B_SCP_Locale_Experience_Alerts::browser_public_post_permalink((int)$post_id);
                    if(!is_string($permalink)||$permalink==='')$blockers[]='public_permalink_resolution_failed:'.$type->name;
                    else $add($permalink);
                    if($wpml_enabled)foreach($languages as $lang=>$data){
                        $translated=apply_filters('wpml_object_id',$post_id,$type->name,false,$lang);
                        if(!$translated)continue;
                        if(get_post_status((int)$translated)!=='publish')continue;
                        $translated_permalink=$type->name==='elementor_library'||empty($type->publicly_queryable)
                            ?get_permalink((int)$translated)
                            :MAD4B_SCP_Locale_Experience_Alerts::browser_public_post_permalink((int)$translated,$lang);
                        if(!is_string($translated_permalink)||$translated_permalink==='')$blockers[]='public_translation_permalink_failed:'.$type->name;
                        else $add($translated_permalink);
                    }
                }
            }while(count($posts)===250);
        }
        foreach(get_taxonomies(['public'=>true],'objects') as $taxonomy){
            // A public taxonomy may still be non-viewable at runtime. Only
            // enumerate taxonomies whose archives WordPress can expose.
            if(!is_taxonomy_viewable($taxonomy))continue;
            // Query-only taxonomy URLs cannot satisfy browser's canonical,
            // query-free page contract. Their consumers remain covered by
            // public pages and the native template/dependency inventory.
            if(empty($taxonomy->rewrite)||!is_array($taxonomy->rewrite))continue;
            $last_term_id=0;
            do{
                // Term IDs are globally monotonic; avoid OFFSET-based term scans.
                // Restrict the SQL to the registered taxonomy, then resolve the
                // public term object through WordPress for link and WPML handling.
                global $wpdb;
                $term_ids=$wpdb->get_col($wpdb->prepare(
                    "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.term_id > %d ORDER BY t.term_id ASC LIMIT 250",
                    $taxonomy->name,$last_term_id
                ));
                if(!is_array($term_ids)||$wpdb->last_error){$blockers[]='taxonomy_inventory_failed:'.$taxonomy->name;break;}
                $terms=[];
                foreach($term_ids as $term_id){
                    $term=get_term((int)$term_id,$taxonomy->name);
                    if(is_wp_error($term)||!$term){$blockers[]='taxonomy_term_resolution_failed:'.$taxonomy->name;break;}
                    $terms[]=$term;
                }
                if(count($terms)!==count($term_ids))break;
                // WPML can return a translated term object whose term_id differs
                // from the original SQL row. The keyset cursor must follow the
                // ordered SQL IDs, not locale-filtered get_term() results.
                if($term_ids&&((int)reset($term_ids)<=$last_term_id||(int)end($term_ids)<=$last_term_id)){$blockers[]='taxonomy_inventory_nonprogress:'.$taxonomy->name;break;}
                if($term_ids)$last_term_id=(int)end($term_ids);
                foreach($terms as $term){
                    $link=get_term_link($term);
                    if(is_wp_error($link)||!is_string($link)||$link==='')$blockers[]='taxonomy_link_resolution_failed:'.$taxonomy->name;
                    else $add($link);
                    if($wpml_enabled)foreach($languages as $lang=>$data){
                        $translated=apply_filters('wpml_object_id',$term->term_id,$taxonomy->name,false,$lang);
                        if(!$translated)continue;
                        $translated_term=get_term((int)$translated,$taxonomy->name);
                        if(is_wp_error($translated_term)||!$translated_term){
                            $blockers[]='taxonomy_translation_resolution_failed:'.$taxonomy->name;
                            continue;
                        }
                        $translated_link=get_term_link($translated_term);
                        if(is_wp_error($translated_link)||!is_string($translated_link)||$translated_link==='')$blockers[]='taxonomy_translation_link_failed:'.$taxonomy->name;
                        else $add($translated_link);
                    }
                }
            }while(count($term_ids)===250);
        }
        if($id){
            $conditions=get_post_meta($id,'_elementor_conditions',true);
            if(!is_array($conditions))$conditions=[];
            if(class_exists('MAD4B_SCP_Resource_Dependencies')){
                $graph=MAD4B_SCP_Resource_Dependencies::inspect(['root'=>'elementor_template:'.$id,'include_direct_invocations'=>true,'include_diagnostics'=>true]);
                if(is_wp_error($graph)||!is_array($graph))$blockers[]='dependency_graph_unavailable';
                else {
                    $nodes=(array)($graph['dependent_nodes']??[]);
                    $direct_invocation_candidates=(array)($graph['direct_template_invocation_candidates']??[]);
                    $direct_invocation_inventory=(array)($graph['direct_invocation_source_inventory']??[]);
                    $direct_invocation_dynamic_sites=(array)($graph['direct_invocation_dynamic_sites']??[]);
                    if($direct_invocation_candidates)$blockers[]='direct_php_invocation_route_context_not_verified';
                    if(($direct_invocation_inventory['source_roots_complete']??false)!==true)$blockers[]='direct_php_source_inventory_incomplete';
                    if($direct_invocation_dynamic_sites)$blockers[]='direct_php_template_id_computed_or_dynamic';
                    $dependency_snapshot=$graph['snapshot_sha256']??null;
                    if(!is_string($dependency_snapshot)||!preg_match('/^[a-f0-9]{64}$/D',$dependency_snapshot)){
                        $dependency_snapshot=null;$blockers[]='dependency_snapshot_unavailable';
                    }
                    sort($nodes,SORT_STRING);
                }
            }else $blockers[]='dependency_graph_unavailable';
            foreach($nodes as $node)if(is_string($node)&&preg_match('/^(?:elementor_template|page|post|elementor_document|wordpress_post):([0-9]+)$/D',$node,$m)){
                $post=get_post((int)$m[1]);
                if(!$post||$post->post_status!=='publish'||!is_post_type_viewable($post->post_type))continue;
                $dependent_permalink=get_permalink($post);
                if(!is_string($dependent_permalink)||$dependent_permalink==='')$blockers[]='dependency_permalink_resolution_failed:'.$post->post_type;
                else $add($dependent_permalink);
            }
            // Theme Builder display conditions apply to Elementor templates,
            // not to ordinary posts referenced by a taxonomy/status recheck.
            // Never claim exhaustive Elementor scope without runtime evaluation.
            $impact_post=get_post($id);
            if(!$impact_post)$blockers[]='impact_object_unavailable';
            elseif($impact_post->post_type==='elementor_library'){
                $elementor_inventory=self::browser_elementor_condition_inventory($id,$languages);
                $blockers=array_merge($blockers,$elementor_inventory['blockers']);
                // Native rule discovery is not proof of front-end evaluation or rendering.
                $blockers[]='elementor_display_conditions_not_verified';
            }
        }
        foreach((array)get_option(MAD4B_SCP_Locale_Experience_Alerts::BROWSER_OPTION,[]) as $row)$add($row['page']??null);
        $trusted_origins=MAD4B_SCP_Locale_Experience_Alerts::trusted_browser_origins();$rejected_urls=0;
        $urls=array_values(array_filter($urls,static function($url)use($trusted_origins,&$rejected_urls){
            $u=wp_parse_url($url);
            $origin=MAD4B_SCP_Locale_Experience_Alerts::browser_origin($url);
            $allowed=is_array($u)&&$origin!==''&&in_array($origin,$trusted_origins,true)&&!isset($u['fragment'])&&!isset($u['query']);
            if(!$allowed)$rejected_urls++;
            return $allowed;
        }));
        if($rejected_urls)$blockers[]='public_url_scope_rejected:'.$rejected_urls;
        sort($urls,SORT_STRING);$total=count($urls);$pages=array_slice($urls,$cursor,$limit);
        // Stable candidate-scope digest is calculated before joining browser observations.
        // Adding a fresh DOM observation must never invalidate the scope that produced it.
        $scope_digest=hash('sha256',wp_json_encode(['urls'=>$urls,'conditions'=>$conditions,'nodes'=>$nodes,
            'blockers'=>$blockers,'trusted_origins'=>$trusted_origins,'elementor_condition_inventory'=>$elementor_inventory,
            'dependency_snapshot'=>$dependency_snapshot,'viewport_plan'=>$viewport_plan,
            'direct_template_invocation_candidates'=>$direct_invocation_candidates,
            'direct_invocation_source_inventory'=>$direct_invocation_inventory,
            'direct_invocation_dynamic_sites'=>$direct_invocation_dynamic_sites]));
        $rendered_consumer_observation=['contract'=>'mad4b.elementor-rendered-template-consumers.v1',
            'state'=>'NOT_APPLICABLE','document_id'=>$id,'scope_digest'=>$scope_digest,'observed_consumers'=>[],
            'coverage_complete'=>false,'absence_proven'=>false,'authorizing'=>false];
        if($id&&class_exists('MAD4B_SCP_Presentation_Browser_Evidence_V1')&&($viewport_plan['complete']??false)===true){
            $rendered_consumer_observation=MAD4B_SCP_Presentation_Browser_Evidence_V1::discover_rendered_template_consumers(
                $id,$urls,$viewport_plan['viewports'],$direct_invocation_candidates,$scope_digest);
            if(isset($rendered_consumer_observation['reason']))$blockers[]='rendered_consumer_observation_unavailable';
        }elseif($id)$blockers[]='rendered_consumer_viewport_plan_unavailable';
        $snapshot=['all_pages'=>$urls,'total'=>$total,
            'trusted_origins'=>$trusted_origins,'inventory_complete'=>!$blockers,'complete'=>!$blockers,'blockers'=>$blockers,'dependent_nodes'=>$nodes,'elementor_conditions'=>$conditions,'elementor_condition_inventory'=>$elementor_inventory,'dependency_snapshot'=>$dependency_snapshot,'viewport_plan'=>$viewport_plan,
            'direct_template_invocation_candidates'=>$direct_invocation_candidates,
            'rendered_template_consumer_observation'=>$rendered_consumer_observation,
            'direct_invocation_source_inventory'=>$direct_invocation_inventory,
            'direct_invocation_dynamic_sites'=>$direct_invocation_dynamic_sites,
            // DOM readback is result evidence, not part of the immutable source/route candidate scope.
            'scope_digest'=>$scope_digest];
        $request_snapshots[$id]=$snapshot;
        unset($snapshot['all_pages']);
        return array_merge($snapshot,['pages'=>$pages,'cursor'=>$cursor,'next_cursor'=>$cursor+$limit<$total?$cursor+$limit:null]);
    }
    /** Priority suggestions only: simple stored Include rules identify
     * candidate content types, not native display-condition resolution. */
    /** Advisory priority expansion using the native translation identity.
     * Missing mappings never shrink the full browser verification inventory. */
    public static function browser_priority_template_variants(array $ids,?array $language_inventory=null):array {
        $variants=[];$valid=static function(int $id):bool {
            $post=get_post($id);
            return $post&&$post->post_type==='elementor_library'&&$post->post_status==='publish'&&$post->post_password==='';
        };
        foreach($ids as $id)if(is_int($id)&&$id>0&&$valid($id))$variants[$id]=$id;
        if(!$variants||has_filter('wpml_object_id')===false)return array_values($variants);
        try {
            $languages=$language_inventory??self::browser_active_languages();
            if(!is_array($languages))return array_values($variants);
            foreach(array_values($variants) as $id){
                $details=apply_filters('wpml_element_language_details',null,['element_id'=>$id,'element_type'=>'post_elementor_library']);
                if(!is_object($details)||empty($details->language_code)||empty($details->trid))continue;
                $type=get_post_meta($id,'_elementor_template_type',true);
                if(!is_string($type)||$type==='')continue;
                foreach($languages as $language=>$unused){
                    if(!is_string($language)||$language==='')continue;
                    $raw=apply_filters('wpml_object_id',$id,'elementor_library',false,$language);
                    if((!is_string($raw)&&!is_int($raw))||!preg_match('/^[1-9][0-9]*$/D',(string)$raw)||(string)(int)$raw!==(string)$raw)continue;
                    $target=(int)$raw;
                    if(isset($variants[$target])||!$valid($target)||get_post_meta($target,'_elementor_template_type',true)!==$type)continue;
                    $translated=apply_filters('wpml_element_language_details',null,['element_id'=>$target,'element_type'=>'post_elementor_library']);
                    if(!is_object($translated)||($translated->language_code??null)!==$language||
                       (string)($translated->trid??'')!==(string)$details->trid)continue;
                    $variants[$target]=$target;
                }
            }
        }catch(Throwable $e){/* Preserve known positive hints on provider failure. */}
        sort($variants,SORT_NUMERIC);return array_values($variants);
    }
    private static function browser_resource_priority(array $roots,array $observations,array $languages):array {
        $types=[];$templates=[];$observedTemplates=[];
        foreach($roots as $root)foreach(($observations[$root]['consumers']??[]) as $consumer){
            if(($consumer['family']??null)!=='elementor_template'||
                !preg_match('/^elementor_template:([1-9][0-9]*)$/D',$consumer['node']??'',$m))continue;
            $id=(int)$m[1];$doc=get_post($id);
            if(!$doc||$doc->post_type!=='elementor_library'||$doc->post_status!=='publish'||$doc->post_password!=='')continue;
            $observedTemplates[$id]=$id;
            $rules=get_post_meta($id,'_elementor_conditions',true);
            if(!is_array($rules))continue;
            foreach($rules as $rule){
                if(!is_string($rule)||!preg_match('~^include/singular/([a-z0-9_-]+)$~D',$rule,$match))continue;
                $type=get_post_type_object($match[1]);
                if($type&&!empty($type->public)&&is_post_type_viewable($type)){
                    $types[$match[1]]=true;$templates[$id]=$id;
                }
            }
        }
        $types=array_keys($types);sort($types,SORT_STRING);sort($templates,SORT_NUMERIC);
        $pages=[];
        if($types){
            $posts=get_posts(['post_type'=>$types,'post_status'=>'publish','has_password'=>false,
                'fields'=>'ids','posts_per_page'=>100,'orderby'=>'ID','order'=>'ASC',
                'suppress_filters'=>true,'no_found_rows'=>true]);
            foreach((array)$posts as $id){
                $url=get_permalink((int)$id);
                if(is_string($url)&&$url!=='')$pages[$url]=$url;
            }
        }
        $observedVariants=self::browser_priority_template_variants(array_values($observedTemplates),$languages);
        $observedPages=MAD4B_SCP_Locale_Experience_Alerts::observed_document_pages($observedVariants);
        return ['priority_pages'=>array_values(array_unique(array_merge($observedPages,array_values($pages)))),
            'observed_priority_pages'=>$observedPages,'observed_priority_template_ids'=>$observedVariants,'priority_template_ids'=>array_values($templates),
            'priority_post_types'=>$types,'priority_only'=>true,'priority_scope_verified'=>false];
    }
}
