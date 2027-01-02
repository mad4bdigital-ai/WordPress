<?php
/**
 * MAD4B Presentation Integrity v1 — read-only audit for Elementor + JetEngine.
 * An audit is deliberately opt-in (Readiness scan / WP-CLI), never a frontend
 * request hook. Counts and evidence are generated from native editor data.
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-scp-presentation-browser-evidence.php';
require_once __DIR__.'/class-mad4b-scp-presentation-runtime-behavior.php';
require_once __DIR__.'/class-mad4b-scp-elementor-runtime-trace.php';
require_once __DIR__.'/class-mad4b-scp-native-presentation-adapters.php';
require_once __DIR__.'/class-mad4b-scp-native-index-calculation.php';
require_once __DIR__.'/class-mad4b-scp-native-index-reconciliation.php';
require_once __DIR__.'/class-mad4b-scp-presentation-behavior-plan.php';

final class MAD4B_SCP_Presentation_Integrity_V1 {
    public const CONTRACT = 'mad4b.presentation-integrity.v1';
    public const SOURCE = 'mad4b-presentation-integrity';
    private const MAX_TEMPLATES = 700;
    private const MAX_ISSUES = 400;
    private const MAX_SOURCE_FILE_BYTES = 524288;
    private const MAX_FX_SNAPSHOT_BYTES = 262144;
    private static $complete = false;

    private static function read_bounded_source(string $path, int $max_bytes=self::MAX_SOURCE_FILE_BYTES): ?string {
        if(!is_file($path)||!is_readable($path))return null;
        $size=@filesize($path);
        if($size===false||$size>$max_bytes)return null;
        $source=@file_get_contents($path,false,null,0,$max_bytes+1);
        return is_string($source)&&strlen($source)<=$max_bytes?$source:null;
    }

    /** Native provider decisions and observations are deliberately separate inputs. */
    public static function evaluate_runtime_behavior(array $component,array $context,array $actual,?array $graph=null): array {
        $expected=MAD4B_SCP_Presentation_Runtime_Behavior::resolve($component,$context);
        if(array_key_exists('visibility_layers',$component)||array_key_exists('native_element_lineage',$component)){
            $layers=$component['visibility_layers']??[];
            if(array_key_exists('native_element_lineage',$component)){
                $native=MAD4B_SCP_Native_Presentation_Adapters::responsive_lineage($component);
                // A missing/mismatched ancestor chain cannot be replaced by a
                // same-ID instance from another listing or document.
                if(!is_array($native)||!is_array($layers))$layers=null;
                else $layers=array_merge($layers,$native);
            }
            if(!is_array($layers))$expected=['complete'=>false];
            else {
                $gate=MAD4B_SCP_Presentation_Runtime_Behavior::resolve_visibility_layers($component,$context,$layers);
                if(($gate['complete']??false)===true||($gate['visibility_gate']??null)!=='allow')$expected=$gate;
            }
        }
        return ['contract'=>MAD4B_SCP_Presentation_Runtime_Behavior::CONTRACT,
            'result'=>MAD4B_SCP_Presentation_Runtime_Behavior::compare($expected,$actual),
            'reconciliation_plan'=>MAD4B_SCP_Presentation_Behavior_Plan::project($component,$context,$expected,$actual,$graph)];
    }

    /**
     * Batch qualification against current native document and dependency graph.
     * Internal callers supply native provider bindings and observations; this is
     * not an external intake endpoint and never mutates the document.
     */
    public static function evaluate_current_document(int $id,array $entries): array {
        $result=['contract'=>'mad4b.presentation-current-document-behavior.v1','document_id'=>$id,
            'complete'=>false,'results'=>[],'certifies_document_coverage'=>false,'reason'=>'native_document_unavailable'];
        if($id<1||!array_is_list($entries)||!$entries||!function_exists('get_post')||
            !function_exists('get_post_meta'))return $result;
        try {
            $post=get_post($id);
            if(!$post||($post->post_status??null)!=='publish')return $result;
            $raw=get_post_meta($id,'_elementor_data',true);
            $nodes=is_string($raw)?json_decode($raw,true):null;
            if(!is_array($nodes))return $result;
            $inventory=self::document_components($id,$nodes);
            if(!$inventory['complete'])return $result;
            $by_key=array_column($inventory['components'],null,'component_key');
            $graph=null;
            if(($post->post_type??null)==='elementor_library'&&class_exists('MAD4B_SCP_Resource_Dependencies')&&
                function_exists('current_user_can')&&current_user_can('manage_options')){
                $candidate=MAD4B_SCP_Resource_Dependencies::inspect(['root'=>'elementor_template:'.$id]);
                if(is_array($candidate))$graph=$candidate;
            }
            $seen=[];$complete=true;
            foreach($entries as $entry){
                $component=$entry['component']??null;$context=$entry['context']??null;$actual=$entry['actual']??null;
                if(!is_array($component)||!is_array($context)||!is_array($actual)){
                    $complete=false;continue;
                }
                $key=$component['component_key']??null;$ctx=$context['context_digest']??null;
                if(!is_string($key)||!is_string($ctx)||$ctx===''){
                    $complete=false;continue;
                }
                $identity=hash('sha256',serialize([$key,$ctx]));
                if(isset($seen[$identity])){$complete=false;continue;}
                $seen[$identity]=true;
                $native=$by_key[$key]??null;
                if(!$native||($component['document_id']??null)!==$id||
                    ($component['definition_digest']??null)!==$native['definition_digest']||
                    ($actual['definition_digest']??null)!==$native['definition_digest']){
                    $complete=false;
                    $result['results'][$identity]=['contract'=>MAD4B_SCP_Presentation_Runtime_Behavior::CONTRACT,
                        'result'=>['classification'=>'UNRESOLVED','status'=>'recheck','blocking'=>true],
                        'reason'=>'native_component_revision_changed'];
                    continue;
                }
                // Structural identity comes from native source, not the caller.
                $result['results'][$identity]=self::evaluate_runtime_behavior(array_replace($component,$native),$context,$actual,$graph);
                if(($result['results'][$identity]['reconciliation_plan']['identity_bound']??false)!==true)$complete=false;
            }
            // A mid-audit native edit invalidates this entire batch.
            if(get_post_meta($id,'_elementor_data',true)!==$raw||
                (get_post($id)->post_status??null)!=='publish'){
                $result['results']=[];$result['reason']='native_document_changed_during_evaluation';return $result;
            }
            $result['complete']=$complete;
            $result['reason']=$complete?'observed_entries_evaluated':'one_or_more_entries_unqualified';
            $result['certifies_document_coverage']=false;
            return $result;
        }catch(Throwable $e){$result['results']=[];return $result;}
    }

    public static function covered(): bool { return self::$complete; }
    public static function browser_covered(): bool {return MAD4B_SCP_Presentation_Browser_Evidence_V1::fresh();}

    private static function issue(string $post_type, int $id, string $code, string $severity,
                                  string $label, array $evidence=[]): array {
        return [
            'id' => hash('sha256', get_current_blog_id().'|'.$post_type.'|'.$id.'|'.$code),
            'post_type' => $post_type, 'object_id' => $id, 'code' => $code,
            'source' => self::SOURCE, 'severity' => $severity,
            'label' => mb_substr($label, 0, 225),
            'source_evidence' => $evidence,
            'remediation_policy' => 'review_original_elementor_design_no_implicit_mutation',
        ];
    }

    /** Count badges that risk shadowing the author's Elementor/JetEngine design.
     * Only inspect registered, currently active first-party wp_head callbacks;
     * inactive/dead code does not qualify as a live CSS override. */
    private static function forced_css_callbacks(): array {
        global $wp_filter;
        $callbacks = $wp_filter['wp_head']->callbacks ?? [];
        $matches = [];
        foreach ($callbacks as $priority => $group) {
            foreach ($group as $entry) {
                $cb = $entry['function'] ?? null;
                try {
                    if (is_array($cb) && count($cb) === 2) {
                        $ref = new ReflectionMethod($cb[0], $cb[1]);
                        $label = (is_object($cb[0]) ? get_class($cb[0]) : (string)$cb[0]).'::'.$cb[1];
                    } elseif (is_string($cb) || $cb instanceof Closure) {
                        $ref = new ReflectionFunction($cb);
                        $label = $ref->getName();
                    } else continue;
                    $file = (string)$ref->getFileName();
                    if (!$file || false===strpos($file, WP_CONTENT_DIR.'/') ||
                        false===strpos(strtolower($file), 'mad4b')) continue;
                    $source_file=self::read_bounded_source($file);
                    if($source_file===null)continue;
                    $lines = explode("\n", $source_file);
                    $length = min(350, $ref->getEndLine() - $ref->getStartLine() + 1);
                    $source = implode("\n", array_slice($lines, $ref->getStartLine() - 1, $length));
                    if (false===strpos($source, '!important') ||
                        false===strpos($source, 'elementor-element') ||
                        !preg_match('/(?:background-color|border-radius|padding|font-size|color)\\s*:/i', $source)) continue;
                    // This is a competing style owner candidate, not proof of a
                    // browser regression; the frontend DOM/CSS must still be tested.
                    $matches[] = ['callback'=>$label, 'priority'=>(int)$priority,
                                  'file'=>basename($file), 'kind'=>'author_style_override_candidate'];
                } catch (Throwable $e) { continue; }
            }
        }
        return array_slice($matches, 0, 30);
    }

    /** Scan wp_footer hooks for MAD4B DOM/style-overlay scripts that should be localized natively. */
    private static function forced_js_injection_callbacks(): array {
        global $wp_filter;
        $callbacks = $wp_filter['wp_footer']->callbacks ?? [];
        $matches = [];
        foreach ($callbacks as $priority => $group) {
            foreach ($group as $entry) {
                $cb = $entry['function'] ?? null;
                try {
                    if (is_array($cb) && count($cb) === 2) {
                        $ref = new ReflectionMethod($cb[0], $cb[1]);
                        $label = (is_object($cb[0]) ? get_class($cb[0]) : (string)$cb[0]).'::'.$cb[1];
                    } elseif (is_string($cb) || $cb instanceof Closure) {
                        $ref = new ReflectionFunction($cb);
                        $label = $ref->getName();
                    } else continue;
                    $file = (string)$ref->getFileName();
                    if (!$file || false===strpos($file, WP_CONTENT_DIR.'/') ||
                        false===strpos(strtolower($file), 'mad4b')) continue;
                    $source_file=self::read_bounded_source($file);
                    if($source_file===null)continue;
                    $lines = explode("\n", $source_file);
                    $length = min(350, $ref->getEndLine() - $ref->getStartLine() + 1);
                    $source = implode("\n", array_slice($lines, $ref->getStartLine() - 1, $length));
                    if (!preg_match('/data-mad4b-[a-z0-9_-]*normalized|setProperty\([^)]*important|elementor-element-[a-f0-9]+/i', $source)) continue;
                    $matches[] = ['callback'=>$label, 'priority'=>(int)$priority,
                                  'file'=>basename($file), 'kind'=>'dom_style_overlay_candidate',
                                  'remediation_job'=>'native_localization_audit'];
                } catch (Throwable $e) { continue; }
            }
        }
        return array_slice($matches, 0, 30);
    }

    private static function walk(array $nodes, int $post_id, string $post_type,
                                 array &$counts, array &$issues, array &$query_cache): void {
        foreach ($nodes as $node) {
            if (!is_array($node)) continue;
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
            if (($node['widgetType'] ?? '') === 'jet-listing-dynamic-field') {
                $counts['dynamic_fields']++;
                $widget = strtolower((string)($node['id'] ?? ''));
                $source = (string)($settings['dynamic_field_source'] ?? '');
                $hide = filter_var($settings['hide_if_empty'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $fallback = (string)($settings['__dynamic__']['field_fallback'] ??
                                      ($settings['field_fallback'] ?? ''));
                $variable = trim((string)($settings['dynamic_field_var_name'] ?? ''));
                if ($source === 'query_var' && $variable === '') {
                    $counts['query_var_missing_name']++;
                    if ($hide) {
                        $counts['unreachable_fallback']++;
                        $code = 'pres_fallback_blocked_'.substr(hash('sha256', $widget), 0, 12);
                        $issues[] = self::issue($post_type, $post_id, $code, 'high',
                            'JetEngine Dynamic Field '.$widget.' has query_var with no variable and Hide if Empty ON; fallback is unreachable.',
                            ['widget_id'=>$widget, 'field_source'=>'query_var',
                             'fallback_kind'=>false!==strpos($fallback,'jet-query-count')?'jet-query-count':($fallback!==''?'other':'none'),
                             'dom_optimization_related'=>'not_required_for_failure']);
                    } elseif ($fallback !== '') {
                        // A fallback-only display is valid for many legacy widgets.
                        $counts['intentional_fallback_candidates']++;
                    } else {
                        $counts['unbound_empty_fields']++;
                        $code='pres_unbound_field_'.substr(hash('sha256',$widget),0,12);
                        $issues[]=self::issue($post_type,$post_id,$code,'medium',
                            'JetEngine Dynamic Field '.$widget.' has neither query variable nor fallback.',
                            ['widget_id'=>$widget, 'field_source'=>'query_var']);
                    }
                }
                if (!empty($settings['jedv_enabled'])) {
                    foreach ((array)($settings['jedv_conditions'] ?? []) as $condition) {
                        if (!is_array($condition) || ($condition['jedv_condition']??'')!=='query-has-items') continue;
                        $qid = (string)($condition['query_id']??'');
                        if (!$qid) continue;
                        if (!array_key_exists($qid,$query_cache)) {
                            $cls='Jet_Engine\\Query_Builder\\Manager';
                            if (class_exists($cls, false))
                                $query_cache[$qid] = (bool)$cls::instance()->get_query_by_id($qid);
                        }
                        if (isset($query_cache[$qid]) && $query_cache[$qid]===false) {
                            $counts['missing_visibility_queries']++;
                            $code='pres_query_missing_'.substr(hash('sha256',$widget.'|'.$qid),0,12);
                            $issues[]=self::issue($post_type,$post_id,$code,'high',
                                'JetEngine visibility condition on '.$widget.' references unavailable query '.$qid.'.',
                                ['widget_id'=>$widget, 'query_id'=>$qid]);
                        }
                    }
                }
            }
            if (is_array($node['elements'] ?? null))
                self::walk($node['elements'], $post_id, $post_type, $counts, $issues, $query_cache);
        }
    }

    /** Passive provider diagnostics. Frontend-only hooks cannot be judged
     * absent by an admin or CLI request. No provider configuration is changed. */
    public static function translation_readiness(): array {
        $report=['contract'=>'mad4b.presentation-translation-readiness.v1',
            'state'=>'not_applicable','wpml_active'=>defined('ICL_SITEPRESS_VERSION'),
            'elementor_pro_active'=>defined('ELEMENTOR_PRO_VERSION'),
            'string_translation_loaded'=>defined('WPML_ST_VERSION'),
            'template_translatable'=>null,'active_languages'=>[],
            'default_language'=>null,'location_translation_hook'=>null,
            'frontend_context'=>false,'findings'=>[],
            'runtime_selection_verified'=>false,'authorizing'=>false];
        if(!$report['wpml_active']||!$report['elementor_pro_active'])return $report;
        global $sitepress;
        try {
        if(!is_object($sitepress)||!is_callable([$sitepress,'is_setup_complete'])||
           !$sitepress->is_setup_complete()||!is_callable([$sitepress,'get_active_languages'])||
           !is_callable([$sitepress,'get_default_language'])||!is_callable([$sitepress,'is_translated_post_type'])){
            $report['state']='provider_inventory_unavailable';return $report;
        }
            $active=$sitepress->get_active_languages();
            $default=$sitepress->get_default_language();
            if(!is_array($active)||!$active||!is_string($default)||!isset($active[$default])){
                $report['state']='provider_inventory_unavailable';return $report;
            }
            $report['active_languages']=array_keys($active);
            sort($report['active_languages'],SORT_STRING);
            $report['default_language']=$default;
            if(count($active)<2)return $report;
            $report['template_translatable']=$sitepress->is_translated_post_type('elementor_library');
            $report['frontend_context']=did_action('wp')>0&&!is_admin()&&
                !(defined('WP_CLI')&&WP_CLI)&&!(defined('REST_REQUEST')&&REST_REQUEST)&&!wp_doing_ajax()&&!wp_doing_cron();
            $report['location_translation_hook']=has_filter('elementor/theme/get_location_templates/template_id')!==false;
            if(!$report['template_translatable'])$report['findings'][]='elementor_library_not_translatable';
            if(!$report['string_translation_loaded'])$report['findings'][]='wpml_string_translation_not_loaded';
            if($report['frontend_context']&&!$report['location_translation_hook'])
                $report['findings'][]='frontend_location_translation_hook_missing';
            $report['state']=$report['findings']?'review_required':
                ($report['frontend_context']?'provider_signals_present':'frontend_verification_required');
        }catch(Throwable $e){$report['state']='provider_inventory_unavailable';}
        return $report;
    }

    /**
     * Inventory every authored element, independently of widget type. Settings stay
     * server-side; a path distinguishes repeated element IDs and nested instances.
     * Native dependency references remain owned by Resource Dependencies.
     */
    public static function document_components(int $document_id, array $nodes): array {
        $rows=[];$pending=[];$complete=true;
        foreach(array_reverse(array_keys($nodes)) as $key)$pending[]=[$nodes[$key],[(string)$key],null,null];
        while($pending){
            [$node,$path,$parent,$parent_revision]=array_pop($pending);
            if(!is_array($node)||!is_string($node['id']??null)||$node['id']===''){
                $complete=false;continue;
            }
            $type=$node['widgetType']??$node['elType']??null;
            if(!is_string($type)||$type==='')$complete=false;
            $identity=hash('sha256',wp_json_encode([$document_id,$path,$node['id']]));
            // Bind the exact native node, including structural flags and inherited
            // ancestor settings. Child edits do not invalidate unrelated siblings.
            $definition=$node;unset($definition['elements']);
            $revision=hash('sha256',serialize(['mad4b.elementor-component-definition.v2',$identity,$parent_revision,$definition]));
            $rows[]=['document_id'=>$document_id,'element_id'=>$node['id'],'component_key'=>$identity,
                'parent_key'=>$parent,'path'=>$path,'type'=>$type,'definition_digest'=>$revision];
            $children=$node['elements']??[];
            if(!is_array($children)){$complete=false;continue;}
            foreach(array_reverse(array_keys($children)) as $key)$pending[]=[$children[$key],array_merge($path,[(string)$key]),$identity,$revision];
        }
        return ['complete'=>$complete,'components'=>$rows];
    }

    /** Cursor over native Elementor documents, not a fixed CPT/widget allowlist. */
    public static function component_inventory(int $after=0,int $limit=100): array {
        global $wpdb;
        $after=max(0,$after);$limit=max(1,min(500,$limit));
        $sql=$wpdb->prepare(
            "SELECT p.ID,p.post_type,p.post_status FROM {$wpdb->posts} p
             WHERE p.ID>%d AND p.post_status NOT IN ('trash','auto-draft','inherit')
             AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id=p.ID AND pm.meta_key='_elementor_data')
             ORDER BY p.ID LIMIT %d",$after,$limit+1);
        $rows=$wpdb->get_results($sql,ARRAY_A);
        $result=['contract'=>'mad4b.presentation-component-inventory.v1','complete'=>false,'documents'=>[],'next_cursor'=>null];
        if(!is_array($rows)||$wpdb->last_error)return $result+['reason'=>'document_inventory_unavailable'];
        $more=count($rows)>$limit;$rows=array_slice($rows,0,$limit);$valid=true;
        foreach($rows as $row){
            $id=(int)$row['ID'];
            $raw=get_post_meta($id,'_elementor_data',true);
            $nodes=is_string($raw)?json_decode($raw,true):null;
            $entry=is_array($nodes)?self::document_components($id,$nodes):['complete'=>false,'components'=>[]];
            $valid=$valid&&$entry['complete'];
            $result['documents'][]=$entry+['document_id'=>$id,'post_type'=>$row['post_type'],'post_status'=>$row['post_status']];
        }
        $result['next_cursor']=$more?(int)end($rows)['ID']:null;
        $result['complete']=$valid;
        $result['exhausted']=!$more;
        return $result;
    }

    public static function discover(): array {
        self::$complete = false;
        global $wpdb;
        $counts=['templates'=>0,'dynamic_fields'=>0,'query_var_missing_name'=>0,
                 'unreachable_fallback'=>0,'intentional_fallback_candidates'=>0,
                 'unbound_empty_fields'=>0,'missing_visibility_queries'=>0,
                 'forced_style_callbacks'=>0,'forced_js_injection_callbacks'=>0,'legacy_css_classes_drift'=>0];
        $issues=[]; $query_cache=[];
        $sql = $wpdb->prepare(
            "SELECT p.ID,p.post_type,p.post_status,pm.meta_value AS elementor_data
             FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID
             WHERE pm.meta_key='_elementor_data'
               AND p.post_status IN ('publish','private','draft')
               AND p.post_type IN ('jet-engine','elementor_library')
               AND pm.meta_value LIKE %s ORDER BY p.ID LIMIT %d",
            '%"jet-listing-dynamic-field"%', self::MAX_TEMPLATES+1);
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if (!is_array($rows) || $wpdb->last_error)
            return ['contract'=>self::CONTRACT,'complete'=>false,'reason'=>'template_inventory_unavailable','issues'=>[],'counts'=>$counts];
        if (count($rows)>self::MAX_TEMPLATES)
            return ['contract'=>self::CONTRACT,'complete'=>false,'reason'=>'template_inventory_exceeds_bound','issues'=>[],'counts'=>$counts];
        foreach ($rows as $row) {
            $nodes=json_decode((string)$row['elementor_data'],true);
            if (!is_array($nodes))
                return ['contract'=>self::CONTRACT,'complete'=>false,'reason'=>'elementor_template_invalid_json','issues'=>[],'counts'=>$counts];
            $counts['templates']++;
            $active=$row['post_status']==='publish';
            $before=count($issues);
            self::walk($nodes,(int)$row['ID'],(string)$row['post_type'],$counts,$issues,$query_cache);
            if (!$active) $issues=array_slice($issues,0,$before); // still count draft warnings
            if (count($issues)>self::MAX_ISSUES)
                return ['contract'=>self::CONTRACT,'complete'=>false,'reason'=>'issue_count_exceeds_bound','issues'=>[],'counts'=>$counts];
        }
        // Verified and fresh browser readback only. This is passive WP option
        // ingestion; never launch Chromium or fetch a page on the web request.
        $issues=array_merge($issues,MAD4B_SCP_Presentation_Browser_Evidence_V1::issues());
        // Style ownership is diagnostic, not a license to modify Elementor CSS.
        $forced=self::forced_css_callbacks();
        $counts['forced_style_callbacks']=count($forced);
        foreach ($forced as $row) {
            $code='pres_forced_css_'.substr(hash('sha256',$row['callback']),0,12);
            $issues[]=self::issue('site',0,$code,'medium',
                'MAD4B active frontend CSS may override authored Elementor styles: '.$row['callback'], $row);
        }
        $js_overlays=self::forced_js_injection_callbacks();
        $counts['forced_js_injection_callbacks']=count($js_overlays);
        foreach ($js_overlays as $row) {
            $code='pres_js_overlay_'.substr(hash('sha256',$row['callback']),0,12);
            $issues[]=self::issue('site',0,$code,'medium',
                'MAD4B wp_footer script injects DOM/style overlay instead of native widget localization: '.$row['callback'], $row);
        }
        $legacy_tpl=$wpdb->get_results(
            $wpdb->prepare("SELECT p.ID,p.post_type FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID
             WHERE pm.meta_key='_elementor_data' AND p.post_status='publish'
               AND p.post_type IN ('jet-engine','elementor_library')
               AND pm.meta_value LIKE %s LIMIT 40", '%"css_classes":"price-migrated"%'),
            ARRAY_A
        );
        if (is_array($legacy_tpl) && $legacy_tpl) {
            $counts['legacy_css_classes_drift']=count($legacy_tpl);
            foreach ($legacy_tpl as $lt) {
                $issues[]=self::issue((string)$lt['post_type'],(int)$lt['ID'],'pres_legacy_price_class_'.(int)$lt['ID'],'medium',
                    'Elementor template uses legacy css_classes="price-migrated" instead of native _css_classes="etg-price-migrated"',
                    ['post_id'=>(int)$lt['ID'],'remediation_job'=>'native_localization_audit','recommended_fix'=>'set _css_classes=etg-price-migrated']);
            }
        }
        $fx_dir = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR . '/currency-data' : '';
        $fx_file = $fx_dir !== '' ? $fx_dir . '/public-rates.json' : '';
        $fx_age = null;
        $fx_source = '';
        $fx_writable = $fx_dir !== '' && is_dir($fx_dir) && is_writable($fx_dir);
        $fx_valid = false;
        if ($fx_file !== '' && is_readable($fx_file)) {
            $fx_raw = self::read_bounded_source($fx_file,self::MAX_FX_SNAPSHOT_BYTES);
            $fx_json = $fx_raw !== null ? json_decode($fx_raw, true) : null;
            if (is_array($fx_json) && ($fx_json['base'] ?? '') === 'USD' && is_array($fx_json['rates'] ?? null)) {
                $fx_ts = strtotime((string)($fx_json['fetched_at'] ?? ''));
                if ($fx_ts) {
                    $fx_age = time() - $fx_ts;
                    $fx_source = (string)($fx_json['source'] ?? '');
                    $fx_valid = ($fx_age >= -300 && $fx_age <= 36 * 3600);
                }
            }
        }
        $counts['fx_snapshot_age_hours'] = $fx_age !== null ? round($fx_age / 3600, 1) : null;
        $counts['fx_snapshot_stale_alerts'] = 0;
        if (!$fx_valid) {
            $counts['fx_snapshot_stale_alerts']++;
            $issues[] = self::issue('site', 0, 'pres_fx_rates_stale', 'high',
                'FX rates snapshot (public-rates.json) is missing, invalid, or older than 36 hours (48h TTL).',
                ['age_hours' => $counts['fx_snapshot_age_hours'], 'source' => $fx_source, 'dir_writable' => $fx_writable, 'remediation_job' => 'fx_rates_refresh_audit']);
        }
        if ($fx_dir !== '' && is_dir($fx_dir) && !$fx_writable) {
            $counts['fx_snapshot_stale_alerts']++;
            $issues[] = self::issue('site', 0, 'pres_fx_dir_not_writable', 'high',
                'FX rates directory (currency-data) is not writable by PHP-FPM; automatic refresh cannot persist updates.',
                ['remediation_job' => 'fx_rates_refresh_audit']);
        }
        self::scan_theme_tree_and_taxonomy_drift($counts, $issues);
        self::scan_card_and_template_surface_gaps($counts, $issues);
        self::$complete=count($issues)<=self::MAX_ISSUES;
        return ['contract'=>self::CONTRACT,'complete'=>self::$complete,
                'issues'=>self::$complete?$issues:[], 'counts'=>$counts,
                'translation_readiness'=>self::translation_readiness(),
                'optimization'=>[
                    'jet_engine_optimized_dom'=>!empty(((array)get_option('jet-engine-performance-tweaks',[]))['optimized_dom']),
                    'elementor_optimized_markup'=>get_option('elementor_experiment-e_optimized_markup')==='active',
                ], 'scan_at'=>gmdate('c'), 'scan_mode'=>'readonly_source'];
    }

    /**
     * Read-only scan across the Theme Builder tree (elementor_library, jet-engine)
     * and published static pages for:
     *  1) jet-listing-grid widgets referencing missing or empty non-contextual
     *     JetEngine queries (skipping dynamic current-object/repeater queries).
     *  2) Multilingual (WPML) parity across active languages for scanned pages,
     *     templates, and non-contextual queries.
     *  3) Parent-only taxonomy assignment drift per language across hierarchical
     *     taxonomies where published posts sit only on a parent term while child tiers exist.
     */
    private static function scan_theme_tree_and_taxonomy_drift(array &$counts, array &$issues): void {
        global $wpdb, $sitepress;
        $counts['theme_tree_pages_scanned'] = 0;
        $counts['theme_tree_templates_scanned'] = 0;
        $counts['listing_grid_widgets'] = 0;
        $counts['broken_listing_queries'] = 0;
        $counts['contextual_queries_skipped'] = 0;
        $counts['contextual_queries_probed'] = 0;
        $counts['contextual_queries_probe_empty'] = 0;
        $counts['empty_listing_queries'] = 0;
        $counts['parent_only_term_drift_alerts'] = 0;
        $counts['multilingual_parity_alerts'] = 0;
        $counts['active_languages'] = [];

        $wpml_ready = is_object($sitepress)
            && is_callable([$sitepress, 'get_active_languages'])
            && is_callable([$sitepress, 'get_default_language'])
            && is_callable([$sitepress, 'get_current_language'])
            && is_callable([$sitepress, 'switch_lang']);
        $active_langs = [];
        $default_lang = '';
        $orig_lang = '';
        if ($wpml_ready) {
            $raw_langs = $sitepress->get_active_languages();
            if (is_array($raw_langs) && !empty($raw_langs)) {
                $active_langs = array_keys($raw_langs);
                sort($active_langs, SORT_STRING);
                $default_lang = (string)$sitepress->get_default_language();
                $orig_lang = (string)$sitepress->get_current_language();
                $counts['active_languages'] = $active_langs;
            } else {
                $wpml_ready = false;
            }
        }

        $sql = $wpdb->prepare(
            "SELECT p.ID, p.post_type, p.post_title, pm.meta_value AS elementor_data
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE pm.meta_key = '_elementor_data'
               AND p.post_status = 'publish'
               AND p.post_type IN ('elementor_library', 'jet-engine', 'page')
               AND (pm.meta_value LIKE %s OR pm.meta_value LIKE %s)
             ORDER BY p.ID LIMIT %d",
            '%"jet-listing-grid"%',
            '%"widgetType":"template"%',
            self::MAX_TEMPLATES
        );
        $docs = $wpdb->get_results($sql, ARRAY_A);
        $query_dependents = [];
        $missing_trans_alerts = 0;
        if (is_array($docs) && !$wpdb->last_error) {
            foreach ($docs as $doc) {
                $doc_id = (int)$doc['ID'];
                $doc_type = (string)$doc['post_type'];
                if ($doc_type === 'page') {
                    $counts['theme_tree_pages_scanned']++;
                } else {
                    $counts['theme_tree_templates_scanned']++;
                }

                // Multilingual parity check for default-language documents with listing widgets.
                if ($wpml_ready && count($active_langs) > 1 && $default_lang !== '' && $missing_trans_alerts < 25 && count($issues) < self::MAX_ISSUES - 30) {
                    $doc_lang = (string)apply_filters('wpml_element_language_code', null, [
                        'element_id'   => $doc_id,
                        'element_type' => $doc_type,
                    ]);
                    if ($doc_lang === $default_lang && $doc_type === 'page') {
                        $missing_langs = [];
                        foreach ($active_langs as $lang) {
                            if ($lang === $default_lang) continue;
                            $tr_id = (int)apply_filters('wpml_object_id', $doc_id, $doc_type, false, $lang);
                            if ($tr_id < 1 || get_post_status($tr_id) !== 'publish') {
                                $missing_langs[] = $lang;
                            }
                        }
                        if (!empty($missing_langs)) {
                            $missing_trans_alerts++;
                            $counts['multilingual_parity_alerts']++;
                            $code = 'pres_wpml_missing_page_trans_' . $doc_id;
                            $issues[] = self::issue($doc_type, $doc_id, $code, 'medium',
                                sprintf('Published %s "%s" (#%d) is missing published translation(s) in: %s.',
                                    $doc_type, (string)$doc['post_title'], $doc_id, implode(', ', $missing_langs)),
                                [
                                    'doc_id' => $doc_id,
                                    'doc_type' => $doc_type,
                                    'default_language' => $default_lang,
                                    'missing_languages' => $missing_langs,
                                    'remediation_job' => 'multilingual_presentation_parity_audit',
                                ]);
                        }
                    }
                }

                $nodes = json_decode((string)$doc['elementor_data'], true);
                if (!is_array($nodes)) continue;
                $stack = $nodes;
                while ($stack) {
                    $node = array_pop($stack);
                    if (!is_array($node)) continue;
                    $wtype = (string)($node['widgetType'] ?? '');
                    if ($wtype === 'jet-listing-grid') {
                        $counts['listing_grid_widgets']++;
                        $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
                        $qid = trim((string)($settings['custom_query_id'] ?? ''));
                        if ($qid !== '') {
                            if (!isset($query_dependents[$qid])) {
                                $query_dependents[$qid] = [
                                    'doc_ids' => [],
                                    'has_page_or_home' => false,
                                    'listing_ids' => [],
                                ];
                            }
                            $query_dependents[$qid]['doc_ids'][$doc_id] = $doc_type;
                            if ($doc_type === 'page') {
                                $query_dependents[$qid]['has_page_or_home'] = true;
                            }
                            $lid = (int)($settings['lisitng_id'] ?? 0);
                            if ($lid > 0) {
                                $query_dependents[$qid]['listing_ids'][$lid] = true;
                            }
                        }
                    }
                    if (!empty($node['elements']) && is_array($node['elements'])) {
                        foreach ($node['elements'] as $child) {
                            $stack[] = $child;
                        }
                    }
                }
            }
        }

        $is_contextual_query = static function ($qobj, string $qslug, string $qtype): bool {
            if ($qtype === 'repeater') return true;
            $slug_l = strtolower($qslug);
            foreach (['single_', 'current_', 'related_', '-related-', '_related_', 'itenary', 'itinerary', 'upsell', 'exept_current', 'except_current', 'archive_related', '_context'] as $pat) {
                if (strpos($slug_l, $pat) !== false) return true;
            }
            $raw = wp_json_encode($qobj->query ?? []);
            if (is_string($raw) && preg_match('/%(current_|object_|queried_|term_|post_)/i', $raw)) {
                return true;
            }
            return false;
        };

        $qb_cls = 'Jet_Engine\\Query_Builder\\Manager';
        $qb_ready = class_exists($qb_cls, false);
        $empty_alerts_emitted = 0;
        $lang_empty_alerts = 0;
        $ctx_probe_alerts = 0;
        if ($qb_ready && !empty($query_dependents)) {
            $qb = $qb_cls::instance();
            foreach ($query_dependents as $qid => $meta) {
                $qobj = is_numeric($qid) ? $qb->get_query_by_id((int)$qid) : $qb->get_query_by_id($qid);
                $doc_ids = array_keys($meta['doc_ids']);
                $listing_ids = array_keys($meta['listing_ids']);
                if (!$qobj) {
                    $counts['broken_listing_queries']++;
                    if (count($issues) < self::MAX_ISSUES - 20) {
                        $code = 'pres_broken_listing_query_' . substr(hash('sha256', (string)$qid), 0, 12);
                        $issues[] = self::issue('site', (int)($doc_ids[0] ?? 0), $code, 'high',
                            'Theme/Page listing grid references missing JetEngine query ID ' . $qid . '.',
                            [
                                'query_id' => (string)$qid,
                                'dependent_doc_ids' => array_slice($doc_ids, 0, 15),
                                'listing_ids' => array_slice($listing_ids, 0, 10),
                                'remediation_job' => 'theme_tree_query_dependency_audit',
                            ]);
                    }
                    continue;
                }
                $qslug = (string)($qobj->query_id ?? $qid);
                $qtype = (string)($qobj->query_type ?? '');
                if ($is_contextual_query($qobj, $qslug, $qtype)) {
                    $sample_ctx = self::resolve_sample_context_object($qslug, $qtype);
                    if ($sample_ctx === null) {
                        $counts['contextual_queries_skipped']++;
                        continue;
                    }
                    $counts['contextual_queries_probed']++;
                    $probe_count = self::probe_query_with_context($qobj, $sample_ctx['object'], $sample_ctx['id']);
                    if ($probe_count === 0) {
                        $counts['contextual_queries_probe_empty']++;
                        if ($ctx_probe_alerts < 15 && count($issues) < self::MAX_ISSUES - 25) {
                            $ctx_probe_alerts++;
                            $code = 'pres_contextual_probe_empty_' . substr(hash('sha256', $qslug), 0, 12);
                            $issues[] = self::issue('site', (int)($doc_ids[0] ?? 0), $code, 'low',
                                sprintf(
                                    'Contextual %s query "%s" returned 0 items even with live sample %s #%d (verify via browser evidence).',
                                    $qtype, $qslug, $sample_ctx['kind'], $sample_ctx['id']
                                ),
                                [
                                    'query_id' => (string)$qid,
                                    'query_slug' => $qslug,
                                    'query_type' => $qtype,
                                    'sample_kind' => $sample_ctx['kind'],
                                    'sample_object_id' => $sample_ctx['id'],
                                    'dependent_doc_ids' => array_slice($doc_ids, 0, 15),
                                    'remediation_job' => 'contextual_sample_probe_review',
                                ]);
                        }
                    }
                    continue;
                }
                if ($qtype === 'terms' || $meta['has_page_or_home']) {
                    $default_count = null;
                    try {
                        if ($wpml_ready) $sitepress->switch_lang($default_lang);
                        $qobj->setup_query();
                        $items = $qobj->get_items();
                        $default_count = is_array($items) ? count($items) : 0;
                    } catch (Throwable $e) {
                        $default_count = null;
                    } finally {
                        if ($wpml_ready && $orig_lang !== '') $sitepress->switch_lang($orig_lang);
                    }
                    if ($default_count === 0) {
                        $counts['empty_listing_queries']++;
                        if ($empty_alerts_emitted < 25 && count($issues) < self::MAX_ISSUES - 20) {
                            $empty_alerts_emitted++;
                            $sev = $qtype === 'terms' ? 'high' : 'medium';
                            $code = 'pres_empty_listing_query_' . substr(hash('sha256', $qslug), 0, 12);
                            $issues[] = self::issue('site', (int)($doc_ids[0] ?? 0), $code, $sev,
                                'Non-contextual JetEngine ' . $qtype . ' query "' . $qslug . '" returns 0 items for published Theme/Page section(s).',
                                [
                                    'query_id' => (string)$qid,
                                    'query_slug' => $qslug,
                                    'query_type' => $qtype,
                                    'language_code' => $wpml_ready ? $default_lang : 'default',
                                    'dependent_doc_ids' => array_slice($doc_ids, 0, 15),
                                    'listing_ids' => array_slice($listing_ids, 0, 10),
                                    'remediation_job' => 'theme_tree_query_dependency_audit',
                                ]);
                        }
                    } elseif ($default_count !== null && $default_count > 0 && $wpml_ready && count($active_langs) > 1 && $lang_empty_alerts < 20) {
                        $empty_langs = [];
                        try {
                            foreach ($active_langs as $lang) {
                                if ($lang === $default_lang) continue;
                                $sitepress->switch_lang($lang);
                                $qobj->setup_query();
                                $t_items = $qobj->get_items();
                                if (!is_array($t_items) || count($t_items) === 0) {
                                    $empty_langs[] = $lang;
                                }
                            }
                        } catch (Throwable $e) {
                            // Ignore transient third-party query errors.
                        } finally {
                            if ($orig_lang !== '') $sitepress->switch_lang($orig_lang);
                        }
                        if (!empty($empty_langs) && count($issues) < self::MAX_ISSUES - 20) {
                            $lang_empty_alerts++;
                            $counts['multilingual_parity_alerts']++;
                            $code = 'pres_wpml_empty_query_' . substr(hash('sha256', $qslug), 0, 12);
                            $issues[] = self::issue('site', (int)($doc_ids[0] ?? 0), $code, 'high',
                                sprintf('Non-contextual %s query "%s" returns %d item(s) in "%s" but 0 in: %s.',
                                    $qtype, $qslug, $default_count, $default_lang, implode(', ', $empty_langs)),
                                [
                                    'query_id' => (string)$qid,
                                    'query_slug' => $qslug,
                                    'query_type' => $qtype,
                                    'default_language' => $default_lang,
                                    'default_count' => $default_count,
                                    'empty_languages' => $empty_langs,
                                    'dependent_doc_ids' => array_slice($doc_ids, 0, 15),
                                    'remediation_job' => 'multilingual_presentation_parity_audit',
                                ]);
                        }
                    }
                }
            }
        }

        // Hierarchical taxonomy parent-only assignment drift scan (scoped per WPML language).
        $taxonomies = ['tour-types', 'destinations', 'property-types', 'programs', 'transportation-types'];
        $scan_langs = ($wpml_ready && !empty($active_langs)) ? $active_langs : [''];
        $seen_parent_ids = [];
        try {
            foreach ($scan_langs as $lang) {
                if ($wpml_ready && $lang !== '') {
                    $sitepress->switch_lang($lang);
                }
                foreach ($taxonomies as $tax) {
                    // Hermetic CLI diagnostics may not bootstrap WordPress.
                    if (!function_exists('taxonomy_exists') || !taxonomy_exists($tax)) continue;
                    $terms = get_terms([
                        'taxonomy'     => $tax,
                        'hide_empty'   => false,
                        'hierarchical' => false,
                    ]);
                    if (!is_array($terms) || is_wp_error($terms) || empty($terms)) continue;
                    $children_by_parent = [];
                    $term_map = [];
                    foreach ($terms as $t) {
                        if (!$t instanceof WP_Term) continue;
                        $tid = (int)$t->term_id;
                        $term_map[$tid] = $t;
                        $pid = (int)$t->parent;
                        if ($pid > 0) {
                            $children_by_parent[$pid][] = $tid;
                        }
                    }
                    foreach ($children_by_parent as $parent_id => $child_ids) {
                        if (isset($seen_parent_ids[$tax . ':' . $parent_id])) continue;
                        $seen_parent_ids[$tax . ':' . $parent_id] = true;
                        if (!isset($term_map[$parent_id]) || empty($child_ids)) continue;
                        $parent_term = $term_map[$parent_id];
                        $child_ph = implode(',', array_fill(0, count($child_ids), '%d'));
                        $populated_children = (int)$wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(DISTINCT tt.term_id)
                             FROM {$wpdb->term_taxonomy} tt
                             INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
                             INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
                             WHERE tt.taxonomy = %s
                               AND tt.term_id IN ($child_ph)
                               AND p.post_status = 'publish'",
                            array_merge([$tax], $child_ids)
                        ));
                        $parent_only_sql = $wpdb->prepare(
                            "SELECT DISTINCT p.ID
                             FROM {$wpdb->posts} p
                             INNER JOIN {$wpdb->term_relationships} tr_p ON tr_p.object_id = p.ID
                             INNER JOIN {$wpdb->term_taxonomy} tt_p ON tt_p.term_taxonomy_id = tr_p.term_taxonomy_id
                             WHERE p.post_status = 'publish'
                               AND tt_p.taxonomy = %s
                               AND tt_p.term_id = %d
                               AND NOT EXISTS (
                                   SELECT 1
                                   FROM {$wpdb->term_relationships} tr_c
                                   INNER JOIN {$wpdb->term_taxonomy} tt_c ON tt_c.term_taxonomy_id = tr_c.term_taxonomy_id
                                   WHERE tr_c.object_id = p.ID
                                     AND tt_c.taxonomy = %s
                                     AND tt_c.term_id IN ($child_ph)
                               )
                             ORDER BY p.ID DESC
                             LIMIT 50",
                            array_merge([$tax, $parent_id, $tax], $child_ids)
                        );
                        $parent_only_ids = array_map('intval', (array)$wpdb->get_col($parent_only_sql));
                        if (empty($parent_only_ids)) continue;
                        $counts['parent_only_term_drift_alerts']++;
                        if (count($issues) < self::MAX_ISSUES - 10) {
                            $sev = $populated_children === 0 ? 'high' : 'medium';
                            $lang_label = $lang !== '' ? $lang : 'default';
                            $code = 'pres_parent_only_term_drift_' . substr(hash('sha256', $tax . '|' . $lang_label . '|' . $parent_id), 0, 12);
                            $issues[] = self::issue('taxonomy', $parent_id, $code, $sev,
                                sprintf(
                                    '[%s] Parent term "%s" (%s) has %d published item(s) without any child term assigned (%d/%d child terms populated).',
                                    $lang_label,
                                    (string)$parent_term->name,
                                    $tax,
                                    count($parent_only_ids),
                                    $populated_children,
                                    count($child_ids)
                                ),
                                [
                                    'language_code' => $lang_label,
                                    'taxonomy' => $tax,
                                    'parent_term_id' => $parent_id,
                                    'parent_slug' => (string)$parent_term->slug,
                                    'parent_name' => (string)$parent_term->name,
                                    'child_terms_total' => count($child_ids),
                                    'child_terms_populated' => $populated_children,
                                    'parent_only_posts_count' => count($parent_only_ids),
                                    'sample_post_ids' => array_slice($parent_only_ids, 0, 10),
                                    'remediation_job' => 'taxonomy_child_tier_assignment_audit',
                                ]);
                        }
                    }
                }
            }
        } finally {
            if ($wpml_ready && $orig_lang !== '') {
                $sitepress->switch_lang($orig_lang);
            }
        }
    }

    /** Resolve one real, published representative object for probing contextual queries. */
    private static function resolve_sample_context_object(string $qslug, string $qtype): ?array {
        static $cache = [];
        $slug_l = strtolower($qslug);
        if (strpos($slug_l, 'destination') !== false || strpos($slug_l, 'location') !== false
            || strpos($slug_l, 'city') !== false || strpos($slug_l, 'country') !== false
            || strpos($slug_l, 'governorate') !== false || strpos($slug_l, 'attraction') !== false) {
            $key = 'term:destinations';
            if (!array_key_exists($key, $cache)) {
                $terms = get_terms([
                    'taxonomy'   => 'destinations',
                    'hide_empty' => true,
                    'orderby'    => 'count',
                    'order'      => 'DESC',
                    'number'     => 1,
                ]);
                $t = (is_array($terms) && !is_wp_error($terms) && !empty($terms) && $terms[0] instanceof WP_Term) ? $terms[0] : null;
                $cache[$key] = $t ? ['kind' => 'destinations_term', 'id' => (int)$t->term_id, 'object' => $t] : null;
            }
            return $cache[$key];
        }
        $pt = 'tours-and-activities';
        if (strpos($slug_l, 'unit_') !== false || strpos($slug_l, 'single_unit') !== false) {
            $pt = 'units';
        } elseif (strpos($slug_l, 'property') !== false) {
            $pt = 'properties';
        } elseif (strpos($slug_l, 'transport') !== false) {
            $pt = 'transportations';
        }
        $key = 'post:' . $pt;
        if (!array_key_exists($key, $cache)) {
            $posts = get_posts([
                'post_type'      => $pt,
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'suppress_filters' => false,
            ]);
            $p = (is_array($posts) && !empty($posts) && $posts[0] instanceof WP_Post) ? $posts[0] : null;
            $cache[$key] = $p ? ['kind' => $pt, 'id' => (int)$p->ID, 'object' => $p] : null;
        }
        return $cache[$key];
    }

    /** Execute a contextual JetEngine query against a real sample object and restore global state. */
    private static function probe_query_with_context($qobj, $sample_obj, int $sample_id): ?int {
        global $wp_query, $post;
        $orig_queried = is_object($wp_query) ? ($wp_query->queried_object ?? null) : null;
        $orig_queried_id = is_object($wp_query) ? ($wp_query->queried_object_id ?? null) : null;
        $orig_post = $post ?? null;
        $je_data = function_exists('jet_engine') ? (jet_engine()->listings->data ?? null) : null;
        $orig_je_obj = (is_object($je_data) && is_callable([$je_data, 'get_current_object'])) ? $je_data->get_current_object() : null;
        try {
            if (is_object($wp_query)) {
                $wp_query->queried_object = $sample_obj;
                $wp_query->queried_object_id = $sample_id;
            }
            if ($sample_obj instanceof WP_Post) {
                $post = $sample_obj;
                setup_postdata($sample_obj);
            }
            if (is_object($je_data) && is_callable([$je_data, 'set_current_object'])) {
                $je_data->set_current_object($sample_obj);
            }
            $qobj->setup_query();
            $items = $qobj->get_items();
            return is_array($items) ? count($items) : 0;
        } catch (Throwable $e) {
            return null;
        } finally {
            if (is_object($wp_query)) {
                $wp_query->queried_object = $orig_queried;
                $wp_query->queried_object_id = $orig_queried_id;
            }
            $post = $orig_post;
            if ($orig_post instanceof WP_Post) {
                setup_postdata($orig_post);
            }
            if (is_object($je_data) && is_callable([$je_data, 'set_current_object'])) {
                if (is_object($orig_je_obj)) {
                    $je_data->set_current_object($orig_je_obj);
                } elseif (is_callable([$je_data, 'reset_current_object'])) {
                    $je_data->reset_current_object();
                }
            }
        }
    }


    /**
     * Generalized, site-neutral read-only scanner for UI/card/template surface gaps:
     *  1) Unregistered prefixed shortcodes inside Elementor templates.
     *  2) Custom CSS `selector.<class>` descendant-space typo candidates.
     *  3) Absolute full-area `::before`/`::after` overlays lacking `pointer-events: none`.
     *  4) JetEngine listing card headings with dynamic title but no clickable link.
     *  5) Broken/missing `migrated-mu/` paths in mad4b-platform native module loader.
     */
    private static function scan_card_and_template_surface_gaps(array &$counts, array &$issues): void {
        global $wpdb;
        $counts['unregistered_shortcodes'] = 0;
        $counts['selector_class_typo_candidates'] = 0;
        $counts['overlay_pointer_events_risk'] = 0;
        $counts['card_heading_missing_link'] = 0;
        $counts['native_loader_only_in_migrated_mu'] = 0;
        $counts['native_loader_completely_missing'] = 0;
        $counts['template_scan_total_published'] = 0;
        $counts['template_scan_truncated'] = 0;
        $counts['cta_blend_mode_contrast_risk'] = 0;
        $counts['astra_page_builder_padding_drift'] = 0;
        $counts['brand_kit_missing_radius_tokens'] = 0;
        $counts['mu_plugin_syntax_errors'] = 0;

        $total_published = (int) $wpdb->get_var(
            "SELECT COUNT(*)
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE pm.meta_key = '_elementor_data'
               AND p.post_status = 'publish'
               AND p.post_type IN ('elementor_library', 'jet-engine', 'page')"
        );
        $counts['template_scan_total_published'] = $total_published;


        // Cursor-based batched scan over all published Elementor documents (zero silent truncation)
        $rows = [];
        $cursor_id = 0;
        $batch_size = 250;
        $max_batches = 20; // safety ceiling = 5,000 published docs
        $batches_run = 0;
        while ($batches_run < $max_batches) {
            $batch = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT p.ID, p.post_title, p.post_type, pm.meta_value
                     FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
                     WHERE pm.meta_key = '_elementor_data'
                       AND p.post_status = 'publish'
                       AND p.post_type IN ('elementor_library', 'jet-engine', 'page')
                       AND p.ID > %d
                     ORDER BY p.ID ASC
                     LIMIT %d",
                    $cursor_id,
                    $batch_size
                ),
                ARRAY_A
            );
            $batches_run++;
            if (empty($batch)) {
                break;
            }
            foreach ($batch as $b_row) {
                $rows[] = $b_row;
                $cursor_id = max($cursor_id, (int) $b_row['ID']);
            }
            if (count($batch) < $batch_size) {
                break;
            }
        }
        $scanned_count = count($rows);
        if ($total_published > $scanned_count) {
            $counts['template_scan_truncated'] = $total_published - $scanned_count;
            $issues[] = self::issue(
                'site',
                0,
                'pres_template_scan_truncated',
                'medium',
                'Template surface scan truncated at ' . $scanned_count . ' of ' . $total_published . ' published Elementor documents.',
                [
                    'scanned_count' => $scanned_count,
                    'total_published' => $total_published,
                    'unscanned_count' => $total_published - $scanned_count,
                    'remediation_job' => 'template_scan_pagination_audit',
                ]
            );
        }

        $unreg = [];
        $sel_typos = [];
        $overlays = [];
        $missing_links = [];
        $builtin_prefix = '/^(?:elementor-|e-|jet-|swiper-|active$|open$|hover$|focus$|is-|has-|current|wp-|screen-reader)/i';

        $extract_shortcodes = static function ($val) use (&$extract_shortcodes, &$unreg) {
            if (is_array($val)) {
                foreach ($val as $k => $v) {
                    if ($k === '__dynamic__') {
                        continue;
                    }
                    $extract_shortcodes($v);
                }
                return;
            }
            if (!is_string($val) || strpos($val, '[') === false) {
                return;
            }
            if (!preg_match_all('/\[([a-z][a-z0-9_-]{2,60})(?:\s|\])/i', $val, $m)) {
                return;
            }
            foreach (array_unique($m[1]) as $tag) {
                if (strcasecmp($tag, 'elementor-tag') === 0) {
                    continue;
                }
                if (!preg_match('/^(?:etg|mad4b|jet|elementor|wpml|wcml)[_-]/i', $tag)) {
                    continue;
                }
                if (!shortcode_exists($tag)) {
                    $unreg[$tag] = $unreg[$tag] ?? [];
                }
            }
        };

        $has_wrapper_link = static function (array $nodes) use (&$has_wrapper_link): bool {
            foreach ($nodes as $n) {
                if (!is_array($n)) {
                    continue;
                }
                $s = is_array($n['settings'] ?? null) ? $n['settings'] : [];
                if (!empty($s['__dynamic__']['link']) || (!empty($s['link']['url']) && is_string($s['link']['url']))) {
                    if (($n['elType'] ?? '') !== 'widget') {
                        return true;
                    }
                }
                $css = is_string($s['custom_css'] ?? null) ? $s['custom_css'] : '';
                if ($css !== '' && preg_match('/::after\s*\{[^}]*position\s*:\s*absolute[^}]*inset\s*:\s*0/is', $css)) {
                    return true;
                }
                if (!empty($s['jet_engine_listing_custom_url']) || !empty($s['__dynamic__']['wrapper_link'])) {
                    return true;
                }
                if (!empty($n['elements']) && is_array($n['elements']) && $has_wrapper_link($n['elements'])) {
                    return true;
                }
            }
            return false;
        };

        $walk = static function (
            array $nodes,
            int $post_id,
            string $post_type,
            string $post_title,
            bool $is_listing,
            bool $listing_has_wrapper_link
        ) use (
            &$walk, &$sel_typos, &$overlays, &$missing_links, &$unreg, $extract_shortcodes, $builtin_prefix
        ) {
            foreach ($nodes as $n) {
                if (!is_array($n)) {
                    continue;
                }
                $el_id = (string)($n['id'] ?? '');
                $el_type = (string)($n['elType'] ?? '');
                $widget_type = (string)($n['widgetType'] ?? '');
                $s = is_array($n['settings'] ?? null) ? $n['settings'] : [];

                // 1) Unregistered prefixed shortcodes (excluding __dynamic__ tags)
                $extract_shortcodes($s);
                foreach (array_keys($unreg) as $t) {
                    if (!isset($unreg[$t][$post_id])) {
                        $tag_present = false;
                        foreach ($s as $sk => $sv) {
                            if ($sk === '__dynamic__') continue;
                            $raw_s = is_string($sv) ? $sv : wp_json_encode($sv);
                            if (is_string($raw_s) && stripos($raw_s, '[' . $t) !== false) {
                                $tag_present = true;
                                break;
                            }
                        }
                        if ($tag_present) {
                            $unreg[$t][$post_id] = $post_title;
                        }
                    }
                }

                // 2) Elementor custom_css selector.<class> typo & 3) overlay pointer-events risk
                $css = is_string($s['custom_css'] ?? null) ? $s['custom_css'] : '';
                if ($css !== '') {
                    $own_classes = [];
                    foreach (['_css_classes', 'css_classes'] as $ck) {
                        if (!empty($s[$ck]) && is_string($s[$ck])) {
                            foreach (preg_split('/\s+/', trim($s[$ck])) as $cls) {
                                if ($cls !== '') $own_classes[$cls] = true;
                            }
                        }
                    }
                    if (preg_match_all('/\bselector\.([a-zA-Z_-][a-zA-Z0-9_-]*)/', $css, $sm)) {
                        foreach (array_unique($sm[1]) as $ref_cls) {
                            if (isset($own_classes[$ref_cls]) || preg_match($builtin_prefix, $ref_cls)) {
                                continue;
                            }
                            $k = $post_id . '|' . $el_id . '|' . $ref_cls;
                            if (!isset($sel_typos[$k])) {
                                $sel_typos[$k] = [
                                    'post_id' => $post_id,
                                    'post_type' => $post_type,
                                    'post_title' => $post_title,
                                    'element_id' => $el_id,
                                    'selector_class' => $ref_cls,
                                ];
                            }
                        }
                    }
                    if (preg_match_all('/[^{}]*::(?:before|after)[^{]*\{([^}]+)\}/is', $css, $om)) {
                        foreach ($om[1] as $body) {
                            $is_abs = (bool)preg_match('/position\s*:\s*absolute/i', $body);
                            $is_full = (bool)preg_match('/inset\s*:\s*0\b/i', $body)
                                || (preg_match('/width\s*:\s*100%/i', $body) && preg_match('/height\s*:\s*100%/i', $body))
                                || (preg_match('/top\s*:\s*0\b/i', $body) && preg_match('/bottom\s*:\s*0\b/i', $body) && preg_match('/left\s*:\s*0\b/i', $body) && preg_match('/right\s*:\s*0\b/i', $body));
                            $has_pe_none = (bool)preg_match('/pointer-events\s*:\s*none/i', $body);
                            if ($is_abs && $is_full && !$has_pe_none) {
                                $k = $post_id . '|' . $el_id;
                                if (!isset($overlays[$k])) {
                                    $overlays[$k] = [
                                        'post_id' => $post_id,
                                        'post_type' => $post_type,
                                        'post_title' => $post_title,
                                        'element_id' => $el_id,
                                    ];
                                }
                            }
                        }
                    }
                }

                // 4) Listing card heading with dynamic title but no link (and no wrapper link)
                if ($is_listing && !$listing_has_wrapper_link && $el_type === 'widget' && $widget_type === 'heading') {
                    $dyn = is_array($s['__dynamic__'] ?? null) ? $s['__dynamic__'] : [];
                    $dyn_title = is_string($dyn['title'] ?? null) ? $dyn['title'] : '';
                    $is_entity_title = $dyn_title !== '' && (
                        (bool)preg_match('/name="post-title"/i', $dyn_title)
                        || ((bool)preg_match('/name="jet-term-field"/i', $dyn_title)
                            && strpos($dyn_title, 'term_field%22%3A%22name') !== false
                            && strpos($dyn_title, 'schudle-days-of-weak') === false)
                    );
                    $has_link = !empty($dyn['link']) || (!empty($s['link']['url']) && is_string($s['link']['url']));
                    if ($is_entity_title && !$has_link) {
                        $k = $post_id . '|' . $el_id;
                        $missing_links[$k] = [
                            'post_id' => $post_id,
                            'post_type' => $post_type,
                            'post_title' => $post_title,
                            'element_id' => $el_id,
                        ];
                    }
                }

                if (!empty($n['elements']) && is_array($n['elements'])) {
                    $walk($n['elements'], $post_id, $post_type, $post_title, $is_listing, $listing_has_wrapper_link);
                }
            }
        };

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $pid = (int)$row['ID'];
                $ptype = (string)$row['post_type'];
                $ptitle = (string)$row['post_title'];
                $raw = (string)$row['meta_value'];
                if ($raw === '') {
                    continue;
                }
                $nodes = json_decode($raw, true);
                if (!is_array($nodes)) {
                    continue;
                }
                $is_listing = ($ptype === 'jet-engine');
                $wrapper_link = $is_listing ? $has_wrapper_link($nodes) : false;
                $walk($nodes, $pid, $ptype, $ptitle, $is_listing, $wrapper_link);
            }
        }

        // Emit bounded issues for unregistered shortcodes
        $counts['unregistered_shortcodes'] = count($unreg);
        $emitted = 0;
        foreach ($unreg as $tag => $docs) {
            if (++$emitted > 20) break;
            $doc_ids = array_keys($docs);
            $doc_labels = [];
            foreach (array_slice($docs, 0, 8, true) as $did => $dt) {
                $doc_labels[] = $did . ' (' . $dt . ')';
            }
            $issues[] = self::issue(
                'site',
                (int)($doc_ids[0] ?? 0),
                'pres_unregistered_shortcode_' . substr(hash('sha256', $tag), 0, 12),
                'high',
                'Unregistered shortcode [' . $tag . '] referenced in ' . count($docs) . ' published Elementor document(s).',
                ['shortcode' => $tag, 'documents' => $doc_labels, 'remediation_job' => 'shortcode_surface_gap_audit']
            );
        }

        // Emit bounded issues for selector.<class> typos
        $counts['selector_class_typo_candidates'] = count($sel_typos);
        foreach (array_slice($sel_typos, 0, 20) as $row) {
            $issues[] = self::issue(
                $row['post_type'],
                $row['post_id'],
                'pres_selector_typo_' . substr(hash('sha256', $row['post_id'] . '|' . $row['element_id'] . '|' . $row['selector_class']), 0, 12),
                'medium',
                'Elementor custom_css uses selector.' . $row['selector_class'] . ' without that class on element ' . $row['element_id'] . ' in "' . $row['post_title'] . '" (possible missing space).',
                $row + ['remediation_job' => 'card_css_selector_audit']
            );
        }

        // Emit bounded issues for overlay pointer-events click-blocking risk
        $counts['overlay_pointer_events_risk'] = count($overlays);
        foreach (array_slice($overlays, 0, 15) as $row) {
            $issues[] = self::issue(
                $row['post_type'],
                $row['post_id'],
                'pres_overlay_block_' . substr(hash('sha256', $row['post_id'] . '|' . $row['element_id']), 0, 12),
                'medium',
                'Full-area ::before/::after overlay in element ' . $row['element_id'] . ' ("' . $row['post_title'] . '") lacks pointer-events: none.',
                $row + ['remediation_job' => 'card_overlay_click_audit']
            );
        }

        // Emit bounded issues for listing card headings missing links
        $counts['card_heading_missing_link'] = count($missing_links);
        foreach (array_slice($missing_links, 0, 20) as $row) {
            $issues[] = self::issue(
                $row['post_type'],
                $row['post_id'],
                'pres_card_heading_no_link_' . substr(hash('sha256', $row['post_id'] . '|' . $row['element_id']), 0, 12),
                'medium',
                'Listing card heading ' . $row['element_id'] . ' in "' . $row['post_title'] . '" has dynamic title without link or wrapper link.',
                $row + ['remediation_job' => 'card_link_integrity_audit']
            );
        }

        // 5) Native migrated-mu loader drift check (read-only)
        $platform_base = WP_CONTENT_DIR . '/plugins/mad4b-platform';
        $loader_path = $platform_base . '/includes/class-mad4b-native-migrated-mu-loader.php';
        if (is_readable($loader_path)) {
            $loader_src = self::read_bounded_source($loader_path, 262144);
            if ($loader_src !== null && preg_match_all("/'(modules\/[^']+\.php)'/", $loader_src, $lm)) {
                $only_mig = [];
                $gone = [];
                foreach (array_unique($lm[1]) as $rel) {
                    $p = $platform_base . '/' . $rel;
                    $alt = $platform_base . '/' . dirname($rel) . '/migrated-mu/' . basename($rel);
                    if (is_file($p)) {
                        continue;
                    }
                    if (is_file($alt)) {
                        $only_mig[] = $rel;
                    } else {
                        $gone[] = $rel;
                    }
                }
                $counts['native_loader_only_in_migrated_mu'] = count($only_mig);
                $counts['native_loader_completely_missing'] = count($gone);
                if ($only_mig || $gone) {
                    $issues[] = self::issue(
                        'site',
                        0,
                        'pres_native_loader_drift',
                        'medium',
                        'mad4b-platform native module loader has ' . count($only_mig) . ' path(s) only under migrated-mu/ and ' . count($gone) . ' missing file(s).',
                        [
                            'only_in_migrated_mu_count' => count($only_mig),
                            'completely_missing_count' => count($gone),
                            'sample_only_in_migrated_mu' => array_slice($only_mig, 0, 8),
                            'sample_missing' => array_slice($gone, 0, 8),
                            'remediation_job' => 'native_loader_path_audit',
                        ]
                    );
                }
            }
        }

        // 6) Compiled Elementor CSS mix-blend-mode / CTA contrast risk scan (bounded, read-only)
        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $el_css_dir = (!empty($uploads['basedir']) ? rtrim((string) $uploads['basedir'], '/') : WP_CONTENT_DIR . '/uploads') . '/elementor/css';
        if (is_dir($el_css_dir)) {
            $css_files = glob($el_css_dir . '/post-*.css');
            $blend_hits = [];
            if (is_array($css_files)) {
                foreach (array_slice($css_files, 0, 400) as $cf) {
                    $css = self::read_bounded_source($cf, 262144);
                    if ($css === null || stripos($css, 'mix-blend-mode') === false) {
                        continue;
                    }
                    if (preg_match('/elementor-(?:cta__bg-overlay|widget-call-to-action)[^{}]*\{[^}]*mix-blend-mode\s*:\s*(?!normal\b)([a-z-]+)/i', $css, $bm)) {
                        $pid = 0;
                        if (preg_match('/post-(\d+)\.css$/', $cf, $pm)) {
                            $pid = (int) $pm[1];
                        }
                        $blend_hits[] = [
                            'post_id' => $pid,
                            'file' => basename($cf),
                            'blend_mode' => strtolower($bm[1]),
                        ];
                    }
                }
            }
            $counts['cta_blend_mode_contrast_risk'] = count($blend_hits);
            if ($blend_hits) {
                $first = $blend_hits[0];
                $issues[] = self::issue(
                    'elementor_library',
                    (int) $first['post_id'],
                    'pres_cta_blend_mode_contrast_risk',
                    'high',
                    count($blend_hits) . ' compiled Elementor CSS file(s) apply non-normal mix-blend-mode on CTA overlays (contrast risk).',
                    [
                        'affected_count' => count($blend_hits),
                        'samples' => array_slice($blend_hits, 0, 20),
                        'remediation_job' => 'cta_scrim_contrast_audit',
                    ]
                );
            }
        }

        // 7) Astra page-builder-template padding override presence check (read-only)
        $theme_slug = function_exists('get_template') ? (string) get_template() : '';
        if (strcasecmp($theme_slug, 'astra') === 0) {
            $override_found = false;
            $override_paths = array_merge(
                glob(WP_CONTENT_DIR . '/plugins/mad4b-*/assets/*brand*.css') ?: [],
                glob(WP_CONTENT_DIR . '/plugins/mad4b-*/modules/*/assets/*brand*.css') ?: [],
                glob(WP_CONTENT_DIR . '/plugins/mad4b-*/legacy-mu-tree/assets/*brand*.css') ?: []
            );
            if (is_array($override_paths)) {
                foreach ($override_paths as $op) {
                    $osrc = self::read_bounded_source($op, 262144);
                    if ($osrc !== null && strpos($osrc, 'ast-page-builder-template') !== false) {
                        $override_found = true;
                        break;
                    }
                }
            }
            if (!$override_found) {
                $counts['astra_page_builder_padding_drift'] = 1;
                $issues[] = self::issue(
                    'site',
                    0,
                    'pres_astra_page_builder_padding_drift',
                    'medium',
                    'Astra theme is active without an explicit ast-page-builder-template mobile padding override in brand CSS.',
                    [
                        'theme' => $theme_slug,
                        'remediation_job' => 'astra_padding_override_audit',
                    ]
                );
            }
        }

        // 8) Active Elementor Brand Kit radius token completeness check (read-only)
        $active_kit_id = (int) get_option('elementor_active_kit', 0);
        if ($active_kit_id > 0) {
            $kit_settings = get_post_meta($active_kit_id, '_elementor_page_settings', true);
            $kit_settings = is_array($kit_settings) ? $kit_settings : [];
            $has_radius = false;
            foreach ($kit_settings as $k => $v) {
                if (stripos((string) $k, 'radius') !== false && !empty($v)) {
                    $has_radius = true;
                    break;
                }
            }
            if (!$has_radius) {
                $kit_title = function_exists('get_the_title') ? (string) get_the_title($active_kit_id) : '';
                $counts['brand_kit_missing_radius_tokens'] = 1;
                $issues[] = self::issue(
                    'elementor_library',
                    $active_kit_id,
                    'pres_brand_kit_missing_radius_tokens',
                    'medium',
                    'Active Elementor Kit ' . $active_kit_id . ($kit_title !== '' ? ' ("' . $kit_title . '")' : '') . ' defines no border-radius tokens for inherited components.',
                    [
                        'kit_id' => $active_kit_id,
                        'kit_title' => $kit_title,
                        'remediation_job' => 'brand_kit_radius_token_audit',
                    ]
                );
            }
        }

        // 9) Pure-PHP syntax check for mu-plugins/*.php using token_get_all(..., TOKEN_PARSE) (no shell exec)
        $mu_dir = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
        if (is_dir($mu_dir) && defined('TOKEN_PARSE')) {
            $mu_files = glob(rtrim($mu_dir, '/') . '/*.php');
            $syntax_errs = [];
            if (is_array($mu_files)) {
                foreach (array_slice($mu_files, 0, 120) as $mf) {
                    $msrc = self::read_bounded_source($mf, 524288);
                    if ($msrc === null) {
                        continue;
                    }
                    try {
                        token_get_all($msrc, TOKEN_PARSE);
                    } catch (Throwable $e) {
                        $syntax_errs[] = [
                            'file' => basename($mf),
                            'line' => (int) $e->getLine(),
                            'error' => substr($e->getMessage(), 0, 160),
                        ];
                    }
                }
            }
            $counts['mu_plugin_syntax_errors'] = count($syntax_errs);
            if ($syntax_errs) {
                $issues[] = self::issue(
                    'site',
                    0,
                    'pres_mu_plugin_syntax_error',
                    'critical',
                    count($syntax_errs) . ' mu-plugin file(s) failed PHP syntax validation.',
                    [
                        'errors' => array_slice($syntax_errs, 0, 10),
                        'remediation_job' => 'mu_plugin_syntax_quarantine',
                    ]
                );
            }
        }
        // Wave A / B / C dynamic integrity engine (policy manifest, generic CSS rules, CSS parity, heartbeat, Kit graph, owned plugin lint)
        $dynamic_engine_file = __DIR__ . '/class-mad4b-scp-dynamic-integrity-engine.php';
        if (!class_exists('MAD4B_SCP_Dynamic_Integrity_Engine_V1', false) && is_readable($dynamic_engine_file)) {
            require_once $dynamic_engine_file;
        }
        if (class_exists('MAD4B_SCP_Dynamic_Integrity_Engine_V1', false)) {
            MAD4B_SCP_Dynamic_Integrity_Engine_V1::run(
                $counts,
                $issues,
                static function (string $pt, int $id, string $code, string $sev, string $label, array $ev = []): array {
                    return self::issue($pt, $id, $code, $sev, $label, $ev);
                },
                static function (string $p, int $max): ?string {
                    return self::read_bounded_source($p, $max);
                }
            );
        }
    }

    public static function cli($args=[], $assoc=[]): void {
        if(isset($assoc['components'])){
            $report=self::component_inventory((int)($assoc['after']??0),(int)($assoc['limit']??100));
            WP_CLI::line(wp_json_encode($report,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            if(!$report['complete']) WP_CLI::error('Presentation component inventory incomplete',false);
            return;
        }
        $report=self::discover();
        if (isset($assoc['persist']) && $report['complete'])
            update_option('mad4b_presentation_integrity_last_audit_v1',$report,false);
        $payload=wp_json_encode($report,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        WP_CLI::line($payload);
        if (!$report['complete']) WP_CLI::error('Presentation audit incomplete',false);
    }
}
if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI',false))
    WP_CLI::add_command('mad4b presentation-audit', ['MAD4B_SCP_Presentation_Integrity_V1','cli']);
