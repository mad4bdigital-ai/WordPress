<?php
defined('ABSPATH')||exit;

final class MAD4B_Pricing_Coverage_Audit_V1 {
    public const VERSION  = '1.0.0';
    public const CONTRACT = 'mad4b.pricing-coverage-audit.v1';
    public const SOURCE   = 'mad4b-pricing-coverage-audit';
    public const STORE    = 'mad4b_content_readiness_issues_v1';
    public const REST_NS  = 'mad4b-pricing/v1';

    public static function init(): void {
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
    }

    public static function register_rest_routes(): void {
        register_rest_route(self::REST_NS, '/pricing-coverage/audit', [
            'methods'             => ['GET', 'POST'],
            'permission_callback' => static fn(): bool => current_user_can('manage_options'),
            'callback'            => static function (WP_REST_Request $req) {
                $apply = $req->get_method() === 'POST' || !empty($req->get_param('sync'));
                return rest_ensure_response(self::audit($apply));
            },
        ]);
    }

    public static function audit(bool $sync_to_control_plane = false): array {
        $posts = get_posts([
            'post_type'        => 'tours-and-activities',
            'post_status'      => 'publish',
            'posts_per_page'   => -1,
            'suppress_filters' => false,
            'fields'           => 'ids',
        ]);
        $def_lang = (string)(apply_filters('wpml_default_language', null) ?: 'en');
        $seen     = [];
        $modes    = [
            'dynamic_cost_markup'     => 0,
            'legacy_start_price_only' => 0,
            'native_tour_rate'        => 0,
            'missing_price'           => 0,
        ];
        $findings = [];

        foreach ($posts as $pid) {
            $pid  = (int)$pid;
            $trid = (int)apply_filters('wpml_element_trid', null, $pid, 'post_tours-and-activities');
            if ($trid > 0) {
                if (isset($seen[$trid])) continue;
                $seen[$trid] = true;
            }
            $ts = $trid > 0 ? (array)apply_filters('wpml_get_element_translations', null, $trid, 'post_tours-and-activities') : [];
            $canonical_id = isset($ts[$def_lang]->element_id) ? (int)$ts[$def_lang]->element_id : $pid;

            $sp  = (float)get_post_meta($canonical_id, 'start_price', true);
            $mp  = (float)get_post_meta($canonical_id, 'min_price', true);
            $has_legacy = ($sp > 0 || $mp > 0);
            $tc  = (float)get_post_meta($canonical_id, 'tour_start_cost', true);
            $dyn_raw = function_exists('mad4b_tour_cost_mapped_selling_price_v1')
                ? mad4b_tour_cost_mapped_selling_price_v1($canonical_id)
                : null;
            $dyn = is_array($dyn_raw)
                ? (float)($dyn_raw['selling_amount'] ?? ($dyn_raw['after_profit'] ?? 0))
                : (is_numeric($dyn_raw) ? (float)$dyn_raw : 0.0);

            if ($tc > 0 || $dyn > 0) {
                $mode = 'dynamic_cost_markup';
            } elseif ($has_legacy) {
                $mode = 'legacy_start_price_only';
            } else {
                $mode = 'missing_price';
            }
            $modes[$mode]++;

            $title = get_the_title($canonical_id);
            if ($mode === 'missing_price') {
                $findings[] = self::issue($canonical_id, 'pricing_coverage_missing_price', 'high', 90,
                    "Tour #{$canonical_id} ({$title}): no published price in any mode (missing_price).",
                    ['pricing_mode' => $mode, 'trid' => $trid]);
            } elseif ($mode === 'legacy_start_price_only') {
                $findings[] = self::issue($canonical_id, 'pricing_coverage_legacy_start_price_only', 'medium', 75,
                    "Tour #{$canonical_id} ({$title}): advertised via legacy start_price only ({$sp}) with empty tour_start_cost.",
                    ['pricing_mode' => $mode, 'start_price' => $sp, 'min_price' => $mp, 'trid' => $trid]);
            }

            if ($sp > 0 && $dyn > 0 && $sp > $dyn + 0.5) {
                $findings[] = self::issue($canonical_id, 'pricing_coverage_start_price_exceeds_dynamic', 'high', 92,
                    "Tour #{$canonical_id} ({$title}): legacy start_price ({$sp}) exceeds dynamic selling ({$dyn}).",
                    ['pricing_mode' => $mode, 'start_price' => $sp, 'dynamic_selling' => $dyn, 'trid' => $trid]);
            }

            // Cross-language WPML price drift check
            if (count($ts) > 1) {
                $by_lang = [];
                $sig_set = [];
                foreach ($ts as $lg => $o) {
                    $tid = (int)($o->element_id ?? 0);
                    if ($tid <= 0) continue;
                    $lsp = (string)get_post_meta($tid, 'start_price', true);
                    $ltc = (string)get_post_meta($tid, 'tour_start_cost', true);
                    $lrow = (string)get_post_meta($tid, 'tour_cost_source_row_start', true);
                    $by_lang[$lg] = ['id' => $tid, 'start_price' => $lsp, 'tour_start_cost' => $ltc, 'row' => $lrow];
                    $sig_set["{$lsp}|{$ltc}|{$lrow}"] = true;
                }
                if (count($sig_set) > 1) {
                    $findings[] = self::issue($canonical_id, 'pricing_coverage_wpml_price_drift', 'medium', 70,
                        "Tour #{$canonical_id} ({$title}): WPML pricing/source meta drift detected across languages.",
                        ['pricing_mode' => $mode, 'trid' => $trid, 'languages' => $by_lang]);
                }
            }
        }

        $synced = 0;
        $resolved = 0;
        if ($sync_to_control_plane) {
            $store = get_option(self::STORE, []);
            if (!is_array($store)) $store = [];
            $active_ids = [];
            $now = gmdate('c');
            foreach ($findings as $f) {
                $id = $f['id'];
                $active_ids[$id] = true;
                if (isset($store[$id]) && is_array($store[$id])) {
                    $f['first_seen'] = $store[$id]['first_seen'] ?? $now;
                    $f['reopens']    = (int)($store[$id]['reopens'] ?? 0) + (($store[$id]['status'] ?? '') === 'resolved' ? 1 : 0);
                } else {
                    $f['first_seen'] = $now;
                    $f['reopens']    = 0;
                }
                $f['last_seen']   = $now;
                $f['status']      = 'open';
                $f['resolved_at'] = '';
                $store[$id]       = $f;
                $synced++;
            }
            foreach ($store as $k => $v) {
                if (is_array($v) && ($v['source'] ?? '') === self::SOURCE && !isset($active_ids[$k]) && ($v['status'] ?? '') === 'open') {
                    $store[$k]['status']      = 'resolved';
                    $store[$k]['resolved_at'] = $now;
                    $resolved++;
                }
            }
            update_option(self::STORE, $store, false);
        }

        $by_code = [];
        foreach ($findings as $f) {
            $by_code[$f['code']] = ($by_code[$f['code']] ?? 0) + 1;
        }

        return [
            'contract'        => self::CONTRACT,
            'version'         => self::VERSION,
            'canonical_tours' => array_sum($modes),
            'modes'           => $modes,
            'findings_count'  => count($findings),
            'by_code'         => $by_code,
            'synced'          => $synced,
            'resolved'        => $resolved,
            'findings'        => $findings,
        ];
    }

    private static function issue(int $oid, string $code, string $sev, int $prio, string $label, array $ev): array {
        $id = hash('sha256', self::CONTRACT . "|tours-and-activities|{$oid}|{$code}");
        return [
            'id'              => $id,
            'post_type'       => 'tours-and-activities',
            'object_id'       => $oid,
            'code'            => $code,
            'severity'        => $sev,
            'label'           => $label,
            'source'          => self::SOURCE,
            'source_evidence' => array_merge($ev, [
                'contract'                     => self::CONTRACT,
                'source_is_commercial_approval' => false,
                'checkout_authorized'          => false,
            ]),
            'priority'        => $prio,
        ];
    }
}
