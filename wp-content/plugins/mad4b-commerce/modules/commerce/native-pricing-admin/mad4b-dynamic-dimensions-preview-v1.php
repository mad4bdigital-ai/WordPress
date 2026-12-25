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
        if (!is_array($rows) || !$rows || count($rows) > 40)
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
        foreach (self::raw_terms($tour,'tour-types') as $term_id) {
            if (isset($cfg['type_rules'][$term_id])) $matching[$term_id] = $cfg['type_rules'][$term_id];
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
        if (!function_exists('shared_product_package_level_preview'))
            return new WP_Error('dimension_native_package_provider_missing');

        // WPML term ownership is language-specific; preserve caller language.
        $before = (string)apply_filters('wpml_current_language',null);
        $details = apply_filters('wpml_post_language_details',null,$tour);
        $language = is_array($details) ? (string)($details['language_code'] ?? '') : '';
        try {
            if ($language && $language !== $before) do_action('wpml_switch_language',$language);
            $native = shared_product_package_level_preview($tour,null,$package,$classified);
        } finally {
            if ($language && $language !== $before && $before) do_action('wpml_switch_language',$before);
        }
        if (is_wp_error($native)) return $native;
        $final = round((float)($native['adjusted_amount'] ?? 0),2);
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
        register_rest_route('mad4b-pricing/v1','/dimension-markup-preview',[
            'methods'=>'GET',
            'permission_callback'=>static function(){
                return current_user_can('commerce_manage_pricing')
                    && (current_user_can('manage_woocommerce')
                    || current_user_can('mad4b_manage_company_operations'));
            },
            'callback'=>static function($request){
                $result=self::preview(absint($request->get_param('tour_id')),
                    absint($request->get_param('package_term_id')));
                return is_wp_error($result) ? $result : rest_ensure_response($result);
            },
            'args'=>[
                'tour_id'=>['required'=>true,'sanitize_callback'=>'absint'],
                'package_term_id'=>['required'=>true,'sanitize_callback'=>'absint']
            ]
        ]);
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
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mad4b_dd_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_dd_nonce'])), 'mad4b_dd_save')) {
            $opt = get_option(self::OPTION, []);
            if (is_array($opt)) {
                $cm = sanitize_key(wp_unslash($_POST['dd_conflict_mode'] ?? 'priority_then_max'));
                if (in_array($cm, ['priority_then_max', 'max_margin', 'strict'], true)) {
                    $opt['conflict_mode'] = $cm;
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
        echo '<p>Source-backed preview: Base Price × Tour Type markup × Package Level markup. Edit conflict policy and rule priorities below without WP-CLI.</p>';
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
        submit_button('Save Conflict Mode & Rule Priorities', 'primary', 'submit', false);
        echo '</form></div>';
        $pkg_grouped = [];
        foreach ((array)get_option('etg-dynamic-pricing-controls_shared_package_pricing_rows',[]) as $r) {
            if (!is_array($r) || empty($r['enabled'])) continue;
            $tid = (int)($r['package_term_id'] ?? 0);
            if ($tid <= 0) continue;
            $canon = (int)apply_filters('wpml_object_id', $tid, 'package_levels', false, 'en');
            $ld = apply_filters('wpml_element_language_details', null, ['element_id' => $tid, 'element_type' => 'tax_package_levels']);
            $lang = strtoupper(is_object($ld) ? (string)($ld->language_code ?? 'en') : 'en');
            $t = get_term($tid, 'package_levels');
            $name = $t instanceof WP_Term ? $t->name : (string)$tid;
            $en_term = ($canon > 0) ? get_term($canon, 'package_levels') : null;
            $canon_name = ($en_term instanceof WP_Term) ? $en_term->name : $name;
            $gkey = $canon > 0 ? ('c_' . $canon) : ('l_' . strtolower($name));
            if (!isset($pkg_grouped[$gkey])) {
                $pkg_grouped[$gkey] = ['name' => $canon_name, 'markup' => (float)$r['percent'] - 100.0, 'members' => []];
            }
            $pkg_grouped[$gkey]['members'][] = ['tid' => $tid, 'lang' => $lang];
        }
        echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:18px;max-width:860px;"><h2 style="margin-top:0;">2. Package Level rules (native JetEngine)</h2><table class="widefat striped" style="margin-bottom:8px;"><thead><tr><th>Level</th><th>Synced WPML Terms</th><th>Markup</th></tr></thead><tbody>';
        foreach ($pkg_grouped as $pg) {
            $badges = [];
            foreach ($pg['members'] as $m) {
                $badges[] = '<span style="display:inline-block;background:#f0f0f1;border-radius:3px;padding:1px 6px;margin-right:4px;font-size:11px;">' . esc_html($m['lang']) . ' #' . (int)$m['tid'] . '</span>';
            }
            echo '<tr><td><strong>'.esc_html($pg['name']).'</strong></td><td>'.implode('', $badges).'</td><td>+'.esc_html((string)$pg['markup']).'%</td></tr>';
        }
        echo '</tbody></table><p style="font-size:11px;color:#646970;margin:0;">WPML translations are consolidated into one row per Package Level (read from Pricing Controls). To edit percentages, use <a href="'.esc_url(admin_url('admin.php?page=dynamic-pricing-controls')).'">Pricing Controls</a>.</p></div><div style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:18px;max-width:860px;"><h2 style="margin-top:0;">3. Quote preview</h2><form method="get">';
        echo '<input type="hidden" name="page" value="mad4b-dynamic-dimensions"><label for="dd-tour">Tour ID </label> <input id="dd-tour" type="number" min="1" name="tour_id" required value="'.esc_attr((string)absint($_GET['tour_id']??0)).'"> ';
        echo '<label for="dd-package">Package Term ID </label> <input id="dd-package" type="number" min="1" name="package_term_id" required value="'.esc_attr((string)absint($_GET['package_term_id']??0)).'"> ';
        submit_button('Preview', 'secondary', 'submit', false);echo '</form>';
        if (!empty($_GET['tour_id'])&&!empty($_GET['package_term_id'])) {
            $v=self::preview(absint($_GET['tour_id']),absint($_GET['package_term_id']));
            echo '<pre style="background:#fff;padding:12px;max-width:780px;overflow:auto">'.esc_html(
                is_wp_error($v)?$v->get_error_code():wp_json_encode($v,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)
            ).'</pre>';
        }
        echo '</div></div>';
    }
}
add_action('rest_api_init',['MAD4B_Dynamic_Dimensions_V1','route']);
add_action('admin_menu',['MAD4B_Dynamic_Dimensions_V1','menu'],120);
}
