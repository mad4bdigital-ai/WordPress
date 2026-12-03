<?php
/**
 * MAD4B: company-scoped, read-only predictive presentation discovery.
 * Scans Elementor's stored tree, not rendered visitor output or booking prices.
 */
defined( 'ABSPATH' ) || exit;

final class MAD4B_SCP_Adaptive_Presentation_Discovery {
    const OPTION = 'mad4b_adaptive_presentation_discovery_v1';
    const DIRTY = 'mad4b_adaptive_presentation_scan_needed_v1';
    const CONTRACT = 'mad4b.presentation-discovery.v1';

    public static function status(): array {
        $identity = MAD4B_SCP_Adaptive_Asset_Intelligence::identity();
        if ( ! $identity ) return [ 'state' => 'site_profile_unavailable' ];
        $data = get_option( self::OPTION, [] );
        if ( ! is_array( $data ) || ( $data['site_uuid'] ?? '' ) !== $identity['uuid']
            || ( $data['site_host'] ?? '' ) !== $identity['host'] ) {
            return [ 'state' => 'not_scanned', 'contract' => self::CONTRACT,
                'site_uuid' => $identity['uuid'], 'planning_only' => true ];
        }
        $changed = (int) get_option( self::DIRTY, 0 );
        $data['state'] = $changed !== 0
            ? 'refresh_queued' : ( ( $data['truncated'] ?? false ) ? 'partial' : 'observed' );
        return $data;
    }

    public static function queue_refresh(): void {
        if ( ! MAD4B_SCP_Adaptive_Asset_Intelligence::scope() ) return;
        // Nonzero Dirty means unacknowledged content drift. Increment even
        // within one second so a concurrent scan cannot erase a later edit.
        // This monotonic marker is NOT compared with scan timestamps.
        $previous = (int) get_option( self::DIRTY, 0 );
        update_option( self::DIRTY, max( time(), $previous + 1 ), false );
        if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' )
            && ! wp_next_scheduled( 'mad4b_adaptive_presentation_scan' ) ) {
            wp_schedule_single_event( time() + 90, 'mad4b_adaptive_presentation_scan' );
        }
    }

    public static function scan(): array {
        $identity = MAD4B_SCP_Adaptive_Asset_Intelligence::identity();
        if ( ! $identity ) return [ 'state' => 'site_profile_unavailable' ];
        $dirty_revision_at_start = (int) get_option( self::DIRTY, 0 );
        global $wpdb;
        $conditions = [];
        if ( class_exists( '\Jet_Engine\Modules\Dynamic_Visibility\Module' ) ) {
            $module = \Jet_Engine\Modules\Dynamic_Visibility\Module::instance();
            if ( isset( $module->conditions ) && method_exists( $module->conditions, 'get_conditions_for_options' ) ) {
                $available = $module->conditions->get_conditions_for_options();
                if ( is_array( $available ) ) $conditions = array_fill_keys( array_keys( $available ), true );
            }
        }
        $counts = [ 'documents' => 0, 'nodes' => 0, 'widgets' => 0,
            'conditional_elements' => 0, 'rules' => 0, 'dynamic_bindings' => 0,
            'query_dependencies' => 0, 'sensitive_widgets' => 0 ];
        $widget_types = [];
        $rule_types = [];
        $unknown_rules = [];
        $query_refs = [];
        $last_id = 0;
        $truncated = false;
        $guard = 0;
        // Stable source revision, independent of scanner timestamps. Capture
        // every *published* Elementor document including exact rule values.
        $graph_digest = hash_init('sha256');
        $published_digest_documents = 0;
        $listing_coverage = [];
        $document_assets = [];
        $published_types = [];
        $invalid_documents = 0;
        do {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT p.ID, p.post_type, p.post_status, COUNT(*) AS meta_rows, MIN(pm.meta_value) AS meta_value FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID
                 WHERE pm.meta_key='_elementor_data'
                   AND p.post_status IN ('publish','draft','private')
                   AND p.ID > %d
                 GROUP BY p.ID, p.post_type, p.post_status
                 ORDER BY p.ID ASC LIMIT 80", $last_id ), ARRAY_A );
            if ( ! is_array( $rows ) || !empty($wpdb->last_error) ) return [ 'state' => 'database_read_failed' ];
            foreach ( $rows as $row ) {
                $id=(int)($row['ID']??0);
                // Page on distinct documents, never on duplicate meta rows.
                // A duplicate may represent conflicting authored content.
                if ($id<=$last_id || !isset($row['meta_rows']) || (int)$row['meta_rows']!==1) {
                    return ['state'=>'ambiguous_document_metadata','document_id'=>$id,'planning_only'=>true];
                }
                $last_id = $id;
                $tree = json_decode( (string) $row['meta_value'], true );
                if ( ! is_array( $tree ) ) { ++$invalid_documents; $truncated=true; continue; }
                if (($row['post_status'] ?? '') === 'publish') {
                    hash_update($graph_digest,(string)$row['ID'].'|'.(string)$row['post_type'].'|'.
                        hash('sha256',(string)$row['meta_value']).';');
                    ++$published_digest_documents;
                    $type=(string)$row['post_type'];
                    $published_types[$type]=($published_types[$type]??0)+1;
                    self::listing_inventory($tree,$listing_coverage);
                    $document_assets[(int)$row['ID']]=self::document_asset_inputs($tree)+['post_type'=>$type];


                }
                ++$counts['documents'];
                self::traverse( $tree, $counts, $widget_types, $rule_types,
                    $unknown_rules, $query_refs, $conditions, 0 );
            }
            ++$guard;
            if ( $guard >= 1000 && count( $rows ) === 80 ) {
                $truncated = true;
                break;
            }
        } while ( count( $rows ) === 80 );
        arsort( $widget_types );
        arsort( $rule_types );
        $assets = [];
        $unknown_widgets = [];
        if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
            $manager = \Elementor\Plugin::$instance->widgets_manager;
            foreach ( $widget_types as $name => $n ) {
                $widget = $manager->get_widget_types( $name );
                if ( ! is_object( $widget ) ) {
                    $unknown_widgets[] = $name;
                    continue;
                }
                // Third-party widgets can read uninitialized Elementor settings here.
                // Never construct a fake widget context or claim a dependent handle.
                try {
                    $css = method_exists( $widget, 'get_style_depends' ) ? (array) $widget->get_style_depends() : [];
                    $js = method_exists( $widget, 'get_script_depends' ) ? (array) $widget->get_script_depends() : [];
                } catch ( \Throwable $error ) {
                    $unknown_widgets[] = $name . ':runtime_context_required';
                    continue;
                }
                $css = array_values( array_filter( $css, 'is_string' ) );
                $js = array_values( array_filter( $js, 'is_string' ) );
                $assets[ $name ] = [ 'css' => array_values(array_unique($css)), 'js' => array_values(array_unique($js)) ];
            }
        }
        $cache_exclusions = self::cache_exclusion_inventory();
        if ($cache_exclusions['state'] !== 'observed') return ['state'=>'cache_exclusion_read_failed','planning_only'=>true];
        $priority = class_exists( 'MAD4B_SCP_Theme_Builder_Priority_Plan', false )
            ? MAD4B_SCP_Theme_Builder_Priority_Plan::compile()
            : [ 'state' => 'priority_provider_unavailable' ];
        $priority_summary = $priority;
        unset( $priority_summary['templates'] );
        if ( isset( $priority['templates'] ) && is_array( $priority['templates'] ) ) {
            update_option( 'mad4b_adaptive_theme_builder_priority_v1', $priority, false );
        }
        $direct_assets=self::asset_dependency_inventory($document_assets,$assets,$unknown_widgets,$truncated);
        $registry=self::registered_asset_graph($GLOBALS['wp_scripts']??null,$GLOBALS['wp_styles']??null);
        $transitive_assets=self::transitive_asset_inventory($direct_assets,$registry);
        $snapshot = [
            'theme_builder_priority' => $priority_summary,
            'contract' => self::CONTRACT,
            'site_uuid' => $identity['uuid'], 'site_host' => $identity['host'],
            'environment' => $identity['environment'],
            'scanned_at' => time(), 'state' => $truncated ? 'partial' : 'observed',
            'truncated' => $truncated, 'counts' => $counts,
            'published_graph_digest' => hash_final($graph_digest),
            'published_digest_documents' => $published_digest_documents,
            'published_document_types' => $published_types,
            'authored_cache_exclusions' => $cache_exclusions,
            'invalid_document_trees' => $invalid_documents,
            'listing_coverage' => [
                'scope'=>'published_document_inventory_not_runtime_admission',
                'counts'=>$listing_coverage,
                'runtime_owner_available'=>function_exists('mad4b_secondary_grid_lazy_eligible'),
                'automatic_admission'=>false,
            ],

            'registered_condition_types' => count( $conditions ),
            'condition_types_seen' => $rule_types,
            'unknown_condition_types' => array_values( array_keys( $unknown_rules ) ),
            'unknown_widget_types' => array_slice( $unknown_widgets, 0, 50 ),
            'widget_types' => array_slice( $widget_types, 0, 35, true ),
            'queried_builder_references' => count( $query_refs ),
            'asset_dependencies_by_widget' => array_slice( $assets, 0, 50, true ),
            'document_asset_dependencies' => $direct_assets,
            'registered_asset_graph' => $registry,
            'transitive_asset_dependencies' => $transitive_assets,

            'available_systems' => [
                'elementor' => class_exists( '\Elementor\Plugin' ),
                'jetengine' => class_exists( '\Jet_Engine\Modules\Dynamic_Visibility\Module' ),
                'semantic_structure_intelligence' => class_exists( 'MAD4B_SCP_Semantic_Structure_Intelligence' ),
                'external_object_cache' => wp_using_ext_object_cache(),
            ],
            'plan' => [
                'pre_calculation' => 'document_tree_and_condition_graph_observed',
                'pre_page_load' => 'asset_handles_observed_only',
                'render' => 'preserve_native_contextual_condition_evaluation',
                'early_skip_enabled' => false,
                'automatic_asset_rewrite_enabled' => false,
                'personalized_pricing_cached' => false,
            ],
            'planning_only' => true, 'read_only' => true,
        ];
        update_option( self::OPTION, $snapshot, false );
        // A source edit can arrive between reading Dirty and clearing it.
        // Use the options-table compare-and-set, never a blind update_option()
        // after the scan. It must not erase a newer revision from another WP
        // process. WordPress option cache and the existing policy hook are
        // refreshed only after an acknowledged transition to zero.
        $dirty_at_end = (int) get_option( self::DIRTY, 0 );
        $acknowledged = $dirty_at_end === $dirty_revision_at_start;
        if ( $acknowledged && $dirty_at_end !== 0 ) {
            $updated = $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                '0', self::DIRTY, (string) $dirty_revision_at_start
            ) );
            $acknowledged = ( 1 === $updated );
            wp_cache_delete( self::DIRTY, 'options' );
            if ( $acknowledged ) {
                do_action( 'update_option_' . self::DIRTY, $dirty_at_end, 0, self::DIRTY );
                do_action( 'updated_option', self::DIRTY, $dirty_at_end, 0 );
            }
        }
        if ( ! $acknowledged ) {
            $snapshot['state'] = 'refresh_queued';
            if ( function_exists( 'wp_schedule_single_event' )
                && ! wp_next_scheduled( 'mad4b_adaptive_presentation_scan' ) ) {
                wp_schedule_single_event( time() + 90, 'mad4b_adaptive_presentation_scan' );
            }
        }
        return $snapshot;
    }

    /**
     * Enumerate native authored exclusions for all published post types.
     * No inference of cache safety or automatic removal is permitted.
     */
    public static function cache_exclusion_inventory(): array {
        global $wpdb;
        $keys=MAD4B_SCP_Adaptive_Asset_Intelligence::cache_exclusion_keys();
        $digest=hash_init('sha256');
        $counts=array_fill_keys($keys,0);
        $types=[];$duplicates=0;$documents=[];$last=0;
        // Group by post ID before pagination so all flags of a document stay together.
        do {
            $ids=$wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
                 WHERE p.ID>%d AND p.post_status='publish' AND m.meta_key IN (%s,%s,%s)
                 AND m.meta_value='1' ORDER BY p.ID LIMIT 100", $last,...$keys));
            if(!is_array($ids)||!empty($wpdb->last_error))return ['state'=>'read_failed','automatic_removal'=>false];
            foreach($ids as $id){
                $id=(int)$id;
                if($id<=$last)return ['state'=>'read_failed','automatic_removal'=>false];
                $last=$id;
                $p=get_post($id);
                if(!$p||$p->post_status!=='publish')return ['state'=>'read_failed','automatic_removal'=>false];
                foreach($keys as $key){
                    $values=get_post_meta($id,$key,false);
                    if(!is_array($values))return ['state'=>'read_failed','automatic_removal'=>false];
                    $n=count(array_filter($values,static function($v){return $v==='1'||$v===1;}));
                    if(!$n)continue;
                    ++$counts[$key];$duplicates+=max(0,count($values)-1);
                    $type=(string)$p->post_type;
                    $types[$type]=($types[$type]??0)+1;
                    $documents[$id]=true;
                    hash_update($digest,$id.'|'.$type.'|'.$key.'|'.$n.'|'.count($values).';');
                }
            }
        }while(count($ids)===100);
        ksort($types);
        return ['state'=>'observed','counts'=>$counts,'post_type_counts'=>$types,
            'documents'=>count($documents),'duplicate_metadata_rows'=>$duplicates,
            'digest'=>hash_final($digest),'automatic_removal'=>false,
            'scope'=>'published_authored_flags_not_public_cache_eligibility'];
    }

    // Discover every stored Listing Grid, including ordinary and explicit-lazy
    // widgets that must not enter the certified conditional terms queue.
    public static function listing_inventory(array $nodes,array &$counts): void {
        $pending=[$nodes];
        while($pending){
            foreach(array_pop($pending) as $node){
                if(!is_array($node))continue;
                $type=(string)($node['widgetType']??'');
                $settings=is_array($node['settings']??null)?$node['settings']:[];
                $inc=static function($key)use(&$counts){$counts[$key]=($counts[$key]??0)+1;};
                if($type==='jet-listing-grid'){
                    $inc('jet_listing_grid');
                    $listing=absint($settings['lisitng_id']??0);
                    $query=absint($settings['custom_query_id']??0);
                    $active=filter_var($settings['custom_query']??false,FILTER_VALIDATE_BOOLEAN);
                    $lazy=filter_var($settings['lazy_load']??false,FILTER_VALIDATE_BOOLEAN);
                    $inc($active?($query?'custom_query':'custom_query_missing_id'):'ordinary_query');
                    if($lazy)$inc('explicit_lazy');
                    if(!$listing)$inc('missing_listing_id');
                    elseif(function_exists('get_post_status')&&get_post_status($listing)!=='publish')$inc('listing_not_published_or_missing');
                    if(!empty($settings['pagination'])||!empty($settings['use_load_more'])||!empty($settings['is_archive_template']))$inc('interactive_or_archive_grid');
                }elseif($type==='posts'||strpos($type,'loop-')===0||strpos($type,'jet-blog-smart-')===0){
                    $inc('other_listing_provider');
                }
                if($type==='template'&&absint($settings['template_id']??0))$inc('template_reference');
                if(is_array($node['elements']??null)&&$node['elements'])$pending[]=$node['elements'];
            }
        }
    }

    /** Stored positive dependencies only: runtime conditions and enqueue hooks are not simulated. */
    public static function document_asset_inputs(array $nodes): array {
        $widgets=[];$refs=[];$pending=[$nodes];
        while($pending){
            foreach(array_pop($pending) as $n){
                if(!is_array($n))continue;
                $type=(string)($n['widgetType']??'');
                $settings=is_array($n['settings']??null)?$n['settings']:[];
                if($type!=='')$widgets[$type]=true;
                $candidates=[];
                if($type==='template')$candidates['template']=$settings['template_id']??0;
                if($type==='global')$candidates['global']=$n['templateID']??0;
                if($type==='jet-listing-grid')$candidates['listing']=$settings['lisitng_id']??0;
                foreach($candidates as $kind=>$id)if(is_scalar($id)&&ctype_digit((string)$id)&&(int)$id>0)$refs[$kind.':'.(int)$id]=true;
                if(is_array($n['elements']??null)&&$n['elements'])$pending[]=$n['elements'];
            }
        }
        $w=array_keys($widgets);$r=array_keys($refs);sort($w);sort($r);
        return ['widgets'=>$w,'references'=>$r];
    }
    public static function asset_dependency_inventory(array $documents,array $assets,array $unknown,bool $partial): array {
        ksort($documents,SORT_NUMERIC);
        $unknown_types=[];
        foreach($unknown as $name)$unknown_types[explode(':',$name,2)[0]]=true;
        $out=[];$unresolved=0;
        foreach($documents as $id=>$doc){
            $css=[];$js=[];$missing=[];$refs=[];
            foreach($doc['widgets'] as $type){
                if(!array_key_exists($type,$assets)||isset($unknown_types[$type])){$missing[]=$type;continue;}
                foreach($assets[$type]['css']??[] as $handle)$css[$handle]=true;
                foreach($assets[$type]['js']??[] as $handle)$js[$handle]=true;
            }
            foreach($doc['references'] as $ref){
                [$kind,$target]=explode(':',$ref,2);
                if(!isset($documents[(int)$target]))$refs[]=$ref;
            }
            if($missing||$refs)++$unresolved;
            $c=array_keys($css);$j=array_keys($js);sort($c);sort($j);
            $out[$id]=['post_type'=>$doc['post_type']??null,'widgets'=>$doc['widgets'],'references'=>$doc['references'],'direct_css'=>$c,'direct_js'=>$j,'unresolved_widgets'=>$missing,'unresolved_references'=>$refs];
        }
        return ['scope'=>'stored_direct_positive_dependencies','documents'=>$out,'document_count'=>count($out),
            'documents_with_unresolved_inputs'=>$unresolved,'source_scan_partial'=>$partial,
            'runtime_enqueue_verified'=>false,'automatic_asset_removal'=>false];
    }

    /** Read existing registries only. Never dispatch frontend enqueue hooks in CLI/admin. */
    public static function registered_asset_graph($scripts,$styles): array {
        $out=['scope'=>'current_management_request_registry_not_frontend','runtime_enqueue_verified'=>false];
        foreach(['js'=>$scripts,'css'=>$styles] as $kind=>$registry){
            $nodes=[];
            $available=is_object($registry)&&isset($registry->registered)&&is_array($registry->registered);
            if($available)foreach($registry->registered as $handle=>$node){
                if(!is_object($node)||!is_array($node->deps??null))continue;
                $deps=array_values(array_unique(array_filter($node->deps,'is_string')));sort($deps);
                $nodes[(string)$handle]=['deps'=>$deps,'alias'=>empty($node->src)];
            }
            ksort($nodes);
            $out[$kind]=['available'=>$available,'nodes'=>$nodes,'digest'=>hash('sha256',json_encode($nodes))];
        }
        return $out;
    }
    /** Iterative depth-first closure with explicit unresolved edges and cycles. */
    public static function dependency_closure(array $roots,array $edges): array {
        $seen=[];$active=[];$missing=[];$cycles=[];
        foreach($roots as $root){
            $stack=[[(string)$root,false]];
            while($stack){
                [$id,$exit]=array_pop($stack);
                if($exit){unset($active[$id]);continue;}
                if(isset($active[$id])){$cycles[$id]=true;continue;}
                if(isset($seen[$id]))continue;
                if(!array_key_exists($id,$edges)){$missing[$id]=true;continue;}
                $seen[$id]=true;$active[$id]=true;$stack[]=[$id,true];
                foreach(array_reverse($edges[$id]) as $dep)$stack[]=[(string)$dep,false];
            }
        }
        $nodes=array_map('strval',array_keys($seen));$unresolved=array_map('strval',array_keys($missing));$cycle_nodes=array_map('strval',array_keys($cycles));
        sort($nodes,SORT_STRING);sort($unresolved,SORT_STRING);sort($cycle_nodes,SORT_STRING);
        return ['nodes'=>$nodes,'missing'=>$unresolved,'cycle_nodes'=>$cycle_nodes];
    }
    public static function transitive_asset_inventory(array $direct,array $registry): array {
        $docs=$direct['documents'];$edges=[];$invalid=[];
        foreach($docs as $id=>$doc){
            $edges[$id]=[];
            foreach($doc['references'] as $ref){
                [$kind,$target]=explode(':',$ref,2);
                $type=$docs[(int)$target]['post_type']??null;
                $expected=$kind==='listing'?'jet-engine':'elementor_library';
                if($type!==$expected){$invalid[$id][]=$ref;continue;}
                $edges[$id][]=(string)$target;
            }
        }
        $registries=[];
        foreach(['js','css'] as $kind)foreach($registry[$kind]['nodes'] as $handle=>$node)$registries[$kind][$handle]=$node['deps'];
        $out=[];
        foreach($docs as $id=>$doc){
            $closure=self::dependency_closure([(string)$id],$edges);
            $roots=['js'=>[],'css'=>[]];$unknown=[];$bad=[];
            foreach($closure['nodes'] as $member){
                $d=$docs[(int)$member];
                foreach(['js','css'] as $kind)foreach($d['direct_'.$kind] as $handle)$roots[$kind][$handle]=true;
                foreach($d['unresolved_widgets'] as $w)$unknown[$w]=true;
                foreach($invalid[(int)$member]??[] as $r)$bad[$r]=true;
            }
            $row=['document_ids'=>$closure['nodes'],'document_cycle_nodes'=>$closure['cycle_nodes'],'unresolved_references'=>array_keys($bad),'unresolved_widgets'=>array_keys($unknown)];
            foreach(['js','css'] as $kind)$row[$kind]=self::dependency_closure(array_keys($roots[$kind]),$registries[$kind]??[]);
            $out[$id]=$row;
        }
        return ['scope'=>'stored_typed_document_and_current_registry_closure','documents'=>$out,'source_scan_partial'=>$direct['source_scan_partial'],'runtime_enqueue_verified'=>false,'automatic_asset_removal'=>false];
    }

    private static function traverse( array $nodes, array &$counts, array &$widgets,
        array &$rules, array &$unknown, array &$queries, array $known, int $depth ): void {
        if ( $depth > 40 ) return;
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) continue;
            ++$counts['nodes'];
            $type = (string) ( $node['widgetType'] ?? '' );
            if ( $type !== '' ) {
                ++$counts['widgets'];
                $widgets[ $type ] = ( $widgets[ $type ] ?? 0 ) + 1;
                if ( preg_match( '/(?:rates?|price|cost|booking|checkout|payment|customer|order|extra)/i', $type ) )
                    ++$counts['sensitive_widgets'];
            }
            $settings = $node['settings'] ?? [];
            if ( ! is_array( $settings ) ) $settings = [];
            if ( ! empty( $settings['__dynamic__'] ) ) ++$counts['dynamic_bindings'];
            if ( ! empty( $settings['jedv_enabled'] ) ) {
                ++$counts['conditional_elements'];
                foreach ( (array) ( $settings['jedv_conditions'] ?? [] ) as $rule ) {
                    if ( ! is_array( $rule ) ) continue;
                    ++$counts['rules'];
                    $kind = sanitize_key( (string) ( $rule['jedv_condition'] ?? '' ) );
                    if ( $kind === '' ) $kind = 'undefined';
                    $rules[ $kind ] = ( $rules[ $kind ] ?? 0 ) + 1;
                    if ( ! isset( $known[ $kind ] ) ) $unknown[ $kind ] = true;
                }
            }
            $qid = absint( $settings['custom_query_id'] ?? 0 );
            if ( $qid ) {
                ++$counts['query_dependencies'];
                $queries[ $qid ] = true;
            }
            if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) )
                self::traverse( $node['elements'], $counts, $widgets,
                    $rules, $unknown, $queries, $known, $depth + 1 );
        }
    }
}
