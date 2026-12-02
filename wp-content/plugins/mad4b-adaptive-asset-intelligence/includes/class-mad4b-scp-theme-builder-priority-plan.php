<?php
/**
 * Theme Builder-first, top-to-bottom priority inventory.
 * Read only: does not infer that any candidate template is active for a route.
 */
defined( 'ABSPATH' ) || exit;

final class MAD4B_SCP_Theme_Builder_Priority_Plan {
    const CONTRACT = 'mad4b.theme-builder-priority.v1';
    const MAX_TEMPLATES = 240;
    const MAX_ITEMS_PER_TEMPLATE = 400;

    private static function stage( string $type ): array {
        if ( 'header' === $type ) return [ 0, 'P0', 'header', 'initial_candidate' ];
        if ( in_array( $type, [ 'single', 'single-page', 'single-post', 'archive', 'search-results', 'error-404' ], true ) )
            return [ 1, 'P1', 'main_template', 'initial_candidate' ];
        if ( 'footer' === $type ) return [ 3, 'P3', 'footer', 'later_candidate' ];
        if ( 'popup' === $type ) return [ 4, 'P4', 'interaction_template', 'conditional_candidate' ];
        return [ 5, 'P5', 'other', 'not_assigned_to_priority' ];
    }

    /** Preserve provider-owned rule paths without interpreting route eligibility. */
    private static function condition_evidence($rules): array {
        $entries = []; $unknown = 0;
        if (!is_array($rules)) return ['rules'=>[], 'unknown_count'=>1];
        foreach ($rules as $rule) {
            if (!is_string($rule) || strlen($rule)>512 ||
                !preg_match('~^(include|exclude)/([a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)$~D',$rule,$m)) {
                ++$unknown; continue;
            }
            $path=explode('/',$m[2]);
            $entries[]=['effect'=>$m[1],'path'=>$path,'source_rule'=>$rule];
        }
        return ['rules'=>$entries,'unknown_count'=>$unknown];
    }

    /** Collect typed literal references; dynamic bindings are unresolved evidence. */
    private static function literal_reference($value): int {
        if ((!is_int($value)&&!is_string($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value)) return 0;
        $id=(int)$value;
        return (string)$id===(string)$value?$id:0;
    }

    private static function flatten( array $items, array &$out, int &$total, array &$signals,
        array $path = [], int $depth = 0, ?bool &$incomplete = null ): void {
        if ( $depth > 35 ) { $incomplete = true; return; }
        foreach ( $items as $i => $node ) {
            if ( ! is_array( $node ) ) { $incomplete = true; continue; }
            ++$total;
            $ordinal_path = array_merge( $path, [ (int) $i + 1 ] );
            $s = $node['settings'] ?? [];
            if ( ! is_array( $s ) ) $s = [];
            $widget = (string) ( $node['widgetType'] ?? '' );
            $name = $widget ?: (string) ( $node['elType'] ?? 'unknown' );
            $jet_enabled = filter_var( $s['jedv_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN );
            $is_conditional = $jet_enabled;
            $jet_rules = (array) ( $s['jedv_conditions'] ?? [] );
            $has_filter_ui = str_starts_with( $widget, 'jet-smart-filters-' );
            $is_listing = in_array( $widget, [ 'jet-listing-grid', 'jet-listing-dynamic-listing' ], true );
            $has_display_config = ! empty( $s['display_condition_list'] );
            $query_switch_dynamic = $widget === 'jet-listing-grid' && !empty($s['__dynamic__']['custom_query']);
            $query_enabled = $widget === 'jet-listing-grid' && !$query_switch_dynamic && filter_var($s['custom_query']??false,FILTER_VALIDATE_BOOLEAN);
            $query_reference_saved = $widget === 'jet-listing-grid' && (!empty($s['custom_query_id']) || !empty($s['__dynamic__']['custom_query_id']));
            $signals['jet_visibility_active'] += $jet_enabled ? 1 : 0;
            $signals['jet_visibility_saved_rules'] += count( $jet_rules );
            $signals['jet_visibility_inactive_config'] += ! $jet_enabled && count( $jet_rules ) > 0 ? 1 : 0;
            $signals['display_condition_configured'] += $has_display_config ? 1 : 0;
            $signals['smart_filter_widgets'] += $has_filter_ui ? 1 : 0;
            $signals['listing_widgets'] += $is_listing ? 1 : 0;
            $signals['query_builder_bindings'] += $query_enabled && $query_reference_saved ? 1 : 0;
            $signals['filter_provider_bindings'] += $has_filter_ui && ! empty( $s['content_provider'] ) ? 1 : 0;

            if ( count( $out ) < self::MAX_ITEMS_PER_TEMPLATE ) {
                $entry = [
                    'order' => implode( '.', $ordinal_path ),
                    'id' => sanitize_key( (string) ( $node['id'] ?? '' ) ),
                    'depth' => $depth,
                    'type' => $name,
                    'conditional' => $is_conditional,
                    'rule_count' => $is_conditional ? count( (array) ( $s['jedv_conditions'] ?? [] ) ) : 0,
                    'dynamic' => ! empty( $s['__dynamic__'] ),
                    'responsive_variants' => ! empty( $s['hide_desktop'] )
                        || ! empty( $s['hide_tablet'] ) || ! empty( $s['hide_mobile'] ),
                    'template_dependency' => 0,
                    'query_dependency' => 0,
                    'evaluation' => $jet_enabled ? 'jetengine_native_visibility_at_render' : 'normal_render',
                    'provider_signals' => array_values( array_filter( [
                        $jet_enabled ? 'jetengine_dynamic_visibility_active' : null,
                        ! $jet_enabled && count( $jet_rules ) ? 'jetengine_visibility_saved_inactive' : null,
                        $has_display_config ? 'other_display_condition_settings_saved_unverified' : null,
                        $has_filter_ui ? 'jetsmartfilters_interactive_provider' : null,
                        $is_listing ? 'jetengine_listing' : null,
                        $query_enabled && $query_reference_saved ? 'jetengine_query_builder_reference' : null,
                        !$query_enabled && !$query_switch_dynamic && $query_reference_saved ? 'jetengine_query_saved_inactive' : null,
                    ] ) ),
                    'provider_condition_count' => $jet_enabled ? count( $jet_rules ) : 0,
                    'saved_condition_count' => count( $jet_rules ),
                    'filter_id' => 0,
                    'filter_provider' => '',
                    'filter_target_query_key' => '',
                    'filter_additional_providers' => [],
                    'visibility_query_references' => [],

                ];
                if ( $has_filter_ui ) {
                    $filter_ids = array_values( array_filter( array_map( 'absint', (array) ( $s['filter_id'] ?? [] ) ) ) );
                    $entry['filter_id'] = $filter_ids ? $filter_ids[0] : 0;
                    $entry['filter_provider'] = sanitize_key( (string) ( $s['content_provider'] ?? '' ) );
                    // This is a JetSmartFilters provider query key, NOT a Query Builder database ID.
                    $entry['filter_target_query_key'] = sanitize_text_field( substr( (string) ( $s['query_id'] ?? '' ), 0, 100 ) );
                    if ( ! empty( $s['additional_providers_enabled'] ) ) {
                        foreach ( array_slice( (array) ( $s['additional_providers_list'] ?? [] ), 0, 8 ) as $v ) {
                            if ( ! is_array( $v ) ) continue;
                            $entry['filter_additional_providers'][] = [
                                'provider' => sanitize_key( (string) ( $v['additional_provider'] ?? '' ) ),
                                'target' => sanitize_text_field( substr( (string) ( $v['additional_query_id'] ?? '' ), 0, 80 ) ),
                            ];
                        }
                    }
                }
                if ( $jet_enabled ) {
                    foreach ( array_slice( $jet_rules, 0, 15 ) as $rule ) {
                        if ( ! is_array( $rule ) ) continue;
                        $ref = absint( $rule['query_id'] ?? 0 );
                        if ( $ref ) $entry['visibility_query_references'][] = $ref;
                    }
                    $entry['visibility_query_references'] = array_values( array_unique( $entry['visibility_query_references'] ) );
                }
                if ( 'template' === $widget ) $entry['template_dependency'] = absint( $s['template_id'] ?? 0 );
                if ( 'jet-listing-grid' === $widget ) {
                    $entry['query_dependency'] = $query_enabled && empty($s['__dynamic__']['custom_query_id']) ? self::literal_reference($s['custom_query_id']??null) : 0;
                    $entry['template_dependency'] = absint( $s['lisitng_id'] ?? 0 );
                }
                $entry['typed_dependencies'] = [];
                $entry['dependency_unresolved'] = false;
                $add_reference=static function(string $kind,string $key)use(&$entry,$s):void {
                    $id=self::literal_reference($s[$key]??null);
                    if(!empty($s['__dynamic__'][$key]))$entry['dependency_unresolved']=true;
                    elseif($id)$entry['typed_dependencies'][]=['kind'=>$kind,'id'=>$id,'setting'=>$key];
                    elseif(!empty($s[$key]))$entry['dependency_unresolved']=true;
                };
                if($widget==='template')$add_reference('elementor_template','template_id');
                if($is_listing)$add_reference('jetengine_listing','lisitng_id');
                if($query_switch_dynamic)$entry['dependency_unresolved']=true;
                elseif($query_enabled){
                    $add_reference('jetengine_query','custom_query_id');
                    if(!$query_reference_saved)$entry['dependency_unresolved']=true;
                }
                if($widget==='shortcode' && is_string($s['shortcode']??null)){
                    if(!empty($s['__dynamic__']['shortcode']))$entry['dependency_unresolved']=true;
                    elseif(preg_match('/^\s*\[elementor-template\s+id\s*=\s*(?:"([1-9][0-9]*)"|\'([1-9][0-9]*)\'|([1-9][0-9]*))\s*\]\s*$/D',$s['shortcode'],$m)){
                        $id=self::literal_reference($m[1]?:($m[2]?:$m[3]));
                        if($id)$entry['typed_dependencies'][]=['kind'=>'elementor_template','id'=>$id,'setting'=>'shortcode'];
                    }
                }
                if($has_filter_ui){
                    if(!empty($s['__dynamic__']['filter_id']))$entry['dependency_unresolved']=true;
                    else foreach((array)($s['filter_id']??[]) as $value){
                        $id=self::literal_reference($value);
                        if($id)$entry['typed_dependencies'][]=['kind'=>'jetsmartfilters_filter','id'=>$id,'setting'=>'filter_id'];
                        elseif(!empty($value))$entry['dependency_unresolved']=true;
                    }
                }
                if($jet_enabled)foreach($jet_rules as $rule){
                    if(!is_array($rule)){$entry['dependency_unresolved']=true;continue;}
                    $value=$rule['query_id']??null;
                    $id=self::literal_reference($value);
                    if($id)$entry['typed_dependencies'][]=['kind'=>'jetengine_query','id'=>$id,'setting'=>'jedv_conditions.query_id'];
                    elseif(!empty($value))$entry['dependency_unresolved']=true;
                }
                // Never infer device-specific physical Y positions from stored Elementor JSON.
                $out[] = $entry;
            }
            if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) )
                self::flatten( $node['elements'], $out, $total, $signals, $ordinal_path, $depth + 1, $incomplete );
        }
    }

    public static function compile(): array {
        global $wpdb;
        $types = [ 'header','single','single-page','single-post','archive',
            'search-results','error-404','footer','popup' ];
        $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $sql = "SELECT p.ID, p.post_title, t.meta_value AS template_type,
                  d.meta_value AS elementor_data, c.meta_value AS conditions_data
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} t ON t.post_id=p.ID
                    AND t.meta_key='_elementor_template_type'
                LEFT JOIN {$wpdb->postmeta} d ON d.post_id=p.ID
                    AND d.meta_key='_elementor_data'
                LEFT JOIN {$wpdb->postmeta} c ON c.post_id=p.ID
                    AND c.meta_key='_elementor_conditions'
                WHERE p.post_type='elementor_library' AND p.post_status='publish'
                  AND t.meta_value IN ($placeholders)
                ORDER BY p.ID ASC LIMIT %d";
        $arguments = array_merge( $types, [ self::MAX_TEMPLATES + 1 ] );
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $arguments ), ARRAY_A );
        if ( ! is_array( $rows ) ) return [ 'state' => 'query_failed', 'contract' => self::CONTRACT ];
        $truncated = count( $rows ) > self::MAX_TEMPLATES;
        $rows = array_slice( $rows, 0, self::MAX_TEMPLATES );
        $translations = [];
        if ( $rows ) {
            $ids = array_map( static fn($r) => (int) $r['ID'], $rows );
            $sql_ids = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // WPML is optional: missing translation table simply yields no language inheritance.
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'icl_translations' ) ) ) {
                $tr = $wpdb->get_results( $wpdb->prepare(
                    "SELECT element_id,trid,language_code,source_language_code
                     FROM {$wpdb->prefix}icl_translations
                     WHERE element_type='post_elementor_library' AND element_id IN ($sql_ids)", $ids ), ARRAY_A );
                foreach ( (array) $tr as $x ) $translations[(int) $x['element_id']] = $x;
            }
        }
        // WPML source_language_code is the source identity, not the
        // highest document ID. Do not inherit across conflicting origins.
        $groups = [];
        foreach ( $rows as $row ) {
            $id = (int) $row['ID'];
            $translation = $translations[$id] ?? [];
            $trid = (int) ( $translation['trid'] ?? 0 );
            if ( ! $trid || ! array_key_exists( 'source_language_code', $translation )
                 || $translation['source_language_code'] !== null
                 || empty( $translation['language_code'] ) ) continue;
            $groups[$trid][$id] = [
                'type' => (string) $row['template_type'],
                'language' => (string) $translation['language_code'],
                'conditions' => maybe_unserialize( $row['conditions_data'] ?? '' ),
            ];
        }
        $templates = [];
        $assigned = 0; $translated = 0; $unassigned = 0;
        foreach ( $rows as $row ) {
            $id = (int) $row['ID'];
            $type = (string) $row['template_type'];
            $rank = self::stage( $type );
            $stored_conditions = maybe_unserialize( $row['conditions_data'] ?? '' );
            $conditions = is_array( $stored_conditions ) ? array_values( array_filter( $stored_conditions, 'is_string' ) ) : [];
            $trid = (int) ( $translations[$id]['trid'] ?? 0 );
            $anchor = 0;
            $origins = $groups[$trid] ?? [];
            if ( ! $truncated && count( $origins ) === 1 && ($stored_conditions==='' || $stored_conditions===[] || $stored_conditions===null) ) {
                $source_id = (int) array_key_first( $origins );
                $source = $origins[$source_id];
                $source_conditions = $source['conditions'];
                if ( $source_id !== $id && $source['type'] === $type
                     && ! empty( $translations[$id]['language_code'] )
                     && $translations[$id]['language_code'] !== $source['language']
                     && ( $translations[$id]['source_language_code'] ?? null ) === $source['language']
                     && is_array( $source_conditions ) && $source_conditions
                     && self::condition_evidence($source_conditions)['unknown_count'] === 0 )
                    $anchor = $source_id;
            }
            $state = $conditions ? 'assigned_by_theme_builder'
                : ( $anchor && $anchor !== $id ? 'translation_of_assigned_template' : 'unassigned' );
            if ( 'assigned_by_theme_builder' === $state ) ++$assigned;
            elseif ( 'translation_of_assigned_template' === $state ) ++$translated;
            else ++$unassigned;
            $tree = json_decode( (string) ( $row['elementor_data'] ?? '' ), true );
            $preview = []; $total = 0;
            $signals = [
                'jet_visibility_active' => 0, 'jet_visibility_saved_rules' => 0,
                'jet_visibility_inactive_config' => 0, 'display_condition_configured' => 0,
                'smart_filter_widgets' => 0, 'listing_widgets' => 0,
                'query_builder_bindings' => 0, 'filter_provider_bindings' => 0,
            ];
            $incomplete = ! is_array( $tree );
            if ( is_array( $tree ) ) self::flatten( $tree, $preview, $total, $signals, [], 0, $incomplete );
            $rules = self::condition_evidence($stored_conditions === '' ? [] : $stored_conditions);
            $inherited_rules = $anchor ? self::condition_evidence($source_conditions) : ['rules'=>[], 'unknown_count'=>0];
            $dependencies=[];
            $unresolved=false;
            foreach($preview as $item){
                $unresolved=$unresolved||!empty($item['dependency_unresolved']);
                foreach($item['typed_dependencies'] as $dependency){
                    $key=$dependency['kind'].':'.$dependency['id'];
                    $dependencies[$key]=['kind'=>$dependency['kind'],'id'=>$dependency['id']];
                }
            }
            $templates[] = [
                'document_id' => $id,
                'name' => sanitize_text_field( (string) $row['post_title'] ),
                'template_type' => $type, 'priority' => $rank[1],
                'location' => $rank[2], 'stage_order' => $rank[0],
                'load_candidate' => $rank[3], 'assignment' => $state,
                'assignment_source_id' => $conditions ? $id : $anchor,
                'language' => sanitize_key( (string) ( $translations[$id]['language_code'] ?? '' ) ),
                'condition_count' => $conditions ? count( $conditions ) : 0,
                'condition_evidence' => $rules,
                'inherited_condition_evidence' => $conditions ? ['rules'=>[], 'unknown_count'=>0] : $inherited_rules,
                'typed_dependencies' => array_values($dependencies),
                'dependency_inventory_partial' => $incomplete || $total>count($preview) || $unresolved,

                'node_total' => $total,
                'provider_discovery' => $signals,
                'top_to_bottom' => $preview,
                'preview_truncated' => $incomplete || $total > count( $preview ),
                'priority_is_candidate' => true,
                'route_eligibility_verified' => false,
                'visual_y_verified' => false,
            ];
        }
        $providers = [
            'jet_visibility_active' => 0, 'jet_visibility_saved_rules' => 0,
            'jet_visibility_inactive_config' => 0, 'display_condition_configured' => 0,
            'smart_filter_widgets' => 0, 'listing_widgets' => 0,
            'query_builder_bindings' => 0, 'filter_provider_bindings' => 0,
        ];
        foreach ( $templates as $doc ) {
            foreach ( $doc['provider_discovery'] as $name => $value ) $providers[$name] += $value;
        }
        usort( $templates, static function($a,$b) {
            $x = $a['assignment']==='unassigned' ? 1 : 0;
            $y = $b['assignment']==='unassigned' ? 1 : 0;
            return [ $x, $a['stage_order'], $a['language'], $a['document_id'] ]
                <=> [ $y, $b['stage_order'], $b['language'], $b['document_id'] ];
        } );
        return [
            'contract' => self::CONTRACT,
            'provider_discovery' => $providers,
            'provider_semantics' => [
                'elementor_theme_conditions' => 'template_assignment_rules',
                'jetengine_dynamic_visibility' => 'activated_only_with_jedv_enabled',
                'jetengine_listing_grid' => 'nested_listing_and_query_builder_dependencies',
                'jetsmartfilters' => 'interactive_filter_and_provider_target_not_visibility_rule',
                'other_display_condition_list' => 'stored_configuration_not_proof_of_active_visibility',
            ],
            'selection_basis' => 'elementor_theme_builder_type_conditions_wpml_translation_group',
            'ordering_basis' => 'stored_elementor_tree_preorder_not_measured_visual_y',
            'route_selection' => 'elementor_pro_conditions_must_resolve_per_page',
            'responsive_selection' => 'browser_worker_y_coordinate_required',
            'render_changes_enabled' => false,
            'preload_automatic_enabled' => false,
            'published_theme_builder_templates' => count( $templates ),
            'assigned_templates' => $assigned,
            'translation_variants' => $translated,
            'unassigned_templates' => $unassigned,
            'truncated' => $truncated,
            'priority_stages' => [
                [ 'priority' => 'P0', 'area' => 'header' ],
                [ 'priority' => 'P1', 'area' => 'matched_single_or_archive' ],
                [ 'priority' => 'P2', 'area' => 'within_template_top_to_bottom' ],
                [ 'priority' => 'P3', 'area' => 'footer' ],
                [ 'priority' => 'P4', 'area' => 'conditional_popups' ],
            ],
            'templates' => $templates,
        ];
    }
}
