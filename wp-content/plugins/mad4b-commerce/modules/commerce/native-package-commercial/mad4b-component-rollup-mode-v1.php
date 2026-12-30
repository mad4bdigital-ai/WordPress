<?php
/**
 * MAD4B Component Rollup Pricing Mode V1
 * Default mode = component_rollup (self-calculated from real component costs +
 * reference services using the same charge_basis pattern as entry_visa).
 * Fail-closed safety gate: NEVER fabricates missing supplier prices; overrides
 * manual tour-rates fields (single_price, double_price, triple_price) ONLY when
 * every core stage has verified real cost data, backing up manual values first.
 */
if (!defined("ABSPATH")) {
    exit;
}

class MAD4B_Component_Rollup_Mode_V1 {
    const OPTION_KEY = "mad4b_tour_rate_pricing_mode_config_v1";
    const SNAPSHOT_OPT = "mad4b_pricing_source_audit_snapshot_v1";
    const ALERTS_OPT = "mad4b_pricing_source_alerts_v1";
    const CRON_HOOK = "mad4b_pricing_source_audit_cron_v1";
    private static $reconciling = false;

    public static function boot() {
        if (function_exists("get_option") && function_exists("update_option") && get_option(self::OPTION_KEY, null) === null) {
            update_option(self::OPTION_KEY, self::default_config(), false);
        }
        add_action("rest_api_init", [__CLASS__, "register_routes"]);
        add_action("mad4b/tour_rate/generated", [__CLASS__, "on_rate_generated"], 10, 2);
        add_action("mad4b/pricing/component-updated", [__CLASS__, "reconcile_rates_for_component"], 10, 2);
        add_action("save_post_properties", [__CLASS__, "on_component_saved"], 20, 2);
        add_action("save_post_transportations", [__CLASS__, "on_component_saved"], 20, 2);
        add_action("updated_post_meta", [__CLASS__, "on_pricing_meta_updated"], 20, 4);
        add_action(self::CRON_HOOK, [__CLASS__, "run_audit_and_persist_alerts"]);
        if (function_exists("wp_next_scheduled") && function_exists("wp_schedule_event") && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 300, "daily", self::CRON_HOOK);
        }
    }

    public static function default_config(): array {
        return [
            "default_mode" => "component_rollup",
            "override_manual_on_generate" => true,
            "fail_closed_when_incomplete" => true,
            "include_reference_services" => true,
            "backup_manual_before_override" => true,
            "version" => 1,
        ];
    }

    public static function get_config(): array {
        $saved = get_option(self::OPTION_KEY, []);
        if (!is_array($saved)) $saved = [];
        return array_merge(self::default_config(), $saved);
    }

    public static function register_routes() {
        register_rest_route("mad4b-commerce/v1", "/pricing-mode/config", [
            [
                "methods" => "GET",
                "callback" => function () {
                    return rest_ensure_response(["status" => "ok", "config" => self::get_config()]);
                },
                "permission_callback" => function () {
                    return current_user_can("edit_posts");
                },
            ],
            [
                "methods" => "POST",
                "callback" => [__CLASS__, "rest_update_config"],
                "permission_callback" => function () {
                    return current_user_can("manage_options");
                },
            ],
        ]);

        register_rest_route("mad4b-commerce/v1", "/pricing-mode/rollup", [
            "methods" => "GET",
            "callback" => [__CLASS__, "rest_rollup_preview"],
            "permission_callback" => function () {
                return current_user_can("edit_posts");
            },
        ]);

        register_rest_route("mad4b-commerce/v1", "/pricing-mode/alerts", [
            "methods" => "GET",
            "callback" => function () {
                return rest_ensure_response([
                    "status" => "ok",
                    "cron_hook" => self::CRON_HOOK,
                    "next_scheduled" => wp_next_scheduled(self::CRON_HOOK) ?: null,
                    "alerts" => get_option(self::ALERTS_OPT, []),
                    "snapshot" => get_option(self::SNAPSHOT_OPT, []),
                ]);
            },
            "permission_callback" => function () {
                return current_user_can("edit_posts");
            },
        ]);

        register_rest_route("mad4b-commerce/v1", "/pricing-mode/run-audit", [
            "methods" => "POST",
            "callback" => function () {
                return rest_ensure_response(self::run_audit_and_persist_alerts());
            },
            "permission_callback" => function () {
                return current_user_can("manage_options");
            },
        ]);

        register_rest_route("mad4b-commerce/v1", "/pricing-mode/audit-sources", [
            "methods" => "GET",
            "callback" => [__CLASS__, "rest_audit_sources"],
            "permission_callback" => function () {
                return current_user_can("edit_posts");
            },
        ]);

        register_rest_route("mad4b-commerce/v1", "/pricing-mode/enrichment-jobs", [
            "methods" => "GET",
            "callback" => [__CLASS__, "rest_get_enrichment_jobs"],
            "permission_callback" => function() { return current_user_can("manage_options"); },
        ]);

        register_rest_route("mad4b-commerce/v1", "/pricing-mode/trigger-enrichment-jobs", [
            "methods" => "POST",
            "callback" => [__CLASS__, "rest_trigger_enrichment_jobs"],
            "permission_callback" => function() { return current_user_can("manage_options"); },
        ]);
        register_rest_route("mad4b-commerce/v1", "/pricing-mode/sheet-outbox", [
            "methods" => "GET",
            "callback" => [__CLASS__, "rest_get_sheet_outbox"],
            "permission_callback" => function() { return current_user_can("manage_options"); },
        ]);
        register_rest_route("mad4b-commerce/v1", "/pricing-mode/quote-to-payment-link", [
            "methods" => "POST",
            "callback" => [__CLASS__, "rest_quote_to_payment_link"],
            "permission_callback" => function() { return current_user_can("manage_options"); },
        ]);
        register_rest_route("mad4b-commerce/v1", "/pricing-mode/approve-rate", [
            "methods" => "POST",
            "callback" => [__CLASS__, "rest_approve_component_rate"],
            "permission_callback" => function () {
                return current_user_can("manage_options");
            },
        ]);

        register_rest_route("mad4b-commerce/v1", "/pricing-mode/apply-rate", [
            "methods" => "POST",
            "callback" => [__CLASS__, "rest_apply_rate"],
            "permission_callback" => function () {
                return current_user_can("manage_options");
            },
        ]);
    }

    public static function rest_update_config(\WP_REST_Request $req) {
        $cfg = self::get_config();
        $mode = sanitize_key((string)($req->get_param("default_mode") ?? $cfg["default_mode"]));
        if (!in_array($mode, ["component_rollup", "manual_rate", "hybrid"], true)) {
            return new \WP_Error("invalid_mode", "Allowed: component_rollup, manual_rate, hybrid", ["status" => 400]);
        }
        $cfg["default_mode"] = $mode;
        foreach (["override_manual_on_generate", "fail_closed_when_incomplete", "include_reference_services", "backup_manual_before_override"] as $bk) {
            if ($req->get_param($bk) !== null) {
                $cfg[$bk] = rest_sanitize_boolean($req->get_param($bk));
            }
        }
        update_option(self::OPTION_KEY, $cfg, false);
        return rest_ensure_response(["status" => "ok", "config" => $cfg]);
    }

    public static function rest_rollup_preview(\WP_REST_Request $req) {
        $tour_id = absint($req->get_param("tour_id"));
        $rate_id = absint($req->get_param("rate_id"));
        $currency = strtoupper(sanitize_text_field((string)($req->get_param("currency") ?: "USD")));
        $adults = max(1, absint($req->get_param("adults") ?: 2));
        if ($tour_id <= 0 || $rate_id <= 0) {
            return new \WP_Error("missing_ids", "tour_id and rate_id are required.", ["status" => 400]);
        }
        return rest_ensure_response(self::evaluate_rate_rollup($tour_id, $rate_id, $adults, $currency));
    }

    public static function inspect_component_rate_cpts(int $pid, string $post_type): array {
        global $wpdb;
        $approved = [];
        $review_only = [];
        if ($pid <= 0) {
            return ["approved_selling_rates" => [], "review_only_cost_rates" => []];
        }
        $rate_pt = ($post_type === "properties") ? "property-rates" : (($post_type === "transportations") ? "transport-rates" : "");
        if ($rate_pt === "") {
            return ["approved_selling_rates" => [], "review_only_cost_rates" => []];
        }
        $meta_keys = ($rate_pt === "property-rates")
            ? ["prop_related_property_id"]
            : ["trans_related_transport_id", "related_transport_id", "trans_transport_id"];
        $placeholders = implode(",", array_fill(0, count($meta_keys), "%s"));
        $sql = $wpdb->prepare(
            "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE p.post_type = %s AND p.post_status = 'publish'
               AND pm.meta_key IN ({$placeholders}) AND pm.meta_value = %s
             ORDER BY p.ID ASC LIMIT 50",
            array_merge([$rate_pt], $meta_keys, [(string)$pid])
        );
        $ids = array_map("intval", (array)$wpdb->get_col($sql));
        foreach ($ids as $rid) {
            $kind = strtolower(trim((string)get_post_meta($rid, "mad4b_rate_price_kind_v1", true)));
            $unapproved = (string)get_post_meta($rid, "_mad4b_supplier_sheet_quote_unapproved_v1", true) === "1";
            $avail = (string)get_post_meta($rid, "avilabile_status", true);
            $approval = get_post_meta($rid, "_mad4b_self_provider_owner_cost_approval_v1", true);
            $sell_auth = is_array($approval) && !empty($approval["selling_rate_authorized"]);
            if ($rate_pt === "transport-rates") {
                $t_status = strtolower(trim((string)get_post_meta($rid, "trans_review_status", true)));
                $t_cost = (float)get_post_meta($rid, "transport_rate_cost_amount", true);
                if ($t_status === "approved" && $t_cost > 0 && $kind !== "cost" && !$unapproved) {
                    $approved[] = $rid;
                } else {
                    $review_only[] = $rid;
                }
            } elseif ($kind !== "cost" && !$unapproved && ($avail !== "0" || $sell_auth)) {
                $approved[] = $rid;
            } else {
                $review_only[] = $rid;
            }
        }
        return [
            "approved_selling_rates" => $approved,
            "review_only_cost_rates" => $review_only,
        ];
    }

    public static function classify_pricing_source(int $pid, string $post_type): array {
        $prof = (class_exists("MAD4B_Package_Ops_Control_V1") && method_exists("MAD4B_Package_Ops_Control_V1", "component_price_cost_profile"))
            ? MAD4B_Package_Ops_Control_V1::component_price_cost_profile($pid, $post_type)
            : [];
        $cpts = self::inspect_component_rate_cpts($pid, $post_type);
        $approved_rates = $cpts["approved_selling_rates"];
        $review_rates = $cpts["review_only_cost_rates"];

        // Precedence order: 1. Approved Property/Transport Rate > 2. cost_plus_markup > 3. direct_selling_price > 0. missing
        if (!empty($approved_rates)) {
            $source = "approved_selling_rate";
            $priority = 1;
        } elseif (!empty($prof["has_direct_cost"])) {
            $source = "cost_plus_markup";
            $priority = 2;
        } elseif (!empty($prof["has_direct_price"])) {
            $source = "direct_selling_price";
            $priority = 3;
        } else {
            $source = "missing_price_on_request";
            $priority = 0;
        }
        return [
            "id" => $pid,
            "post_type" => $post_type,
            "source" => $source,
            "priority" => $priority,
            "approved_selling_rates" => $approved_rates,
            "review_only_cost_rates" => $review_rates,
            "price_fields" => $prof["price_fields_present"] ?? [],
            "cost_fields" => $prof["cost_fields_present"] ?? [],
        ];
    }

    public static function rest_audit_sources(\WP_REST_Request $req) {
        $lang = sanitize_key((string)($req->get_param("lang") ?: "en"));
        $matrix = [];
        $samples_missing = [];
        $samples_review_only = [];
        foreach (["properties", "transportations"] as $pt) {
            $ids = get_posts([
                "post_type" => $pt,
                "post_status" => "publish",
                "posts_per_page" => -1,
                "fields" => "ids",
                "suppress_filters" => true,
            ]);
            $seen = [];
            $matrix[$pt] = [
                "total" => 0,
                "approved_selling_rate" => 0,
                "cost_plus_markup" => 0,
                "direct_selling_price" => 0,
                "missing_price_on_request" => 0,
                "with_review_only_cost_rates" => 0,
            ];
            $samples_missing[$pt] = [];
            $samples_review_only[$pt] = [];
            foreach ($ids as $id) {
                $el_lang = apply_filters("wpml_element_language_code", null, ["element_id" => $id, "element_type" => $pt]);
                if ($el_lang && $el_lang !== $lang) continue;
                $trid = apply_filters("wpml_element_trid", null, $id, "post_" . $pt);
                if ($trid && isset($seen[$trid])) continue;
                if ($trid) $seen[$trid] = true;
                $res = self::classify_pricing_source((int)$id, $pt);
                $matrix[$pt]["total"]++;
                $matrix[$pt][$res["source"]]++;
                if (!empty($res["review_only_cost_rates"])) {
                    $matrix[$pt]["with_review_only_cost_rates"]++;
                    if (count($samples_review_only[$pt]) < 5) {
                        $samples_review_only[$pt][] = [
                            "id" => (int)$id,
                            "title" => html_entity_decode(get_the_title($id), ENT_QUOTES, "UTF-8"),
                            "effective_source" => $res["source"],
                            "review_only_rate_ids" => $res["review_only_cost_rates"],
                        ];
                    }
                }
                if ($res["source"] === "missing_price_on_request" && count($samples_missing[$pt]) < 5) {
                    $samples_missing[$pt][] = ["id" => (int)$id, "title" => html_entity_decode(get_the_title($id), ENT_QUOTES, "UTF-8")];
                }
            }
        }
        return rest_ensure_response([
            "status" => "ok",
            "lang" => $lang,
            "precedence_order" => [
                "1_approved_selling_rate" => "Approved Property/Transport Rate CPT (selling_rate_authorized)",
                "2_cost_plus_markup" => "Direct cost + markup hierarchy (review-only cost rates kept as context)",
                "3_direct_selling_price" => "Direct selling price on component",
                "0_missing_price_on_request" => "No verified pricing (non-blocking notice; auto-heals)",
            ],
            "matrix" => $matrix,
            "samples_review_only" => $samples_review_only,
            "samples_missing" => $samples_missing,
        ]);
    }
    public static function run_audit_and_persist_alerts(): array {
        $req = new \WP_REST_Request("GET", "/mad4b-commerce/v1/pricing-mode/audit-sources");
        $req->set_query_params(["lang" => "en"]);
        $resp = self::rest_audit_sources($req);
        $data = is_object($resp) && method_exists($resp, "get_data") ? $resp->get_data() : (array)$resp;
        $data["generated_at"] = gmdate("c");

        global $wpdb;
        $hybrid_rates = (int)$wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_mad4b_rollup_audit_v1' AND meta_value LIKE '%hybrid_transitional%'"
        );
        $data["transitional_hybrid_rates_count"] = $hybrid_rates;
        update_option(self::SNAPSHOT_OPT, $data, false);

        $alerts = [];
        $prop_miss = (int)($data["matrix"]["properties"]["missing_price_on_request"] ?? 0);
        $trans_miss = (int)($data["matrix"]["transportations"]["missing_price_on_request"] ?? 0);
        if ($prop_miss > 0) {
            $alerts[] = [
                "code" => "PRICING_PROPERTIES_MISSING_COST",
                "severity" => "P1",
                "count" => $prop_miss,
                "message" => "{$prop_miss} EN properties lack rates/direct-price/direct-cost (fail-closed).",
            ];
        }
        if ($trans_miss > 0) {
            $alerts[] = [
                "code" => "PRICING_TRANSPORT_MISSING_COST",
                "severity" => "P0",
                "count" => $trans_miss,
                "message" => "{$trans_miss} EN transportations lack rates/direct-price/direct-cost (non-blocking notice; auto-heals via component-updated workflow).",
            ];
        }
        if ($hybrid_rates > 0) {
            $alerts[] = [
                "code" => "PRICING_HYBRID_TRANSITIONAL_RATES",
                "severity" => "P1",
                "count" => $hybrid_rates,
                "message" => "{$hybrid_rates} tour-rate(s) in transitional hybrid state awaiting missing component costs.",
            ];
        }

        $alert_bundle = [
            "updated_at" => gmdate("c"),
            "alerts_count" => count($alerts),
            "alerts" => $alerts,
        ];
        update_option(self::ALERTS_OPT, $alert_bundle, false);
        do_action("mad4b/scp/pricing-source-alerts-updated", $alert_bundle, $data);

        return ["status" => "ok", "snapshot" => $data, "alerts" => $alert_bundle];
    }

    public static function rest_approve_component_rate(\WP_REST_Request $req) {
        $rate_id = absint($req->get_param("rate_id"));
        $action = sanitize_key((string)($req->get_param("action") ?: "approve"));
        $dry_run = $req->get_param("dry_run") === null ? true : rest_sanitize_boolean($req->get_param("dry_run"));
        $note = sanitize_text_field((string)($req->get_param("note") ?: ""));

        if ($rate_id <= 0) {
            return new \WP_Error("missing_rate_id", "rate_id is required.", ["status" => 400]);
        }
        $rate_pt = get_post_type($rate_id);
        if (!in_array($rate_pt, ["property-rates", "transport-rates"], true)) {
            return new \WP_Error("invalid_rate_type", "Expected property-rates or transport-rates.", ["status" => 400]);
        }
        if (!in_array($action, ["approve", "revert_review"], true)) {
            return new \WP_Error("invalid_action", "Allowed actions: approve, revert_review.", ["status" => 400]);
        }

        $component_pt = ($rate_pt === "property-rates") ? "properties" : "transportations";
        $link_keys = ($rate_pt === "property-rates")
            ? ["prop_related_property_id"]
            : ["trans_related_transport_id", "related_transport_id", "trans_transport_id"];
        $component_id = 0;
        foreach ($link_keys as $lk) {
            $v = (int)get_post_meta($rate_id, $lk, true);
            if ($v > 0) { $component_id = $v; break; }
        }

        $before = [
            "mad4b_rate_price_kind_v1" => (string)get_post_meta($rate_id, "mad4b_rate_price_kind_v1", true),
            "_mad4b_supplier_sheet_quote_unapproved_v1" => (string)get_post_meta($rate_id, "_mad4b_supplier_sheet_quote_unapproved_v1", true),
            "avilabile_status" => (string)get_post_meta($rate_id, "avilabile_status", true),
            "trans_review_status" => (string)get_post_meta($rate_id, "trans_review_status", true),
        ];

        $resp = [
            "status" => "ok",
            "rate_id" => $rate_id,
            "rate_post_type" => $rate_pt,
            "component_id" => $component_id,
            "component_post_type" => $component_pt,
            "action" => $action,
            "dry_run" => $dry_run,
            "mutated" => false,
            "before" => $before,
            "note" => $note,
            "will_trigger_self_heal" => ($component_id > 0),
        ];

        if (!$dry_run) {
            if (!get_post_meta($rate_id, "_mad4b_rate_approval_backup_v1", true)) {
                update_post_meta($rate_id, "_mad4b_rate_approval_backup_v1", array_merge($before, ["backed_up_at" => gmdate("c")]));
            }
            if ($action === "approve") {
                update_post_meta($rate_id, "mad4b_rate_price_kind_v1", "selling");
                update_post_meta($rate_id, "_mad4b_supplier_sheet_quote_unapproved_v1", "0");
                update_post_meta($rate_id, "avilabile_status", "1");
                update_post_meta($rate_id, "trans_review_status", "approved");
                $approval = get_post_meta($rate_id, "_mad4b_self_provider_owner_cost_approval_v1", true);
                if (!is_array($approval)) $approval = [];
                $approval["selling_rate_authorized"] = true;
                $approval["approved_by"] = get_current_user_id();
                $approval["approved_at_utc"] = gmdate("c");
                if ($note !== "") $approval["approval_note"] = $note;
                update_post_meta($rate_id, "_mad4b_self_provider_owner_cost_approval_v1", $approval);
            } else {
                update_post_meta($rate_id, "mad4b_rate_price_kind_v1", "cost");
                update_post_meta($rate_id, "_mad4b_supplier_sheet_quote_unapproved_v1", "1");
                update_post_meta($rate_id, "avilabile_status", "0");
                update_post_meta($rate_id, "trans_review_status", "review");
            }
            $resp["mutated"] = true;
            if ($component_id > 0) {
                $resp["self_heal"] = self::reconcile_rates_for_component($component_id, $component_pt);
            }
        }
        return rest_ensure_response($resp);
    }

    public static function rest_apply_rate(\WP_REST_Request $req) {
        $tour_id = absint($req->get_param("tour_id"));
        $rate_id = absint($req->get_param("rate_id"));
        $dry_run = $req->get_param("dry_run") === null ? true : rest_sanitize_boolean($req->get_param("dry_run"));
        if ($tour_id <= 0 || $rate_id <= 0) {
            return new \WP_Error("missing_ids", "tour_id and rate_id are required.", ["status" => 400]);
        }
        return rest_ensure_response(self::maybe_override_rate_meta($tour_id, $rate_id, $dry_run));
    }

    public static function on_component_saved(int $post_id, $post) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        if (!is_object($post) || $post->post_status !== "publish") return;
        $ptype = (string)$post->post_type;
        if (!in_array($ptype, ["properties", "transportations"], true)) return;
        do_action("mad4b/pricing/component-updated", $post_id, $ptype);
    }

    public static function on_pricing_meta_updated($meta_id, $object_id, $meta_key, $meta_value) {
        if (!is_string($meta_key)) return;
        if (!preg_match("/(cost|price|rate|markup)/i", $meta_key)) return;
        $ptype = get_post_type((int)$object_id);
        if (!in_array($ptype, ["properties", "transportations"], true)) return;
        do_action("mad4b/pricing/component-updated", (int)$object_id, $ptype);
    }

    public static function find_linked_rates_for_component(int $component_id): array {
        global $wpdb;
        $cid = (int)$component_id;
        if ($cid <= 0) return [];
        $like_str = '%"' . $wpdb->esc_like((string)$cid) . '"%';
        $like_int = '%i:' . $cid . ';%';
        $rate_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'tour-rates' AND p.post_status = 'publish'
             WHERE pm.meta_key IN ('related_properties_id', '_mad4b_cruise_stage_property_ids_v1', '_mad4b_rollup_audit_v1', '_mad4b_stay_stages_backup_20261228')
               AND (pm.meta_value = %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s)
             LIMIT 30",
            (string)$cid,
            $like_str,
            $like_int,
            '%:' . $cid . ',%'
        ));
        return array_values(array_unique(array_map("intval", (array)$rate_ids)));
    }

    public static function reconcile_rates_for_component(int $component_id, string $post_type = "properties"): array {
        if (self::$reconciling) return ["status" => "skipped_recursion"];
        self::$reconciling = true;
        $updated = [];
        try {
            $rate_ids = self::find_linked_rates_for_component($component_id);
            foreach ($rate_ids as $rid) {
                $tour_id = (int)get_post_meta($rid, "related_tour_id", true);
                if ($tour_id <= 0) continue;
                $res = self::maybe_override_rate_meta($tour_id, $rid, false);
                $audit = get_post_meta($rid, "_mad4b_rollup_audit_v1", true);
                if (!is_array($audit)) $audit = [];
                $audit["last_trigger_component"] = $component_id;
                $audit["last_trigger_type"] = $post_type;
                $audit["last_self_heal_at"] = gmdate("c");
                update_post_meta($rid, "_mad4b_rollup_audit_v1", $audit);
                $updated[] = [
                    "rate_id" => $rid,
                    "tour_id" => $tour_id,
                    "diagnostic_state" => $res["diagnostic_state"] ?? "",
                    "override_applied" => !empty($res["override_applied"]),
                ];
            }
            if (!empty($updated)) {
                do_action("mad4b/scp/pricing-self-heal-reconciled", $component_id, $post_type, $updated);
            }
        } finally {
            self::$reconciling = false;
        }
        return ["status" => "ok", "component_id" => $component_id, "post_type" => $post_type, "reconciled_rates" => $updated];
    }

    public static function on_rate_generated(int $rate_id, int $tour_id) {
        $cfg = self::get_config();
        if ($cfg["default_mode"] === "component_rollup" && !empty($cfg["override_manual_on_generate"])) {
            self::maybe_override_rate_meta($tour_id, $rate_id, false);
        }
    }

    public static function evaluate_rate_rollup(int $tour_id, int $rate_id, int $adults = 2, string $currency = "USD", array $sim_overrides = []): array {
        $cfg = self::get_config();
        $mode = (string)get_post_meta($rate_id, "_mad4b_pricing_mode_v1", true);
        if (!in_array($mode, ["component_rollup", "manual_rate", "hybrid"], true)) {
            $mode = $cfg["default_mode"];
        }
        $adults = max(1, $adults);
        $currency = strtoupper(trim($currency)) ?: "USD";

        $manual = [
            "currency" => strtoupper(trim((string)get_post_meta($rate_id, "base_currency", true))) ?: "USD",
            "single_price" => is_numeric(get_post_meta($rate_id, "single_price", true)) ? (float)get_post_meta($rate_id, "single_price", true) : 0.0,
            "double_price" => is_numeric(get_post_meta($rate_id, "double_price", true)) ? (float)get_post_meta($rate_id, "double_price", true) : 0.0,
            "triple_price" => is_numeric(get_post_meta($rate_id, "triple_price", true)) ? (float)get_post_meta($rate_id, "triple_price", true) : 0.0,
        ];

        $stage_breakdown = [];
        $missing_components = [];
        $totals = ["single" => 0.0, "double" => 0.0, "triple" => 0.0];
        $fx = 1.0;

        if (class_exists("MAD4B_Package_Ops_Control_V1")) {
            $alt = MAD4B_Package_Ops_Control_V1::hotel_alternatives_public($tour_id, $rate_id, $adults, $currency);
            $fx = isset($alt["fx_usd_to_target"]) && (float)$alt["fx_usd_to_target"] > 0 ? (float)$alt["fx_usd_to_target"] : 1.0;
            $item_map = [];
            foreach ((array)($alt["items"] ?? []) as $it) {
                if (!empty($it["property_id"])) {
                    $item_map[(int)$it["property_id"]] = $it;
                }
            }
            $stages = isset($alt["stages"]) && is_array($alt["stages"]) ? $alt["stages"] : [];
            $pkg_term_id = (int)get_post_meta($rate_id, "related_package_term_id", true);

            foreach ($stages as $idx => $st) {
                $kind = (string)($st["lodging_kind"] ?? "hotel");
                $nights = max(1, (int)($st["nights"] ?? 1));
                $skey = (string)($st["stage_key"] ?? ("stage-" . ($idx + 1)));
                $dest = (string)($st["destination"] ?? $kind);

                // In-memory simulation hook for unit verification (never written to DB)
                if (isset($sim_overrides[$skey])) {
                    $so = $sim_overrides[$skey];
                    $totals["single"] += (float)($so["single"] ?? 0) * $nights;
                    $totals["double"] += (float)($so["double"] ?? 0) * $nights;
                    $totals["triple"] += (float)($so["triple"] ?? 0) * $nights;
                    $stage_breakdown[] = ["stage_key" => $skey, "kind" => $kind, "nights" => $nights, "status" => "simulated_complete", "source" => "in_memory_sim"];
                    continue;
                }

                if ($kind === "sleeper_train") {
                    $tids = MAD4B_Package_Ops_Control_V1::qualify_stage_transportations($skey, (int)$idx, $pkg_term_id, $kind);
                    $tid = !empty($tids[0]) ? (int)$tids[0] : 0;
                    $prof = ($tid > 0 && method_exists("MAD4B_Package_Ops_Control_V1", "component_price_cost_profile"))
                        ? MAD4B_Package_Ops_Control_V1::component_price_cost_profile($tid, "transportations")
                        : ["has_any_amount" => false];
                    if (empty($prof["has_any_amount"])) {
                        $missing_components[] = ["stage_key" => $skey, "kind" => $kind, "post_id" => $tid, "reason" => "missing_direct_cost"];
                        $stage_breakdown[] = ["stage_key" => $skey, "kind" => $kind, "nights" => $nights, "post_id" => $tid, "status" => "missing_cost"];
                    }
                    continue;
                }

                $pinned = ($kind === "cruise")
                    ? (array)get_post_meta($rate_id, "_mad4b_cruise_stage_property_ids_v1", true)
                    : (array)get_post_meta($rate_id, "related_properties_id", true);
                $pids = MAD4B_Package_Ops_Control_V1::qualify_stage_properties($kind, $dest, $pkg_term_id, $pinned);
                $pid = !empty($pids[0]) ? (int)$pids[0] : 0;
                $it = $item_map[$pid] ?? [];
                $units = [];
                foreach ((array)($it["units"] ?? []) as $u) {
                    if (!empty($u["occupancy"]) && isset($u["amount"]) && is_numeric($u["amount"])) {
                        $units[$u["occupancy"]] = (float)$u["amount"];
                    }
                }
                if ($pid > 0 && !empty($it["cost_available"]) && isset($units["double"])) {
                    $u_s = $units["single"] ?? $units["double"];
                    $u_d = $units["double"];
                    $u_t = $units["triple"] ?? $units["double"];
                    $totals["single"] += $u_s * $nights;
                    $totals["double"] += $u_d * $nights;
                    $totals["triple"] += $u_t * $nights;
                    $stage_breakdown[] = [
                        "stage_key" => $skey,
                        "kind" => $kind,
                        "post_id" => $pid,
                        "nights" => $nights,
                        "status" => "ok",
                        "nightly_selling" => ["single" => $u_s, "double" => $u_d, "triple" => $u_t],
                    ];
                } else {
                    $missing_components[] = ["stage_key" => $skey, "kind" => $kind, "post_id" => $pid, "reason" => "missing_direct_cost"];
                    $stage_breakdown[] = ["stage_key" => $skey, "kind" => $kind, "post_id" => $pid, "nights" => $nights, "status" => "missing_cost"];
                }
            }

            // Reference services (same charge_basis pattern as entry_visa)
            $services_included = [];
            if (!empty($cfg["include_reference_services"]) && method_exists("MAD4B_Package_Ops_Control_V1", "resolve_tour_context_services")) {
                $ctx = MAD4B_Package_Ops_Control_V1::resolve_tour_context_services($tour_id, $pkg_term_id);
                foreach ((array)($ctx["optional_services"] ?? []) as $sv) {
                    $p_usd = (float)($sv["price_usd"] ?? 0);
                    if ($p_usd <= 0) continue;
                    $basis = (string)($sv["charge_basis"] ?? "per_group");
                    $incl_mode = (string)($sv["inclusion_mode"] ?? "optional");
                    $p_tgt = round($p_usd * $fx, 2);
                    if ($incl_mode === "included") {
                        $add_pp = ($basis === "per_person") ? $p_tgt : round($p_tgt / max(1, $adults), 2);
                        $totals["single"] += $add_pp;
                        $totals["double"] += $add_pp;
                        $totals["triple"] += $add_pp;
                    }
                    $services_included[] = [
                        "key" => (string)($sv["key"] ?? ""),
                        "post_id" => (int)($sv["post_id"] ?? 0),
                        "inclusion_mode" => $incl_mode,
                        "charge_basis" => $basis,
                        "price_target" => $p_tgt,
                    ];
                }
            }
        }

        $complete = empty($missing_components) && $totals["double"] > 0;
        $can_override = ($mode === "component_rollup") && $complete;
        $computed = [
            "single_price" => round($totals["single"], 2),
            "double_price" => round($totals["double"], 2),
            "triple_price" => round($totals["triple"], 2),
            "currency" => $currency,
        ];

        $completed_stages_count = 0;
        foreach ($stage_breakdown as $sb) {
            if (in_array($sb["status"] ?? "", ["ok", "simulated_complete"], true)) {
                $completed_stages_count++;
            }
        }
        $manual_reason = trim((string)get_post_meta($rate_id, "_mad4b_manual_rate_reason_v1", true));
        if ($mode === "manual_rate") {
            $diagnostic_state = "manual_exception";
        } elseif ($complete) {
            $diagnostic_state = "complete_rollup";
        } elseif ($completed_stages_count > 0 && !empty($missing_components)) {
            $diagnostic_state = "hybrid_transitional";
        } else {
            $diagnostic_state = "manual_only_no_costs";
        }

        $effective_mode = $can_override ? "component_rollup" : "manual_fallback";
        $effective_prices = $can_override ? $computed : [
            "single_price" => $manual["single_price"],
            "double_price" => $manual["double_price"],
            "triple_price" => $manual["triple_price"],
            "currency" => $manual["currency"],
        ];

        return [
            "status" => "ok",
            "tour_id" => $tour_id,
            "rate_id" => $rate_id,
            "requested_mode" => $mode,
            "effective_mode" => $effective_mode,
            "diagnostic_state" => $diagnostic_state,
            "completed_stages_count" => $completed_stages_count,
            "manual_reason_documented" => ($mode !== "manual_rate") ? true : ($manual_reason !== ""),
            "manual_reason" => $manual_reason,
            "components_complete" => $complete,
            "override_applied" => $can_override,
            "fallback_reason" => $can_override ? "" : ($mode !== "component_rollup" ? "mode_not_rollup" : ($diagnostic_state === "hybrid_transitional" ? "hybrid_transitional_incomplete_costs" : "incomplete_component_costs")),
            "effective_prices" => $effective_prices,
            "computed_rollup" => $computed,
            "manual_stored" => $manual,
            "missing_components" => $missing_components,
            "stage_breakdown" => $stage_breakdown,
            "reference_services" => $services_included ?? [],
        ];
    }

    public static function maybe_override_rate_meta(int $tour_id, int $rate_id, bool $dry_run = true, array $sim_overrides = []): array {
        $eval = self::evaluate_rate_rollup($tour_id, $rate_id, 2, "USD", $sim_overrides);
        $eval["dry_run"] = $dry_run;
        $eval["meta_mutated"] = false;

        if (!$eval["override_applied"]) {
            if (!$dry_run) {
                update_post_meta($rate_id, "_mad4b_rollup_audit_v1", [
                    "checked_at" => gmdate("c"),
                    "result" => "blocked_fail_closed",
                    "diagnostic_state" => $eval["diagnostic_state"],
                    "completed_stages_count" => $eval["completed_stages_count"],
                    "missing_components" => $eval["missing_components"],
                ]);
            }
            return $eval;
        }

        if (!$dry_run) {
            $cfg = self::get_config();
            if (!empty($cfg["backup_manual_before_override"]) && !get_post_meta($rate_id, "_mad4b_manual_price_backup_v1", true)) {
                update_post_meta($rate_id, "_mad4b_manual_price_backup_v1", array_merge($eval["manual_stored"], ["backed_up_at" => gmdate("c")]));
            }
            update_post_meta($rate_id, "single_price", (string)$eval["computed_rollup"]["single_price"]);
            update_post_meta($rate_id, "double_price", (string)$eval["computed_rollup"]["double_price"]);
            update_post_meta($rate_id, "triple_price", (string)$eval["computed_rollup"]["triple_price"]);
            update_post_meta($rate_id, "_mad4b_pricing_mode_active_v1", "component_rollup");
            update_post_meta($rate_id, "_mad4b_rollup_audit_v1", [
                "checked_at" => gmdate("c"),
                "result" => "overridden_from_components",
                "diagnostic_state" => "complete_rollup",
                "completed_stages_count" => $eval["completed_stages_count"],
                "computed_rollup" => $eval["computed_rollup"],
            ]);
            $eval["meta_mutated"] = true;
        }
        return $eval;
    }

    public static function rest_get_enrichment_jobs() {
        $jobs = get_option("mad4b_scp_enrichment_jobs_v1", ["updated_at" => null, "jobs" => [], "summary" => []]);
        return rest_ensure_response($jobs);
    }

    public static function rest_trigger_enrichment_jobs(\WP_REST_Request $req) {
        global $wpdb;
        $now = gmdate("c");
        $active_props = [35964,35969,36005,36474,36117,36211,36235,36239,36236,36237,36238,36240,36241,36242,36243,36118,36120,36121,36479,36197,36209,36097,36251,36475,36140,36350];
        $cruise_runs_missing = [35964, 36479, 36238];
        $prc_targets = [
            ["id" => 36005, "post_type" => "properties", "label" => "Radamis II Nile Cruise"],
            ["id" => 45202, "post_type" => "transportations", "label" => "Talgo Train No.2030 (Cairo - Aswan)"],
            ["id" => 54470, "post_type" => "transportations", "label" => "Talgo Train No.2031 (Aswan - Cairo)"],
            ["id" => 54554, "post_type" => "transportations", "label" => "VIP Train No.2014 (Cairo - Aswan)"],
            ["id" => 54555, "post_type" => "transportations", "label" => "VIP Train No.2015 (Aswan - Cairo)"],
        ];
        $target_langs = ["ar", "es", "fr", "de", "it"];

        $existing = get_option("mad4b_scp_enrichment_jobs_v1", ["jobs" => []]);
        $jobs_map = [];
        foreach ((array)($existing["jobs"] ?? []) as $j) {
            if (!empty($j["job_key"])) $jobs_map[$j["job_key"]] = $j;
        }

        $created = 0;
        $updated = 0;

        // GAP-PRC-001: Trusted Web Offer Research Jobs (review-gated, Sharm pattern)
        foreach ($prc_targets as $t) {
            $pid = (int)$t["id"];
            $cls = self::classify_pricing_source($pid, $t["post_type"]);
            if (($cls["source"] ?? "") !== "missing_price_on_request") continue;
            $key = "GAP-PRC-001:web_offer:" . $t["post_type"] . ":" . $pid;
            $is_new = !isset($jobs_map[$key]);
            $jobs_map[$key] = [
                "job_key" => $key,
                "gap_id" => "GAP-PRC-001",
                "job_type" => "trusted_web_offer_research",
                "source_role" => "retail_web_offer_reference_only",
                "auto_approve_allowed" => false,
                "post_id" => $pid,
                "post_type" => $t["post_type"],
                "title" => $t["label"],
                "missing_fields" => ["direct_cost", "web_offer_reference"],
                "status" => $is_new ? "queued" : ($jobs_map[$key]["status"] ?? "queued"),
                "queued_at" => $is_new ? $now : ($jobs_map[$key]["queued_at"] ?? $now),
                "updated_at" => $now,
            ];
            $is_new ? $created++ : $updated++;
        }

        // GAP-DATA-001: Active EN catalog properties (cost / amenities / cruise_runs)
        foreach ($active_props as $pid) {
            $pid = (int)$pid;
            if (!get_post($pid)) continue;
            $missing = [];
            $cls = self::classify_pricing_source($pid, "properties");
            if (($cls["source"] ?? "") === "missing_price_on_request") $missing[] = "cost_or_web_offer";
            $amen = get_post_meta($pid, "amenities", true);
            if (empty($amen)) $missing[] = "amenities";
            if (in_array($pid, $cruise_runs_missing, true) && empty(get_post_meta($pid, "mad4b_property_cruise_runs_v1", true))) {
                $missing[] = "mad4b_property_cruise_runs_v1";
            }
            if (!empty($missing)) {
                $key = "GAP-DATA-001:enrich:properties:" . $pid;
                $is_new = !isset($jobs_map[$key]);
                $jobs_map[$key] = [
                    "job_key" => $key,
                    "gap_id" => "GAP-DATA-001",
                    "job_type" => "property_catalog_enrichment",
                    "source_role" => "retail_web_offer_reference_only",
                    "auto_approve_allowed" => false,
                    "post_id" => $pid,
                    "post_type" => "properties",
                    "title" => (string)get_the_title($pid),
                    "missing_fields" => $missing,
                    "status" => $is_new ? "queued" : ($jobs_map[$key]["status"] ?? "queued"),
                    "queued_at" => $is_new ? $now : ($jobs_map[$key]["queued_at"] ?? $now),
                    "updated_at" => $now,
                ];
                $is_new ? $created++ : $updated++;
            }

            // GAP-WPML-002: Missing translations for active EN properties
            $trid = $wpdb->get_var($wpdb->prepare(
                "SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_type='post_properties' AND element_id=%d",
                $pid
            ));
            if ($trid) {
                $have = $wpdb->get_col($wpdb->prepare(
                    "SELECT language_code FROM {$wpdb->prefix}icl_translations WHERE element_type='post_properties' AND trid=%d",
                    (int)$trid
                ));
                $miss_langs = array_values(array_diff($target_langs, (array)$have));
                if (!empty($miss_langs)) {
                    $key = "GAP-WPML-002:translate:properties:" . $pid;
                    $is_new = !isset($jobs_map[$key]);
                    $jobs_map[$key] = [
                        "job_key" => $key,
                        "gap_id" => "GAP-WPML-002",
                        "job_type" => "wpml_translation_queue",
                        "source_role" => "localization_job",
                        "auto_approve_allowed" => false,
                        "post_id" => $pid,
                        "post_type" => "properties",
                        "trid" => (int)$trid,
                        "title" => (string)get_the_title($pid),
                        "missing_langs" => $miss_langs,
                        "status" => $is_new ? "queued" : ($jobs_map[$key]["status"] ?? "queued"),
                        "queued_at" => $is_new ? $now : ($jobs_map[$key]["queued_at"] ?? $now),
                        "updated_at" => $now,
                    ];
                    $is_new ? $created++ : $updated++;
                }
            }
        }

        $by_gap = ["GAP-PRC-001" => 0, "GAP-DATA-001" => 0, "GAP-WPML-002" => 0];
        foreach ($jobs_map as $j) {
            $g = $j["gap_id"] ?? "other";
            $by_gap[$g] = ($by_gap[$g] ?? 0) + 1;
        }
        $payload = [
            "updated_at" => $now,
            "summary" => [
                "total_jobs" => count($jobs_map),
                "created_now" => $created,
                "updated_now" => $updated,
                "by_gap" => $by_gap,
            ],
            "jobs" => array_values($jobs_map),
        ];
        update_option("mad4b_scp_enrichment_jobs_v1", $payload, false);

        // Wire linked alert inside mad4b_pricing_source_alerts_v1
        $alerts_opt = get_option("mad4b_pricing_source_alerts_v1", ["alerts" => []]);
        $alerts_list = array_values(array_filter(
            (array)($alerts_opt["alerts"] ?? []),
            fn($a) => ($a["code"] ?? "") !== "ENRICHMENT_JOBS_QUEUED"
        ));
        $alerts_list[] = [
            "code" => "ENRICHMENT_JOBS_QUEUED",
            "severity" => "P1",
            "count" => count($jobs_map),
            "message" => sprintf(
                "%d autonomous research/enrichment job(s) queued (GAP-PRC-001:%d, GAP-DATA-001:%d, GAP-WPML-002:%d) — review-gated, no auto-approval.",
                count($jobs_map),
                $by_gap["GAP-PRC-001"],
                $by_gap["GAP-DATA-001"],
                $by_gap["GAP-WPML-002"]
            ),
        ];
        $alerts_opt["updated_at"] = $now;
        $alerts_opt["alerts_count"] = count($alerts_list);
        $alerts_opt["alerts"] = $alerts_list;
        update_option("mad4b_pricing_source_alerts_v1", $alerts_opt, false);

        return rest_ensure_response(["status" => "ok", "enrichment" => $payload["summary"], "alerts_count" => count($alerts_list)]);
    }

    public static function rest_quote_to_payment_link(\WP_REST_Request $req) {
        $tour_id = absint($req->get_param("tour_id"));
        $rate_id = absint($req->get_param("rate_id"));
        $submission_id = absint($req->get_param("submission_id"));
        $selections = $req->get_param("mad4b_stage_selections");
        $estimated_total = (float)$req->get_param("estimated_total");

        if ($tour_id <= 0 || $rate_id <= 0) {
            return new \WP_Error("missing_ids", "tour_id and rate_id are required.", ["status" => 400]);
        }

        $audit = get_post_meta($rate_id, "_mad4b_rollup_audit_v1", true);
        $diag = is_array($audit) ? (string)($audit["diagnostic_state"] ?? "unknown") : "unverified";
        $missing = is_array($audit) ? (array)($audit["missing_components"] ?? []) : [];

        if ($diag !== "complete_rollup") {
            return new \WP_REST_Response([
                "status" => "blocked_incomplete_rollup",
                "gap_id" => "GAP-REV-001",
                "tour_id" => $tour_id,
                "rate_id" => $rate_id,
                "diagnostic_state" => $diag,
                "missing_components" => $missing,
                "payment_link_ready" => false,
                "message" => "Quote-to-payment-link fails closed until tour-rate reaches complete_rollup.",
            ], 409);
        }

        return rest_ensure_response([
            "status" => "ready_for_wc_order",
            "gap_id" => "GAP-REV-001",
            "tour_id" => $tour_id,
            "rate_id" => $rate_id,
            "submission_id" => $submission_id,
            "diagnostic_state" => $diag,
            "estimated_total_usd" => $estimated_total,
            "stage_selections" => is_array($selections) ? $selections : [],
            "payment_link_ready" => true,
            "checkout_handoff" => "wc_create_order_pending_owner_action",
        ]);
    }

    public static function rest_get_sheet_outbox() {
        $outbox = get_option("mad4b_scp_sheet_outbox_v1", ["updated_at" => null, "rows" => [], "sheets" => []]);
        return rest_ensure_response($outbox);
    }
}

MAD4B_Component_Rollup_Mode_V1::boot();
