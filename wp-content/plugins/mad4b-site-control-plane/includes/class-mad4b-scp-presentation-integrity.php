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
    private const MAX_ISSUES = 240;
    private static $complete = false;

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
                    $lines = @file($file, FILE_IGNORE_NEW_LINES);
                    if (!is_array($lines)) continue;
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
                    $lines = @file($file, FILE_IGNORE_NEW_LINES);
                    if (!is_array($lines)) continue;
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
        $after=max(0,$after);$limit=max(1,$limit);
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
            $fx_json = json_decode((string)file_get_contents($fx_file), true);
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
        self::$complete=count($issues)<=self::MAX_ISSUES;
        return ['contract'=>self::CONTRACT,'complete'=>self::$complete,
                'issues'=>self::$complete?$issues:[], 'counts'=>$counts,
                'translation_readiness'=>self::translation_readiness(),
                'optimization'=>[
                    'jet_engine_optimized_dom'=>!empty(((array)get_option('jet-engine-performance-tweaks',[]))['optimized_dom']),
                    'elementor_optimized_markup'=>get_option('elementor_experiment-e_optimized_markup')==='active',
                ], 'scan_at'=>gmdate('c'), 'scan_mode'=>'readonly_source'];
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
