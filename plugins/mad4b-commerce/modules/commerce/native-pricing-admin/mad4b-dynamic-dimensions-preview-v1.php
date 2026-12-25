<?php
/**
 * Plugin Name: MAD4B Dynamic Dimension Markup Preview
 * Description: Read-only, source-backed two-dimension Tour Type + Package Level pricing evaluation.
 * Version: 0.1.0
 * Scope: Pricing previews only; never mutates public prices, checkout, or WooCommerce orders.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Dynamic_Dimensions_V1', false)) {
final class MAD4B_Dynamic_Dimensions_V1 {
    const OPTION = 'mad4b_dynamic_dimension_markup_v1';
    const VERSION = 'mad4b.dynamic-dimensions.v1';

    public static function settings() {
        $v = get_option(self::OPTION, []);
        if (!is_array($v) || ($v['schema'] ?? '') !== self::VERSION
            || ($v['enabled'] ?? null) !== true
            || ($v['sequence'] ?? []) !== ['tour_type','package_level'])
            return new WP_Error('dimension_policy_not_configured');
        $rows = $v['type_rules'] ?? null;
        if (!is_array($rows) || !$rows || count($rows) > 200)
            return new WP_Error('dimension_type_rules_invalid');
        $map = [];
        foreach ($rows as $r) {
            $id = (int)($r['term_id'] ?? 0);
            $percent = $r['increase_percent'] ?? null;
            if ($id < 1 || isset($map[$id]) || !is_numeric($percent)
                || (float)$percent < 0 || (float)$percent > 300
                || empty($r['enabled']))
                return new WP_Error('dimension_type_rule_invalid');
            $map[$id] = ['term_id'=>$id,'increase_percent'=>(float)$percent,
                'priority'=>(int)($r['priority'] ?? 0),
                'label'=>(string)($r['label'] ?? '')];
        }
        return ['rules'=>$map,'policy'=>$v,'conflict_mode'=>(string)($v['conflict_mode'] ?? 'priority_then_max')];
    }

    private static function raw_terms(int $id, string $taxonomy): array {
        global $wpdb;
        return array_map('intval',(array)$wpdb->get_col($wpdb->prepare(
            "SELECT tt.term_id FROM {$wpdb->term_relationships} tr
              JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id=tt.term_taxonomy_id
              WHERE tr.object_id=%d AND tt.taxonomy=%s ORDER BY tt.term_id",
            $id,$taxonomy
        )));
    }

    /**
     * Resolve a caller's WPML term ID to the actual term assigned to this
     * translated Tour. Do not accept a related term unless it resolves to
     * exactly one stored relationship for the same package identity.
     *
     * @return int|WP_Error
     */
    public static function package_for_tour(int $tour, int $requested) {
        $assigned = array_values(array_unique(self::raw_terms($tour, 'package_levels')));
        if ($requested < 1 || !$assigned) return new WP_Error('dimension_package_not_offered');
        $source = get_term($requested, 'package_levels');
        if (!($source instanceof WP_Term)) return new WP_Error('dimension_package_not_offered');
        if (in_array($requested, $assigned, true)) return $requested;

        $languageDetails = apply_filters('wpml_post_language_details', null, $tour);
        $language = is_array($languageDetails) ?
            (string)($languageDetails['language_code'] ?? '') : '';
        if ($language === '') return new WP_Error('dimension_package_not_offered');

        $translation = apply_filters('wpml_object_id', $requested,
            'package_levels', false, $language);
        $translation = is_numeric($translation) ? (int)$translation : 0;
        // The explicit WPML mapping is merely a candidate. A real original
        // WordPress relationship is the final authority for eligibility.
        if ($translation < 1 || !in_array($translation, $assigned, true))
            return new WP_Error('dimension_package_not_offered');

        // Never let a broken or inconsistent WPML map exchange one Package
        // Level for a different package-level identity.
        $sourceCanonical = apply_filters('wpml_object_id', $requested,
            'package_levels', false, 'en');
        $targetCanonical = apply_filters('wpml_object_id', $translation,
            'package_levels', false, 'en');
        if (!is_numeric($sourceCanonical) || !is_numeric($targetCanonical)
            || (int)$sourceCanonical < 1
            || (int)$sourceCanonical !== (int)$targetCanonical)
            return new WP_Error('dimension_package_wpml_conflict');
        return $translation;
    }

    public static function preview(int $tour, int $package) {
        $requestedPackage = $package;
        $cfg = self::settings();
        if (is_wp_error($cfg)) return $cfg;
        if (!function_exists('shared_product_pricing_setting')
            || shared_product_pricing_setting('pricing_engine_enabled') !== true)
            return new WP_Error('dimension_pricing_engine_disabled');
        if (get_post_type($tour) !== 'tours-and-activities'
            || get_post_status($tour) !== 'publish')
            return new WP_Error('dimension_tour_not_published');
        $resolvedPackage = self::package_for_tour($tour, $package);
        if (is_wp_error($resolvedPackage)) return $resolvedPackage;
        $package = $resolvedPackage;
        $matching = [];
        $canon_rules = [];
        foreach ($cfg['rules'] as $rid => $rrow) {
            $canon_id = (int)apply_filters('wpml_object_id', (int)$rid, 'tour-types', false, 'en');
            if ($canon_id > 0 && !isset($canon_rules[$canon_id])) {
                $canon_rules[$canon_id] = $rrow;
            }
        }
        foreach (self::raw_terms($tour,'tour-types') as $term_id) {
            if (isset($cfg['rules'][$term_id])) {
                $matching[$term_id] = $cfg['rules'][$term_id];
            } else {
                $canon_tid = (int)apply_filters('wpml_object_id', (int)$term_id, 'tour-types', false, 'en');
                if ($canon_tid > 0 && isset($canon_rules[$canon_tid])) {
                    $resolved_row = $canon_rules[$canon_tid];
                    $resolved_row['term_id'] = (int)$term_id;
                    $resolved_row['resolved_via_wpml'] = true;
                    $matching[$term_id] = $resolved_row;
                }
            }
        }
        if (!$matching) {
            return new WP_Error('dimension_tour_type_not_priced');
        }
        $mode = (string)($cfg['conflict_mode'] ?? 'priority_then_max');
        if (function_exists('mad4b_resolve_dimension_rule_v1')) {
            $resolved_type = mad4b_resolve_dimension_rule_v1($matching, 'tour-types', $mode);
        } else {
            $ancestors = [];
            foreach (array_keys($matching) as $mtid) {
                foreach ((array)get_ancestors((int)$mtid, 'tour-types', 'taxonomy') as $anc) {
                    $ancestors[(int)$anc] = true;
                }
            }
            $deepest = array_diff_key($matching, $ancestors);
            if ($deepest) $matching = $deepest;
            $resolved_type = count($matching) === 1 ? reset($matching) : null;
        }
        if (!is_array($resolved_type)) {
            return new WP_Error('dimension_type_ambiguous');
        }
        $matching = [$resolved_type];
        $price_source = 'tour_start_price';
        $cost_breakdown = null;
        $mapped = function_exists('mad4b_tour_cost_mapped_selling_price_v1')
            ? mad4b_tour_cost_mapped_selling_price_v1($tour, $package) : null;
        if (is_array($mapped) && ($mapped['status'] ?? '') === 'available') {
            $base = round((float)$mapped['after_profit'], 2);
            $currency = (string)$mapped['cost_currency'];
            $unit = (string)$mapped['basis'];
            $price_source = 'dynamic_cost_mapping';
            $cost_breakdown = [
                'mapping_key' => $mapped['mapping_key'],
                'cost' => $mapped['cost'],
                'cost_currency' => $mapped['cost_currency'],
                'profit_policy' => $mapped['profit_policy'],
                'after_profit' => $mapped['after_profit'],
            ];
        } else {
            $price = get_post_meta($tour,'start_price',true);
            $currency = (string)get_post_meta($tour,'tour_base_currency',true);
            $unit = (string)get_post_meta($tour,'tour_price_unit',true);
            if (!is_numeric($price) || !is_finite((float)$price) || (float)$price <= 0
                || !preg_match('/^[A-Z]{3}$/D',$currency) || $unit !== 'per_person')
                return new WP_Error('dimension_base_price_unavailable');
            $base = round((float)$price,2);
        }
        $type = $matching[0];
        $classified = round($base * (1+$type['increase_percent']/100),2);
        $details = apply_filters('wpml_post_language_details',null,$tour);
        $language = is_array($details) ? (string)($details['language_code'] ?? '') : '';
        $raw_dim = get_option(self::OPTION, []);
        $pkg_rules = (is_array($raw_dim) && !empty($raw_dim['package_rules']) && is_array($raw_dim['package_rules'])) ? $raw_dim['package_rules'] : [];
        if ($pkg_rules) {
            $matched_inc = 0.0;
            $pkg_canon = (int)apply_filters('wpml_object_id', $package, 'package_levels', false, 'en');
            foreach ($pkg_rules as $pr) {
                if (!is_array($pr) || empty($pr['enabled'])) continue;
                $ptid = (int)($pr['term_id'] ?? 0);
                if ($ptid === $package || $ptid === $requestedPackage) {
                    $matched_inc = max(0.0, min(300.0, (float)($pr['increase_percent'] ?? 0)));
                    break;
                }
                if ($pkg_canon > 0) {
                    $pr_canon = (int)apply_filters('wpml_object_id', $ptid, 'package_levels', false, 'en');
                    if ($pr_canon === $pkg_canon) {
                        $matched_inc = max(0.0, min(300.0, (float)($pr['increase_percent'] ?? 0)));
                        break;
                    }
                }
            }
            $native = ['percent' => round(100.0 + $matched_inc, 4), 'adjusted_amount' => round($classified * (1 + $matched_inc / 100), 2)];
            $final = round((float)$native['adjusted_amount'], 2);
        } elseif (function_exists('shared_product_package_level_preview')) {
            $before = (string)apply_filters('wpml_current_language',null);
            try {
                if ($language && $language !== $before) do_action('wpml_switch_language',$language);
                $native = shared_product_package_level_preview($tour,null,$package,$classified);
            } finally {
                if ($language && $language !== $before && $before) do_action('wpml_switch_language',$before);
            }
            if (is_wp_error($native)) return $native;
            $final = round((float)($native['adjusted_amount'] ?? 0),2);
        } else {
            $native = ['percent' => 100.0, 'adjusted_amount' => $classified];
            $final = $classified;
        }
        if ($final <= 0) return new WP_Error('dimension_calculation_invalid');

        return [
            'contract'=>self::VERSION,'status'=>'preview_only','tour_id'=>$tour,
            'package_term_id'=>$package,'requested_package_term_id'=>$requestedPackage,
            'term_translation_resolved'=>$package !== $requestedPackage,
            'language'=>$language,
            'source'=>$price_source,'cost_source'=>$cost_breakdown,'currency'=>$currency,'price_unit'=>$unit,
            'base_price'=>$base,'classification'=>[
                'term_id'=>$type['term_id'],'label'=>$type['label'],
                'increase_percent'=>$type['increase_percent'],'price_after'=>$classified
            ],'package_level'=>[
                'term_id'=>$package,'factor_percent'=>(float)$native['percent'],
                'increase_percent'=>(float)$native['percent']-100,
            ],'final_preview_price'=>$final,
            'checkout_ready'=>false,'commercial_active'=>false,
            'published_tour_prices_changed'=>false,
        ];
    }

    public static function route() {
        $perm = static function(){
            return current_user_can('commerce_manage_pricing')
                && (current_user_can('manage_woocommerce')
                || current_user_can('mad4b_manage_company_operations'));
        };
        register_rest_route('mad4b-pricing/v1','/dimension-markup-preview',[
            'methods'=>'GET','permission_callback'=>$perm,
            'callback'=>static function($request){
                $result=self::preview(absint($request->get_param('tour_id')),absint($request->get_param('package_term_id')));
                return is_wp_error($result) ? $result : rest_ensure_response($result);
            },
            'args'=>['tour_id'=>['required'=>true,'sanitize_callback'=>'absint'],'package_term_id'=>['required'=>true,'sanitize_callback'=>'absint']]
        ]);
        register_rest_route('mad4b-pricing/v1','/dimension-tour-search',[
            'methods'=>'GET','permission_callback'=>$perm,
            'callback'=>static function($request){
                return rest_ensure_response(self::search_tours([
                    'search'=>(string)$request->get_param('search'),
                    'tour_type'=>absint($request->get_param('tour_type')),
                    'package_level'=>absint($request->get_param('package_level')),
                    'language'=>sanitize_key((string)$request->get_param('language')),
                    'page'=>max(1,absint($request->get_param('page'))),
                    'per_page'=>min(20,max(1,absint($request->get_param('per_page')?:8))),
                ]));
            },
            'args'=>[
                'search'=>['default'=>'','sanitize_callback'=>'sanitize_text_field'],
                'tour_type'=>['default'=>0,'sanitize_callback'=>'absint'],
                'package_level'=>['default'=>0,'sanitize_callback'=>'absint'],
                'language'=>['default'=>'','sanitize_callback'=>'sanitize_key'],
                'page'=>['default'=>1,'sanitize_callback'=>'absint'],
                'per_page'=>['default'=>8,'sanitize_callback'=>'absint'],
            ]
        ]);
    }

    public static function search_tours(array $args): array {
        $search = trim((string)($args['search'] ?? ''));
        $tour_type = (int)($args['tour_type'] ?? 0);
        $pkg_level = (int)($args['package_level'] ?? 0);
        $lang = strtolower(trim((string)($args['language'] ?? '')));
        $page = max(1, (int)($args['page'] ?? 1));
        $per_page = min(20, max(1, (int)($args['per_page'] ?? 8)));
        $pkg_markup = [];
        $raw_dim_s = get_option(self::OPTION, []);
        if (is_array($raw_dim_s) && !empty($raw_dim_s['package_rules']) && is_array($raw_dim_s['package_rules'])) {
            foreach ($raw_dim_s['package_rules'] as $r) {
                if (!is_array($r) || empty($r['enabled'])) continue;
                $ptid = (int)($r['term_id'] ?? 0);
                if ($ptid > 0) $pkg_markup[$ptid] = round((float)($r['increase_percent'] ?? 0), 2);
            }
        } else {
            foreach ((array)get_option('etg-dynamic-pricing-controls_shared_package_pricing_rows', []) as $r) {
                if (!is_array($r) || empty($r['enabled'])) continue;
                $ptid = (int)($r['package_term_id'] ?? 0);
                if ($ptid > 0) $pkg_markup[$ptid] = round((float)($r['percent'] ?? 100) - 100.0, 2);
            }
        }
        $q_args = ['post_type'=>'tours-and-activities','post_status'=>'publish','posts_per_page'=>$per_page,'paged'=>$page,'orderby'=>'title','order'=>'ASC','suppress_filters'=>($lang===''||$lang==='all')];
        if ($search !== '') { if (ctype_digit($search)) $q_args['post__in']=[(int)$search]; else $q_args['s']=$search; }
        $tax_query = [];
        foreach ([[$tour_type,'tour-types','tax_tour-types'],[$pkg_level,'package_levels','tax_package_levels']] as $tf) {
            if ($tf[0] <= 0) continue;
            $ids = [$tf[0]];
            $tr = apply_filters('wpml_get_element_translations', null, (int)apply_filters('wpml_element_trid', null, $tf[0], $tf[2]), $tf[2]);
            if (is_array($tr)) { foreach ($tr as $row) { if (!empty($row->element_id)) $ids[] = (int)$row->element_id; } }
            $tax_query[] = ['taxonomy'=>$tf[1],'field'=>'term_id','terms'=>array_values(array_unique($ids))];
        }
        if ($tax_query) { if (count($tax_query)>1) $tax_query['relation']='AND'; $q_args['tax_query']=$tax_query; }
        $before_lang = (string)apply_filters('wpml_current_language', null);
        $switched = false;
        try {
            if ($lang !== '' && $lang !== 'all' && $lang !== $before_lang) { do_action('wpml_switch_language', $lang); $switched = true; }
            $q = new WP_Query($q_args);
        } finally { if ($switched && $before_lang !== '') do_action('wpml_switch_language', $before_lang); }
        $items = [];
        foreach ($q->posts as $p) {
            $pid = (int)$p->ID;
            $ld = apply_filters('wpml_post_language_details', null, $pid);
            $plang = is_array($ld) ? strtoupper((string)($ld['language_code'] ?? 'en')) : 'EN';
            $sp = get_post_meta($pid, 'start_price', true);
            $tts = wp_get_post_terms($pid, 'tour-types', ['fields'=>'names']);
            $pls = [];
            foreach (self::raw_terms($pid, 'package_levels') as $ptid) {
                $pt = get_term($ptid, 'package_levels');
                $mk = $pkg_markup[$ptid] ?? null;
                if ($mk === null) { $c = (int)apply_filters('wpml_object_id', $ptid, 'package_levels', false, 'en'); if ($c > 0 && isset($pkg_markup[$c])) $mk = $pkg_markup[$c]; }
                $pls[] = ['term_id'=>$ptid,'name'=>$pt instanceof WP_Term ? $pt->name : ('#'.$ptid),'markup_percent'=>$mk];
            }
            $items[] = [
                'id'=>$pid,'title'=>html_entity_decode(get_the_title($pid), ENT_QUOTES, 'UTF-8'),
                'lang'=>$plang,'thumb'=>get_the_post_thumbnail_url($pid,'thumbnail') ?: '',
                'start_price'=>is_numeric($sp) ? round((float)$sp, 2) : null,
                'currency'=>(string)get_post_meta($pid,'tour_base_currency',true),
                'tour_types'=>is_array($tts) ? array_values($tts) : [],
                'package_levels'=>$pls,
            ];
        }
        return ['total'=>(int)$q->found_posts,'page'=>$page,'pages'=>max(1,(int)$q->max_num_pages),'per_page'=>$per_page,'items'=>$items];
    }


    /**
     * Resolve WPML sibling rows directly from icl_translations via trid
     * joined through term_taxonomy_id so term_id != term_taxonomy_id never skews results.
     *
     * @return array<string, array{term_id:int, language:string, name:string}>
     */
    public static function expand_wpml_siblings_meta(int $term_id, string $taxonomy): array {
        $out = [];
        if ($term_id <= 0 || $taxonomy === '') return $out;
        global $wpdb;
        if (!is_object($wpdb)) return $out;
        $table = $wpdb->prefix . 'icl_translations';
        static $has_table = null;
        if ($has_table === null) {
            $has_table = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        }
        if (!$has_table) return $out;
        $elem_type = 'tax_' . $taxonomy;
        $trid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT tr.trid FROM {$table} tr
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.element_id
             WHERE tt.term_id = %d AND tt.taxonomy = %s AND tr.element_type = %s
             LIMIT 1",
            $term_id,
            $taxonomy,
            $elem_type
        ));
        if ($trid <= 0) return $out;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.term_id, t.name, tr.language_code
             FROM {$table} tr
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.element_id AND tt.taxonomy = %s
             INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
             WHERE tr.trid = %d AND tr.element_type = %s
             ORDER BY tr.language_code ASC",
            $taxonomy,
            $trid,
            $elem_type
        ));
        if (!is_array($rows)) return $out;
        foreach ($rows as $row) {
            $sid = (int) ($row->term_id ?? 0);
            $lang = strtolower((string) ($row->language_code ?? ''));
            if ($sid > 0 && $lang !== '') {
                $out[$lang] = [
                    'term_id' => $sid,
                    'language' => $lang,
                    'name' => (string) ($row->name ?? ''),
                ];
            }
        }
        return $out;
    }

    public static function expand_wpml_siblings(int $term_id, string $taxonomy): array {
        $meta = self::expand_wpml_siblings_meta($term_id, $taxonomy);
        $out = [];
        foreach ($meta as $lang => $info) {
            $out[$lang] = (int) $info['term_id'];
        }
        return $out;
    }
    /**
     * Expand enabled rule rows so every existing WPML sibling term across active languages
     * inherits the canonical rule directly via icl_translations.trid unless an explicit entry exists.
     *
     * @param array $rows Rule rows for a taxonomy.
     * @param string $taxonomy Taxonomy slug (tour-types|package_levels).
     * @param bool $changed Set true when any sibling row is added.
     * @return array
     */
    public static function expand_rule_rows_wpml(array $rows, string $taxonomy, bool &$changed = false): array {
        $by_id = [];
        foreach ($rows as $r) {
            if (!is_array($r)) continue;
            $tid = (int)($r['term_id'] ?? 0);
            if ($tid > 0) $by_id[$tid] = $r;
        }
        $out = array_values($rows);
        foreach ($rows as $r) {
            if (!is_array($r) || empty($r['enabled'])) continue;
            $tid = (int)($r['term_id'] ?? 0);
            if ($tid <= 0) continue;
            $siblings = self::expand_wpml_siblings_meta($tid, $taxonomy);
            foreach ($siblings as $lang => $info) {
                $sid = (int)($info['term_id'] ?? 0);
                if ($sid <= 0 || isset($by_id[$sid])) continue;
                $clone = $r;
                $clone['term_id'] = $sid;
                $clone['language'] = (string)$lang;
                if ($info['name'] !== '') {
                    $clone['label'] = (string)$info['name'];
                }
                $clone['auto_linked_from'] = $tid;
                $clone['auto_linked_lang'] = strtoupper((string)$lang);
                $out[] = $clone;
                $by_id[$sid] = $clone;
                $changed = true;
                if (count($out) >= 200) return $out;
            }
        }
        return $out;
    }

    /**
     * Guard filter on pre_update_option_mad4b_dynamic_dimension_markup_v1.
     * Prevents unlinked WPML gaps from being written by UI, REST, Sheet sync, WP-CLI, or MCP.
     */
    public static function auto_expand_option_wpml_siblings($value, $old_value = null) {
        if (!is_array($value)) return $value;
        static $busy = false;
        if ($busy) return $value;
        $busy = true;
        try {
            $changed = false;
            if (isset($value['type_rules']) && is_array($value['type_rules'])) {
                $value['type_rules'] = self::expand_rule_rows_wpml($value['type_rules'], 'tour-types', $changed);
            }
            if (isset($value['package_rules']) && is_array($value['package_rules'])) {
                $value['package_rules'] = self::expand_rule_rows_wpml($value['package_rules'], 'package_levels', $changed);
            }
            if ($changed) {
                $value['wpml_auto_expanded_at'] = gmdate('c');
            }
        } finally {
            $busy = false;
        }
        return $value;
    }

    /**
     * Self-heal when a new WPML translation term is created/linked for tour-types or package_levels.
     */
    public static function heal_on_term_change(int $term_id, int $tt_id = 0, string $taxonomy = ''): void {
        if (!in_array($taxonomy, ['tour-types', 'package_levels'], true)) return;
        $opt = get_option(self::OPTION, []);
        if (!is_array($opt) || empty($opt['enabled'])) return;
        $changed = false;
        $key = ($taxonomy === 'tour-types') ? 'type_rules' : 'package_rules';
        if (!isset($opt[$key]) || !is_array($opt[$key])) return;
        $expanded = self::expand_rule_rows_wpml($opt[$key], $taxonomy, $changed);
        if ($changed) {
            $opt[$key] = $expanded;
            $opt['wpml_auto_expanded_at'] = gmdate('c');
            update_option(self::OPTION, $opt, false);
        }
    }

    public static function audit_wpml_dimension_parity(): array {
        $langs = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
        $active_langs = is_array($langs) ? array_map('strtolower', array_keys($langs)) : [];
        if (count($active_langs) < 2) {
            return ['active_languages' => $active_langs, 'unlinked_existing' => [], 'missing_translation' => [], 'issue_count' => 0];
        }
        $opt = get_option(self::OPTION, []);
        $unlinked = [];
        $missing = [];
        $families = [
            'tour-types' => is_array($opt['type_rules'] ?? null) ? $opt['type_rules'] : [],
            'package_levels' => is_array($opt['package_rules'] ?? null) ? $opt['package_rules'] : [],
        ];
        foreach ($families as $tax => $rows) {
            $present_ids = [];
            $groups = [];
            foreach ($rows as $r) {
                if (!is_array($r) || empty($r['enabled'])) continue;
                $tid = (int)($r['term_id'] ?? 0);
                if ($tid <= 0) continue;
                $present_ids[$tid] = true;
                $canon = (int)apply_filters('wpml_object_id', $tid, $tax, false, 'en');
                $gk = $canon > 0 ? $canon : $tid;
                if (!isset($groups[$gk])) {
                    $groups[$gk] = ['term_id' => $gk, 'label' => (string)($r['label'] ?? ('#' . $gk))];
                }
            }
            foreach ($groups as $g) {
                $siblings = self::expand_wpml_siblings((int)$g['term_id'], $tax);
                foreach ($active_langs as $lang) {
                    if (isset($siblings[$lang])) {
                        $sid = (int)$siblings[$lang];
                        if (!isset($present_ids[$sid])) {
                            $unlinked[] = ['taxonomy' => $tax, 'label' => $g['label'], 'source_term_id' => (int)$g['term_id'], 'lang' => strtoupper($lang), 'term_id' => $sid];
                        }
                    } else {
                        $missing[] = ['taxonomy' => $tax, 'label' => $g['label'], 'source_term_id' => (int)$g['term_id'], 'lang' => strtoupper($lang)];
                    }
                }
            }
        }
        return [
            'active_languages' => $active_langs,
            'unlinked_existing' => $unlinked,
            'missing_translation' => $missing,
            'issue_count' => count($unlinked) + count($missing),
        ];
    }
    public static function render_unified_summary_card(string $context = 'workspace'): void {
        if (!current_user_can('commerce_manage_pricing')) return;
        $opt = get_option(self::OPTION, []);
        if (!is_array($opt)) $opt = [];
        $enabled = !empty($opt['enabled']);
        $commercial = !empty($opt['commercial_active']) && empty($opt['preview_only']);
        $type_rules = array_values(array_filter((array)($opt['type_rules'] ?? []), fn($r) => is_array($r) && !empty($r['enabled'])));
        $pkg_rules = array_values(array_filter((array)($opt['package_rules'] ?? []), fn($r) => is_array($r) && !empty($r['enabled'])));
        $type_groups = [];
        foreach ($type_rules as $r) {
            $k = (int)apply_filters('wpml_object_id', (int)($r['term_id'] ?? 0), 'tour-types', false, 'en');
            if ($k <= 0) $k = (int)($r['term_id'] ?? 0);
            $type_groups[$k] = ['label' => (string)($r['label'] ?? ('#' . $k)), 'pct' => (float)($r['increase_percent'] ?? 0)];
        }
        $pkg_groups = [];
        foreach ($pkg_rules as $r) {
            $k = (int)apply_filters('wpml_object_id', (int)($r['term_id'] ?? 0), 'package_levels', false, 'en');
            if ($k <= 0) $k = (int)($r['term_id'] ?? 0);
            $pkg_groups[$k] = ['label' => (string)($r['label'] ?? ('#' . $k)), 'pct' => (float)($r['increase_percent'] ?? 0)];
        }
        $parity = self::audit_wpml_dimension_parity();
        $mode_label = !$enabled ? 'OFF' : ($commercial ? 'ACTIVE COMMERCIAL' : 'PREVIEW ONLY');
        $mode_color = !$enabled ? '#646970' : ($commercial ? '#1e4620' : '#8a6d00');
        $mode_bg = !$enabled ? '#f0f0f1' : ($commercial ? '#edfaef' : '#fcf9e8');
        $dd_url = admin_url('admin.php?page=mad4b-dynamic-dimensions');
        $pc_url = admin_url('admin.php?page=dynamic-pricing-controls');
        $pl_url = admin_url('admin.php?page=mad4b-pricing-lab');
        $pb_url = admin_url('admin.php?page=mad4b-policy-bindings');
        echo '<section class="mad4b-unified-dim-card" style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:4px;padding:12px 16px;margin:12px 0;max-width:1080px;">';
        echo '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">';
        echo '<div><strong>Unified Active Pricing Rules</strong> <span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:600;background:' . esc_attr($mode_bg) . ';color:' . esc_attr($mode_color) . ';margin-left:6px;">' . esc_html($mode_label) . '</span>';
        echo '<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;background:' . ($parity['issue_count'] > 0 ? '#fcf9e8;color:#8a6d00' : '#edfaef;color:#1e4620') . ';margin-left:6px;">WPML Parity: ' . ($parity['issue_count'] > 0 ? (int)$parity['issue_count'] . ' gap(s)' : 'OK') . '</span></div>';
        echo '<div style="font-size:12px;display:flex;gap:10px;flex-wrap:wrap;">';
        echo '<a href="' . esc_url($dd_url) . '"><strong>Dynamic Dimensions</strong></a> · ';
        echo '<a href="' . esc_url($pc_url) . '">Pricing Controls</a> · ';
        echo '<a href="' . esc_url($pl_url) . '">Pricing Lab</a> · ';
        echo '<a href="' . esc_url($pb_url) . '">Policy Bindings</a></div></div>';
        echo '<p style="margin:6px 0 0;font-size:12px;color:#50575e;">Single source of truth (<code>mad4b_dynamic_dimension_markup_v1</code>) — ';
        echo '<strong>' . count($type_groups) . ' Tour Types</strong> (' . count($type_rules) . ' synced WPML terms) · ';
        echo '<strong>' . count($pkg_groups) . ' Package Levels</strong> (' . count($pkg_rules) . ' synced WPML terms) · ';
        echo 'Conflict mode: <code>' . esc_html((string)($opt['conflict_mode'] ?? 'priority_then_max')) . '</code>.</p>';
        if ($parity['issue_count'] > 0) {
            $msgs = [];
            foreach ($parity['unlinked_existing'] as $u) $msgs[] = esc_html($u['label'] . ' missing linked ' . $u['lang'] . ' #' . $u['term_id'] . ' (exists in WPML)');
            foreach ($parity['missing_translation'] as $m) $msgs[] = esc_html($m['label'] . ' has no ' . $m['lang'] . ' translation in WPML');
            echo '<p style="margin:6px 0 0;font-size:12px;color:#8a6d00;"><strong>WPML Alert:</strong> ' . implode(' · ', $msgs) . '</p>';
        }
        echo '</section>';
    }

    public static function menu() {
        if (!current_user_can('commerce_manage_pricing')) return;
        add_submenu_page('mad4b-pricing-workspace','Dynamic Dimensions Preview',
            'Dynamic Dimensions Preview','commerce_manage_pricing',
            'mad4b-dynamic-dimensions',[__CLASS__,'page']);
    }
    public static function page() {
        if (!current_user_can('commerce_manage_pricing')) wp_die('Pricing permission required');
        $notice = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['mad4b_dd_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_dd_nonce'])), 'mad4b_dd_save')) {
            $opt = get_option(self::OPTION, []);
            if (is_array($opt)) {
                $cm = sanitize_key(wp_unslash($_POST['dd_conflict_mode'] ?? 'priority_then_max'));
                if (in_array($cm, ['priority_then_max', 'max_margin', 'strict'], true)) {
                    $opt['conflict_mode'] = $cm;
                }
                unset($opt['stack_mode']);
                $in_pkg_pct = isset($_POST['dd_pkg_percent']) && is_array($_POST['dd_pkg_percent']) ? wp_unslash($_POST['dd_pkg_percent']) : [];
                $in_pkg_en  = isset($_POST['dd_pkg_enabled']) && is_array($_POST['dd_pkg_enabled']) ? wp_unslash($_POST['dd_pkg_enabled']) : [];
                $in_pkg_grp = isset($_POST['dd_pkg_group_ids']) && is_array($_POST['dd_pkg_group_ids']) ? wp_unslash($_POST['dd_pkg_group_ids']) : [];
                if (!empty($opt['package_rules']) && is_array($opt['package_rules']) && $in_pkg_grp) {
                    $mirror_map = [];
                    foreach ($opt['package_rules'] as $pidx => $prule) {
                        if (!is_array($prule)) continue;
                        $ptid = (string)((int)($prule['term_id'] ?? 0));
                        $pkey = isset($in_pkg_grp[$ptid]) ? (string)$in_pkg_grp[$ptid] : $ptid;
                        if (isset($in_pkg_pct[$pkey]) && is_numeric($in_pkg_pct[$pkey])) {
                            $pp = max(0.0, min(300.0, (float)$in_pkg_pct[$pkey]));
                            $opt['package_rules'][$pidx]['increase_percent'] = $pp;
                            $opt['package_rules'][$pidx]['factor_percent'] = round(100.0 + $pp, 4);
                        }
                        $opt['package_rules'][$pidx]['enabled'] = !empty($in_pkg_en[$pkey]);
                        $mirror_map[(int)$ptid] = [
                            'percent' => (float)($opt['package_rules'][$pidx]['factor_percent'] ?? 100.0),
                            'enabled' => !empty($opt['package_rules'][$pidx]['enabled']) ? '1' : '',
                        ];
                    }
                    $leg = get_option('etg-dynamic-pricing-controls_shared_package_pricing_rows', []);
                    if (is_array($leg)) {
                        foreach ($leg as $li => $lr) {
                            $ltid = (int)($lr['package_term_id'] ?? 0);
                            if (isset($mirror_map[$ltid])) {
                                $leg[$li]['percent'] = $mirror_map[$ltid]['percent'];
                                $leg[$li]['enabled'] = $mirror_map[$ltid]['enabled'];
                            }
                        }
                        update_option('etg-dynamic-pricing-controls_shared_package_pricing_rows', $leg, false);
                    }
                }
                $in_prio = isset($_POST['dd_priority']) && is_array($_POST['dd_priority']) ? wp_unslash($_POST['dd_priority']) : [];
                $in_pct  = isset($_POST['dd_percent']) && is_array($_POST['dd_percent']) ? wp_unslash($_POST['dd_percent']) : [];
                $in_en   = isset($_POST['dd_enabled']) && is_array($_POST['dd_enabled']) ? wp_unslash($_POST['dd_enabled']) : [];
                if (!empty($opt['type_rules']) && is_array($opt['type_rules'])) {
                    $in_groups = isset($_POST['dd_group_ids']) && is_array($_POST['dd_group_ids']) ? wp_unslash($_POST['dd_group_ids']) : [];
                    foreach ($opt['type_rules'] as $idx => $rule) {
                        if (!is_array($rule)) continue;
                        $tid = (string)((int)($rule['term_id'] ?? 0));
                        $key = isset($in_groups[$tid]) ? (string)$in_groups[$tid] : $tid;
                        if (isset($in_prio[$key])) $opt['type_rules'][$idx]['priority'] = (int)$in_prio[$key];
                        if (isset($in_pct[$key]) && is_numeric($in_pct[$key])) { $pct_val = max(0.0, min(300.0, (float)$in_pct[$key])); $opt['type_rules'][$idx]['increase_percent'] = $pct_val; $opt['type_rules'][$idx]['factor_percent'] = round(100.0 + $pct_val, 4); }
                        $opt['type_rules'][$idx]['enabled'] = !empty($in_en[$key]);
                    }
                }
                update_option(self::OPTION, $opt, false);
                $notice = '<div class="notice notice-success"><p>Saved Dynamic Dimensions conflict mode &amp; rule priorities.</p></div>';
            }
        }
        $cfg=self::settings();
        $raw_opt=get_option(self::OPTION,[]);
        $raw_rules=(is_array($raw_opt)&&!empty($raw_opt['type_rules'])&&is_array($raw_opt['type_rules']))?$raw_opt['type_rules']:[];
        echo '<div class="wrap"><h1>Dynamic Pricing — Tour Type + Package Level</h1>' . $notice;
        echo '<p><a href="'.esc_url(admin_url('admin.php?page=mad4b-pricing-workspace')).'">Pricing Workspace</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=tours-and-activities&page=mad4b-pricing-control')).'">Pricing Control</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-composition')).'">Cost Composition</a></p>';
        echo '<p>Unified single-mode pricing rules for Tour Type and Package Level. Rules with 0% markup add no adjustment row.</p>';
        if (is_wp_error($cfg)) {echo '<p>'.esc_html($cfg->get_error_code()).'</p></div>';return;}
        $cur_cm=(string)($cfg['conflict_mode'] ?? 'priority_then_max');
        $dim_prefs = get_option('mad4b_pricing_dimension_preferences_v1', []);
        $dim_mode = is_array($dim_prefs) ? (string)($dim_prefs['mode'] ?? 'unknown') : 'unknown';
        $dim_enabled = (is_array($dim_prefs) && isset($dim_prefs['enabled_ids']) && is_array($dim_prefs['enabled_ids'])) ? array_values(array_unique(array_map('strval', $dim_prefs['enabled_ids']))) : [];
        $dim_supported = ['taxonomy:tour-types', 'taxonomy:package_levels'];
        $dim_unwired = array_values(array_diff($dim_enabled, $dim_supported));
        echo '<div style="background:#fff;border:1px solid '.($dim_unwired ? '#dba617' : '#c3c4c7').';border-left-width:4px;border-left-color:'.($dim_unwired ? '#dba617' : '#00a32a').';padding:10px 16px;margin-bottom:14px;max-width:860px;font-size:12px;">';
        echo '<strong>Active Dimensions (from <a href="'.esc_url(admin_url('admin.php?page=dynamic-pricing-controls')).'">Pricing Controls</a>)</strong> &mdash; Mode: <code>'.esc_html($dim_mode).'</code> &middot; Enabled: '.count($dim_enabled).'<br>';
        $dim_pills = [];
        foreach ($dim_enabled as $did) {
            $wired = in_array($did, $dim_supported, true);
            $bg = $wired ? '#edfaef' : '#fcf0f1';
            $fg = $wired ? '#1e4620' : '#8a2424';
            $tag = $wired ? 'wired' : 'not yet wired';
            $dim_pills[] = '<span style="display:inline-block;background:'.$bg.';color:'.$fg.';border-radius:3px;padding:1px 7px;margin:4px 4px 0 0;"><code>'.esc_html($did).'</code> ('.$tag.')</span>';
        }
        echo implode('', $dim_pills);
        if ($dim_unwired) {
            echo '<div style="margin-top:6px;color:#8a6d00;"><strong>Note:</strong> Newly enabled dimension(s) detected in Pricing Controls that are not yet wired into this two-dimension formula (<code>tour_type</code> + <code>package_level</code>). They are surfaced here automatically, and will not affect pricing until a rule handler is added.</div>';
        }
        echo '</div>';
        $dd_parity = self::audit_wpml_dimension_parity();
        if (!empty($dd_parity['issue_count'])) {
            $pmsgs = [];
            foreach ($dd_parity['unlinked_existing'] as $u) $pmsgs[] = esc_html($u['label'] . ' has existing WPML ' . $u['lang'] . ' #' . $u['term_id'] . ' not linked to rule');
            foreach ($dd_parity['missing_translation'] as $m) $pmsgs[] = esc_html($m['label'] . ' has no ' . $m['lang'] . ' translation in WPML');
            echo '<div style="background:#fcf9e8;border:1px solid #dba617;border-left:4px solid #dba617;padding:8px 14px;margin-bottom:12px;max-width:860px;font-size:12px;"><strong>WPML Parity Alert (' . (int)$dd_parity['issue_count'] . '):</strong> ' . implode(' · ', $pmsgs) . '</div>';
        } elseif (count($dd_parity['active_languages']) >= 2) {
            echo '<div style="background:#edfaef;border:1px solid #00a32a;border-left:4px solid #00a32a;padding:6px 14px;margin-bottom:12px;max-width:860px;font-size:12px;"><strong>WPML Parity: OK</strong> — all active Tour Type and Package Level rules are linked across (' . esc_html(strtoupper(implode(', ', $dd_parity['active_languages']))) . ').</div>';
        }
        echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:18px;max-width:860px;">';
        echo '<h2 style="margin-top:0;">1. Conflict Policy &amp; Tour Type Rules</h2>';
        echo '<form method="post">';
        wp_nonce_field('mad4b_dd_save', 'mad4b_dd_nonce');
        echo '<p><label><strong>Sibling Conflict Mode:</strong> <select name="dd_conflict_mode">';
        foreach (['priority_then_max'=>'Priority, then Max Markup (default)','max_margin'=>'Highest Markup Wins (max_margin)','strict'=>'Strict (Fail closed if ambiguous)'] as $k=>$lbl) {
            echo '<option value="'.esc_attr($k).'"'.selected($cur_cm,$k,false).'>'.esc_html($lbl).'</option>';
        }
        echo '</select></label></p>';
        echo '<details style="margin:4px 0 12px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain conflict resolution with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;">';
        echo '<strong>1. Deepest child always wins first</strong> (e.g. <em>Nile Cruises</em> + child <em>Luxury Nile Cruises</em> &rarr; picks <strong>Luxury Nile Cruises</strong>).<br>';
        echo '<strong>2. If two siblings match</strong> (e.g. <em>Packages</em> [prio 500, +20%] &amp; <em>Combined Tours</em> [prio 400, +25%]):<br>';
        echo '&bull; <code>priority_then_max</code> &rarr; picks <strong>Packages (+20%)</strong> (higher priority 500 &gt; 400).<br>';
        echo '&bull; <code>max_margin</code> &rarr; picks <strong>Combined Tours (+25%)</strong> (higher markup).<br>';
        echo '&bull; <code>strict</code> &rarr; returns <code>NULL_AMBIGUOUS</code> (no automatic guess).</div></details>';
        $grouped = [];
        foreach ($raw_rules as $r) {
            if (!is_array($r)) continue;
            $tid = (int)($r['term_id'] ?? 0);
            if ($tid <= 0) continue;
            $canon = (int)apply_filters('wpml_object_id', $tid, 'tour-types', false, 'en');
            $label = trim((string)($r['label'] ?? ''));
            $gkey = $canon > 0 ? ('c_' . $canon) : ('l_' . strtolower($label !== '' ? $label : (string)$tid));
            $lang = strtoupper((string)($r['language'] ?? 'en'));
            if (!isset($grouped[$gkey])) {
                $grouped[$gkey] = ['key' => ($canon > 0 ? $canon : $tid), 'label' => $label, 'enabled' => !empty($r['enabled']), 'priority' => (int)($r['priority'] ?? 0), 'percent' => (float)($r['increase_percent'] ?? 0), 'members' => []];
            }
            $grouped[$gkey]['members'][] = ['tid' => $tid, 'lang' => $lang];
            if (!empty($r['enabled'])) $grouped[$gkey]['enabled'] = true;
        }
        echo '<table class="widefat striped" style="margin-bottom:12px;"><thead><tr><th>On</th><th>Type</th><th>Synced WPML Terms</th><th>Priority</th><th>Markup %</th></tr></thead><tbody>';
        foreach ($grouped as $g) {
            $k = (int)$g['key'];
            $badges = [];
            $hidden = '';
            foreach ($g['members'] as $m) {
                $badges[] = '<span style="display:inline-block;background:#f0f0f1;border-radius:3px;padding:1px 6px;margin-right:4px;font-size:11px;">' . esc_html($m['lang']) . ' #' . (int)$m['tid'] . '</span>';
                $hidden .= '<input type="hidden" name="dd_group_ids[' . (int)$m['tid'] . ']" value="' . $k . '" />';
            }
            echo '<tr><td>' . $hidden . '<input type="checkbox" name="dd_enabled['.$k.']" value="1"'.checked($g['enabled'],true,false).' /></td>';
            echo '<td><strong>'.esc_html($g['label']).'</strong></td><td>'.implode('', $badges).'</td>';
            echo '<td><input type="number" class="small-text" name="dd_priority['.$k.']" value="'.esc_attr((string)$g['priority']).'" /></td>';
            echo '<td><input type="number" step="0.1" min="0" max="300" class="small-text" name="dd_percent['.$k.']" value="'.esc_attr((string)$g['percent']).'" /> %</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p style="font-size:11px;color:#646970;margin:-6px 0 12px;">WPML translations are consolidated into one row per Tour Type. Saving updates all linked language Term IDs together.</p>';
        echo '<hr style="border:0;border-top:1px solid #dcdcde;margin:16px 0 12px;">';
        echo '<h2 style="margin-top:0;">2. Package Level Rules (Unified)</h2>';
        $pkg_grouped = [];
        $pkg_source = (!empty($raw_opt['package_rules']) && is_array($raw_opt['package_rules'])) ? $raw_opt['package_rules'] : [];
        if ($pkg_source) {
            foreach ($pkg_source as $r) {
                if (!is_array($r)) continue;
                $tid = (int)($r['term_id'] ?? 0);
                if ($tid <= 0) continue;
                $canon = (int)apply_filters('wpml_object_id', $tid, 'package_levels', false, 'en');
                $lang = strtoupper((string)($r['language'] ?? 'en'));
                $t = get_term($tid, 'package_levels');
                $en_term = ($canon > 0) ? get_term($canon, 'package_levels') : null;
                $canon_name = ($en_term instanceof WP_Term) ? $en_term->name : (($t instanceof WP_Term) ? $t->name : (string)($r['label'] ?? $tid));
                $gkey = $canon > 0 ? ('c_' . $canon) : ('l_' . strtolower($canon_name));
                if (!isset($pkg_grouped[$gkey])) {
                    $pkg_grouped[$gkey] = ['key' => ($canon > 0 ? $canon : $tid), 'name' => $canon_name, 'markup' => (float)($r['increase_percent'] ?? 0), 'enabled' => !empty($r['enabled']), 'members' => []];
                }
                $pkg_grouped[$gkey]['members'][] = ['tid' => $tid, 'lang' => $lang];
                if (!empty($r['enabled'])) $pkg_grouped[$gkey]['enabled'] = true;
            }
        } else {
            foreach ((array)get_option('etg-dynamic-pricing-controls_shared_package_pricing_rows',[]) as $r) {
                if (!is_array($r) || empty($r['enabled'])) continue;
                $tid = (int)($r['package_term_id'] ?? 0);
                if ($tid <= 0) continue;
                $canon = (int)apply_filters('wpml_object_id', $tid, 'package_levels', false, 'en');
                $ld = apply_filters('wpml_element_language_details', null, ['element_id' => $tid, 'element_type' => 'tax_package_levels']);
                $lang = strtoupper(is_object($ld) ? (string)($ld->language_code ?? 'en') : 'en');
                $t = get_term($tid, 'package_levels');
                $en_term = ($canon > 0) ? get_term($canon, 'package_levels') : null;
                $canon_name = ($en_term instanceof WP_Term) ? $en_term->name : (($t instanceof WP_Term) ? $t->name : (string)$tid);
                $gkey = $canon > 0 ? ('c_' . $canon) : ('l_' . strtolower($canon_name));
                if (!isset($pkg_grouped[$gkey])) {
                    $pkg_grouped[$gkey] = ['key' => ($canon > 0 ? $canon : $tid), 'name' => $canon_name, 'markup' => (float)$r['percent'] - 100.0, 'enabled' => true, 'members' => []];
                }
                $pkg_grouped[$gkey]['members'][] = ['tid' => $tid, 'lang' => $lang];
            }
        }
        echo '<table class="widefat striped" style="margin-bottom:8px;"><thead><tr><th>On</th><th>Level</th><th>Synced WPML Terms</th><th>Markup %</th></tr></thead><tbody>';
        foreach ($pkg_grouped as $pg) {
            $pk = (int)$pg['key'];
            $badges = [];
            $phidden = '';
            foreach ($pg['members'] as $m) {
                $badges[] = '<span style="display:inline-block;background:#f0f0f1;border-radius:3px;padding:1px 6px;margin-right:4px;font-size:11px;">' . esc_html($m['lang']) . ' #' . (int)$m['tid'] . '</span>';
                $phidden .= '<input type="hidden" name="dd_pkg_group_ids[' . (int)$m['tid'] . ']" value="' . $pk . '" />';
            }
            echo '<tr><td>' . $phidden . '<input type="checkbox" name="dd_pkg_enabled['.$pk.']" value="1"'.checked($pg['enabled'],true,false).' /></td>';
            echo '<td><strong>'.esc_html($pg['name']).'</strong></td><td>'.implode('', $badges).'</td>';
            echo '<td><input type="number" step="0.1" min="0" max="300" class="small-text" name="dd_pkg_percent['.$pk.']" value="'.esc_attr((string)$pg['markup']).'" /> %</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p style="font-size:11px;color:#646970;margin:0 0 12px;">Unified single source of truth: Tour Type and Package Level rules are saved together and automatically mirrored to <a href="'.esc_url(admin_url('admin.php?page=dynamic-pricing-controls')).'">Pricing Controls</a>.</p>';
        submit_button('Save Unified Dimension Rules', 'primary', 'submit', false);
        echo '</form></div>';
        $filter_langs = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
        $lang_opts = ['all' => 'All languages'];
        if (is_array($filter_langs)) { foreach ($filter_langs as $lc => $ld) { $lang_opts[strtolower((string)$lc)] = strtoupper((string)$lc) . ' — ' . (string)($ld['native_name'] ?? $lc); } }
        $tt_opts = []; foreach ($grouped as $g) { $tt_opts[] = ['id'=>(int)$g['key'],'label'=>(string)$g['label']]; }
        $pl_opts = [];
        foreach ($pkg_grouped as $pg) {
            $eid = (int)($pg['members'][0]['tid'] ?? 0);
            foreach ($pg['members'] as $m) { if ($m['lang'] === 'EN') { $eid = (int)$m['tid']; break; } }
            if ($eid > 0) $pl_opts[] = ['id'=>$eid,'label'=>(string)$pg['name'].((float)$pg['markup']>0?' (+'.(string)$pg['markup'].'%)':'')];
        }
        $s_url = esc_url_raw(rest_url('mad4b-pricing/v1/dimension-tour-search'));
        $p_url = esc_url_raw(rest_url('mad4b-pricing/v1/dimension-markup-preview'));
        $rn = wp_create_nonce('wp_rest');
        $it = absint($_GET['tour_id'] ?? 0); $ip = absint($_GET['package_term_id'] ?? 0);
        echo '<div id="mad4b-dd-preview-app" style="background:#fff;border:1px solid #c3c4c7;padding:14px 18px;margin-bottom:18px;max-width:860px;">';
        echo '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;"><h2 style="margin:0;">3. Quote preview</h2><button type="button" id="dd-clear-btn" class="button button-small">Clear</button></div>';
        echo '<div style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:8px;margin-bottom:10px;">';
        echo '<input type="search" id="dd-search-input" placeholder="Search published tours or enter ID..." style="width:100%;" />';
        echo '<select id="dd-filter-lang">'; foreach ($lang_opts as $lc=>$ll) echo '<option value="'.esc_attr($lc).'">'.esc_html($ll).'</option>'; echo '</select>';
        echo '<select id="dd-filter-tt"><option value="0">All Tour Types</option>'; foreach ($tt_opts as $o) echo '<option value="'.(int)$o['id'].'">'.esc_html($o['label']).'</option>'; echo '</select>';
        echo '<select id="dd-filter-pl"><option value="0">All Package Levels</option>'; foreach ($pl_opts as $o) echo '<option value="'.(int)$o['id'].'">'.esc_html($o['label']).'</option>'; echo '</select></div>';
        echo '<div style="display:grid;grid-template-columns:1.15fr 1fr;gap:14px;align-items:start;">';
        echo '<div style="border:1px solid #dcdcde;border-radius:4px;background:#f9f9fa;"><div style="display:flex;justify-content:space-between;align-items:center;padding:6px 10px;border-bottom:1px solid #dcdcde;font-size:12px;"><strong id="dd-results-meta">Loading...</strong><span><button type="button" class="button button-small" id="dd-prev-page" disabled>&lsaquo;</button> <span id="dd-page-info">1/1</span> <button type="button" class="button button-small" id="dd-next-page" disabled>&rsaquo;</button></span></div><div id="dd-tour-list" style="max-height:360px;overflow-y:auto;padding:6px;"></div></div>';
        echo '<div style="border:1px solid #dcdcde;border-radius:4px;padding:12px;background:#fff;"><div id="dd-selected-box" style="font-size:12px;color:#646970;">Select a tour to preview its Tour Type + Package Level calculation.</div><div id="dd-pkg-pills" style="margin:8px 0;display:flex;flex-wrap:wrap;gap:6px;"></div><div id="dd-quote-result" style="margin-top:8px;"></div>';
        echo '<details style="margin-top:10px;font-size:11px;color:#646970;"><summary style="cursor:pointer;">Manual IDs / Raw JSON</summary><div style="display:flex;gap:6px;margin-top:6px;"><input id="dd-manual-tour" type="number" min="1" placeholder="Tour ID" value="'.esc_attr($it?:'').'" style="width:90px;"><input id="dd-manual-pkg" type="number" min="1" placeholder="Pkg ID" value="'.esc_attr($ip?:'').'" style="width:90px;"><button type="button" id="dd-manual-btn" class="button button-small">Preview</button></div><pre id="dd-raw-json" style="background:#f6f7f7;padding:8px;max-height:180px;overflow:auto;margin-top:6px;display:none;"></pre></details></div></div></div>';
        echo '<script>(function(){var sU='.wp_json_encode($s_url).',pU='.wp_json_encode($p_url).',nc='.wp_json_encode($rn).',st={page:1,pages:1,sel:null,pkg:'.(int)$ip.',tm:null};'
            .'var $=function(i){return document.getElementById(i);},E=function(s){var d=document.createElement("div");d.textContent=s==null?"":String(s);return d.innerHTML;};'
            .'function q(u,p){return u+(u.indexOf("?")>-1?"&":"?")+p;}'
            .'function load(pg){st.page=pg||1;$("dd-results-meta").textContent="Searching...";var p=new URLSearchParams({search:$("dd-search-input").value.trim(),language:$("dd-filter-lang").value,tour_type:$("dd-filter-tt").value,package_level:$("dd-filter-pl").value,page:st.page,per_page:8});'
            .'fetch(q(sU,p.toString()),{headers:{"X-WP-Nonce":nc}}).then(function(r){return r.json();}).then(function(d){'
            .'st.pages=d.pages||1;$("dd-results-meta").textContent=(d.total||0)+" match"+(d.total===1?"":"es");$("dd-page-info").textContent=(d.page||1)+"/"+st.pages;$("dd-prev-page").disabled=(d.page||1)<=1;$("dd-next-page").disabled=(d.page||1)>=st.pages;'
            .'var b=$("dd-tour-list");b.innerHTML="";if(!d.items||!d.items.length){b.innerHTML="<div style=\"padding:12px;color:#646970;font-size:12px;\">No matching tours.</div>";return;}'
            .'d.items.forEach(function(it){var c=document.createElement("button");c.type="button";var a=st.sel&&st.sel.id===it.id;'
            .'c.style.cssText="display:flex;gap:8px;align-items:center;width:100%;text-align:left;background:"+(a?"#f0f6fc":"#fff")+";border:1px solid "+(a?"#2271b1":"#e2e4e7")+";border-radius:4px;padding:7px;margin-bottom:6px;cursor:pointer;";'
            .'var im=it.thumb?"<img src=\""+E(it.thumb)+"\" style=\"width:44px;height:44px;object-fit:cover;border-radius:3px;flex-shrink:0;\">":"<div style=\"width:44px;height:44px;background:#f0f0f1;border-radius:3px;flex-shrink:0;\"></div>";'
            .'var pr=it.start_price!=null?(E(it.currency)+" "+E(it.start_price)):"—",tt=(it.tour_types||[]).join(", ");'
            .'c.innerHTML=im+"<div style=\"min-width:0;flex:1;\"><div style=\"font-size:12px;font-weight:600;color:#1d2327;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;\">"+E(it.title)+"</div><div style=\"font-size:11px;color:#646970;margin-top:2px;\"><span style=\"background:#f0f0f1;padding:0 5px;border-radius:2px;margin-right:4px;\">"+E(it.lang)+" #"+it.id+"</span>"+(tt?E(tt)+" · ":"")+"<strong>"+pr+"</strong></div></div>";'
            .'c.onclick=function(){pick(it);};b.appendChild(c);});}).catch(function(){$("dd-results-meta").textContent="Search error";});}'
            .'function pick(it){st.sel=it;$("dd-manual-tour").value=it.id;$("dd-selected-box").innerHTML="<strong style=\"color:#1d2327;font-size:13px;\">"+E(it.title)+"</strong><div>"+E(it.lang)+" #"+it.id+"</div>";'
            .'var pl=$("dd-pkg-pills");pl.innerHTML="";if(!it.package_levels||!it.package_levels.length){pl.innerHTML="<span style=\"color:#8a2424;font-size:11px;\">No packages assigned.</span>";$("dd-quote-result").innerHTML="";return;}'
            .'st.pkg=it.package_levels[0].term_id;$("dd-manual-pkg").value=st.pkg;'
            .'it.package_levels.forEach(function(o){var x=document.createElement("button");x.type="button";x.className="button button-small";x.dataset.ptid=o.term_id;x.textContent=o.name+(o.markup_percent!=null&&+o.markup_percent>0?" (+"+o.markup_percent+"%)":"");x.onclick=function(){st.pkg=o.term_id;$("dd-manual-pkg").value=o.term_id;hi();calc(it.id,o.term_id);};pl.appendChild(x);});hi();calc(it.id,st.pkg);}'
            .'function hi(){$("dd-pkg-pills").querySelectorAll("button").forEach(function(x){x.classList.toggle("button-primary",+x.dataset.ptid===+st.pkg);});}'
            .'function calc(t,p){if(!t||!p)return;$("dd-quote-result").innerHTML="<span style=\"font-size:12px;color:#646970;\">Calculating...</span>";'
            .'fetch(q(pU,"tour_id="+encodeURIComponent(t)+"&package_term_id="+encodeURIComponent(p)),{headers:{"X-WP-Nonce":nc}}).then(function(r){return r.json();}).then(function(v){'
            .'var pre=$("dd-raw-json");pre.style.display="block";pre.textContent=JSON.stringify(v,null,2);'
            .'if(!v||v.code){$("dd-quote-result").innerHTML="<div style=\"background:#fcf0f1;border-left:3px solid #d63638;padding:8px;font-size:12px;\">"+E((v&&v.code)||"error")+"</div>";return;}'
            .'$("dd-quote-result").innerHTML="<table class=\"widefat striped\" style=\"font-size:12px;\"><tbody><tr><td>Base ("+E(v.source)+")</td><td style=\"text-align:right;\"><strong>"+E(v.currency)+" "+E(v.base_price)+"</strong></td></tr><tr><td>Tour Type: "+E(v.classification.label)+" (+"+E(v.classification.increase_percent)+"%)</td><td style=\"text-align:right;\">"+E(v.currency)+" "+E(v.classification.price_after)+"</td></tr>"+(v.package_level&&+v.package_level.increase_percent>0?"<tr><td>Package Level (+"+E(v.package_level.increase_percent)+"%)</td><td style=\"text-align:right;\">&times; "+E((v.package_level.factor_percent/100).toFixed(2))+"</td></tr>":"")+"<tr style=\"background:#edfaef;\"><td><strong>Final Preview</strong></td><td style=\"text-align:right;font-size:14px;color:#1e4620;\"><strong>"+E(v.currency)+" "+E(v.final_preview_price)+"</strong></td></tr></tbody></table>";'
            .'}).catch(function(){$("dd-quote-result").innerHTML="<div style=\"color:#8a2424;font-size:12px;\">Failed.</div>";});}'
            .'$("dd-search-input").addEventListener("input",function(){clearTimeout(st.tm);st.tm=setTimeout(function(){load(1);},250);});'
            .'["dd-filter-lang","dd-filter-tt","dd-filter-pl"].forEach(function(i){$(i).addEventListener("change",function(){load(1);});});'
            .'$("dd-prev-page").onclick=function(){if(st.page>1)load(st.page-1);};$("dd-next-page").onclick=function(){if(st.page<st.pages)load(st.page+1);};'
            .'$("dd-clear-btn").onclick=function(){$("dd-search-input").value="";$("dd-filter-lang").value="all";$("dd-filter-tt").value="0";$("dd-filter-pl").value="0";load(1);};'
            .'$("dd-manual-btn").onclick=function(){calc(+$("dd-manual-tour").value,+$("dd-manual-pkg").value);};'
            .'load(1);if('.(int)$it.'&&'.(int)$ip.')calc('.(int)$it.','.(int)$ip.');})();</script></div>';
    }
}
add_action('rest_api_init',['MAD4B_Dynamic_Dimensions_V1','route']);
add_action('admin_menu',['MAD4B_Dynamic_Dimensions_V1','menu'],120);
add_action('mad4b/pricing-lab/before-root', static function() { MAD4B_Dynamic_Dimensions_V1::render_unified_summary_card('pricing-lab'); });
add_action('mad4b/policy-bindings/before-root', static function() { MAD4B_Dynamic_Dimensions_V1::render_unified_summary_card('policy-bindings'); });
add_action('mad4b/pricing-workspace/before-cards', static function() { MAD4B_Dynamic_Dimensions_V1::render_unified_summary_card('overview'); });
add_filter('pre_update_option_' . MAD4B_Dynamic_Dimensions_V1::OPTION, ['MAD4B_Dynamic_Dimensions_V1', 'auto_expand_option_wpml_siblings'], 10, 2);
add_action('created_term', ['MAD4B_Dynamic_Dimensions_V1', 'heal_on_term_change'], 20, 3);
add_action('edited_term', ['MAD4B_Dynamic_Dimensions_V1', 'heal_on_term_change'], 20, 3);
}
