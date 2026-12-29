<?php
/**
 * MAD4B Stage Timeline V5 — Parallel Elementor Widget, Dynamic Tag & REST Preview
 * Full capability parity with legacy stage cards + sequential timeline layout,
 * JetEngine Listing template mode, horizontal Slider / Grid / Dropdown modes,
 * per-stage-type Accordion controls (with mobile auto-collapse), additive-only
 * Road Transfers & Services injections, live JS Price Delta bar, Fluent Form #6
 * sync + custom JS events, REST preview endpoint, and strict WPML deduplication.
 * Legacy renderer inside mad4b-package-ops-control-v1.php stays intact.
 */
if (!defined("ABSPATH")) {
    exit;
}

class MAD4B_Stage_Timeline_Addon_V1 {
    public static function boot() {
        add_action("elementor/elements/categories_registered", [__CLASS__, "register_category"]);
        add_action("elementor/widgets/register", [__CLASS__, "register_widget"]);
        add_action("elementor/dynamic_tags/register", [__CLASS__, "register_dynamic_tag"]);
        add_action("rest_api_init", [__CLASS__, "register_rest_routes"]);
    }

    public static function register_category($elements_manager) {
        if (method_exists($elements_manager, "add_category")) {
            $elements_manager->add_category("mad4b-elements", [
                "title" => "MAD4B Addon",
                "icon" => "fa fa-route",
            ]);
        }
    }

    public static function register_rest_routes() {
        register_rest_route("mad4b-commerce/v1", "/stage-timeline/preview", [
            "methods" => "GET",
            "callback" => [__CLASS__, "rest_preview_callback"],
            "permission_callback" => function () {
                return current_user_can("edit_posts");
            },
            "args" => [
                "tour_id" => ["required" => true, "sanitize_callback" => "absint"],
                "rate_id" => ["required" => false, "default" => 0, "sanitize_callback" => "absint"],
                "adults" => ["required" => false, "default" => 2, "sanitize_callback" => "absint"],
                "currency" => ["required" => false, "default" => "USD", "sanitize_callback" => "sanitize_text_field"],
                "layout_mode" => ["required" => false, "default" => "slider", "sanitize_callback" => "sanitize_key"],
                "format" => ["required" => false, "default" => "both", "sanitize_callback" => "sanitize_key"],
            ],
        ]);
    }

    private static function to_yes_no($val, string $default = "yes"): string {
        if ($val === null || $val === "") return $default;
        $s = strtolower(trim((string)$val));
        return in_array($s, ["yes", "1", "true", "on"], true) ? "yes" : "no";
    }

    public static function rest_preview_callback(\WP_REST_Request $request) {
        $tour_id = absint($request->get_param("tour_id"));
        $rate_id = absint($request->get_param("rate_id"));
        $adults = max(1, absint($request->get_param("adults") ?: 2));
        $currency = strtoupper(sanitize_text_field($request->get_param("currency") ?: "USD"));
        $layout = sanitize_key($request->get_param("layout_mode") ?: "slider");
        if (!in_array($layout, ["slider", "grid", "dropdown"], true)) {
            $layout = "slider";
        }
        $format = sanitize_key($request->get_param("format") ?: "both");
        if (!in_array($format, ["both", "json", "html"], true)) {
            $format = "both";
        }

        if ($tour_id <= 0 || get_post_status($tour_id) === false) {
            return new \WP_Error("invalid_tour", "Tour ID not found.", ["status" => 404]);
        }

        $opts = [
            "layout_mode" => $layout,
            "adults" => $adults,
            "currency" => $currency,
            "card_mode" => sanitize_key($request->get_param("card_mode") ?: "builtin"),
            "jet_listing_id" => absint($request->get_param("jet_listing_id") ?: 0),
            "inject_road_transfers" => self::to_yes_no($request->get_param("inject_road_transfers"), "yes"),
            "inject_services" => self::to_yes_no($request->get_param("inject_services"), "yes"),
            "enable_radio_select" => self::to_yes_no($request->get_param("enable_radio_select"), "yes"),
            "enable_card_accordion" => self::to_yes_no($request->get_param("enable_card_accordion"), "yes"),
            "accordion_default_state" => sanitize_key($request->get_param("accordion_default_state") ?: "closed"),
            "accordion_state_hotel" => sanitize_key($request->get_param("accordion_state_hotel") ?: "closed"),
            "accordion_state_cruise" => sanitize_key($request->get_param("accordion_state_cruise") ?: "open"),
            "accordion_state_transport" => sanitize_key($request->get_param("accordion_state_transport") ?: "closed"),
            "accordion_mobile_collapse" => self::to_yes_no($request->get_param("accordion_mobile_collapse"), "yes"),
            "accordion_label" => sanitize_text_field($request->get_param("accordion_label") ?: "Details, Specs & Schedule"),
            "show_live_price_delta" => self::to_yes_no($request->get_param("show_live_price_delta"), "yes"),
            "sync_fluent_form" => self::to_yes_no($request->get_param("sync_fluent_form"), "yes"),
            "dispatch_custom_events" => self::to_yes_no($request->get_param("dispatch_custom_events"), "yes"),
        ];

        $enr = self::build_enriched_timeline($tour_id, $rate_id, $adults, $currency);
        $resp = [
            "status" => "ok",
            "version" => "v5",
            "tour_id" => $tour_id,
            "rate_id" => (int)($enr["rate_id"] ?? 0),
            "tier" => (string)($enr["tier"] ?? ""),
            "currency" => (string)($enr["currency"] ?? $currency),
            "fx_usd_to_target" => (float)($enr["fx_usd_to_target"] ?? 1.0),
            "adults" => $adults,
            "base_pricing" => $enr["base_pricing"] ?? ["available" => false, "base_total" => 0.0],
            "layout_mode" => $layout,
            "core_stages_count" => (int)($enr["core_stages_count"] ?? 0),
            "road_injections_count" => count((array)($enr["injections"]["road_transfers"] ?? [])),
            "service_injections_count" => count((array)($enr["injections"]["services"] ?? [])),
            "accordion_policy" => [
                "hotel" => $opts["accordion_state_hotel"],
                "cruise" => $opts["accordion_state_cruise"],
                "transport" => $opts["accordion_state_transport"],
                "mobile_collapse" => $opts["accordion_mobile_collapse"] === "yes",
            ],
        ];
        if ($format === "both" || $format === "html") {
            $resp["html"] = self::render_interactive_html($tour_id, $rate_id, $opts, $enr);
        }
        if ($format === "both" || $format === "json") {
            $resp["data"] = $enr;
        }
        return rest_ensure_response($resp);
    }

    public static function get_jetengine_listing_options() {
        $opts = ["" => "Built-in Layered Card (Default)"];
        $posts = get_posts([
            "post_type" => "jet-engine",
            "post_status" => "publish",
            "posts_per_page" => 80,
            "orderby" => "title",
            "order" => "ASC",
            "suppress_filters" => true,
        ]);
        foreach ((array)$posts as $p) {
            $opts[(string)$p->ID] = "#" . $p->ID . " — " . $p->post_title;
        }
        return $opts;
    }

    public static function filter_wpml_strict(array $ids, string $post_type): array {
        $cur_lang = apply_filters("wpml_current_language", null);
        if (!$cur_lang) {
            return array_values(array_unique(array_map("intval", $ids)));
        }
        $out = [];
        $seen_trids = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id <= 0) continue;
            $el_lang = apply_filters("wpml_element_language_code", null, [
                "element_id" => $id,
                "element_type" => $post_type,
            ]);
            if ($el_lang && $el_lang !== $cur_lang) continue;
            $trid = apply_filters("wpml_element_trid", null, $id, "post_" . $post_type);
            if ($trid && isset($seen_trids[$trid])) continue;
            if ($trid) $seen_trids[$trid] = true;
            $out[] = $id;
        }
        return $out;
    }

    private static function format_delta_label(bool $is_base, bool $cost_available, ?float $delta, string $currency, string $fallback): string {
        if ($is_base) {
            return "Base Included";
        }
        if ($cost_available && $delta !== null) {
            if (abs($delta) < 0.005) {
                return "0.00 " . $currency;
            }
            $sign = $delta > 0 ? "+" : "-";
            return $sign . number_format(abs($delta), 2) . " " . $currency;
        }
        return $fallback;
    }

    public static function build_timeline_stages($tour_id, $rate_id = 0, $adults = 2, $currency = "USD", &$meta_out = null) {
        $tour_id = (int)$tour_id;
        $adults = max(1, (int)$adults);
        $currency = strtoupper(trim((string)$currency)) ?: "USD";
        if ($tour_id <= 0 || !class_exists("MAD4B_Package_Ops_Control_V1")) {
            return [];
        }
        $rate_id = (int)$rate_id;
        if ($rate_id <= 0) {
            global $wpdb;
            $rate_id = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='related_tour_id' AND pm.meta_value=%d WHERE p.post_type='tour-rates' AND p.post_status='publish' ORDER BY p.ID ASC LIMIT 1",
                $tour_id
            ));
        }

        $pkg_term_id = $rate_id > 0 ? (int)get_post_meta($rate_id, "related_package_term_id", true) : 0;
        $rate_hotels = $rate_id > 0 ? (array)get_post_meta($rate_id, "related_properties_id", true) : [];
        $rate_cruises = $rate_id > 0 ? (array)get_post_meta($rate_id, "_mad4b_cruise_stage_property_ids_v1", true) : [];

        $data = MAD4B_Package_Ops_Control_V1::hotel_alternatives_public($tour_id, $rate_id, $adults, $currency);
        $fx = isset($data["fx_usd_to_target"]) && (float)$data["fx_usd_to_target"] > 0 ? (float)$data["fx_usd_to_target"] : 1.0;
        $eff_currency = !empty($data["currency"]) ? (string)$data["currency"] : $currency;
        if (is_array($meta_out)) {
            $meta_out["rate_id"] = $rate_id;
            $meta_out["currency"] = $eff_currency;
            $meta_out["fx_usd_to_target"] = $fx;
            $meta_out["adults"] = $adults;
        }

        $item_map = [];
        foreach ((array)($data["items"] ?? []) as $it) {
            if (!empty($it["property_id"])) {
                $item_map[(int)$it["property_id"]] = $it;
            }
        }
        $stages = isset($data["stages"]) && is_array($data["stages"]) ? $data["stages"] : [];
        $kind_labels = [
            "hotel" => "Hotel",
            "cruise" => "Nile Cruise",
            "sleeper_train" => "Transport",
            "domestic_flight" => "Flight",
            "road_transfer" => "Transfer",
            "addon" => "Add-on",
        ];

        $timeline = [];
        foreach ($stages as $idx => $st) {
            $kind = (string)($st["lodging_kind"] ?? "hotel");
            $stage_key = sanitize_key((string)($st["stage_key"] ?? ("stage-" . ($idx + 1))));
            $dest = (string)($st["destination"] ?? ($kind_labels[$kind] ?? $kind));
            $nights = (int)($st["nights"] ?? 0);
            $board = (string)($st["board"] ?? "");
            $options = [];

            if ($kind === "sleeper_train") {
                $raw_tids = MAD4B_Package_Ops_Control_V1::qualify_stage_transportations($stage_key, (int)$idx, $pkg_term_id, $kind);
                $tids = self::filter_wpml_strict($raw_tids, "transportations");
                foreach ($tids as $tid) {
                    $ttitle = html_entity_decode(get_the_title($tid), ENT_QUOTES, "UTF-8");
                    $op = trim((string)get_post_meta($tid, "trans_train_operator", true));
                    $dep = trim((string)get_post_meta($tid, "trans_departure_time", true));
                    $arr = trim((string)get_post_meta($tid, "trans_arrival_time", true));
                    $thumb = get_the_post_thumbnail_url($tid, "medium_large") ?: (get_the_post_thumbnail_url($tid, "large") ?: "");
                    $options[] = [
                        "id" => $tid,
                        "post_type" => "transportations",
                        "title" => $ttitle,
                        "thumb" => $thumb,
                        "gallery" => $thumb ? [$thumb] : [],
                        "badge" => $op !== "" ? $op : "Schedule Ref",
                        "delta_selling" => null,
                        "is_base" => false,
                        "cost_available" => false,
                        "specs" => array_values(array_filter([$dep ? ("Dep " . $dep) : "", $arr ? ("Arr " . $arr) : ""])),
                        "amenities" => [],
                        "featured" => false,
                    ];
                }
            } else {
                $pinned = ($kind === "cruise") ? $rate_cruises : ($kind === "hotel" ? $rate_hotels : []);
                $raw_pids = MAD4B_Package_Ops_Control_V1::qualify_stage_properties($kind, $dest, $pkg_term_id, $pinned);
                $pids = self::filter_wpml_strict($raw_pids, "properties");
                foreach ($pids as $pid) {
                    $card = method_exists("MAD4B_Package_Ops_Control_V1", "get_reusable_unit_property_card_data")
                        ? MAD4B_Package_Ops_Control_V1::get_reusable_unit_property_card_data($pid)
                        : [];
                    $it = $item_map[$pid] ?? [];
                    $is_base = !empty($it["is_base"]);
                    $cost_avail = !empty($it["cost_available"]);
                    $delta_val = (isset($it["delta_selling"]) && is_numeric($it["delta_selling"])) ? (float)$it["delta_selling"] : null;
                    $badge = self::format_delta_label($is_base, $cost_avail, $delta_val, $eff_currency, $kind_labels[$kind] ?? "Option");
                    $options[] = [
                        "id" => $pid,
                        "post_type" => "properties",
                        "title" => html_entity_decode(get_the_title($pid), ENT_QUOTES, "UTF-8"),
                        "thumb" => get_the_post_thumbnail_url($pid, "medium_large") ?: (get_the_post_thumbnail_url($pid, "large") ?: ""),
                        "gallery" => !empty($card["gallery_urls"]) ? array_slice(self::upgrade_gallery_to_hd((array)$card["gallery_urls"]), 0, 6) : [],
                        "badge" => $badge,
                        "delta_selling" => $delta_val,
                        "is_base" => $is_base,
                        "cost_available" => $cost_avail,
                        "specs" => !empty($card["specs"]) ? (array)$card["specs"] : [],
                        "amenities" => !empty($card["amenities"]) ? array_slice((array)$card["amenities"], 0, 4) : [],
                        "featured" => !empty($card["featured"]),
                    ];
                }
            }

            $timeline[] = [
                "order" => $idx + 1,
                "rate_id" => $rate_id,
                "stage_key" => $stage_key,
                "kind" => $kind,
                "type_label" => $kind_labels[$kind] ?? ucfirst(str_replace("_", " ", $kind)),
                "destination" => $dest,
                "nights" => $nights,
                "board" => $board,
                "options" => $options,
            ];
        }
        return $timeline;
    }

    public static function render_jetengine_listing_item($listing_id, $post_id) {
        $listing_id = (int)$listing_id;
        $post_id = (int)$post_id;
        if ($listing_id <= 0 || $post_id <= 0) return "";
        if (function_exists("jet_engine") && isset(jet_engine()->frontend)) {
            $post = get_post($post_id);
            if ($post) {
                $prev = $GLOBALS["post"] ?? null;
                $GLOBALS["post"] = $post;
                setup_postdata($post);
                $html = jet_engine()->frontend->get_listing_item_content($listing_id);
                if ($prev) {
                    $GLOBALS["post"] = $prev;
                    setup_postdata($prev);
                } else {
                    wp_reset_postdata();
                }
                return is_string($html) ? $html : "";
            }
        }
        return "";
    }

    public static function resolve_base_tour_price(int $rate_id, int $adults, string $target_currency, float $fx_usd_to_target = 1.0): array {
        $adults = max(1, $adults);
        $target_currency = strtoupper(trim($target_currency)) ?: "USD";
        if ($rate_id <= 0) {
            return ["available" => false, "unit_price" => 0.0, "base_total" => 0.0, "occupancy" => "double", "source" => "none", "currency" => $target_currency];
        }
        $rate_curr = strtoupper(trim((string)get_post_meta($rate_id, "base_currency", true))) ?: "USD";
        if ($adults === 1) {
            $occ = "single";
            $sale = get_post_meta($rate_id, "single_sale_price", true);
            $reg  = get_post_meta($rate_id, "single_price", true);
        } elseif ($adults >= 3) {
            $occ = "triple";
            $sale = get_post_meta($rate_id, "triple_sale_price", true);
            $reg  = get_post_meta($rate_id, "triple_price", true);
            if (!is_numeric($sale) && !is_numeric($reg)) {
                $occ = "double";
                $sale = get_post_meta($rate_id, "double_sale_price", true);
                $reg  = get_post_meta($rate_id, "double_price", true);
            }
        } else {
            $occ = "double";
            $sale = get_post_meta($rate_id, "double_sale_price", true);
            $reg  = get_post_meta($rate_id, "double_price", true);
        }

        $used_sale = (is_numeric($sale) && (float)$sale > 0);
        $raw_unit = $used_sale ? (float)$sale : (is_numeric($reg) ? (float)$reg : 0.0);
        if ($raw_unit <= 0) {
            return ["available" => false, "unit_price" => 0.0, "base_total" => 0.0, "occupancy" => $occ, "source" => "missing_rate_meta", "currency" => $target_currency];
        }

        $mult = 1.0;
        if ($rate_curr === "USD" && $target_currency !== "USD" && $fx_usd_to_target > 0) {
            $mult = $fx_usd_to_target;
        }
        $unit = round($raw_unit * $mult, 2);
        $total = round($unit * $adults, 2);
        return [
            "available" => true,
            "unit_price" => $unit,
            "base_total" => $total,
            "occupancy" => $occ,
            "source" => "tour-rates:{$rate_id}:" . ($used_sale ? "{$occ}_sale_price" : "{$occ}_price"),
            "rate_currency" => $rate_curr,
            "currency" => $target_currency,
        ];
    }

    public static function build_enriched_timeline($tour_id, $rate_id = 0, $adults = 2, $currency = "USD") {
        $tour_id = (int)$tour_id;
        $meta = [];
        $stages = self::build_timeline_stages($tour_id, $rate_id, $adults, $currency, $meta);
        $eff_rate_id = !empty($stages[0]["rate_id"]) ? (int)$stages[0]["rate_id"] : (int)($meta["rate_id"] ?? $rate_id);
        $eff_currency = (string)($meta["currency"] ?? $currency ?: "USD");
        $fx = (float)($meta["fx_usd_to_target"] ?? 1.0);
        $eff_adults = max(1, (int)($meta["adults"] ?? $adults));
        $pkg_term_id = $eff_rate_id > 0 ? (int)get_post_meta($eff_rate_id, "related_package_term_id", true) : 0;

        $road_injections = [];
        $service_injections = [];
        $tier = "";

        if ($tour_id > 0 && class_exists("MAD4B_Package_Ops_Control_V1") && method_exists("MAD4B_Package_Ops_Control_V1", "resolve_tour_context_services")) {
            $ctx = MAD4B_Package_Ops_Control_V1::resolve_tour_context_services($tour_id, $pkg_term_id);
            $tier = (string)($ctx["tier"] ?? "");

            // Additive injection #1: Road Transfers (Point-to-Point)
            foreach ((array)($ctx["road_transfer_stages"] ?? []) as $rs) {
                $rkey = (string)($rs["stage_key"] ?? "");
                $ropts = [];
                foreach ((array)($rs["options"] ?? []) as $ro) {
                    $rtid = (int)($ro["transport_id"] ?? 0);
                    if ($rtid > 0) {
                        $ok = self::filter_wpml_strict([$rtid], "transportations");
                        if (empty($ok)) continue;
                    }
                    $ropts[] = [
                        "id" => $rtid,
                        "title" => (string)($ro["title"] ?? "Private Transfer"),
                        "type" => (string)($ro["type"] ?? "road-transfer"),
                    ];
                }
                if (!empty($ropts)) {
                    $road_injections[] = [
                        "role" => "transfer_injection",
                        "placement" => "inline_additive",
                        "stage_key" => $rkey,
                        "label" => (string)($rs["label"] ?? "Road Transfer"),
                        "badge" => (string)($rs["badge"] ?? "Road Transfer"),
                        "options" => $ropts,
                    ];
                }
            }

            // Additive injection #2: Included & Optional Services
            foreach ((array)($ctx["optional_services"] ?? []) as $os) {
                $price_usd = (float)($os["price_usd"] ?? 0);
                $service_injections[] = [
                    "role" => "service_injection",
                    "placement" => "inline_additive",
                    "key" => (string)($os["key"] ?? ""),
                    "post_id" => (int)($os["post_id"] ?? 0),
                    "label" => (string)($os["label"] ?? ""),
                    "category" => (string)($os["category"] ?? "service"),
                    "inclusion_mode" => (string)($os["inclusion_mode"] ?? "optional"),
                    "price_usd" => $price_usd,
                    "price_target" => round($price_usd * $fx, 2),
                    "price_label" => (string)($os["price_label"] ?? "On confirmation"),
                    "charge_basis" => (string)($os["charge_basis"] ?? "per_group"),
                ];
            }
        }

        $base_pricing = self::resolve_base_tour_price($eff_rate_id, $eff_adults, $eff_currency, $fx);

        return [
            "tour_id" => $tour_id,
            "rate_id" => $eff_rate_id,
            "tier" => $tier,
            "currency" => $eff_currency,
            "fx_usd_to_target" => $fx,
            "adults" => $eff_adults,
            "base_pricing" => $base_pricing,
            "core_stages_count" => count($stages),
            "stages" => $stages,
            "injections" => [
                "mode" => "additive_only",
                "road_transfers" => $road_injections,
                "services" => $service_injections,
            ],
        ];
    }

    private static function resolve_stage_accordion_open(string $kind, array $opts): bool {
        $fallback = ($opts["accordion_default_state"] ?? "closed") === "open";
        if ($kind === "hotel") {
            return ($opts["accordion_state_hotel"] ?? ($fallback ? "open" : "closed")) === "open";
        }
        if ($kind === "cruise") {
            return ($opts["accordion_state_cruise"] ?? "open") === "open";
        }
        if (in_array($kind, ["sleeper_train", "domestic_flight", "road_transfer"], true)) {
            return ($opts["accordion_state_transport"] ?? ($fallback ? "open" : "closed")) === "open";
        }
        return $fallback;
    }

    public static function get_inline_assets(): string {
        $css = "<style id=\"mad4b-tl-v5-css\">"
            . ".mad4b-tl-v4{position:relative;padding-inline-start:32px;margin:14px 0;font-family:inherit;box-sizing:border-box}"
            . ".mad4b-tl-v4 *{box-sizing:border-box}"
            . ".mad4b-tl-v4:before{content:\"\";position:absolute;inset-inline-start:12px;top:8px;bottom:8px;width:2px;background:var(--mad4b-tl-rail,#cbd5e1)}"
            . ".mad4b-tl-v2-item{position:relative;margin-bottom:14px;padding:12px 14px;border:1px solid #d7e0e8;border-radius:14px;background:#f8fafc;box-shadow:0 1px 4px rgba(15,46,74,.05)}"
            . ".mad4b-tl-v2-node{position:absolute;inset-inline-start:-32px;top:14px;width:24px;height:24px;border-radius:999px;background:var(--mad4b-tl-accent,#0f2e4a);color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;box-shadow:0 0 0 4px #fff}"
            . ".mad4b-tl-v2-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px;flex-wrap:wrap}"
            . ".mad4b-tl-v2-head>strong{font-size:13.5px;color:#0f2e4a;line-height:1.3}"
            . ".mad4b-tl-v2-right{display:flex;align-items:center;gap:6px;flex-wrap:nowrap}"
            . ".mad4b-tl-v2-badge{font-size:10px;font-weight:700;padding:3px 8px;border-radius:999px;background:#e2e8f0;color:#0f2e4a;text-transform:uppercase;letter-spacing:.03em;white-space:nowrap;line-height:1.2}"
            . ".mad4b-tl-v2-cnt{font-size:10.5px;font-weight:700;color:#475569;white-space:nowrap}"
            . ".mad4b-tl-v2-nav{display:inline-flex;align-items:center;gap:4px}"
            . ".mad4b-tl-v4 .mad4b-tl-v2-nav button{width:28px!important;min-width:28px!important;height:28px!important;min-height:28px!important;padding:0!important;margin:0!important;border:1px solid #cbd5e1!important;background:#fff!important;border-radius:6px!important;cursor:pointer;font-weight:700!important;font-size:16px!important;color:#0f2e4a!important;line-height:1!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;box-shadow:none!important;text-transform:none!important}"
            . ".mad4b-tl-v4 .mad4b-tl-v2-nav button:hover{background:#0f2e4a!important;color:#fff!important;border-color:#0f2e4a!important}"
            . ".mad4b-tl-v2-track.is-slider{display:flex;gap:10px;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:8px;scrollbar-width:thin}"
            . ".mad4b-tl-v2-track.is-slider>.mad4b-tl-v2-card{flex:0 0 250px;scroll-snap-align:start}"
            . ".mad4b-tl-v2-track.is-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:10px}"
            . ".mad4b-tl-v2-card{background:#fff;border:1px solid #d7e0e8;border-radius:10px;overflow:hidden;display:flex;flex-direction:column;transition:border-color .15s,box-shadow .15s}"
            . ".mad4b-tl-v2-card.is-selected,.mad4b-tl-v2-card:has(.mad4b-tl-v4-radio:checked){border-color:var(--mad4b-tl-accent,#0f2e4a)!important;box-shadow:0 2px 10px rgba(15,46,74,.16)}"
            . ".mad4b-tl-v2-cardhead{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:9px 10px;margin:0!important;font-size:12.5px;font-weight:700;color:#0f2e4a!important;background:#fff;cursor:pointer;line-height:1.3}"
            . ".mad4b-tl-v2-cardhead>span{flex:1;min-width:0;color:inherit!important}"
            . ".mad4b-tl-v2-card{cursor:pointer}"
            . ".mad4b-tl-v2-card:hover:not(.is-selected){border-color:#0284c7!important}"
            . ".mad4b-tl-v2-cardhead>input[type=radio]{order:-1;flex:0 0 auto;margin:0!important;accent-color:#0f2e4a;cursor:pointer;width:17px;height:17px}"
            . ".mad4b-tl-v2-cardhead>span{order:0;flex:1;min-width:0;color:inherit!important}"
            . ".mad4b-tl-v23-galwrap{position:relative;background:#0f172a08}"
            . ".mad4b-tl-v23-galwrap .mad4b-tl-v2-gal img{cursor:pointer}"
            . ".mad4b-tl-v4 .mad4b-tl-v23-galwrap>.mad4b-tl-v16-pqv{position:absolute!important;top:6px!important;inset-inline-end:6px!important;z-index:4!important;width:26px!important;min-width:26px!important;height:26px!important;min-height:26px!important;border-radius:999px!important;background:rgba(255,255,255,.92)!important;border:1px solid rgba(15,46,74,.22)!important;box-shadow:0 2px 6px rgba(15,23,42,.22)!important;font-size:12px!important;backdrop-filter:blur(4px)}"
            . ".mad4b-tl-v4 .mad4b-tl-v23-galwrap>.mad4b-tl-v16-pqv:hover{background:#0f2e4a!important;color:#fff!important;border-color:#0f2e4a!important}"
            . ".mad4b-tl-v2-card.is-selected .mad4b-tl-v2-cardhead,.mad4b-tl-v2-card:has(.mad4b-tl-v4-radio:checked) .mad4b-tl-v2-cardhead{background:var(--mad4b-tl-accent,#0f2e4a)!important;color:#ffffff!important}"
            . ".mad4b-tl-v2-card.is-selected .mad4b-tl-v2-cardhead>span,.mad4b-tl-v2-card:has(.mad4b-tl-v4-radio:checked) .mad4b-tl-v2-cardhead>span{color:#ffffff!important}"
            . ".mad4b-tl-v2-card.is-selected .mad4b-tl-v2-cardhead>input[type=radio],.mad4b-tl-v2-card:has(.mad4b-tl-v4-radio:checked) .mad4b-tl-v2-cardhead>input[type=radio]{accent-color:#38bdf8}"
            . ".mad4b-tl-v2-gal{display:flex;gap:3px;overflow-x:auto;background:#0f172a08}.mad4b-tl-v2-gal img{height:112px;width:100%;object-fit:cover;flex:0 0 100%;display:block}"
            . ".mad4b-tl-v2-acc{border-top:1px solid #e2e8f0;font-size:11px;color:#334155}"
            . ".mad4b-tl-v2-acc>summary{padding:6px 10px;cursor:pointer;font-weight:600;list-style:none;display:flex;align-items:center;gap:5px;color:#1e293b}"
            . ".mad4b-tl-v2-acc>summary::-webkit-details-marker{display:none}"
            . ".mad4b-tl-v2-acc>summary:before{content:\"▸\";font-size:10px;color:#64748b;transition:transform .15s}"
            . ".mad4b-tl-v2-acc[open]>summary:before{content:\"▾\"}"
            . ".mad4b-tl-v2-meta{padding:6px 10px 8px;display:flex;flex-wrap:wrap;gap:4px;font-size:10px}"
            . ".mad4b-tl-v10-badges{display:flex;flex-wrap:wrap;gap:4px;padding:7px 10px 6px;background:#fff;border-top:1px solid #f1f5f9}"
            . ".mad4b-tl-v2-pill{padding:2.5px 7px;border-radius:999px;background:#f1f5f9;border:1px solid #e2e8f0;color:#334155;font-weight:600;font-size:10px;line-height:1.25;white-space:nowrap}"
            . ".mad4b-tl-v2-pill.is-price-neg{background:#dcfce7;border-color:#86efac;color:#166534;font-weight:700}"
            . ".mad4b-tl-v2-pill.is-price-pos{background:#fef3c7;border-color:#fcd34d;color:#92400e;font-weight:700}"
            . ".mad4b-tl-v2-pill.is-on-confirm{background:#f0f9ff;border-color:#7dd3fc;color:#0369a1;font-weight:700}"
            . ".mad4b-tl-v2-pill.is-price-base{background:#f0f9ff;border-color:#bae6fd;color:#0369a1;font-weight:700}"
            . ".mad4b-tl-v2-pill.is-included{background:#ecfdf5!important;color:#065f46!important;border-color:#a7f3d0!important;font-weight:600!important}"
            . ".mad4b-tl-v11-addon-card.is-transfer-card,.mad4b-tl-v11-addon-card.is-included-card{background:#e8edf3!important;border:1px solid #cbd5e1!important;box-shadow:none!important;cursor:default!important}"
            . ".mad4b-tl-v11-addon-card.is-transfer-card:hover,.mad4b-tl-v11-addon-card.is-included-card:hover{border-color:#94a3b8!important;box-shadow:none!important}"
            . ".mad4b-tl-v11-addon-card:has(.mad4b-tl-v4-radio:checked){background:#f0fdf4!important;border-color:#16a34a!important;box-shadow:0 2px 8px rgba(22,163,74,.16)!important}"
            . ".mad4b-tl-v8-ctx-badge.is-included-badge{background:#ecfdf5!important;color:#065f46!important;border:1px solid #a7f3d0!important;font-weight:600!important;letter-spacing:.02em!important}"
            . ".mad4b-tl-v18-sec{padding:6px 10px 8px;display:flex;flex-direction:column;gap:5px}"
            . ".mad4b-tl-v18-sec+.mad4b-tl-v18-sec{border-top:1px dashed #cbd5e1;background:#f8fafc}"
            . ".mad4b-tl-v18-sec-title{font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#475569}"
            . ".mad4b-tl-v18-am-list{list-style:none!important;margin:0!important;padding:0!important;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px}"
            . ".mad4b-tl-v18-am-item{display:flex;align-items:center;gap:4px;font-size:10px;font-weight:600;color:#065f46;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:6px;padding:3px 5px;line-height:1.2;min-width:0}"
            . ".mad4b-tl-v18-am-item>span.ic{flex:0 0 auto;font-size:11px;line-height:1}"
            . ".mad4b-tl-v18-am-item>span.tx{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}"
            . ".mad4b-tl-v2-pill.is-star{background:#fff7ed;border-color:#fed7aa;color:#c2410c;font-weight:700}"
            . ".mad4b-tl-v2-pill.is-rate-unit{background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8;font-weight:700;text-transform:uppercase;letter-spacing:.02em}"
            . ".mad4b-tl-v2-pill.is-rate-seasonal{background:#f5f3ff;border-color:#ddd6fe;color:#6d28d9;font-weight:700;text-transform:uppercase;letter-spacing:.02em}"
            . ".mad4b-tl-v2-pill.is-rate-fallback{background:#fef3c7;border-color:#fde68a;color:#92400e;font-weight:700;text-transform:uppercase;letter-spacing:.02em}"
            . ".mad4b-tl-v12-sched{display:flex;flex-direction:column;gap:4px;padding:6px 10px 8px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:10.5px;color:#1e293b}"
            . ".mad4b-tl-v12-sched-row{display:flex;justify-content:space-between;gap:8px;align-items:center}"
            . ".mad4b-tl-v12-sched-lbl{color:#64748b;font-weight:600;white-space:nowrap}"
            . ".mad4b-tl-v12-sched-val{color:#0f2e4a;font-weight:700;text-align:end}"
            . ".mad4b-tl-v22-stops-acc>summary{font-size:10.5px;color:#475569;padding:5px 10px;background:#f8fafc}"
            . ".mad4b-tl-v22-stops-cnt{font-weight:700;color:#0f2e4a}"
            . ".mad4b-tl-v22-stops-body{padding:2px 10px 8px;font-size:10px;line-height:1.45;color:#334155;background:#f8fafc}"
            . ".mad4b-tl-v31-meals-acc>summary{font-size:10.5px;color:#0f2e4a;padding:6px 10px;background:#f8fafc}"
            . ".mad4b-tl-v31-meals-body{padding:4px 10px 8px;background:#f8fafc;display:flex;flex-direction:column;gap:5px}"
            . ".mad4b-tl-v31-meal-row{display:flex;justify-content:space-between;align-items:flex-start;gap:6px;padding:5px 7px;background:#fff;border:1px solid #e2e8f0;border-radius:7px;font-size:10px;line-height:1.35;color:#1e293b}"
            . ".mad4b-tl-v31-meal-row .ml-name{font-weight:600;color:#0f2e4a;flex:1;min-width:0}"
            . ".mad4b-tl-v31-meal-row .ml-tag{font-size:9px;font-weight:700;padding:1.5px 6px;border-radius:999px;white-space:nowrap;flex:0 0 auto;background:#f0f9ff;border:1px solid #bae6fd;color:#0369a1}"
            . ".mad4b-tl-v31-meal-row.is-mand .ml-tag{background:#fef3c7;border-color:#fde68a;color:#92400e}"
            . ".mad4b-tl-v24-stage-acc{display:block;width:100%;background:#ffffff!important;border:1.5px solid #cbd5e1!important;border-inline-start:4px solid var(--mad4b-tl-accent,#0f2e4a)!important;border-radius:12px!important;padding:10px 14px!important;box-shadow:0 2px 8px rgba(15,46,74,.06)!important;transition:border-color .18s,box-shadow .18s,background .18s}"
            . ".mad4b-tl-v24-stage-acc:hover{border-color:#94a3b8!important;box-shadow:0 4px 12px rgba(15,46,74,.10)!important}"
            . ".mad4b-tl-v24-stage-acc[open]{box-shadow:0 6px 18px rgba(15,46,74,.12)!important;border-color:var(--mad4b-tl-accent,#0f2e4a)!important}"
            . ".mad4b-tl-v2-item[data-stage-kind=cruise]>.mad4b-tl-v24-stage-acc{border-inline-start-color:#0e7490!important}"
            . ".mad4b-tl-v2-item[data-stage-kind=cruise]>.mad4b-tl-v24-stage-acc[open]{border-color:#0e7490!important}"
            . ".mad4b-tl-v2-item[data-stage-kind=sleeper_train]>.mad4b-tl-v24-stage-acc,.mad4b-tl-v2-item[data-stage-kind=domestic_flight]>.mad4b-tl-v24-stage-acc{border-inline-start-color:#4338ca!important}"
            . ".mad4b-tl-v2-item[data-stage-kind=sleeper_train]>.mad4b-tl-v24-stage-acc[open],.mad4b-tl-v2-item[data-stage-kind=domestic_flight]>.mad4b-tl-v24-stage-acc[open]{border-color:#4338ca!important}"
            . ".mad4b-tl-v24-stage-acc[open]>.mad4b-tl-v24-stage-body{border-top:1px solid #e2e8f0;padding-top:10px;margin-top:8px}"
            . ".mad4b-tl-v24-stage-sum{list-style:none!important;cursor:pointer;user-select:none;display:flex!important;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px 10px;padding:2px 0;margin:0!important}"
            . ".mad4b-tl-v24-stage-sum::-webkit-details-marker{display:none}"
            . ".mad4b-tl-v24-stage-title{display:flex;align-items:center;gap:9px;min-width:0;flex:1 1 200px}"
            . ".mad4b-tl-v24-stage-chev{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:7px;background:#eff6ff;border:1.5px solid #93c5fd;color:#0f2e4a;font-size:13px;font-weight:800;line-height:1;flex:0 0 auto;box-shadow:0 1px 3px rgba(15,46,74,.10);transition:transform .18s ease,background .18s,color .18s,border-color .18s}"
            . ".mad4b-tl-v24-stage-sum:hover .mad4b-tl-v24-stage-chev{background:#dbeafe;border-color:#0f2e4a}"
            . ".mad4b-tl-v2-item[data-stage-kind=cruise] .mad4b-tl-v24-stage-chev{background:#ecfeff;border-color:#67e8f9;color:#0e7490}"
            . ".mad4b-tl-v2-item[data-stage-kind=cruise]>.mad4b-tl-v24-stage-acc[open]>.mad4b-tl-v24-stage-sum .mad4b-tl-v24-stage-chev{background:#0e7490;border-color:#0e7490;color:#fff}"
            . ".mad4b-tl-v2-item[data-stage-kind=sleeper_train] .mad4b-tl-v24-stage-chev,.mad4b-tl-v2-item[data-stage-kind=domestic_flight] .mad4b-tl-v24-stage-chev{background:#eef2ff;border-color:#a5b4fc;color:#4338ca}"
            . ".mad4b-tl-v2-item[data-stage-kind=sleeper_train]>.mad4b-tl-v24-stage-acc[open]>.mad4b-tl-v24-stage-sum .mad4b-tl-v24-stage-chev,.mad4b-tl-v2-item[data-stage-kind=domestic_flight]>.mad4b-tl-v24-stage-acc[open]>.mad4b-tl-v24-stage-sum .mad4b-tl-v24-stage-chev{background:#4338ca;border-color:#4338ca;color:#fff}"
            . ".mad4b-tl-v24-stage-acc[open]>.mad4b-tl-v24-stage-sum .mad4b-tl-v24-stage-chev{transform:rotate(90deg);background:#0f2e4a;border-color:#0f2e4a;color:#fff}"
            . ".mad4b-tl-v24-stage-picked{display:inline-flex;flex-wrap:wrap;align-items:center;gap:4px;margin-top:4px;padding:3px 9px;border-radius:999px;background:#f0f9ff;border:1px solid #bae6fd;color:#0c4a6e;font-size:11px;line-height:1.3;max-width:100%}"
            . ".mad4b-tl-v24-stage-picked .pk-lbl{font-weight:600;color:#0369a1;text-transform:uppercase;font-size:9.5px;letter-spacing:.03em}"
            . ".mad4b-tl-v24-stage-picked .pk-name{font-weight:700;color:#0f2e4a}"
            . ".mad4b-tl-v24-stage-picked .pk-unit{font-weight:600;color:#0369a1}"
            . ".mad4b-tl-v24-stage-acc:not([open]) .mad4b-tl-v2-nav{display:none!important}"
            . ".mad4b-tl-v24-stage-acc[open]>.mad4b-tl-v24-stage-body{margin-top:8px}"
            . ".mad4b-tl-v24-stage-hint{font-size:10px;font-weight:600;color:#64748b;margin-inline-start:2px}"
            . ".mad4b-tl-v24-stage-acc[open]>.mad4b-tl-v24-stage-sum .mad4b-tl-v24-stage-hint{display:none}"
            . ".mad4b-tl-v2-pill.is-amenity{background:#ecfdf5;border-color:#a7f3d0;color:#047857;font-weight:600}"
            . ".mad4b-tl-v2-pill.is-spec{background:#f1f5f9;border-color:#e2e8f0;color:#334155;font-weight:600}"
            . ".mad4b-tl-v2-pill.is-featured{background:#fef9c3;border-color:#fde047;color:#854d0e;font-weight:700}"
            . ".mad4b-tl-v2-item[data-stage-kind=cruise] .mad4b-tl-v2-node{background:#0e7490!important}"
            . ".mad4b-tl-v2-item[data-stage-kind=cruise] .mad4b-tl-v2-badge{background:#cffafe;color:#155e75}"
            . ".mad4b-tl-v2-item[data-stage-kind=sleeper_train] .mad4b-tl-v2-node,.mad4b-tl-v2-item[data-stage-kind=domestic_flight] .mad4b-tl-v2-node{background:#4338ca!important}"
            . ".mad4b-tl-v2-item[data-stage-kind=sleeper_train] .mad4b-tl-v2-badge,.mad4b-tl-v2-item[data-stage-kind=domestic_flight] .mad4b-tl-v2-badge{background:#e0e7ff;color:#3730a3}"
            . ".mad4b-tl-v2-item[data-stage-kind=hotel] .mad4b-tl-v2-badge{background:#dbeafe;color:#1e40af}"
            . ".mad4b-tl-v8-ctx-badge.is-transfer{background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd}"
            . ".mad4b-tl-v8-ctx-badge.is-addon{background:#fef3c7;color:#92400e;border:1px solid #fde68a}"
            . ".mad4b-tl-v8-ctx-badge.is-visa{background:#f3e8ff;color:#6b21a8;border:1px solid #d8b4fe}"
            . ".mad4b-tl-v11-unit-wrap{padding:6px 10px 8px;background:#f8fafc;border-top:1px solid #e2e8f0;display:flex;flex-direction:column;gap:4px}"
            . ".mad4b-tl-v11-unit-lbl{font-size:10px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.03em}"
            . ".mad4b-tl-v11-unit-select{width:100%;padding:5px 7px!important;font-size:11px!important;font-weight:600;color:#0f2e4a;background:#fff;border:1px solid #cbd5e1;border-radius:6px;line-height:1.25}"
            . ".mad4b-tl-v13-units-strip{display:flex;gap:6px;overflow-x:auto;padding-bottom:3px;scrollbar-width:thin}"
            . ".mad4b-tl-v13-ucard{flex:0 0 185px;display:flex;align-items:center;gap:7px;padding:5px 7px;margin:0!important;background:#fff;border:1px solid #cbd5e1;border-radius:8px;cursor:pointer;position:relative;transition:border-color .15s,box-shadow .15s}"
            . ".mad4b-tl-v13-ucard:hover{border-color:#0284c7}"
            . ".mad4b-tl-v13-ucard.is-unit-selected,.mad4b-tl-v13-ucard:has(.mad4b-tl-v4-radio:checked){border-color:#0f2e4a!important;background:#eff6ff;box-shadow:0 1px 6px rgba(15,46,74,.14)}"
            . ".mad4b-tl-v13-ucard input[type=radio]{position:absolute;opacity:0;pointer-events:none;width:1px;height:1px}"
            . ".mad4b-tl-v13-uthumb{flex:0 0 42px;width:42px;height:36px;border-radius:5px;overflow:hidden;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-size:14px}"
            . ".mad4b-tl-v13-uthumb img{width:100%;height:100%;object-fit:cover;display:block}"
            . ".mad4b-tl-v13-ubody{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}"
            . ".mad4b-tl-v13-uname{font-size:10.5px;font-weight:700;color:#0f2e4a;line-height:1.2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}"
            . ".mad4b-tl-v13-usub{font-size:9.5px;color:#475569;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}"
            . ".mad4b-tl-v13-ucard{flex:0 0 215px!important;flex-direction:column!important;align-items:stretch!important;gap:5px!important;padding:6px 8px!important}"
            . ".mad4b-tl-v15-utop{display:flex;align-items:center;gap:7px;min-width:0}"
            . ".mad4b-tl-v15-upills{display:flex;flex-wrap:wrap;gap:3px;padding-top:3px;border-top:1px dashed #e2e8f0}"
            . ".mad4b-tl-v15-upill{font-size:9px;font-weight:600;padding:1.5px 5px;border-radius:999px;background:#f1f5f9;border:1px solid #e2e8f0;color:#334155;white-space:nowrap}"
            . ".mad4b-tl-v15-upill.is-am{background:#ecfdf5;border-color:#a7f3d0;color:#047857}"
            . ".mad4b-tl-v15-mrates-note{font-size:10px;color:#64748b;margin-top:-6px;margin-bottom:10px}"
            . ".mad4b-tl-v4 .mad4b-tl-v13-qv-btn{flex:0 0 auto;width:22px!important;min-width:22px!important;height:22px!important;min-height:22px!important;padding:0!important;margin:0!important;border:1px solid #cbd5e1!important;border-radius:5px!important;background:#fff!important;color:#0f2e4a!important;font-size:11px!important;line-height:1!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;cursor:pointer;box-shadow:none!important}"
            . ".mad4b-tl-v4 .mad4b-tl-v13-qv-btn:hover{background:#0f2e4a!important;color:#fff!important;border-color:#0f2e4a!important}"
            . ".mad4b-tl-v13-modal{position:fixed;inset:0;z-index:999999;background:rgba(15,23,42,.62);display:none;align-items:center;justify-content:center;padding:16px}"
            . ".mad4b-tl-v13-modal.is-open{display:flex}"
            . ".mad4b-tl-v13-dialog{width:100%;max-width:560px;max-height:90vh;overflow-y:auto;background:#fff;border-radius:14px;box-shadow:0 20px 50px rgba(0,0,0,.35);padding:16px 18px;position:relative;color:#0f2e4a}"
            . ".mad4b-tl-v13-close{position:absolute;top:12px;inset-inline-end:12px;width:30px!important;min-width:30px!important;height:30px!important;min-height:30px!important;padding:0!important;border-radius:999px!important;border:1px solid #cbd5e1!important;background:#f8fafc!important;color:#0f2e4a!important;font-size:16px!important;cursor:pointer;display:inline-flex!important;align-items:center!important;justify-content:center!important;line-height:1!important}"
            . ".mad4b-tl-v13-mtitle{font-size:16px;font-weight:800;margin:0 36px 8px 0;color:#0f2e4a;line-height:1.3}"
            . ".mad4b-tl-v13-mgal{display:flex;gap:8px;overflow-x:auto;scroll-snap-type:x mandatory;margin:8px 0 12px;padding-bottom:6px}"
            . ".mad4b-tl-v13-mgal img{flex:0 0 100%;height:240px;object-fit:cover;border-radius:10px;scroll-snap-align:start;background:#f1f5f9}"
            . ".mad4b-tl-v13-mpills{display:flex;flex-wrap:wrap;gap:5px;margin:8px 0 12px}"
            . ".mad4b-tl-v13-mrates{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:10px 0 14px}"
            . ".mad4b-tl-v13-mrate{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:7px;text-align:center}"
            . ".mad4b-tl-v13-mrate small{display:block;font-size:10px;color:#64748b;font-weight:600}"
            . ".mad4b-tl-v13-mrate strong{font-size:13px;color:#0f2e4a}"
            . ".mad4b-tl-v13-mcta{width:100%;padding:10px 14px!important;border-radius:9px!important;border:0!important;background:#0f2e4a!important;color:#fff!important;font-size:13px!important;font-weight:700!important;cursor:pointer}"
            . ".mad4b-tl-v2-track.is-slider,.mad4b-tl-v2-gal,.mad4b-tl-v13-units-strip,.mad4b-tl-v13-mgal{cursor:grab;touch-action:pan-y;-webkit-overflow-scrolling:touch;user-select:none}"
            . ".mad4b-tl-is-dragging{cursor:grabbing!important;scroll-snap-type:none!important;user-select:none!important}"
            . ".mad4b-tl-v2-gal img,.mad4b-tl-v13-uthumb img,.mad4b-tl-v13-mgal img{-webkit-user-drag:none;user-drag:none;pointer-events:none}"
            . ".mad4b-tl-v14-gal-note{display:inline-flex;align-items:center;gap:4px;font-size:10.5px;font-weight:500;color:#475569;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:6px;padding:3px 8px;margin-bottom:8px}"
            . ".mad4b-tl-v14-mgal-wrap{position:relative}"
            . ".mad4b-tl-v14-mnav{position:absolute;top:50%;transform:translateY(-50%);width:30px!important;min-width:30px!important;height:30px!important;min-height:30px!important;padding:0!important;border-radius:999px!important;border:1px solid rgba(15,46,74,.2)!important;background:rgba(255,255,255,.92)!important;color:#0f2e4a!important;font-size:17px!important;font-weight:700!important;line-height:1!important;cursor:pointer;display:inline-flex!important;align-items:center!important;justify-content:center!important;z-index:2;box-shadow:0 2px 6px rgba(0,0,0,.18)}"
            . ".mad4b-tl-v14-mnav.is-prev{left:8px}.mad4b-tl-v14-mnav.is-next{right:8px}"
            . ".mad4b-tl-v11-addon-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px;margin-top:4px}"
            . ".mad4b-tl-v11-addon-card{display:flex;gap:9px;align-items:center;padding:7px 9px;margin:0!important;background:#fff;border:1px solid #d7e0e8;border-radius:10px;cursor:pointer;transition:border-color .15s,box-shadow .15s}"
            . ".mad4b-tl-v11-addon-card:hover{border-color:#0284c7;box-shadow:0 2px 8px rgba(2,132,199,.12)}"
            . ".mad4b-tl-v11-addon-card:has(.mad4b-tl-v4-radio:checked){border-color:#0f2e4a;background:#f0f9ff;box-shadow:0 2px 8px rgba(15,46,74,.14)}"
            . ".mad4b-tl-v11-addon-media{flex:0 0 58px;width:58px;height:52px;border-radius:7px;overflow:hidden;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-size:20px;color:#0f2e4a}"
            . ".mad4b-tl-v11-addon-media img{width:100%;height:100%;object-fit:cover;display:block}"
            . ".mad4b-tl-v11-addon-media.is-transfer{background:#e0f2fe;color:#0369a1}"
            . ".mad4b-tl-v11-addon-media.is-visa{background:#f3e8ff;color:#6b21a8}"
            . ".mad4b-tl-v11-addon-media.is-addon{background:#fef3c7;color:#92400e}"
            . ".mad4b-tl-v11-addon-media.is-meal{background:#fff7ed;color:#c2410c}"
            . ".mad4b-tl-v11-addon-media.is-supplement{background:#fef3c7;color:#92400e}"
            . ".mad4b-tl-v8-ctx-badge.is-meal{background:#ffedd5;color:#9a3412;border:1px solid #fed7aa}"
            . ".mad4b-tl-v8-ctx-badge.is-supplement{background:#fef3c7;color:#92400e;border:1px solid #fde68a}"
            . ".mad4b-tl-v11-addon-card.is-mandatory-card{background:#fffbeb!important;border-color:#f59e0b!important}"
            . ".mad4b-tl-v11-addon-card:has(.mad4b-tl-v4-svc-cb:checked){border-color:#0f2e4a;background:#f0f9ff;box-shadow:0 2px 8px rgba(15,46,74,.14)}"
            . ".mad4b-tl-v11-addon-body{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px}"
            . ".mad4b-tl-v11-addon-title{font-size:11.5px;font-weight:700;color:#0f2e4a;line-height:1.25}"
            . ".mad4b-tl-v11-addon-meta{display:flex;align-items:center;gap:4px;flex-wrap:wrap}"
            . ".mad4b-tl-v11-addon-card input[type=checkbox]{flex:0 0 auto;width:15px;height:15px;margin:0!important;accent-color:#0f2e4a;cursor:pointer}"
            . ".mad4b-tl-v4-select{width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#0f2e4a;font-weight:600}"
            . ".mad4b-tl-v8-ctx-inj{position:relative;margin:0 0 12px;padding:8px 12px;border:1px dashed #94a3b8;border-radius:10px;background:#f1f5f9;display:flex;flex-direction:column;gap:5px}"
            . ".mad4b-tl-v8-ctx-node{position:absolute;inset-inline-start:-26px;top:50%;transform:translateY(-50%);width:12px;height:12px;border-radius:999px;background:#fff;border:2px solid #0284c7}"
            . ".mad4b-tl-v8-ctx-head{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:11.5px;color:#0f2e4a}"
            . ".mad4b-tl-v8-ctx-badge{font-size:9.5px;font-weight:700;text-transform:uppercase;padding:2px 6px;border-radius:999px;background:#e0f2fe;color:#0369a1;letter-spacing:.03em}"
            . ".mad4b-tl-v4-inj-row{font-size:12px;padding:2px 0;color:#1e293b;display:flex;align-items:center;gap:6px;flex-wrap:wrap}"
            . ".mad4b-tl-v4-svc{display:flex;align-items:center;gap:7px;font-size:12px;padding:3px 0;margin:0!important;cursor:pointer;color:#0f2e4a;font-weight:500}"
            . ".mad4b-tl-v4-svc input[type=checkbox]{margin:0!important;width:15px;height:15px;accent-color:#0f2e4a;flex:0 0 auto}"
            . ".mad4b-tl-v4-inject-road,.mad4b-tl-v4-inject-svc{margin-top:10px;padding:10px 12px;border:1px dashed #94a3b8;border-radius:10px;background:#fff}"
            . ".mad4b-tl-v5-delta-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-top:12px;padding:11px 14px;border-radius:10px;background:var(--mad4b-tl-accent,#0f2e4a);color:#fff!important;font-size:12.5px;font-weight:600}"
            . ".mad4b-tl-v5-delta-bar span,.mad4b-tl-v5-delta-bar strong{color:#fff!important}"
            . ".mad4b-tl-v5-delta-bar .mad4b-tl-v5-net{font-size:14px;font-weight:800}"
            . ".mad4b-tl-v7-notice{margin:10px 0 14px;padding:8px 12px;border:1px solid #e2e8f0;border-inline-start:3px solid #94a3b8;border-radius:8px;background:#f8fafc;color:#475569;font-size:11.5px;line-height:1.45}"
            . ".mad4b-tl-v7-notice strong{color:#334155}"
            . "</style>";

        $js = "<script id=\"mad4b-tl-v5-js\">"
            . "document.addEventListener(\"click\",function(e){var b=e.target.closest(\".mad4b-tl-v2-nav button\");if(!b)return;e.preventDefault();e.stopPropagation();var w=b.closest(\".mad4b-tl-v2-item\");var t=w&&w.querySelector(\".mad4b-tl-v2-track\");if(t)t.scrollBy({left:b.dataset.dir===\"prev\"?-270:270,behavior:\"smooth\"});});function mad4bEnsureQvModal(){var m=document.getElementById(\"mad4b-tl-v13-modal\");if(m)return m;m=document.createElement(\"div\");m.id=\"mad4b-tl-v13-modal\";m.className=\"mad4b-tl-v13-modal\";m.innerHTML=\"<div class=\\\"mad4b-tl-v13-dialog\\\" role=\\\"dialog\\\" aria-modal=\\\"true\\\"><button type=\\\"button\\\" class=\\\"mad4b-tl-v13-close\\\" aria-label=\\\"Close\\\">×</button><div class=\\\"mad4b-tl-v13-mcontent\\\"></div></div>\";document.body.appendChild(m);m.addEventListener(\"click\",function(ev){if(ev.target===m||ev.target.closest(\".mad4b-tl-v13-close\"))m.classList.remove(\"is-open\");});document.addEventListener(\"keydown\",function(ev){if(ev.key===\"Escape\")m.classList.remove(\"is-open\");});return m;}document.addEventListener(\"click\",function(e){var qb=e.target.closest(\".mad4b-tl-v13-qv-btn\");if(!qb)return;e.preventDefault();e.stopPropagation();var d={};try{d=JSON.parse(qb.dataset.qv||\"{}\");}catch(_){return;}var m=mad4bEnsureQvModal();var box=m.querySelector(\".mad4b-tl-v13-mcontent\");var h=\"<h3 class=\\\"mad4b-tl-v13-mtitle\\\">\"+(d.label||\"Room Details\")+\"</h3>\";if(d.property_title)h+=\"<div style=\\\"font-size:12px;color:#475569;margin-bottom:6px;\\\">\"+d.property_title+\"</div>\";if(d.is_hotel_fallback){h+=\"<div class=\\\"mad4b-tl-v14-gal-note\\\">Representative property photos</div>\";}if(Array.isArray(d.gallery)&&d.gallery.length){h+=\"<div class=\\\"mad4b-tl-v14-gal-wrap mad4b-tl-v14-mgal-wrap\\\">\";if(d.gallery.length>1){h+=\"<button type=\\\"button\\\" class=\\\"mad4b-tl-v14-mnav is-prev\\\" aria-label=\\\"Prev photo\\\">‹</button><button type=\\\"button\\\" class=\\\"mad4b-tl-v14-mnav is-next\\\" aria-label=\\\"Next photo\\\">›</button>\";}h+=\"<div class=\\\"mad4b-tl-v13-mgal\\\">\";d.gallery.forEach(function(u){h+=\"<img src=\\\"\"+u+\"\\\" alt=\\\"\"+(d.label||\"\")+\"\\\" draggable=\\\"false\\\" />\";});h+=\"</div></div>\";}else{h+=\"<div style=\\\"padding:28px;text-align:center;background:#f1f5f9;border-radius:10px;margin:8px 0 12px;color:#64748b;font-size:12px;\\\">No room photos attached yet</div>\";}if(d.board||(Array.isArray(d.specs)&&d.specs.length)||(Array.isArray(d.amenities)&&d.amenities.length)){h+=\"<div class=\\\"mad4b-tl-v13-mpills\\\">\";if(d.board)h+=\"<span class=\\\"mad4b-tl-v2-pill is-rate-unit\\\">\"+d.board+\"</span>\";(d.specs||[]).forEach(function(s){h+=\"<span class=\\\"mad4b-tl-v2-pill is-spec\\\">\"+s+\"</span>\";});(d.amenities||[]).forEach(function(a){h+=\"<span class=\\\"mad4b-tl-v2-pill is-amenity\\\">\"+a+\"</span>\";});h+=\"</div>\";}if(d.single>0||d.double>0||d.triple>0){var c=d.currency||\"USD\";if(d.kind===\"unit\"){var po=d.primary_occ||\"double\";var pv=(po===\"single\"?d.single:(po===\"triple\"?d.triple:d.double));var pl=(po===\"single\"?\"Single\":(po===\"triple\"?\"Triple\":\"Double\"));if(pv>0){h+=\"<div class=\\\"mad4b-tl-v13-mrates\\\" style=\\\"grid-template-columns:1fr;\\\"><div class=\\\"mad4b-tl-v13-mrate\\\" style=\\\"border-color:#0f2e4a;background:#eff6ff;\\\"><small>\"+pl+\" (Room Occupancy)</small><strong>\"+pv+\" \"+c+\"</strong></div></div><div class=\\\"mad4b-tl-v15-mrates-note\\\">Estimated rate per person/night · Subject to availability</div>\";}}else{h+=\"<div class=\\\"mad4b-tl-v13-mrates\\\">\";h+=\"<div class=\\\"mad4b-tl-v13-mrate\\\"><small>Single</small><strong>\"+(d.single>0?(d.single+\" \"+c):\"—\")+\"</strong></div>\";h+=\"<div class=\\\"mad4b-tl-v13-mrate\\\"><small>Double</small><strong>\"+(d.double>0?(d.double+\" \"+c):\"—\")+\"</strong></div>\";h+=\"<div class=\\\"mad4b-tl-v13-mrate\\\"><small>Triple</small><strong>\"+(d.triple>0?(d.triple+\" \"+c):\"—\")+\"</strong></div></div><div class=\\\"mad4b-tl-v15-mrates-note\\\">Estimated rates per person/night by occupancy · Subject to availability</div>\";}}h+=\"<button type=\\\"button\\\" class=\\\"mad4b-tl-v13-mcta\\\">\"+(d.kind===\"property\"?\"Select This Option\":\"Select This Room\")+\"</button>\";box.innerHTML=h;var cta=box.querySelector(\".mad4b-tl-v13-mcta\");if(cta)cta.addEventListener(\"click\",function(){var uc=qb.closest(\".mad4b-tl-v13-ucard\");var pc=qb.closest(\".mad4b-tl-v2-card\");if(pc){var pr=pc.querySelector(\".mad4b-tl-v4-radio\");if(pr){pr.checked=true;pr.dispatchEvent(new Event(\"change\",{bubbles:true}));}}if(uc){var ur=uc.querySelector(\".mad4b-tl-v13-uradio\");if(ur){ur.checked=true;ur.dispatchEvent(new Event(\"change\",{bubbles:true}));}}m.classList.remove(\"is-open\");});m.classList.add(\"is-open\");});"
            . "(function(){var SEL=\".mad4b-tl-v2-track.is-slider,.mad4b-tl-v2-gal,.mad4b-tl-v13-units-strip,.mad4b-tl-v13-mgal\";var st=null;var suppressClick=false;function stopInertia(el){if(el&&el._mad4bRaf){cancelAnimationFrame(el._mad4bRaf);el._mad4bRaf=null;}}document.addEventListener(\"pointerdown\",function(e){if(e.pointerType===\"mouse\"&&e.button!==0)return;if(e.target.closest(\"button,input,select,summary,a\"))return;var el=e.target.closest(SEL);if(!el||el.scrollWidth<=el.clientWidth+2)return;stopInertia(el);st={el:el,startX:e.clientX,scrollLeft:el.scrollLeft,lastX:e.clientX,lastT:performance.now(),vel:0,moved:false,pid:e.pointerId};});document.addEventListener(\"pointermove\",function(e){if(!st||e.pointerId!==st.pid)return;var dx=e.clientX-st.startX;if(!st.moved&&Math.abs(dx)>10){st.moved=true;st.el.classList.add(\"mad4b-tl-is-dragging\");try{st.el.setPointerCapture(st.pid);}catch(_){}}if(!st.moved)return;var now=performance.now();var dt=Math.max(8,now-st.lastT);st.vel=(st.lastX-e.clientX)/dt;st.lastX=e.clientX;st.lastT=now;st.el.scrollLeft=st.scrollLeft-dx;},{passive:true});function endDrag(e){if(!st||(e&&e.pointerId!==undefined&&e.pointerId!==st.pid))return;var cur=st;st=null;cur.el.classList.remove(\"mad4b-tl-is-dragging\");if(cur.moved){suppressClick=true;setTimeout(function(){suppressClick=false;},180);var v=cur.vel*16;if(Math.abs(v)>0.5){(function step(){cur.el.scrollLeft+=v;v*=0.92;if(Math.abs(v)>0.4){cur.el._mad4bRaf=requestAnimationFrame(step);}else{cur.el._mad4bRaf=null;}})();}}}document.addEventListener(\"pointerup\",endDrag);document.addEventListener(\"pointercancel\",endDrag);document.addEventListener(\"click\",function(e){if(suppressClick&&e.target.closest(SEL)){e.preventDefault();e.stopPropagation();return;}var gImg=e.target.closest(\".mad4b-tl-v23-galwrap .mad4b-tl-v2-gal img\");if(gImg){var gw=gImg.closest(\".mad4b-tl-v23-galwrap\");var pq=gw&&gw.querySelector(\".mad4b-tl-v16-pqv\");if(pq){e.preventDefault();e.stopPropagation();pq.click();return;}}var card=e.target.closest(\".mad4b-tl-v2-card\");if(card&&!e.target.closest(\"button,summary,.mad4b-tl-v2-acc,a,select,input,.mad4b-tl-v13-ucard,.mad4b-tl-v2-cardhead,.mad4b-tl-v2-gal,.mad4b-tl-v23-galwrap\")){var r=card.querySelector(\".mad4b-tl-v4-radio\");if(r&&!r.checked){r.checked=true;r.dispatchEvent(new Event(\"change\",{bubbles:true}));}}var mn=e.target.closest(\".mad4b-tl-v14-mnav\");if(mn){var mw=mn.closest(\".mad4b-tl-v14-mgal-wrap\");var mg=mw&&mw.querySelector(\".mad4b-tl-v13-mgal\");if(mg)mg.scrollBy({left:mn.classList.contains(\"is-prev\")?-mg.clientWidth:mg.clientWidth,behavior:\"smooth\"});}},true);})();"
            . "</script>";

        return $css . $js;
    }

    private static function match_injection_slot(array $item, string $item_type, array $stages): array {
        $n = count($stages);
        if ($n === 0) return ["after", $n - 1];
        $key = strtolower((string)($item["stage_key"] ?? $item["key"] ?? ""));
        $lbl = strtolower((string)($item["label"] ?? ""));
        $hay = $key . " " . $lbl;

        // Arrival transfers / arrival services / entry visa -> BEFORE first stage
        if (strpos($hay, "arrival") !== false || strpos($hay, "visa") !== false) {
            return ["before", 0];
        }
        // Departure transfers / departure services -> AFTER last stage
        if (strpos($hay, "departure") !== false) {
            return ["after", $n - 1];
        }
        // Cruise embarkation / Aswan -> BEFORE first cruise stage
        if (strpos($hay, "cruise_embark") !== false || strpos($hay, "aswan") !== false) {
            foreach ($stages as $idx => $st) {
                if (($st["kind"] ?? "") === "cruise" || strpos(strtolower((string)($st["destination"] ?? "")), "cruise") !== false) {
                    return ["before", $idx];
                }
            }
        }
        // Luxor disembarkation / road-luxor -> AFTER cruise stage
        if (strpos($hay, "luxor") !== false) {
            for ($idx = $n - 1; $idx >= 0; $idx--) {
                if (($stages[$idx]["kind"] ?? "") === "cruise" || strpos(strtolower((string)($stages[$idx]["destination"] ?? "")), "cruise") !== false) {
                    return ["after", $idx];
                }
            }
        }
        // Train station assistance -> BEFORE first sleeper_train/train stage
        if (strpos($hay, "train") !== false || strpos($hay, "station") !== false) {
            foreach ($stages as $idx => $st) {
                if (($st["kind"] ?? "") === "sleeper_train" || strpos(strtolower((string)($st["destination"] ?? "")), "train") !== false) {
                    return ["before", $idx];
                }
            }
        }
        return ["after", $n - 1];
    }

    private static function upgrade_url_to_hd(string $url): string {
        if ($url === "") return "";
        $candidate = preg_replace("/-\d{2,4}x\d{2,4}(\.(?:jpe?g|png|webp))$/i", "$1", $url);
        if ($candidate && $candidate !== $url) {
            $up = wp_upload_dir();
            if (!empty($up["baseurl"]) && !empty($up["basedir"]) && strpos($candidate, $up["baseurl"]) === 0) {
                $rel = substr($candidate, strlen($up["baseurl"]));
                if (file_exists($up["basedir"] . $rel)) {
                    return $candidate;
                }
            }
        }
        return $url;
    }

    private static function upgrade_gallery_to_hd(array $urls): array {
        $out = [];
        foreach ($urls as $u) {
            $hd = self::upgrade_url_to_hd((string)$u);
            if ($hd !== "" && !in_array($hd, $out, true)) {
                $out[] = $hd;
            }
        }
        return $out;
    }

    private static function get_property_child_units(int $post_id): array {
        if ($post_id <= 0) return [];
        $units = [];
        $raw = get_post_meta($post_id, "property_room_units", true);
        if (is_string($raw) && $raw !== "") {
            $maybe = maybe_unserialize($raw);
            if (is_array($maybe)) $raw = $maybe;
        }
        if (!is_array($raw)) return [];
        foreach ($raw as $u) {
            if (!is_array($u)) continue;
            $uid = (int)($u["unit_id"] ?? $u["id"] ?? 0);
            $lbl = trim((string)($u["label"] ?? $u["name"] ?? $u["title"] ?? ""));
            if ($lbl === "" && $uid > 0) $lbl = get_the_title($uid);
            if ($lbl === "") continue;

            $board = trim((string)($u["board_type"] ?? ($uid > 0 ? get_post_meta($uid, "board_type", true) : "")));
            $curr = strtoupper(trim((string)($u["currency"] ?? "USD"))) ?: "USD";
            $sgl = (float)($u["single_cost"] ?? ($uid > 0 ? get_post_meta($uid, "unit_single_cost", true) : 0));
            $dbl = (float)($u["double_cost"] ?? ($uid > 0 ? get_post_meta($uid, "unit_double_cost", true) : 0));
            $tpl = (float)($u["triple_cost"] ?? ($uid > 0 ? get_post_meta($uid, "unit_triple_cost", true) : 0));

            $prop_ids = [];
            $pth_id = (int)get_post_thumbnail_id($post_id);
            if ($pth_id > 0) $prop_ids[] = $pth_id;
            $pg_raw = get_post_meta($post_id, "property_gallery", true);
            $pg_list = is_array($pg_raw) ? $pg_raw : preg_split("/[\s,]+/", (string)$pg_raw, -1, PREG_SPLIT_NO_EMPTY);
            foreach ((array)$pg_list as $pgi) {
                $pgi = (int)$pgi;
                if ($pgi > 0) $prop_ids[] = $pgi;
            }
            $prop_ids = array_values(array_unique($prop_ids));

            $unit_gids = [];
            if ($uid > 0) {
                $uth_id = (int)get_post_thumbnail_id($uid);
                if ($uth_id > 0) $unit_gids[] = $uth_id;
                $gr = get_post_meta($uid, "unit_gellery", true);
                if (!$gr) $gr = get_post_meta($uid, "unit_gallery", true);
                $gids = is_array($gr) ? $gr : preg_split("/[\s,]+/", (string)$gr, -1, PREG_SPLIT_NO_EMPTY);
                foreach ((array)$gids as $gid) {
                    $gid = (int)$gid;
                    if ($gid > 0 && !in_array($gid, $unit_gids, true)) $unit_gids[] = $gid;
                }
            }
            $unique_room_ids = array_values(array_diff($unit_gids, $prop_ids));
            $is_hotel_fallback = (!empty($unit_gids) && empty($unique_room_ids));
            $ordered_ids = !empty($unique_room_ids) ? array_merge($unique_room_ids, array_diff($unit_gids, $unique_room_ids)) : $unit_gids;
            $gal = [];
            foreach ($ordered_ids as $oid) {
                $gu = wp_get_attachment_image_url((int)$oid, "full") ?: wp_get_attachment_image_url((int)$oid, "large");
                if ($gu && !in_array($gu, $gal, true)) $gal[] = $gu;
            }
            $specs = [];
            if ($uid > 0) {
                $sq = trim((string)get_post_meta($uid, "footage_sqft", true));
                if ($sq !== "") $specs[] = $sq . " sq ft";
                $bd = trim((string)get_post_meta($uid, "no_beds", true));
                if ($bd !== "") $specs[] = $bd . " Beds";
                $bt = trim((string)get_post_meta($uid, "no_bathrooms", true));
                if ($bt !== "") $specs[] = $bt . " Baths";
                $ad = trim((string)get_post_meta($uid, "no_adults", true));
                if ($ad !== "") $specs[] = $ad . " Adults";
                $ch = trim((string)get_post_meta($uid, "no_children", true));
                if ($ch !== "" && $ch !== "0") $specs[] = $ch . " Children";
                $rt = trim((string)get_post_meta($uid, "room_type", true));
                if ($rt !== "") $specs[] = $rt;
            }
            $amenities = [];
            if ($uid > 0) {
                $am_terms = wp_get_object_terms($uid, "amenities", ["fields" => "names"]);
                if (!is_wp_error($am_terms) && !empty($am_terms)) {
                    $amenities = array_values(array_unique(array_filter(array_map("trim", $am_terms))));
                }
            }
            // Convert raw net supplier costs to indicative selling prices using DB markup factor (NEVER leak net supplier cost!)
            $mk = 1.0;
            if (class_exists("MAD4B_Package_Ops_Control_V1") && method_exists("MAD4B_Package_Ops_Control_V1", "get_formulas")) {
                $fc = MAD4B_Package_Ops_Control_V1::get_formulas();
                $mk_pct = isset($fc["hotel_delta_custom_markup_percent"]) && is_numeric($fc["hotel_delta_custom_markup_percent"])
                    ? max(0.0, (float)$fc["hotel_delta_custom_markup_percent"]) : 20.0;
                $mk = 1.0 + ($mk_pct / 100.0);
            } else {
                $mk = 1.20;
            }
            $sgl_sell = $sgl > 0 ? round($sgl * $mk, 2) : 0.0;
            $dbl_sell = $dbl > 0 ? round($dbl * $mk, 2) : 0.0;
            $tpl_sell = $tpl > 0 ? round($tpl * $mk, 2) : 0.0;
            $thumb = !empty($gal) ? $gal[0] : "";
            $units[] = [
                "id" => $uid,
                "label" => $lbl,
                "board" => $board,
                "currency" => $curr,
                "single" => $sgl_sell,
                "double" => $dbl_sell,
                "triple" => $tpl_sell,
                "thumb" => $thumb,
                "gallery" => array_slice($gal, 0, 8),
                "is_hotel_fallback" => $is_hotel_fallback,
                "specs" => $specs,
                "amenities" => $amenities,
            ];
        }
        return $units;
    }

    private static function get_property_depth_badges(int $pid): array {
        $out = ["star" => "", "tier_label" => "", "tier_class" => ""];
        if ($pid <= 0) return $out;
        $st_terms = wp_get_object_terms($pid, "stars", ["fields" => "names"]);
        if (!is_wp_error($st_terms) && !empty($st_terms)) {
            $out["star"] = trim((string)$st_terms[0]);
        }
        if (class_exists("MAD4B_Package_Ops_Control_V1") && method_exists("MAD4B_Package_Ops_Control_V1", "resolve_property_cost_smart")) {
            $r = MAD4B_Package_Ops_Control_V1::resolve_property_cost_smart($pid, "double");
            if (!empty($r["available"]) && (float)($r["amount"] ?? 0) > 0) {
                if (!empty($r["fallback_applied"])) {
                    $tier = (string)($r["tier_used"] ?? "");
                    $out["tier_label"] = ($tier === "seasonal_costs") ? "Seasonal Rate" : "Property Fallback";
                    $out["tier_class"] = ($tier === "seasonal_costs") ? "is-rate-seasonal" : "is-rate-fallback";
                } else {
                    $out["tier_label"] = "Unit Rate";
                    $out["tier_class"] = "is-rate-unit";
                }
            }
        }
        return $out;
    }

    private static function get_transport_schedule_meta(int $tid): array {
        $meta = [
            "operator" => "",
            "route" => "",
            "schedule" => "",
            "duration" => "",
            "stops" => [],
            "mode_label" => "",
        ];
        if ($tid <= 0) return $meta;
        $ttitle = get_the_title($tid);
        $ttypes = wp_get_object_terms($tid, "transportation-types", ["fields" => "slugs"]);
        if (is_array($ttypes)) {
            if (in_array("domestic-flight", $ttypes, true)) $meta["mode_label"] = "Domestic Flight";
            elseif (in_array("talgo", $ttypes, true)) $meta["mode_label"] = "Talgo Train";
            elseif (in_array("vip", $ttypes, true)) $meta["mode_label"] = "VIP Train";
            elseif (in_array("sleeping", $ttypes, true) || stripos($ttitle, "sleeping") !== false || stripos($ttitle, "sleeper") !== false) $meta["mode_label"] = "Sleeping Train";
        }
        $meta["operator"] = trim((string)get_post_meta($tid, "trans_train_operator", true));
        $dep = trim((string)get_post_meta($tid, "trans_departure_time", true));
        $arr = trim((string)get_post_meta($tid, "trans_arrival_time", true));
        if ($dep !== "" || $arr !== "") {
            $meta["schedule"] = $dep . ($arr !== "" ? " → " . $arr : "");
        }
        $dur = trim((string)get_post_meta($tid, "trans_route_estimated_duration", true));
        if ($dur !== "") $meta["duration"] = $dur . " hrs";
        $from_lbl = trim((string)get_post_meta($tid, "_mad4b_from_label", true));
        if ($from_lbl === "") { $fid = (int)get_post_meta($tid, "trans_from_station_id", true); if ($fid > 0) $from_lbl = trim((string)get_the_title($fid)); }
        $to_lbl = trim((string)get_post_meta($tid, "_mad4b_to_label", true));
        if ($to_lbl === "") { $toid = (int)get_post_meta($tid, "trans_to_station_id", true); if ($toid > 0) $to_lbl = trim((string)get_the_title($toid)); }
        if ($from_lbl !== "" && $to_lbl !== "") $meta["route"] = $from_lbl . " → " . $to_lbl;
        $stops_arr = get_post_meta($tid, "trans_train_stops", true);
        if (is_array($stops_arr)) {
            foreach ($stops_arr as $sr) {
                $st_id = (int)($sr["station_id"] ?? 0);
                if ($st_id > 0) {
                    $st_t = trim((string)get_the_title($st_id));
                    $st_tm = trim((string)($sr["time"] ?? ""));
                    if ($st_t !== "") $meta["stops"][] = $st_t . ($st_tm !== "" ? " (" . $st_tm . ")" : "");
                }
            }
        }
        return $meta;
    }

    private static function detect_unit_primary_occupancy(string $label, array $specs = []): string {
        $hay = strtolower($label . " " . implode(" ", $specs));
        if (strpos($hay, "single") !== false || strpos($hay, "solo") !== false) return "single";
        if (strpos($hay, "triple") !== false || strpos($hay, "3 adults") !== false) return "triple";
        if (strpos($hay, "double") !== false || strpos($hay, "twin") !== false || strpos($hay, "king") !== false || strpos($hay, "queen") !== false) return "double";
        return "double";
    }

    private static function get_amenity_icon_by_name(string $name): string {
        static $cache = [];
        $key = strtolower(trim($name));
        if ($key === "") return "✓";
        if (isset($cache[$key])) return $cache[$key];
        $term = get_term_by("name", trim($name), "amenities");
        if ($term && !is_wp_error($term)) {
            $meta_ic = trim((string)get_term_meta($term->term_id, "amenity_icon", true));
            if ($meta_ic !== "") {
                // If HTML/dashicon/svg class string isn't plain emoji/char, fall back to semantic emoji
                if (!preg_match("/^https?:|^fa[srb]?\s|^dashicons/i", $meta_ic)) {
                    $cache[$key] = $meta_ic;
                    return $meta_ic;
                }
            }
        }
        $fallbacks = [
            "wifi" => "📶", "wi-fi" => "📶", "air condition" => "❄️", "airport" => "🛬",
            "shuttle" => "🚐", "parking" => "🅿️", "restaurant" => "🍽️", "breakfast" => "🥐",
            "pool" => "🏊", "spa" => "💆", "gym" => "🏋️", "fitness" => "🏋️",
            "family" => "👨‍👩‍👧‍👦", "non-smoking" => "🚭", "bar" => "🍸", "coffee" => "☕",
            "room service" => "🛎️", "safe" => "🔒", "tv" => "📺", "balcony" => "🌅",
        ];
        foreach ($fallbacks as $kw => $ic) {
            if (strpos($key, $kw) !== false) {
                $cache[$key] = $ic;
                return $ic;
            }
        }
        $cache[$key] = "✓";
        return "✓";
    }

    private static function render_card_from_jet_listing(string $option_key, array $tokens, string $fallback_html): string {
        static $tpl_cache = [];
        $listing_id = absint(get_option($option_key, 0));
        if ($listing_id > 0 && has_filter('wpml_object_id')) {
            $tr = absint(apply_filters('wpml_object_id', $listing_id, 'jet-engine', true));
            if ($tr > 0) $listing_id = $tr;
        }
        $cache_key = $option_key . '|' . $listing_id;
        if (!array_key_exists($cache_key, $tpl_cache)) {
            $tpl = '';
            if ($listing_id > 0 && get_post_type($listing_id) === 'jet-engine' && get_post_status($listing_id) === 'publish') {
                $el_raw = get_post_meta($listing_id, '_elementor_data', true);
                if (is_string($el_raw) && $el_raw !== '') {
                    $el = json_decode($el_raw, true);
                    if (is_array($el)) {
                        $walk = static function(array $nodes) use (&$walk): string {
                            foreach ($nodes as $n) {
                                if (!is_array($n)) continue;
                                if (($n['widgetType'] ?? '') === 'html' && !empty($n['settings']['html'])) {
                                    return (string)$n['settings']['html'];
                                }
                                if (!empty($n['elements']) && is_array($n['elements'])) {
                                    $found = $walk($n['elements']);
                                    if ($found !== '') return $found;
                                }
                            }
                            return '';
                        };
                        $tpl = $walk($el);
                    }
                }
                if ($tpl === '') {
                    $p = get_post($listing_id);
                    if ($p instanceof WP_Post) $tpl = (string)$p->post_content;
                }
            }
            $tpl_cache[$cache_key] = $tpl;
        }
        $tpl = $tpl_cache[$cache_key];
        if ($tpl === '') return $fallback_html;
        $tokens['{{LISTING_ID}}'] = (string)$listing_id;
        return strtr($tpl, $tokens);
    }

    public static function get_je_query_registry(): array {
        $reg = get_option('mad4b_tl_query_registry_v1', []);
        return is_array($reg) ? $reg : [];
    }

    public static function get_je_query_id(string $key): int {
        $reg = self::get_je_query_registry();
        return absint($reg[$key] ?? 0);
    }

    /**
     * Resolve published post IDs through a registered native JetEngine Query Builder query.
     * Falls back cleanly to [] if JetEngine Query Builder is unavailable.
     */
    private static function run_registered_je_posts_query(string $key, int $context_post_id): array {
        $qid = self::get_je_query_id($key);
        if ($qid <= 0 || !class_exists('\Jet_Engine\Query_Builder\Manager')) return [];
        try {
            $qb = \Jet_Engine\Query_Builder\Manager::instance();
            $q = $qb->get_query_by_id($qid);
            if (!$q || !method_exists($q, 'get_items')) return [];
            $args = is_array($q->final_query ?? null) ? $q->final_query : [];
            if ($key === 'property_extra_meals' && $context_post_id > 0) {
                $args['post_type'] = ['property-rates'];
                $args['post_status'] = ['publish'];
                $args['posts_per_page'] = -1;
                $args['meta_query'] = [[
                    'key' => 'prop_related_property_id',
                    'value' => (string)$context_post_id,
                    'compare' => '=',
                ]];
                $args['fields'] = 'ids';
                $args['suppress_filters'] = true;
                return array_values(array_unique(array_filter(array_map('absint', get_posts($args)))));
            }
            return [];
        } catch (\Throwable $e) {
            return [];
        }
    }
    private static function get_property_extra_meals(int $property_id): array {
        if ($property_id <= 0) return [];
        $items = [];
        global $wpdb;
        $prop_thumb = (string)(get_the_post_thumbnail_url($property_id, 'thumbnail') ?: '');
        // 1) Read prop_meal_plans from published linked property-rates via native JetEngine Query Builder (registry: property_extra_meals)
        $rate_ids = self::run_registered_je_posts_query('property_extra_meals', $property_id);
        if (empty($rate_ids)) {
            $rate_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = 'prop_related_property_id' AND pm.meta_value = %s AND p.post_type = 'property-rates' AND p.post_status = 'publish'",
                (string)$property_id
            ));
        }
        $seen_meal = [];
        foreach ((array)$rate_ids as $rid) {
            $plans = get_post_meta((int)$rid, "prop_meal_plans", true);
            if (!is_array($plans)) continue;
            foreach ($plans as $pl) {
                if (!is_array($pl)) continue;
                $tid = (int)($pl["prop_board_term_id"] ?? 0);
                $term_name = "";
                if ($tid > 0) {
                    $t = get_term($tid);
                    if ($t && !is_wp_error($t)) $term_name = trim((string)$t->name);
                }
                if ($term_name === "") $term_name = "Meal Plan Upgrade";
                $price = isset($pl["prop_price"]) && is_numeric($pl["prop_price"]) ? (float)$pl["prop_price"] : 0.0;
                $curr = strtoupper(trim((string)($pl["prop_currency"] ?? "USD"))) ?: "USD";
                $basis_raw = strtolower(trim((string)($pl["prop_charge_basis"] ?? "per_person")));
                $basis = trim(str_replace("_", " ", $basis_raw));
                $dedup = strtolower($term_name . "|" . $price . "|" . $curr);
                if (isset($seen_meal[$dedup])) continue;
                $seen_meal[$dedup] = true;
                $img = '';
                if (!empty($pl['prop_image']) && is_numeric($pl['prop_image'])) {
                    $img = (string)(wp_get_attachment_image_url((int)$pl['prop_image'], 'thumbnail') ?: '');
                } elseif (!empty($pl['image_url']) && is_string($pl['image_url'])) {
                    $img = esc_url_raw($pl['image_url']);
                }
                $items[] = [
                    "key" => "meal_" . $property_id . "_" . substr(md5($dedup), 0, 8),
                    "kind" => "meal",
                    "label" => $term_name,
                    "badge" => ($price > 0) ? (number_format($price, 2) . " " . $curr . ($basis ? " · " . $basis : "")) : "On confirmation",
                    "season" => "",
                    "price_usd" => $price,
                    "currency" => $curr,
                    "charge_basis" => (strpos($basis_raw, 'group') !== false || strpos($basis_raw, 'room') !== false) ? "per_group" : "per_person",
                    "mandatory" => false,
                    "image_url" => $img !== '' ? $img : $prop_thumb,
                ];
            }
        }
        // 2) Read real seasonal/mandatory meal supplements on the property itself
        $supps = get_post_meta($property_id, "property_cost_mandatory_supplements", true);
        if (is_array($supps)) {
            $seen_sup = [];
            foreach ($supps as $sp) {
                if (!is_array($sp)) continue;
                $txt = trim((string)($sp["text"] ?? ""));
                if ($txt === "") continue;
                $amt = (isset($sp["amount"]) && is_numeric($sp["amount"])) ? (float)$sp["amount"] : 0.0;
                $curr = strtoupper(trim((string)($sp["currency"] ?? "USD"))) ?: "USD";
                $season = ucfirst(trim((string)($sp["season"] ?? "")));
                $dedup = strtolower($txt . "|" . $amt . "|" . $season);
                if (isset($seen_sup[$dedup])) continue;
                $seen_sup[$dedup] = true;
                $prop_mode = strtolower(trim((string) get_post_meta($property_id, 'mad4b_extra_meal_mode', true)));
                if (!in_array($prop_mode, ['optional', 'mandatory', 'included'], true)) $prop_mode = 'optional';
                $row_mode = strtolower(trim((string)($sp['inclusion_mode'] ?? '')));
                $explicit_row_mand = ($row_mode === 'mandatory') || (!empty($sp['mandatory']) && $sp['mandatory'] !== '0' && $sp['mandatory'] !== false);
                $explicit_row_incl = ($row_mode === 'included');
                $is_incl = ($prop_mode === 'included') || $explicit_row_incl;
                $is_mand = !$is_incl && (($prop_mode === 'mandatory') || $explicit_row_mand);
                $effective_mode = $is_incl ? 'included' : ($is_mand ? 'mandatory' : 'optional');
                $img = '';
                if (!empty($sp['image_id']) && is_numeric($sp['image_id'])) {
                    $img = (string)(wp_get_attachment_image_url((int)$sp['image_id'], 'thumbnail') ?: '');
                } elseif (!empty($sp['image_url']) && is_string($sp['image_url'])) {
                    $img = esc_url_raw($sp['image_url']);
                }
                $items[] = [
                    "key" => "supp_" . $property_id . "_" . substr(md5($dedup), 0, 8),
                    "kind" => "supplement",
                    "label" => $txt,
                    "badge" => ($amt > 0) ? (number_format($amt, 2) . " " . $curr) : ($season !== "" ? $season : "Mandatory"),
                    "season" => $season,
                    "price_usd" => $amt,
                    "currency" => $curr,
                    "charge_basis" => "per_person",
                    "mandatory" => $is_mand,
                    "inclusion_mode" => $effective_mode,
                    "property_id" => $property_id,
                    "image_url" => $img !== '' ? $img : $prop_thumb,
                ];
            }
        }
        return $items;
    }

    private static function service_icon_for_key(string $key, string $cat): string {
        $k = strtolower($key . " " . $cat);
        if (strpos($k, "visa") !== false) return "🛂";
        if (strpos($k, "train") !== false || strpos($k, "station") !== false) return "🚆";
        if (strpos($k, "cruise") !== false || strpos($k, "embark") !== false) return "🚢";
        if (strpos($k, "departure") !== false) return "🛫";
        if (strpos($k, "arrival") !== false || strpos($k, "airport") !== false) return "🛬";
        return "✦";
    }

    private static function render_ctx_injection_block(array $roads, array $svcs, string $tier): string {
        if (empty($roads) && empty($svcs)) return "";
        $out = "<div class=\"mad4b-tl-v8-ctx-inj\" data-role=\"contextual_injection\" data-tier=\"" . esc_attr($tier) . "\">";
        $out .= "<span class=\"mad4b-tl-v8-ctx-node\" aria-hidden=\"true\"></span>";

        foreach ($roads as $rt) {
            $opts = (array)($rt["options"] ?? []);
            $out .= "<div class=\"mad4b-tl-v8-ctx-head\" data-role=\"transfer_injection\" data-inj-key=\"" . esc_attr((string)($rt["stage_key"] ?? "")) . "\">";
            $out .= "<span class=\"mad4b-tl-v8-ctx-badge is-transfer\">Transfer</span>";
            $out .= "<strong>" . esc_html((string)($rt["label"] ?? "")) . "</strong>";
            $out .= "<span class=\"mad4b-tl-v2-cnt\">(" . count($opts) . " opt)</span>";
            $out .= "</div>";
            if (!empty($opts)) {
                $out .= "<div class=\"mad4b-tl-v11-addon-grid\">";
                foreach ($opts as $ro) {
                    $rid = (int)($ro["id"] ?? 0);
                    $rtitle = (string)($ro["title"] ?? "");
                    $rtype = trim((string)($ro["type"] ?? "Road Transfer"));
                    $thumb = $rid > 0 ? (get_the_post_thumbnail_url($rid, "medium_large") ?: get_the_post_thumbnail_url($rid, "full")) : "";
                    $tr_media = $thumb
                        ? "<img src=\"" . esc_url($thumb) . "\" alt=\"" . esc_attr($rtitle) . "\" loading=\"lazy\" />"
                        : "🚗";
                    $tr_type_lbl = str_replace("-", " ", $rtype);
                    $tr_luggage = $rid > 0 ? (string) (get_post_meta($rid, 'mad4b_luggage_capacity', true) ?: get_post_meta($rid, 'trans_luggage', true) ?: get_post_meta($rid, 'luggage_capacity', true) ?: '') : '';
                    $tr_luggage = preg_replace('/[^0-9]/', '', $tr_luggage);
                    $tr_seats = $rid > 0 ? (string) (get_post_meta($rid, 'mad4b_seat_capacity', true) ?: get_post_meta($rid, 'trans_seat_capacity', true) ?: get_post_meta($rid, 'seat_capacity', true) ?: get_post_meta($rid, 'max_pax', true) ?: get_post_meta($rid, 'trans_max_pax', true) ?: '') : '';
                    $tr_seats = preg_replace('/[^0-9]/', '', $tr_seats);
                    $tr_overflow = $rid > 0 ? strtolower(trim((string) get_post_meta($rid, 'mad4b_overflow_mode', true))) : 'separate_vehicle';
                    if (!in_array($tr_overflow, ['separate_vehicle', 'seat_swap'], true)) $tr_overflow = 'separate_vehicle';
                    $tr_bps = $rid > 0 ? max(1, (int) get_post_meta($rid, 'mad4b_bags_per_seat', true)) : 1;
                    $tr_hay = strtolower($rtitle . " " . $rtype); $tr_mode = (strpos($tr_hay, "rail") !== false || strpos($tr_hay, "station") !== false || strpos($tr_hay, "train") !== false || strpos($tr_hay, "قطار") !== false || strpos($tr_hay, "محطة") !== false) ? "rail" : ((strpos($tr_hay, "airport") !== false || strpos($tr_hay, "flight") !== false || strpos($tr_hay, "مطار") !== false || strpos($tr_hay, "طيران") !== false) ? "airport" : "general"); $tr_fallback = "<div class=\"mad4b-tl-v11-addon-card is-transfer-card\" data-role=\"included_transfer_card\" data-transfer-id=\"" . $rid . "\" data-seat-capacity=\"" . esc_attr($tr_seats) . "\" data-luggage-capacity=\"" . esc_attr($tr_luggage) . "\" data-transfer-mode=\"" . esc_attr($tr_mode) . "\" data-overflow-mode=\"" . esc_attr($tr_overflow) . "\" data-bags-per-seat=\"" . esc_attr((string)$tr_bps) . "\" data-transfer-title=\"" . esc_attr($rtitle) . "\">"
                        . "<div class=\"mad4b-tl-v11-addon-media is-transfer\">{$tr_media}</div>"
                        . "<div class=\"mad4b-tl-v11-addon-body\">"
                        . "<div class=\"mad4b-tl-v11-addon-title\">" . esc_html($rtitle) . "</div>"
                        . "<div class=\"mad4b-tl-v11-addon-meta\"><span class=\"mad4b-tl-v8-ctx-badge is-transfer\">" . esc_html($tr_type_lbl) . "</span><span class=\"mad4b-tl-v8-ctx-badge is-included-badge\">✓ INCLUDED</span></div>"
                        . "</div></div>";
                    $out .= self::render_card_from_jet_listing('mad4b_tl_transfer_card_listing_id', [
                        '{{TRANSFER_ID}}'      => (string)$rid,
                        '{{SEAT_CAPACITY}}'    => esc_attr($tr_seats),
                        '{{LUGGAGE_CAPACITY}}' => esc_attr($tr_luggage),
                        '{{TRANSFER_MODE}}'    => esc_attr($tr_mode),
                        '{{OVERFLOW_MODE}}'    => esc_attr($tr_overflow),
                        '{{BAGS_PER_SEAT}}'    => esc_attr((string)$tr_bps),
                        '{{MEDIA_HTML}}'       => $tr_media,
                        '{{TITLE}}'       => esc_html($rtitle),
                        '{{TYPE_LABEL}}'  => esc_html($tr_type_lbl),
                    ], $tr_fallback);
                }
                $out .= "</div>";
            }
        }

        if (!empty($svcs)) {
            $out .= "<div class=\"mad4b-tl-v11-addon-grid\">";
            foreach ($svcs as $sv) {
                $pid = (int)($sv["post_id"] ?? 0);
                $skey = (string)($sv["key"] ?? "");
                $scat = (string)($sv["category"] ?? "");
                $slbl = (string)($sv["label"] ?? "");
                $p_usd = (float)($sv["price_usd"] ?? 0);
                $p_tgt = (float)($sv["price_target"] ?? $p_usd);
                $basis = (string)($sv["charge_basis"] ?? "per_group");
                $sv_luggage = (string)($sv["luggage_capacity"] ?? ($pid > 0 ? (get_post_meta($pid, 'trans_luggage', true) ?: get_post_meta($pid, 'luggage_capacity', true) ?: '') : ''));
                $sv_luggage = preg_replace('/[^0-9]/', '', $sv_luggage);
                $sv_seats = (string)($sv["seat_capacity"] ?? ($pid > 0 ? (get_post_meta($pid, 'trans_seat_capacity', true) ?: get_post_meta($pid, 'seat_capacity', true) ?: get_post_meta($pid, 'max_pax', true) ?: get_post_meta($pid, 'trans_max_pax', true) ?: '') : ''));
                $sv_seats = preg_replace('/[^0-9]/', '', $sv_seats);
                $plbl = (string)($sv["price_label"] ?? "On confirmation");
                $is_visa = (strpos(strtolower($skey . " " . $scat), "visa") !== false);
                $is_incl = (strtolower((string)($sv["inclusion_mode"] ?? "")) === "included");
                $badge_cls = $is_incl ? "is-included-badge" : ($is_visa ? "is-visa" : "is-addon");
                $badge_txt = $is_incl ? "✓ INCLUDED" : ($is_visa ? "Visa" : "Optional Add-on");
                $price_cls = ($p_tgt > 0) ? "is-price-neg" : "is-price-base";
                $thumb = $pid > 0 ? (get_the_post_thumbnail_url($pid, "medium_large") ?: get_the_post_thumbnail_url($pid, "full")) : "";
                $icon = self::service_icon_for_key($skey, $scat);

                $card_incl_cls = $is_incl ? " is-included-card" : "";
                $media_html = $thumb
                    ? "<img src=\"" . esc_url($thumb) . "\" alt=\"" . esc_attr($slbl) . "\" loading=\"lazy\" />"
                    : $icon;
                $fallback = "<label class=\"mad4b-tl-v11-addon-card{$card_incl_cls}\" data-role=\"service_injection\" data-inclusion=\"" . esc_attr($is_incl ? "included" : "optional") . "\" data-inj-key=\"" . esc_attr($skey) . "\">"
                    . "<div class=\"mad4b-tl-v11-addon-media {$badge_cls}\">{$media_html}</div>"
                    . "<div class=\"mad4b-tl-v11-addon-body\">"
                    . "<div class=\"mad4b-tl-v11-addon-title\">" . esc_html($slbl) . "</div>"
                    . "<div class=\"mad4b-tl-v11-addon-meta\">"
                    . "<span class=\"mad4b-tl-v8-ctx-badge {$badge_cls}\">{$badge_txt}</span>"
                    . "<span class=\"mad4b-tl-v2-pill {$price_cls}\">" . esc_html($plbl) . "</span>"
                    . "</div></div>"
                    . "<input type=\"checkbox\" class=\"mad4b-tl-v4-svc-cb\" value=\"" . esc_attr($skey) . "\" data-price-usd=\"" . esc_attr((string)$p_usd) . "\" data-price-target=\"" . esc_attr((string)$p_tgt) . "\" data-charge-basis=\"" . esc_attr($basis) . "\" data-seat-capacity=\"" . esc_attr($sv_seats) . "\" data-luggage-capacity=\"" . esc_attr($sv_luggage) . "\" data-service-label=\"" . esc_attr($slbl) . "\" />"
                    . "</label>";
                $out .= self::render_card_from_jet_listing('mad4b_tl_addon_listing_id', [
                    '{{CARD_EXTRA_CLASS}}' => $card_incl_cls,
                    '{{INCLUSION_MODE}}'   => esc_attr($is_incl ? 'included' : 'optional'),
                    '{{ITEM_KEY}}'         => esc_attr($skey),
                    '{{BADGE_CLASS}}'      => esc_attr($badge_cls),
                    '{{MEDIA_HTML}}'       => $media_html,
                    '{{TITLE}}'            => esc_html($slbl),
                    '{{BADGE_TEXT}}'       => esc_html($badge_txt),
                    '{{PRICE_CLASS}}'      => esc_attr($price_cls),
                    '{{PRICE_LABEL}}'      => esc_html($plbl),
                    '{{PRICE_USD}}'        => esc_attr((string)$p_usd),
                    '{{PRICE_TARGET}}'     => esc_attr((string)$p_tgt),
                    '{{CHARGE_BASIS}}'     => esc_attr($basis),
                    '{{SEAT_CAPACITY}}'    => esc_attr($sv_seats),
                    '{{LUGGAGE_CAPACITY}}' => esc_attr($sv_luggage),
                    '{{CHECKBOX_ATTRS}}'   => '',
                ], $fallback);
            }
            $out .= "</div>";
        }

        $out .= "</div>";
        return $out;
    }

    public static function render_interactive_html($tour_id, $rate_id = 0, array $opts = [], ?array $preloaded = null) {
        $layout_mode = in_array($opts["layout_mode"] ?? "slider", ["slider", "grid", "dropdown"], true) ? $opts["layout_mode"] : "slider";
        $card_mode = ($opts["card_mode"] ?? "builtin") === "jet_listing" ? "jet_listing" : "builtin";
        $listing_id = (int)($opts["jet_listing_id"] ?? 0);
        $adults = max(1, (int)($opts["adults"] ?? 2));
        $currency = strtoupper(trim((string)($opts["currency"] ?? "USD"))) ?: "USD";
        $show_radio = ($opts["enable_radio_select"] ?? "yes") === "yes";
        $show_acc = ($opts["enable_card_accordion"] ?? "yes") === "yes";
        $mobile_collapse = ($opts["accordion_mobile_collapse"] ?? "yes") === "yes";
        $acc_lbl = (string)($opts["accordion_label"] ?? "Details, Specs & Schedule");
        $show_delta = ($opts["show_live_price_delta"] ?? "yes") === "yes";
        $sync_ff = ($opts["sync_fluent_form"] ?? "yes") === "yes";
        $fire_ev = ($opts["dispatch_custom_events"] ?? "yes") === "yes";
        $inj_road = ($opts["inject_road_transfers"] ?? "yes") === "yes";
        $inj_svc = ($opts["inject_services"] ?? "yes") === "yes";
        $accent = esc_attr($opts["accent_color"] ?? "#0f2e4a");
        $rail = esc_attr($opts["rail_color"] ?? "#cbd5e1");

        $enr = $preloaded !== null ? $preloaded : self::build_enriched_timeline($tour_id, $rate_id, $adults, $currency);
        $stages = $enr["stages"] ?? [];
        if (empty($stages)) {
            return "<div class=\"mad4b-tl-empty\">No sequential stages found.</div>";
        }
        $eff_rid = (int)($enr["rate_id"] ?? 0);
        $eff_curr = esc_attr((string)($enr["currency"] ?? $currency));
        $eff_adults = max(1, (int)($enr["adults"] ?? $adults));
        $bp = (array)($enr["base_pricing"] ?? []);
        $base_avail = !empty($bp["available"]) ? 1 : 0;
        $base_total = (float)($bp["base_total"] ?? 0.0);
        $base_unit = (float)($bp["unit_price"] ?? 0.0);
        $base_occ = (string)($bp["occupancy"] ?? "double");

        $notice_html = "";
        if ($eff_rid > 0 && class_exists("MAD4B_Component_Rollup_Mode_V1")) {
            $rev = MAD4B_Component_Rollup_Mode_V1::evaluate_rate_rollup((int)$tour_id, $eff_rid, $eff_adults, (string)($enr["currency"] ?? $currency));
            $diag = (string)($rev["diagnostic_state"] ?? "");
            $miss = (array)($rev["missing_components"] ?? []);
            if ($diag === "hybrid_transitional" || (!empty($miss) && $diag !== "manual_exception")) {
                $miss_ids = array_values(array_unique(array_filter(array_map(fn($m) => !empty($m["post_id"]) ? ("#" . (int)$m["post_id"]) : "", $miss))));
                $miss_txt = !empty($miss_ids) ? (" (" . implode(", ", $miss_ids) . ")") : "";
                $admin_diag = "";
                if (function_exists("current_user_can") && current_user_can("manage_options")) {
                    $admin_diag = "<div style=\"margin-top:4px;font-size:10px;color:#94a3b8;\">[Admin] " . esc_html($diag) . " — " . count($miss) . " pending cost" . esc_html($miss_txt) . "</div>";
                }
                $notice_html = "<div class=\"mad4b-tl-v7-notice\" role=\"status\" data-diagnostic-state=\"" . esc_attr($diag) . "\" data-missing-count=\"" . count($miss) . "\">"
                    . "<strong>Estimated pricing shown:</strong> Final rates and availability are confirmed by our travel specialist upon request."
                    . $admin_diag
                    . "</div>";
            }
        }
        $html = "<div class=\"mad4b-tl-v4 mad4b-tl-v5\" data-tour-id=\"" . (int)$tour_id . "\" data-rate-id=\"" . $eff_rid . "\" data-currency=\"" . $eff_curr . "\" data-adults=\"" . $eff_adults . "\" data-base-avail=\"" . $base_avail . "\" data-base-total=\"" . esc_attr((string)$base_total) . "\" data-base-unit=\"" . esc_attr((string)$base_unit) . "\" data-base-occ=\"" . esc_attr($base_occ) . "\" data-layout=\"" . esc_attr($layout_mode) . "\" data-card-mode=\"" . esc_attr($card_mode) . "\" data-mobile-collapse=\"" . ($mobile_collapse ? "1" : "0") . "\" data-sync-ff=\"" . ($sync_ff ? "1" : "0") . "\" data-fire-events=\"" . ($fire_ev ? "1" : "0") . "\" style=\"--mad4b-tl-accent:{$accent};--mad4b-tl-rail:{$rail};\">" . $notice_html;

        $before_roads = [];
        $after_roads = [];
        $before_svcs = [];
        $after_svcs = [];
        if ($inj_road && !empty($enr["injections"]["road_transfers"])) {
            foreach ($enr["injections"]["road_transfers"] as $rt) {
                [$pos, $idx] = self::match_injection_slot($rt, "road", $stages);
                if ($pos === "before") { $before_roads[$idx][] = $rt; } else { $after_roads[$idx][] = $rt; }
            }
        }
        if ($inj_svc && !empty($enr["injections"]["services"])) {
            foreach ($enr["injections"]["services"] as $sv) {
                [$pos, $idx] = self::match_injection_slot($sv, "service", $stages);
                if ($pos === "before") { $before_svcs[$idx][] = $sv; } else { $after_svcs[$idx][] = $sv; }
            }
        }
        $tier_str = (string)($enr["tier"] ?? "");

        foreach ($stages as $st_idx => $st) {
            if (!empty($before_roads[$st_idx]) || !empty($before_svcs[$st_idx])) {
                $html .= self::render_ctx_injection_block($before_roads[$st_idx] ?? [], $before_svcs[$st_idx] ?? [], $tier_str);
            }
            $num = str_pad((string)$st["order"], 2, "0", STR_PAD_LEFT);
            $rname = "mad4b_tl_stage_" . $eff_rid . "_" . $st["stage_key"];
            $kind = (string)$st["kind"];
            $opt_cnt = count($st["options"]);
            $meta = $st["nights"] > 0 ? (" · " . (int)$st["nights"] . "N") : "";
            if ($st["board"] !== "") $meta .= " · " . esc_html($st["board"]);
            $is_open = self::resolve_stage_accordion_open($kind, $opts);
            $acc_attr = $is_open ? " open data-desktop-open=\"1\"" : " data-desktop-open=\"0\"";

            // V24: resolve initial default option (lowest-priced option at index 0) + first child unit if available
            $def_op_title = "";
            $def_unit_title = "";
            if ($opt_cnt > 0 && !empty($st["options"][0])) {
                $def_op0 = $st["options"][0];
                $def_op_title = trim((string)($def_op0["title"] ?? ""));
                if (in_array($kind, ["hotel", "cruise"], true) && !empty($def_op0["id"])) {
                    $def_units = self::get_property_child_units((int)$def_op0["id"]);
                    if (!empty($def_units[0]["label"])) {
                        $def_unit_title = trim((string)$def_units[0]["label"]);
                    }
                }
            }
            $html .= "<div class=\"mad4b-tl-v2-item\" data-stage-key=\"" . esc_attr($st["stage_key"]) . "\" data-stage-kind=\"" . esc_attr($kind) . "\">";
            $html .= "<span class=\"mad4b-tl-v2-node\">" . esc_html($num) . "</span>";
            $_st_opt_cnt_html = $opt_cnt > 0 ? "<span class=\"mad4b-tl-v2-cnt\">" . $opt_cnt . " opt</span>" : "";
            $_st_change_html = $opt_cnt > 1 ? "<span class=\"mad4b-tl-v24-stage-hint\">Change</span>" : "";
            $_st_nav_html = ($layout_mode === "slider" && $opt_cnt > 1)
                ? "<span class=\"mad4b-tl-v2-nav\"><button type=\"button\" data-dir=\"prev\" aria-label=\"Previous\">‹</button> <button type=\"button\" data-dir=\"next\" aria-label=\"Next\">›</button></span>"
                : "";
            $_st_picked_html = "";
            if ($def_op_title !== "") {
                $_st_picked_html = "<span class=\"mad4b-tl-v24-stage-picked\" data-role=\"stage-picked\"><span class=\"pk-lbl\">Default:</span> <strong class=\"pk-name\">" . esc_html($def_op_title) . "</strong>"
                    . ($def_unit_title !== "" ? " <span class=\"pk-unit\">· " . esc_html($def_unit_title) . "</span>" : " <span class=\"pk-unit\"></span>")
                    . "</span>";
            }
            $_st_outer_html = $html;
            $html = "";

            if ($opt_cnt > 0) {
                if ($layout_mode === "dropdown") {
                    $html .= "<select class=\"mad4b-tl-v4-select\" name=\"" . esc_attr($rname) . "\" data-stage-key=\"" . esc_attr($st["stage_key"]) . "\" data-stage-kind=\"" . esc_attr($kind) . "\">";
                    foreach ($st["options"] as $op) {
                        $delta_num = (isset($op["delta_selling"]) && is_numeric($op["delta_selling"])) ? (float)$op["delta_selling"] : 0.0;
                        $html .= "<option value=\"" . (int)$op["id"] . "\" data-delta=\"" . esc_attr((string)$delta_num) . "\" data-option-title=\"" . esc_attr($op["title"]) . "\">" . esc_html($op["title"]) . " — " . esc_html($op["badge"]) . "</option>";
                    }
                    $html .= "</select>";
                } else {
                    $html .= "<div class=\"mad4b-tl-v2-track is-" . esc_attr($layout_mode) . "\">";
                    foreach ($st["options"] as $oi => $op) {
                        $chk = ($oi === 0) ? " checked" : "";
                        $delta_num = (isset($op["delta_selling"]) && is_numeric($op["delta_selling"])) ? (float)$op["delta_selling"] : 0.0;
                        $sel_cls = ($oi === 0) ? " is-selected" : "";
                        $_p_card_open = "<div class=\"mad4b-tl-v2-card" . $sel_cls . "\" data-option-id=\"" . (int)$op["id"] . "\" data-option-type=\"" . esc_attr($op["post_type"]) . "\" data-delta=\"" . esc_attr((string)$delta_num) . "\">";
                        $_p_lid = absint(get_option("mad4b_tl_property_card_listing_id", 0));
                        if ($_p_lid > 0 && in_array($kind, ["hotel", "cruise"], true) && get_post_type($_p_lid) === "jet-engine" && get_post_status($_p_lid) === "publish") {
                            $_p_card_open = "<div class=\"mad4b-tl-v2-card" . $sel_cls . "\" data-option-id=\"" . (int)$op["id"] . "\" data-option-type=\"" . esc_attr($op["post_type"]) . "\" data-delta=\"" . esc_attr((string)$delta_num) . "\" data-je-listing=\"" . $_p_lid . "\">";
                        }
                        $html .= $_p_card_open;
                        if ($card_mode === "jet_listing" && $listing_id > 0) {
                            $custom = self::render_jetengine_listing_item($listing_id, $op["id"]);
                            if ($custom !== "") {
                                $html .= $custom;
                                if ($show_radio) {
                                    $html .= "<label class=\"mad4b-tl-v2-cardhead\"><input type=\"radio\" class=\"mad4b-tl-v4-radio\" name=\"" . esc_attr($rname) . "\" value=\"" . (int)$op["id"] . "\" data-stage-key=\"" . esc_attr($st["stage_key"]) . "\" data-delta=\"" . esc_attr((string)$delta_num) . "\" data-option-title=\"" . esc_attr($op["title"]) . "\"" . $chk . " /> Select</label>";
                                }
                                $html .= "</div>";
                                continue;
                            }
                        }
                        $prop_units_pre = (in_array($kind, ["hotel", "cruise"], true) && !empty($op["id"]))
                            ? self::get_property_child_units((int)$op["id"]) : [];
                        $p_sgl = 0.0; $p_dbl = 0.0; $p_tpl = 0.0; $p_curr = "USD";
                        if (!empty($prop_units_pre)) {
                            $u0 = $prop_units_pre[0];
                            $p_sgl = (float)($u0["single"] ?? 0);
                            $p_dbl = (float)($u0["double"] ?? 0);
                            $p_tpl = (float)($u0["triple"] ?? 0);
                            $p_curr = (string)($u0["currency"] ?? "USD");
                        }
                        $prop_qv_json = esc_attr(wp_json_encode([
                            "kind" => "property",
                            "property_id" => (int)($op["id"] ?? 0),
                            "label" => (string)($op["title"] ?? ""),
                            "property_title" => (string)($st["destination"] ?? ""),
                            "board" => (string)($op["badge"] ?? ""),
                            "currency" => $p_curr,
                            "single" => $p_sgl,
                            "double" => $p_dbl,
                            "triple" => $p_tpl,
                            "gallery" => array_slice(array_values(array_filter((array)($op["gallery"] ?? []))), 0, 10),
                            "specs" => array_values(array_filter((array)($op["specs"] ?? []))),
                            "amenities" => array_values(array_filter((array)($op["amenities"] ?? []))),
                            "is_hotel_fallback" => false,
                        ]));
                        $html .= "<div class=\"mad4b-tl-v23-galwrap\">";
                        if (!empty($op["gallery"])) {
                            $html .= "<div class=\"mad4b-tl-v2-gal\">";
                            foreach ($op["gallery"] as $g) {
                                $html .= "<img src=\"" . esc_url(self::upgrade_url_to_hd((string)$g)) . "\" alt=\"" . esc_attr($op["title"]) . "\" loading=\"lazy\" decoding=\"async\" draggable=\"false\" />";
                            }
                            $html .= "</div>";
                        }
                        $html .= "<button type=\"button\" class=\"mad4b-tl-v13-qv-btn mad4b-tl-v16-pqv\" data-qv=\"" . $prop_qv_json . "\" aria-label=\"Quick view property\" title=\"Property quick view\">👁</button>";
                        $html .= "</div>";
                        $html .= "<label class=\"mad4b-tl-v2-cardhead\"><span>" . esc_html($op["title"]) . "</span>";
                        if ($show_radio) {
                            $html .= "<input type=\"radio\" class=\"mad4b-tl-v4-radio\" name=\"" . esc_attr($rname) . "\" value=\"" . (int)$op["id"] . "\" data-stage-key=\"" . esc_attr($st["stage_key"]) . "\" data-delta=\"" . esc_attr((string)$delta_num) . "\" data-option-title=\"" . esc_attr($op["title"]) . "\"" . $chk . " />";
                        }
                        $html .= "</label>";
                        // V10 semantic top badges (always visible, matching legacy color hierarchy)
                        $top_badges = "";
                        $badge_txt = trim((string)($op["badge"] ?? ""));
                        if ($badge_txt !== "") {
                            $p_cls = (stripos($badge_txt, "included") !== false) ? "is-included" : ((stripos($badge_txt, "confirm") !== false) ? "is-on-confirm" : (($delta_num < -0.004) ? "is-price-neg" : (($delta_num > 0.004) ? "is-price-pos" : "is-price-base")));
                            $top_badges .= "<span class=\"mad4b-tl-v2-pill {$p_cls}\">" . esc_html($badge_txt) . "</span>";
                        } else {
                            $src_tier = (string)($op["selling_source"] ?? $op["pricing_source"] ?? "");
                            $has_price = (isset($op["delta_selling"]) && is_numeric($op["delta_selling"]) && abs($delta_num) > 0.004)
                                || (!empty($op["selling_rate"]) && (float)$op["selling_rate"] > 0)
                                || (!empty($op["resolved_price"]) && (float)$op["resolved_price"] > 0)
                                || in_array($src_tier, ["1_approved_selling_rate", "2_cost_plus_markup", "3_direct_selling_price"], true);
                            if ($has_price && $delta_num < -0.004) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-price-neg\">-" . number_format(abs($delta_num), 2) . " " . esc_html($eff_curr) . "</span>";
                            } elseif ($has_price && $delta_num > 0.004) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-price-pos\">+" . number_format($delta_num, 2) . " " . esc_html($eff_curr) . "</span>";
                            } elseif ($has_price) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-included\">✓ Included</span>";
                            } else {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-on-confirm\">On confirmation</span>";
                            }
                        }
                        if (!empty($op["featured"])) {
                            $top_badges .= "<span class=\"mad4b-tl-v2-pill is-featured\">Featured</span>";
                        }
                        $acc_specs = [];
                        foreach ((array)($op["specs"] ?? []) as $sp) {
                            $sp_s = trim((string)$sp);
                            if ($sp_s === "") continue;
                            if (preg_match("/\bstar\b/i", $sp_s)) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-star\">" . esc_html($sp_s) . "</span>";
                            } elseif (preg_match("/unit\s*rate/i", $sp_s)) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-rate-unit\">" . esc_html($sp_s) . "</span>";
                            } elseif (preg_match("/seasonal\s*rate/i", $sp_s)) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-rate-seasonal\">" . esc_html($sp_s) . "</span>";
                            } else {
                                $acc_specs[] = $sp_s;
                            }
                        }
                        $tr_sched = null;
                        if (in_array($kind, ["hotel", "cruise"], true) && !empty($op["id"])) {
                            $db = self::get_property_depth_badges((int)$op["id"]);
                            if ($db["star"] !== "" && strpos($top_badges, "is-star") === false) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-star\">" . esc_html($db["star"]) . "</span>";
                            }
                            if ($db["tier_label"] !== "" && strpos($top_badges, "is-rate-") === false) {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill " . esc_attr($db["tier_class"]) . "\">" . esc_html($db["tier_label"]) . "</span>";
                            }
                        } elseif (in_array($kind, ["sleeper_train", "domestic_flight"], true) && !empty($op["id"])) {
                            $tr_sched = self::get_transport_schedule_meta((int)$op["id"]);
                            if ($tr_sched["mode_label"] !== "") {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-rate-unit\">" . esc_html($tr_sched["mode_label"]) . "</span>";
                            }
                            if ($tr_sched["operator"] !== "") {
                                $top_badges .= "<span class=\"mad4b-tl-v2-pill is-rate-seasonal\">" . esc_html($tr_sched["operator"]) . "</span>";
                            }
                        }
                        if ($top_badges !== "") {
                            $html .= "<div class=\"mad4b-tl-v10-badges\">" . $top_badges . "</div>";
                        }
                        if (is_array($tr_sched) && ($tr_sched["route"] !== "" || $tr_sched["schedule"] !== "" || $tr_sched["duration"] !== "")) {
                            $html .= "<div class=\"mad4b-tl-v12-sched\">";
                            if ($tr_sched["route"] !== "") {
                                $html .= "<div class=\"mad4b-tl-v12-sched-row\"><span class=\"mad4b-tl-v12-sched-lbl\">Route</span><span class=\"mad4b-tl-v12-sched-val\">" . esc_html($tr_sched["route"]) . "</span></div>";
                            }
                            if ($tr_sched["schedule"] !== "") {
                                $html .= "<div class=\"mad4b-tl-v12-sched-row\"><span class=\"mad4b-tl-v12-sched-lbl\">Schedule</span><span class=\"mad4b-tl-v12-sched-val\">" . esc_html($tr_sched["schedule"]) . "</span></div>";
                            }
                            if ($tr_sched["duration"] !== "") {
                                $html .= "<div class=\"mad4b-tl-v12-sched-row\"><span class=\"mad4b-tl-v12-sched-lbl\">Duration</span><span class=\"mad4b-tl-v12-sched-val\">" . esc_html($tr_sched["duration"]) . "</span></div>";
                            }
                            $html .= "</div>";
                            if (!empty($tr_sched["stops"])) {
                                $stops_cnt = count($tr_sched["stops"]);
                                $html .= "<details class=\"mad4b-tl-v2-acc mad4b-tl-v22-stops-acc\"><summary>Stops <span class=\"mad4b-tl-v22-stops-cnt\">(" . $stops_cnt . ")</span></summary><div class=\"mad4b-tl-v22-stops-body\">" . esc_html(implode(" → ", $tr_sched["stops"])) . "</div></details>";
                            }
                        }
                        if (in_array($kind, ["hotel", "cruise"], true) && !empty($op["id"])) {
                            $child_units = $prop_units_pre;
                            if (!empty($child_units)) {
                                $unit_lbl = ($kind === "cruise") ? "Cabin / Unit" : "Room / Unit";
                                $uname = "mad4b_unit_" . $eff_rid . "_" . $st["stage_key"] . "_" . (int)$op["id"];
                                $html .= "<div class=\"mad4b-tl-v11-unit-wrap\">";
                                $html .= "<span class=\"mad4b-tl-v11-unit-lbl\">" . esc_html($unit_lbl) . " (" . count($child_units) . ")</span>";
                                $html .= "<div class=\"mad4b-tl-v13-units-strip\">";
                                $units_acc_html = ""; foreach ($child_units as $cui => $cu) {
                                    $uchk = ($cui === 0) ? " checked" : "";
                                    $uscl = ($cui === 0) ? " is-unit-selected" : "";
                                    $sub_txt = $cu["board"] !== "" ? $cu["board"] : "Room";
                                    $u_am = !empty($cu["amenities"]) ? (array)$cu["amenities"] : (array)($op["amenities"] ?? []);
                                    $u_sp = !empty($cu["specs"]) ? (array)$cu["specs"] : [];
                                    $qv_payload = esc_attr(wp_json_encode([
                                        "kind" => "unit",
                                        "primary_occ" => self::detect_unit_primary_occupancy((string)$cu["label"], $u_sp),
                                        "property_id" => (int)$op["id"],
                                        "property_title" => (string)($op["title"] ?? ""),
                                        "stage_key" => (string)$st["stage_key"],
                                        "unit_id" => (int)$cu["id"],
                                        "label" => (string)$cu["label"],
                                        "board" => (string)$cu["board"],
                                        "currency" => (string)$cu["currency"],
                                        "single" => (float)$cu["single"],
                                        "double" => (float)$cu["double"],
                                        "triple" => (float)$cu["triple"],
                                        "gallery" => (array)$cu["gallery"],
                                        "is_hotel_fallback" => !empty($cu["is_hotel_fallback"]),
                                        "specs" => $u_sp,
                                        "amenities" => $u_am,
                                    ]));
                                    $u_media = !empty($cu["thumb"])
                                        ? "<img src=\"" . esc_url($cu["thumb"]) . "\" alt=\"" . esc_attr($cu["label"]) . "\" loading=\"lazy\" draggable=\"false\" />"
                                        : "🛏";
                                    $u_pills = "";
                                    if (!empty($u_sp) || !empty($u_am)) {
                                        $u_pills .= "<span class=\"mad4b-tl-v15-upills\">";
                                        foreach (array_slice($u_sp, 0, 3) as $sp_it) {
                                            $u_pills .= "<span class=\"mad4b-tl-v15-upill\">" . esc_html((string)$sp_it) . "</span>";
                                        }
                                        foreach (array_slice($u_am, 0, 2) as $am_it) {
                                            $u_pills .= "<span class=\"mad4b-tl-v15-upill is-am\">" . esc_html((string)$am_it) . "</span>";
                                        }
                                        $u_pills .= "</span>";
                                    }
                                    $u_fallback = "<label class=\"mad4b-tl-v13-ucard{$uscl}\" data-stage-key=\"" . esc_attr($st["stage_key"]) . "\" data-property-id=\"" . (int)$op["id"] . "\" data-unit-id=\"" . (int)$cu["id"] . "\">"
                                        . "<input type=\"radio\" class=\"mad4b-tl-v13-uradio\" name=\"" . esc_attr($uname) . "\" value=\"" . (int)$cu["id"] . "\" data-stage-key=\"" . esc_attr($st["stage_key"]) . "\" data-property-id=\"" . (int)$op["id"] . "\" data-unit-label=\"" . esc_attr($cu["label"]) . "\"{$uchk} />"
                                        . "<span class=\"mad4b-tl-v15-utop\">"
                                        . "<span class=\"mad4b-tl-v13-uthumb\">{$u_media}</span>"
                                        . "<span class=\"mad4b-tl-v13-ubody\">"
                                        . "<span class=\"mad4b-tl-v13-uname\" title=\"" . esc_attr($cu["label"]) . "\">" . esc_html($cu["label"]) . "</span>"
                                        . "<span class=\"mad4b-tl-v13-usub\">" . esc_html($sub_txt) . "</span>"
                                        . "</span>"
                                        . "<button type=\"button\" class=\"mad4b-tl-v13-qv-btn\" data-qv=\"" . $qv_payload . "\" aria-label=\"Quick view room photos\" title=\"Quick view\">👁</button>"
                                        . "</span>{$u_pills}</label>";
                                    $units_acc_html .= self::render_card_from_jet_listing('mad4b_tl_unit_card_listing_id', [
                                        '{{SELECTED_CLASS}}' => $uscl,
                                        '{{STAGE_KEY}}'      => esc_attr($st["stage_key"]),
                                        '{{PROPERTY_ID}}'    => (string)(int)$op["id"],
                                        '{{UNIT_ID}}'        => (string)(int)$cu["id"],
                                        '{{RADIO_NAME}}'     => esc_attr($uname),
                                        '{{TITLE}}'          => esc_html($cu["label"]),
                                        '{{SUBTITLE}}'       => esc_html($sub_txt),
                                        '{{CHECKED_ATTR}}'   => $uchk,
                                        '{{MEDIA_HTML}}'     => $u_media,
                                        '{{QV_PAYLOAD}}'     => $qv_payload,
                                        '{{PILLS_HTML}}'     => $u_pills,
                                    ], $u_fallback);
                                }
                                $html .= $units_acc_html . "</div></div>";
                            }
                        }
                        if ($show_acc) {
                            $am_list = array_values(array_filter(array_map("strval", (array)($op["amenities"] ?? []))));
                            $html .= "<details class=\"mad4b-tl-v2-acc\" data-stage-kind=\"" . esc_attr($kind) . "\"{$acc_attr}><summary>" . esc_html($acc_lbl) . "</summary>";
                            if (!empty($acc_specs)) {
                                $html .= "<div class=\"mad4b-tl-v18-sec\"><div class=\"mad4b-tl-v18-sec-title\">Specs</div><div class=\"mad4b-tl-v2-meta\" style=\"padding:0\">";
                                foreach ($acc_specs as $p) {
                                    $html .= "<span class=\"mad4b-tl-v2-pill is-spec\">" . esc_html($p) . "</span>";
                                }
                                $html .= "</div></div>";
                            }
                            if (!empty($am_list)) {
                                $html .= "<div class=\"mad4b-tl-v18-sec\"><div class=\"mad4b-tl-v18-sec-title\">Amenities (" . count($am_list) . ")</div><ul class=\"mad4b-tl-v18-am-list\">";
                                foreach ($am_list as $am) {
                                    $ic = self::get_amenity_icon_by_name($am);
                                    $html .= "<li class=\"mad4b-tl-v18-am-item\"><span class=\"ic\">" . esc_html($ic) . "</span><span class=\"tx\" title=\"" . esc_attr($am) . "\">" . esc_html($am) . "</span></li>";
                                }
                                $html .= "</ul></div>";
                            }
                            $html .= "</details>";
                        }
                        if (in_array($kind, ["hotel", "cruise"], true) && !empty($op["id"])) {
                            $extra_meals = self::get_property_extra_meals((int)$op["id"]);
                            if (!empty($extra_meals)) {
                                $html .= "<details class=\"mad4b-tl-v2-acc mad4b-tl-v31-meals-acc\"><summary>🍽 Extra Meals &amp; Supplements <span class=\"mad4b-tl-v22-stops-cnt\">(" . count($extra_meals) . ")</span></summary><div class=\"mad4b-tl-v31-meals-body\"><div class=\"mad4b-tl-v11-addon-grid\">";
                                foreach ($extra_meals as $em) {
                                    $is_supp = ($em["kind"] === "supplement");
                                    $m_mode = (string)($em["inclusion_mode"] ?? (!empty($em["mandatory"]) ? "mandatory" : "optional"));
                                    $is_mand = ($m_mode === "mandatory");
                                    $is_m_incl = ($m_mode === "included");
                                    $m_key = (string)($em["key"] ?? ("meal_" . (int)$op["id"]));
                                    $m_lbl = (string)($em["label"] ?? "");
                                    $m_badge_cls = $is_m_incl ? "is-included-badge" : ($is_supp ? "is-supplement" : "is-meal");
                                    $m_badge_txt = $is_m_incl ? "✓ Included" : ($is_mand ? "Mandatory" : ($is_supp ? "Optional Supplement" : "Extra Meal"));
                                    $m_season = trim((string)($em["season"] ?? ""));
                                    $m_season_html = $m_season !== "" ? "<span class=\"mad4b-tl-v8-ctx-badge is-addon\">" . esc_html($m_season) . "</span>" : "";
                                    $m_price = (float)($em["price_usd"] ?? 0);
                                    $m_price_cls = ($m_price > 0) ? "is-price-neg" : "is-price-base";
                                    $m_price_lbl = (string)($em["badge"] ?? "On confirmation");
                                    $m_basis = (string)($em["charge_basis"] ?? "per_person");
                                    $m_img = trim((string)($em["image_url"] ?? ""));
                                    $m_media = $m_img !== ""
                                        ? "<img src=\"" . esc_url($m_img) . "\" alt=\"" . esc_attr($m_lbl) . "\" loading=\"lazy\" />"
                                        : ($is_supp ? "✨" : "🍽");
                                    $m_card_cls = $is_mand ? " is-mandatory-card" : "";
                                    $m_cb_attrs = $is_mand ? ' checked="checked" disabled="disabled"' : '';
                                    $m_fallback = "<label class=\"mad4b-tl-v11-addon-card{$m_card_cls}\" data-role=\"extra_meal_card\" data-meal-kind=\"" . esc_attr($em["kind"]) . "\" data-mandatory=\"" . ($is_mand ? "1" : "0") . "\" data-inj-key=\"" . esc_attr($m_key) . "\">"
                                        . "<div class=\"mad4b-tl-v11-addon-media {$m_badge_cls}\">{$m_media}</div>"
                                        . "<div class=\"mad4b-tl-v11-addon-body\">"
                                        . "<div class=\"mad4b-tl-v11-addon-title\">" . esc_html($m_lbl) . "</div>"
                                        . "<div class=\"mad4b-tl-v11-addon-meta\">"
                                        . "<span class=\"mad4b-tl-v8-ctx-badge {$m_badge_cls}\">" . esc_html($m_badge_txt) . "</span>"
                                        . $m_season_html
                                        . "<span class=\"mad4b-tl-v2-pill {$m_price_cls}\">" . esc_html($m_price_lbl) . "</span>"
                                        . "</div></div>"
                                        . "<input type=\"checkbox\" class=\"mad4b-tl-v4-svc-cb\" value=\"" . esc_attr($m_key) . "\" data-price-usd=\"" . esc_attr((string)$m_price) . "\" data-price-target=\"" . esc_attr((string)$m_price) . "\" data-charge-basis=\"" . esc_attr($m_basis) . "\" data-service-label=\"" . esc_attr($m_lbl) . "\"{$m_cb_attrs} />"
                                        . "</label>";
                                    $html .= self::render_card_from_jet_listing('mad4b_tl_extra_meal_listing_id', [
                                        '{{CARD_EXTRA_CLASS}}' => $m_card_cls,
                                        '{{MEAL_KIND}}'        => esc_attr((string)$em["kind"]),
                                        '{{IS_MANDATORY}}'     => $is_mand ? '1' : '0',
                                        '{{ITEM_KEY}}'         => esc_attr($m_key),
                                        '{{BADGE_CLASS}}'      => esc_attr($m_badge_cls),
                                        '{{MEDIA_HTML}}'       => $m_media,
                                        '{{TITLE}}'            => esc_html($m_lbl),
                                        '{{BADGE_TEXT}}'       => esc_html($m_badge_txt),
                                        '{{SEASON_HTML}}'      => $m_season_html,
                                        '{{PRICE_CLASS}}'      => esc_attr($m_price_cls),
                                        '{{PRICE_LABEL}}'      => esc_html($m_price_lbl),
                                        '{{PRICE_USD}}'        => esc_attr((string)$m_price),
                                        '{{PRICE_TARGET}}'     => esc_attr((string)$m_price),
                                        '{{CHARGE_BASIS}}'     => esc_attr($m_basis),
                                        '{{CHECKBOX_ATTRS}}'   => $m_cb_attrs,
                                    ], $m_fallback);
                                }
                                $html .= "</div></div></details>";
                            }
                        }
                        $html .= "</div>";
                    }
                    $html .= "</div>";
                }
            }
            $_st_body_html = $html;
            $_st_fallback = "<details class=\"mad4b-tl-v24-stage-acc\" data-stage-key=\"" . esc_attr($st["stage_key"]) . "\">"
                . "<summary class=\"mad4b-tl-v2-head mad4b-tl-v24-stage-sum\">"
                . "<span class=\"mad4b-tl-v24-stage-title\"><span class=\"mad4b-tl-v24-stage-chev\" aria-hidden=\"true\">▸</span><strong>Stage " . (int)$st["order"] . ": " . esc_html($st["destination"]) . $meta . "</strong></span>"
                . "<span class=\"mad4b-tl-v2-right\">" . $_st_opt_cnt_html . "<span class=\"mad4b-tl-v2-badge\">" . esc_html($st["type_label"]) . "</span>" . $_st_change_html . $_st_nav_html . "</span>"
                . $_st_picked_html
                . "</summary><div class=\"mad4b-tl-v24-stage-body\">" . $_st_body_html . "</div></details>";
            $html = $_st_outer_html . self::render_card_from_jet_listing('mad4b_tl_stage_acc_listing_id', [
                '{{STAGE_KEY}}'        => esc_attr($st["stage_key"]),
                '{{STAGE_ORDER}}'      => (string)(int)$st["order"],
                '{{DESTINATION}}'      => esc_html($st["destination"]),
                '{{META}}'             => $meta,
                '{{OPT_COUNT_HTML}}'   => $_st_opt_cnt_html,
                '{{TYPE_LABEL}}'       => esc_html($st["type_label"]),
                '{{CHANGE_HINT_HTML}}' => $_st_change_html,
                '{{NAV_HTML}}'         => $_st_nav_html,
                '{{PICKED_HTML}}'      => $_st_picked_html,
                '{{BODY_HTML}}'        => $_st_body_html,
            ], $_st_fallback) . "</div>";
            if (!empty($after_roads[$st_idx]) || !empty($after_svcs[$st_idx])) {
                $html .= self::render_ctx_injection_block($after_roads[$st_idx] ?? [], $after_svcs[$st_idx] ?? [], $tier_str);
            }
        }

        if ($show_delta) {
            $base_fmt = $base_avail ? (number_format($base_total, 2) . " " . $eff_curr) : "On confirmation";
            $_base_html = $base_avail
                ? "<span>Base (" . $eff_adults . "× " . esc_html($base_occ) . "): <strong class=\"mad4b-tl-v6-base-val\">" . $base_fmt . "</strong></span>"
                : "";
            $_delta_fallback = "<div class=\"mad4b-tl-v5-delta-bar\" data-role=\"live_price_delta\" aria-live=\"polite\">"
                . $_base_html
                . "<span>Stages Delta: <strong class=\"mad4b-tl-v5-stage-delta\">0.00 " . $eff_curr . "</strong></span>"
                . "<span>Added Services: <strong class=\"mad4b-tl-v5-svc-delta\">0.00 " . $eff_curr . "</strong></span>"
                . "<span>Net Delta: <strong class=\"mad4b-tl-v5-net-val\">0.00 " . $eff_curr . "</strong></span>"
                . "<span class=\"mad4b-tl-v5-net\">Est. Total: <span class=\"mad4b-tl-v6-est-total\">" . $base_fmt . "</span></span>"
                . "</div>";
            $html .= self::render_card_from_jet_listing('mad4b_tl_delta_bar_listing_id', [
                '{{BASE_HTML}}' => $_base_html,
                '{{CURRENCY}}'  => esc_html($eff_curr),
                '{{BASE_FMT}}'  => esc_html($base_fmt),
            ], $_delta_fallback);
        }

        $html .= "<script>(function(){var root=document.currentScript.parentNode;if(!root)return;var _uid=\"m4bi\"+Math.random().toString(36).slice(2,7);root.querySelectorAll(\"input[type=radio][name]\").forEach(function(ri){ri.name=ri.name+\"_\"+_uid;});var isAr=(document.documentElement.lang||\"\").toLowerCase().indexOf(\"ar\")===0;var lblDef=isAr?\"الافتراضي:\":\"Default:\";var lblSel=isAr?\"المختار:\":\"Selected:\";var curr=root.dataset.currency||\"USD\";var adults=Math.max(1,parseInt(root.dataset.adults||\"2\",10)||2);function fmt(n){var a=Math.abs(n).toFixed(2);return (n>0.004?\"+\":(n<-0.004?\"-\":\"\"))+a+\" \"+curr;}function applyMobile(){if(root.dataset.mobileCollapse!==\"1\")return;var isMob=window.matchMedia&&window.matchMedia(\"(max-width:768px)\").matches;root.querySelectorAll(\"details.mad4b-tl-v2-acc\").forEach(function(d){if(isMob){d.removeAttribute(\"open\");}else if(d.dataset.desktopOpen===\"1\"){d.setAttribute(\"open\",\"\");}});}function emit(){var stDelta=0,svDelta=0,sel={tour_id:root.dataset.tourId,rate_id:root.dataset.rateId,currency:curr,adults:adults,stages:{},units:{},services:[],stages_delta:0,services_delta:0,net_delta:0,base_available:(root.dataset.baseAvail===\"1\"),base_total:+(parseFloat(root.dataset.baseTotal||\"0\")||0).toFixed(2),base_unit:+(parseFloat(root.dataset.baseUnit||\"0\")||0).toFixed(2),occupancy:root.dataset.baseOcc||\"double\",estimated_total:0};root.querySelectorAll(\".mad4b-tl-v2-card\").forEach(function(c){c.classList.remove(\"is-selected\");});root.querySelectorAll(\".mad4b-tl-v4-radio:checked\").forEach(function(r){var cc=r.closest(\".mad4b-tl-v2-card\");if(cc)cc.classList.add(\"is-selected\");});root.querySelectorAll(\".mad4b-tl-v4-radio:checked\").forEach(function(el){var sk=el.dataset.stageKey||((el.closest(\"[data-stage-key]\")||{}).dataset||{}).stageKey||\"\";if(sk)sel.stages[sk]=el.value;var stWrap=el.closest(\"details.mad4b-tl-v24-stage-acc\");if(stWrap){var pn=stWrap.querySelector(\".pk-name\"),pu=stWrap.querySelector(\".pk-unit\"),pl=stWrap.querySelector(\".pk-lbl\");if(pn&&el.dataset.optionTitle)pn.textContent=el.dataset.optionTitle;if(pl)pl.textContent=(el.defaultChecked?lblDef:lblSel);var cCard=el.closest(\".mad4b-tl-v2-card\");var uChk=cCard&&cCard.querySelector(\".mad4b-tl-v13-uradio:checked\");if(pu)pu.textContent=(uChk&&uChk.dataset.unitLabel?(\"· \"+uChk.dataset.unitLabel):\"\");}stDelta+=parseFloat(el.dataset.delta||\"0\")||0;});root.querySelectorAll(\".mad4b-tl-v13-ucard\").forEach(function(uc){uc.classList.remove(\"is-unit-selected\");});root.querySelectorAll(\".mad4b-tl-v13-uradio:checked\").forEach(function(ur){var uc=ur.closest(\".mad4b-tl-v13-ucard\");if(uc)uc.classList.add(\"is-unit-selected\");var pc=ur.closest(\".mad4b-tl-v2-card\");if(pc&&pc.classList.contains(\"is-selected\")){var sk=ur.dataset.stageKey||\"\";if(sk)sel.units[sk]={property_id:ur.dataset.propertyId||\"\",unit_id:ur.value,unit_title:ur.dataset.unitLabel||\"\"};}});root.querySelectorAll(\".mad4b-tl-v4-select\").forEach(function(s){var sk=s.dataset.stageKey||\"\";if(sk)sel.stages[sk]=s.value;var o=s.options[s.selectedIndex];if(o){stDelta+=parseFloat(o.dataset.delta||\"0\")||0;var sWrap=s.closest(\"details.mad4b-tl-v24-stage-acc\");if(sWrap){var spn=sWrap.querySelector(\".pk-name\"),spl=sWrap.querySelector(\".pk-lbl\"),spu=sWrap.querySelector(\".pk-unit\");if(spn&&o.dataset.optionTitle)spn.textContent=o.dataset.optionTitle;if(spl)spl.textContent=(o.defaultSelected?lblDef:lblSel);if(spu)spu.textContent=\"\";}}});root.querySelectorAll(\".mad4b-tl-v4-svc-cb:checked\").forEach(function(cb){var p=parseFloat(cb.dataset.priceTarget||cb.dataset.priceUsd||\"0\")||0;var mult=(cb.dataset.chargeBasis===\"per_person\")?adults:1;svDelta+=p*mult;sel.services.push({key:cb.value,label:cb.dataset.serviceLabel||cb.value,basis:cb.dataset.chargeBasis||\"per_group\",amount:+(p*mult).toFixed(2)});});sel.stages_delta=+stDelta.toFixed(2);sel.services_delta=+svDelta.toFixed(2);sel.net_delta=+(stDelta+svDelta).toFixed(2);sel.estimated_total=sel.base_available?+(sel.base_total+sel.net_delta).toFixed(2):sel.net_delta;var bSt=root.querySelector(\".mad4b-tl-v5-stage-delta\"),bSv=root.querySelector(\".mad4b-tl-v5-svc-delta\"),bNet=root.querySelector(\".mad4b-tl-v5-net-val\"),bEst=root.querySelector(\".mad4b-tl-v6-est-total\");if(bSt)bSt.textContent=fmt(sel.stages_delta);if(bSv)bSv.textContent=fmt(sel.services_delta);if(bNet)bNet.textContent=fmt(sel.net_delta);if(bEst)bEst.textContent=sel.base_available?(sel.estimated_total.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})+\" \"+curr):\"On confirmation\";if(root.dataset.syncFf===\"1\"){var ff6=document.querySelector(\"form#fluentform_6,form[data-form_id=6]\");var ffAd=ff6&&ff6.querySelector(\"input[name=no_of_adults]\")?parseInt(ff6.querySelector(\"input[name=no_of_adults]\").value,10):NaN;var ffCh=ff6&&ff6.querySelector(\"input[name=no_of_children]\")?parseInt(ff6.querySelector(\"input[name=no_of_children]\").value,10):0;var ffIn=ff6&&ff6.querySelector(\"input[name=no_of_infants]\")?parseInt(ff6.querySelector(\"input[name=no_of_infants]\").value,10):0;var liveAd=(!isNaN(ffAd)&&ffAd>0)?ffAd:adults;var liveCh=(!isNaN(ffCh)&&ffCh>=0)?ffCh:0;var liveIn=(!isNaN(ffIn)&&ffIn>=0)?ffIn:0;var billablePax=liveAd+liveCh;var estBags=Math.max(1,billablePax);sel.adults=liveAd;sel.children=liveCh;sel.infants=liveIn;sel.pax=billablePax;sel.estimated_bags=estBags;var ppItems=[],puItems=[],ppSum=0,puSum=0;sel.extra_meals=[];root.querySelectorAll(\".mad4b-tl-v4-svc-cb:checked\").forEach(function(xcb){var card=xcb.closest(\"[data-role=extra_meal_card]\");var p=parseFloat(xcb.dataset.priceTarget||xcb.dataset.priceUsd||\"0\")||0;var basis=(xcb.dataset.chargeBasis||\"per_person\").toLowerCase();var lblLow=((xcb.dataset.serviceLabel||\"\")+\" \"+(xcb.value||\"\")).toLowerCase();var isTicket=/(flight|airfare|airline|plane|train|talgo|sleeper|ticket|طيران|قطار|تذكرة)/.test(lblLow);var isUnit=!isTicket&&(basis===\"per_group\"||basis===\"per_unit\"||basis===\"per_vehicle\"||basis===\"per_room\"||basis===\"per_car\");var seatCap=parseInt(xcb.dataset.seatCapacity||\"0\",10)||0;var bagCap=parseInt(xcb.dataset.luggageCapacity||\"0\",10)||0;var qty=1;if(isUnit){var qPax=(seatCap>0)?Math.ceil(billablePax/seatCap):1;var qBag=(bagCap>0)?Math.ceil(estBags/bagCap):1;qty=Math.max(1,qPax,qBag);}else{qty=Math.max(1,billablePax);}var amt=+(p*qty).toFixed(2);var row={key:xcb.value,label:xcb.dataset.serviceLabel||xcb.value,basis:isUnit?basis:\"per_person\",billing_group:isUnit?\"per_unit\":\"per_person\",unit_price:+p.toFixed(2),qty:qty,seat_capacity:seatCap||null,luggage_capacity:bagCap||null,amount:amt,kind:card?(card.dataset.mealKind||\"meal\"):(isTicket?\"ticket\":\"service\"),is_ticket:isTicket,mode:(card&&card.dataset.mandatory===\"1\")?\"mandatory\":\"optional\"};if(isUnit){puItems.push(row);puSum+=amt;}else{ppItems.push(row);ppSum+=amt;}if(card)sel.extra_meals.push(row);});sel.extras_breakdown={pax:billablePax,adults:liveAd,children:liveCh,infants:liveIn,estimated_bags:estBags,per_person_total:+ppSum.toFixed(2),per_unit_total:+puSum.toFixed(2),per_person_items:ppItems,per_unit_items:puItems};var ffModeEl=ff6&&ff6.querySelector(\"input[name=mad4b_transfer_mode]\");var ffTrEl=ff6&&ff6.querySelector(\"input[name=mad4b_split_train_pax]\");var ffFlEl=ff6&&ff6.querySelector(\"input[name=mad4b_split_flight_pax]\");var trPax=ffTrEl?parseInt(ffTrEl.value||\"0\",10)||0:0;var flPax=ffFlEl?parseInt(ffFlEl.value||\"0\",10)||0;var reqMode=ffModeEl?(ffModeEl.value||\"\").toLowerCase():\"\";var hasRailPick=false,hasFlightPick=false;var selHotels=[];root.querySelectorAll(\".mad4b-tl-v4-radio:checked\").forEach(function(r){var t=(r.dataset.optionTitle||\"\").toLowerCase();if(/(train|talgo|sleeper|rail|قطار)/.test(t))hasRailPick=true;else if(/(flight|air|plane|طيران)/.test(t))hasFlightPick=true;else if(t)selHotels.push(t);});root.querySelectorAll(\".mad4b-tl-v4-select\").forEach(function(s){var o=s.options[s.selectedIndex];var t=o?(o.dataset.optionTitle||o.textContent||\"\").toLowerCase():\"\";if(/(train|talgo|sleeper|rail|قطار)/.test(t))hasRailPick=true;else if(/(flight|air|plane|طيران)/.test(t))hasFlightPick=true;else if(t)selHotels.push(t);});var effMode=\"all\";if(trPax>0&&flPax>0||reqMode===\"mixed\")effMode=\"mixed\";else if(reqMode===\"train\"||(trPax>0&&flPax===0)||(hasRailPick&&!hasFlightPick))effMode=\"train\";else if(reqMode===\"flight\"||(flPax>0&&trPax===0)||(hasFlightPick&&!hasRailPick))effMode=\"flight\";var activeTransfers=[];root.querySelectorAll(\"[data-role=transfer_injection]\").forEach(function(hd){var grid=hd.nextElementSibling;if(!grid||!grid.classList.contains(\"mad4b-tl-v11-addon-grid\"))return;var cards=Array.prototype.slice.call(grid.querySelectorAll(\"[data-role=included_transfer_card]\"));var visibleCount=0;cards.forEach(function(c){var cm=(c.dataset.transferMode||\"general\").toLowerCase();var ct=(c.dataset.transferTitle||c.textContent||\"\").toLowerCase();var show=true;if(effMode===\"train\"&&cm===\"airport\")show=false;else if(effMode===\"flight\"&&cm===\"rail\")show=false;if(show&&/to al moudira|al moudira/.test(ct)){var matchAM=selHotels.some(function(h){return h.indexOf(\"moudira\")!==-1;});if(!matchAM)show=false;}c.style.display=show?\"\":\"none\";c.dataset.active=show?\"1\":\"0\";var oldSp=c.querySelector(\".mad4b-tl-split-badge\");if(oldSp)oldSp.remove();if(show){visibleCount++;var meta=c.querySelector(\".mad4b-tl-v11-addon-meta\");if(meta&&effMode===\"mixed\"&&(cm===\"rail\"||cm===\"airport\")){var b=document.createElement(\"span\");b.className=\"mad4b-tl-v8-ctx-badge mad4b-tl-split-badge is-addon\";b.textContent=(cm===\"rail\"?(isAr?\"قطار: \"+trPax+\" أفراد\":\"Train: \"+trPax+\" pax\"):(isAr?\"طيران: \"+flPax+\" أفراد\":\"Flight: \"+flPax+\" pax\"));meta.appendChild(b);}var tPax=(effMode===\"mixed\"?(cm===\"rail\"?trPax:(cm===\"airport\"?flPax:billablePax)):billablePax);var tBags=Math.max(1,tPax);var ffBagEl=ff6&&ff6.querySelector(\"input[name=no_of_bags],input[name=estimated_bags]\");if(ffBagEl&&parseInt(ffBagEl.value||\"0\",10)>=0&&ffBagEl.value!==\"\")tBags=parseInt(ffBagEl.value,10);var sc=parseInt(c.dataset.seatCapacity||\"0\",10)||0;var bc=parseInt(c.dataset.luggageCapacity||\"0\",10)||0;var om=(c.dataset.overflowMode||\"separate_vehicle\");var bps=Math.max(1,parseInt(c.dataset.bagsPerSeat||\"1\",10)||1);var vehNeeded=null,seatsForBags=0;if(sc>0){if(om===\"seat_swap\"&&bc>0){var exB=Math.max(0,tBags-bc);seatsForBags=Math.ceil(exB/bps);vehNeeded=Math.max(1,Math.ceil((tPax+seatsForBags)/sc));}else{vehNeeded=Math.max(1,Math.ceil(tPax/sc),(bc>0?Math.ceil(tBags/bc):1));}}var oldVb=c.querySelector(\".mad4b-tl-veh-badge\");if(oldVb)oldVb.remove();if(meta&&vehNeeded!==null){var vb=document.createElement(\"span\");vb.className=\"mad4b-tl-v8-ctx-badge mad4b-tl-veh-badge is-transfer\";vb.textContent=(isAr?(\"🚗 \"+vehNeeded+(vehNeeded===1?\" مركبة\":\" مركبات\")+(seatsForBags>0?\" (تحويل مقاعد للحقائب)\":\"\")):(\"🚗 \"+vehNeeded+(vehNeeded===1?\" vehicle\":\" vehicles\")+(seatsForBags>0?\" (seat-to-bag)\":\"\")));meta.appendChild(vb);}activeTransfers.push({id:c.dataset.transferId||\"\",title:c.dataset.transferTitle||\"\",mode:cm,split_pax:tPax,bags:tBags,seat_capacity:sc||null,luggage_capacity:bc||null,overflow_mode:om,bags_per_seat:bps,seats_used_by_bags:seatsForBags,vehicles_needed:vehNeeded});}});var cntEl=hd.querySelector(\".mad4b-tl-v2-cnt\");if(cntEl)cntEl.textContent=\"(\"+visibleCount+\" opt)\";});sel.transfer_mode=effMode;sel.split_train_pax=trPax;sel.split_flight_pax=flPax;sel.active_transfers=activeTransfers;sel.services_delta=+(ppSum+puSum).toFixed(2);sel.net_delta=+(sel.stages_delta+sel.services_delta).toFixed(2);sel.estimated_total=sel.base_available?+(sel.base_total+sel.net_delta).toFixed(2):sel.net_delta;if(bSv)bSv.textContent=fmt(sel.services_delta);if(bNet)bNet.textContent=fmt(sel.net_delta);if(bEst)bEst.textContent=sel.base_available?(sel.estimated_total.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})+\" \"+curr):\"On confirmation\";document.querySelectorAll(\"form#fluentform_6,form[data-form_id=6],form.frm-fluent-form,form.fluentform\").forEach(function(f){var setH=function(nm,val){var el=f.querySelector(\"input[name=\"+nm+\"]\");if(!el){el=document.createElement(\"input\");el.type=\"hidden\";el.name=nm;f.appendChild(el);}el.value=val;};setH(\"mad4b_stage_selections\",JSON.stringify(sel));setH(\"mad4b_extra_meals_json\",JSON.stringify(sel.extra_meals));setH(\"mad4b_extras_breakdown_json\",JSON.stringify(sel.extras_breakdown));setH(\"mad4b_transfer_mode\",sel.transfer_mode);setH(\"mad4b_split_train_pax\",String(sel.split_train_pax));setH(\"mad4b_split_flight_pax\",String(sel.split_flight_pax));setH(\"mad4b_active_transfers_json\",JSON.stringify(sel.active_transfers));var tot=f.querySelector(\"input[name=mad4b_estimated_total_usd]\");if(tot&&sel.base_available){tot.value=String(sel.estimated_total);}});}if(root.dataset.fireEvents===\"1\"){document.dispatchEvent(new CustomEvent(\"mad4b:stage-selection-change\",{detail:sel}));}}root.addEventListener(\"change\",function(ev){if(ev.target&&ev.target.classList&&ev.target.classList.contains(\"mad4b-tl-v13-uradio\")){var pc=ev.target.closest(\".mad4b-tl-v2-card\");var pr=pc&&pc.querySelector(\".mad4b-tl-v4-radio\");if(pr&&!pr.checked){pr.checked=true;}}emit();});document.addEventListener(\"change\",function(e){if(e.target&&e.target.name&&(e.target.name===\"no_of_adults\"||e.target.name===\"no_of_children\"||e.target.name===\"no_of_infants\"))emit();});window.addEventListener(\"resize\",applyMobile);if(isAr){root.querySelectorAll(\".mad4b-tl-v24-stage-picked .pk-lbl\").forEach(function(el){if(el.textContent.trim()===\"Default:\")el.textContent=lblDef;});}applyMobile();emit();})();</script>";
        $html .= "</div>";
        return $html;
    }

    public static function resolve_context_ids(int $raw_tour_id, int $raw_rate_id): array {
        $tour_id = $raw_tour_id;
        $rate_id = $raw_rate_id;
        if ($tour_id > 0 && get_post_type($tour_id) === "tour-rates") {
            if ($rate_id <= 0) {
                $rate_id = $tour_id;
            }
            $rel = (int)get_post_meta($rate_id, "related_tour_id", true);
            if ($rel <= 0) {
                $rel = (int)get_post_meta($rate_id, "tour_id", true);
            }
            if ($rel > 0) {
                $tour_id = $rel;
            }
        } elseif ($rate_id > 0 && $tour_id <= 0) {
            $rel = (int)get_post_meta($rate_id, "related_tour_id", true);
            if ($rel <= 0) {
                $rel = (int)get_post_meta($rate_id, "tour_id", true);
            }
            if ($rel > 0) {
                $tour_id = $rel;
            }
        }
        return [$tour_id, $rate_id];
    }

    public static function ensure_widget_class(): bool {
        if (class_exists("MAD4B_Stage_Timeline_Widget_V1", false)) {
            return true;
        }
        if (!class_exists("\\Elementor\\Widget_Base")) {
            return false;
        }
        if (function_exists("mad4b_define_stage_timeline_widget_v1")) {
            mad4b_define_stage_timeline_widget_v1();
        }
        return class_exists("MAD4B_Stage_Timeline_Widget_V1", false);
    }

    public static function ensure_dynamic_tag_class(): bool {
        if (class_exists("MAD4B_Stage_Timeline_Dynamic_Tag_V1", false)) {
            return true;
        }
        if (!class_exists("\\Elementor\\Core\\DynamicTags\\Tag")) {
            return false;
        }
        if (function_exists("mad4b_define_stage_timeline_dynamic_tag_v1")) {
            mad4b_define_stage_timeline_dynamic_tag_v1();
        }
        return class_exists("MAD4B_Stage_Timeline_Dynamic_Tag_V1", false);
    }

    public static function register_widget($widgets_manager) {
        if (!self::ensure_widget_class()) {
            return;
        }
        $widgets_manager->register(new MAD4B_Stage_Timeline_Widget_V1());
    }

    public static function register_dynamic_tag($dynamic_tags_manager) {
        if (!self::ensure_dynamic_tag_class()) {
            return;
        }
        if (method_exists($dynamic_tags_manager, "register_group")) {
            $dynamic_tags_manager->register_group("mad4b-elements", ["title" => "MAD4B Addon"]);
        }
        $dynamic_tags_manager->register(new MAD4B_Stage_Timeline_Dynamic_Tag_V1());
    }
}

function mad4b_define_stage_timeline_widget_v1() {
    if (!class_exists("\\Elementor\\Widget_Base") || class_exists("MAD4B_Stage_Timeline_Widget_V1", false)) { return; }
    class MAD4B_Stage_Timeline_Widget_V1 extends \Elementor\Widget_Base {
        public function get_name() { return "mad4b_stage_timeline"; }
        public function get_title() { return "MAD4B Stage Timeline"; }
        public function get_icon() { return "eicon-time-line"; }
        public function get_categories() { return ["mad4b-elements", "general"]; }
        public function get_keywords() { return ["timeline", "stage", "slider", "dropdown", "accordion", "jetengine", "listing", "mad4b"]; }

        protected function register_controls() {
            $this->start_controls_section("section_content", ["label" => "Timeline Source & Mode"]);
            $this->add_control("tour_id", [
                "label" => "Tour ID (optional, auto-detects listing post)",
                "type" => \Elementor\Controls_Manager::TEXT,
                "default" => "",
                "dynamic" => ["active" => true],
            ]);
            $this->add_control("rate_id", [
                "label" => "Rate ID (optional)",
                "type" => \Elementor\Controls_Manager::TEXT,
                "default" => "",
                "dynamic" => ["active" => true],
            ]);
            $this->add_control("layout_mode", [
                "label" => "Options Layout Mode",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "slider",
                "options" => [
                    "slider" => "Horizontal Slider Mode",
                    "grid" => "Vertical / Grid Mode",
                    "dropdown" => "Compact Dropdown Mode (Select)",
                ],
            ]);
            $this->add_control("card_mode", [
                "label" => "Option Card Renderer",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "builtin",
                "options" => [
                    "builtin" => "Built-in Layered Card (Parity)",
                    "jet_listing" => "JetEngine Listing Template",
                ],
            ]);
            $this->add_control("jet_listing_id", [
                "label" => "JetEngine Listing (Optional)",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "",
                "options" => MAD4B_Stage_Timeline_Addon_V1::get_jetengine_listing_options(),
                "condition" => ["card_mode" => "jet_listing"],
            ]);
            $this->add_control("inject_road_transfers", [
                "label" => "Inject Road Transfers (Additive)",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("inject_services", [
                "label" => "Inject Included & Optional Services (Additive)",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("enable_radio_select", [
                "label" => "Enable Option Selection Radio",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("show_live_price_delta", [
                "label" => "Show Live Price Delta Bar",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("enable_card_accordion", [
                "label" => "Enable Inner Card Accordion",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("accordion_default_state", [
                "label" => "Accordion Fallback Default",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "closed",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_state_hotel", [
                "label" => "Accordion State: Hotel",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "closed",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_state_cruise", [
                "label" => "Accordion State: Nile Cruise",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "open",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_state_transport", [
                "label" => "Accordion State: Transport",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "closed",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_mobile_collapse", [
                "label" => "Auto-Collapse Accordions on Mobile (<=768px)",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_label", [
                "label" => "Accordion Heading Label",
                "type" => \Elementor\Controls_Manager::TEXT,
                "default" => "Details, Specs & Schedule",
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("sync_fluent_form", [
                "label" => "Sync Selections to Fluent Form #6",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("dispatch_custom_events", [
                "label" => "Dispatch Selection JS Events",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->end_controls_section();

            $this->start_controls_section("section_style", [
                "label" => "Timeline Layer & Style",
                "tab" => \Elementor\Controls_Manager::TAB_STYLE,
            ]);
            $this->add_control("accent_color", [
                "label" => "Accent / Node Color",
                "type" => \Elementor\Controls_Manager::COLOR,
                "default" => "#0f2e4a",
            ]);
            $this->add_control("rail_color", [
                "label" => "Timeline Rail Color",
                "type" => \Elementor\Controls_Manager::COLOR,
                "default" => "#cbd5e1",
            ]);
            $this->end_controls_section();
        }

        protected function render() {
            $s = $this->get_settings_for_display();
            $raw_tour_id = !empty($s["tour_id"]) ? (int)$s["tour_id"] : (int)get_the_ID();
            $raw_rate_id = !empty($s["rate_id"]) ? (int)$s["rate_id"] : 0;
            [$tour_id, $rate_id] = MAD4B_Stage_Timeline_Addon_V1::resolve_context_ids($raw_tour_id, $raw_rate_id);

            static $assets_printed = false;
            if (!$assets_printed) {
                $assets_printed = true;
                echo MAD4B_Stage_Timeline_Addon_V1::get_inline_assets();
            }

            echo MAD4B_Stage_Timeline_Addon_V1::render_interactive_html($tour_id, $rate_id, [
                "layout_mode" => $s["layout_mode"] ?? "slider",
                "card_mode" => $s["card_mode"] ?? "builtin",
                "jet_listing_id" => $s["jet_listing_id"] ?? 0,
                "inject_road_transfers" => $s["inject_road_transfers"] ?? "yes",
                "inject_services" => $s["inject_services"] ?? "yes",
                "enable_radio_select" => $s["enable_radio_select"] ?? "yes",
                "show_live_price_delta" => $s["show_live_price_delta"] ?? "yes",
                "enable_card_accordion" => $s["enable_card_accordion"] ?? "yes",
                "accordion_default_state" => $s["accordion_default_state"] ?? "closed",
                "accordion_state_hotel" => $s["accordion_state_hotel"] ?? "closed",
                "accordion_state_cruise" => $s["accordion_state_cruise"] ?? "open",
                "accordion_state_transport" => $s["accordion_state_transport"] ?? "closed",
                "accordion_mobile_collapse" => $s["accordion_mobile_collapse"] ?? "yes",
                "accordion_label" => $s["accordion_label"] ?? "Details, Specs & Schedule",
                "sync_fluent_form" => $s["sync_fluent_form"] ?? "yes",
                "dispatch_custom_events" => $s["dispatch_custom_events"] ?? "yes",
                "accent_color" => !empty($s["accent_color"]) ? $s["accent_color"] : "#0f2e4a",
                "rail_color" => !empty($s["rail_color"]) ? $s["rail_color"] : "#cbd5e1",
            ]);
        }
    }
}

function mad4b_define_stage_timeline_dynamic_tag_v1() {
    if (!class_exists("\\Elementor\\Core\\DynamicTags\\Tag") || class_exists("MAD4B_Stage_Timeline_Dynamic_Tag_V1", false)) { return; }
    class MAD4B_Stage_Timeline_Dynamic_Tag_V1 extends \Elementor\Core\DynamicTags\Tag {
        public function get_name() { return "mad4b-stage-timeline-tag"; }
        public function get_title() { return "MAD4B Stage Timeline Data"; }
        public function get_group() { return "mad4b-elements"; }
        public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY]; }

        protected function register_controls() {
            $this->add_control("field", [
                "label" => "Output Field",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "count",
                "options" => [
                    "count" => "Stage Count",
                    "options_count" => "Total Options Count",
                    "summary" => "Sequential Summary",
                ],
            ]);
        }

        public function render() {
            $field = $this->get_settings("field") ?: "count";
            [$dt_tour_id, $dt_rate_id] = MAD4B_Stage_Timeline_Addon_V1::resolve_context_ids((int)get_the_ID(), 0);
            $stages = MAD4B_Stage_Timeline_Addon_V1::build_timeline_stages($dt_tour_id, $dt_rate_id);
            if ($field === "count") {
                echo count($stages);
                return;
            }
            if ($field === "options_count") {
                $total = 0;
                foreach ($stages as $st) $total += count($st["options"]);
                echo $total;
                return;
            }
            $parts = array_map(function($st) {
                return $st["order"] . ". " . $st["destination"] . " (" . $st["type_label"] . ")";
            }, $stages);
            echo esc_html(implode(" → ", $parts));
        }
    }
}

MAD4B_Stage_Timeline_Addon_V1::boot();

// Native Property Extras Mode Control (defaults to optional; prevents auto-locking extra meals as included/mandatory)
add_action('add_meta_boxes_properties', static function (): void {
    add_meta_box(
        'mad4b_property_extras_mode_box',
        'Extras — Extra Meals & Supplements Mode',
        static function ($post): void {
            wp_nonce_field('mad4b_prop_extras_mode_save', 'mad4b_prop_extras_mode_nonce');
            $mode = (string) get_post_meta($post->ID, 'mad4b_extra_meal_mode', true);
            if (!in_array($mode, ['optional', 'mandatory', 'included'], true)) $mode = 'optional';
            echo '<p style="margin:0 0 8px;">Controls how Extra Meals &amp; Supplements appear inside Stage Timeline &amp; Composite Product Configurator and sync with Fluent Form #6:</p>';
            echo '<select name="mad4b_extra_meal_mode" style="min-width:260px;">';
            echo '<option value="optional"' . selected($mode, 'optional', false) . '>Optional Add-on (Default — customer chooses)</option>';
            echo '<option value="mandatory"' . selected($mode, 'mandatory', false) . '>Mandatory (Checked &amp; Locked)</option>';
            echo '<option value="included"' . selected($mode, 'included', false) . '>Included (Explicitly included in rate)</option>';
            echo '</select>';
        },
        'properties',
        'normal',
        'default'
    );
});
add_action('save_post_properties', static function ($post_id): void {
    if (!isset($_POST['mad4b_prop_extras_mode_nonce']) || !wp_verify_nonce((string)$_POST['mad4b_prop_extras_mode_nonce'], 'mad4b_prop_extras_mode_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    $mode = isset($_POST['mad4b_extra_meal_mode']) ? sanitize_key((string)$_POST['mad4b_extra_meal_mode']) : 'optional';
    if (!in_array($mode, ['optional', 'mandatory', 'included'], true)) $mode = 'optional';
    update_post_meta($post_id, 'mad4b_extra_meal_mode', $mode);
});


// Native Transportation Vehicle Capacity & Luggage Overflow Mode Control
add_action('add_meta_boxes_transportations', static function (): void {
    add_meta_box(
        'mad4b_transport_capacity_box',
        'MAD4B Vehicle Capacity & Luggage Overflow',
        static function ($post): void {
            wp_nonce_field('mad4b_tr_cap_save', 'mad4b_tr_cap_nonce');
            $sc = (string) get_post_meta($post->ID, 'mad4b_seat_capacity', true);
            $bc = (string) get_post_meta($post->ID, 'mad4b_luggage_capacity', true);
            $om = (string) get_post_meta($post->ID, 'mad4b_overflow_mode', true);
            if (!in_array($om, ['separate_vehicle', 'seat_swap'], true)) $om = 'separate_vehicle';
            $bps = max(1, (int) get_post_meta($post->ID, 'mad4b_bags_per_seat', true));
            echo '<p style="margin:0 0 8px;">Controls exact vehicle count calculation on Stage Timeline &amp; Fluent Form #6:</p>';
            echo '<table class="form-table" style="margin:0;"><tr><th>Seat Capacity</th><td><input type="number" min="1" name="mad4b_seat_capacity" value="' . esc_attr($sc) . '" placeholder="e.g. 3 for Sedan" /></td></tr>';
            echo '<tr><th>Trunk Luggage Capacity</th><td><input type="number" min="0" name="mad4b_luggage_capacity" value="' . esc_attr($bc) . '" placeholder="e.g. 3 bags" /></td></tr>';
            echo '<tr><th>Luggage Overflow Mode</th><td><select name="mad4b_overflow_mode">';
            echo '<option value="separate_vehicle"' . selected($om, 'separate_vehicle', false) . '>Separate Vehicle (Strict: max(ceil(pax/seats), ceil(bags/trunk)))</option>';
            echo '<option value="seat_swap"' . selected($om, 'seat_swap', false) . '>Flexible Seat-to-Luggage Swap (Extra bags use free passenger seats)</option>';
            echo '</select></td></tr>';
            echo '<tr><th>Extra Bags per Free Seat</th><td><input type="number" min="1" max="5" name="mad4b_bags_per_seat" value="' . esc_attr((string)$bps) . '" /></td></tr></table>';
        },
        'transportations',
        'normal',
        'default'
    );
});
add_action('save_post_transportations', static function ($post_id): void {
    if (!isset($_POST['mad4b_tr_cap_nonce']) || !wp_verify_nonce((string)$_POST['mad4b_tr_cap_nonce'], 'mad4b_tr_cap_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (isset($_POST['mad4b_seat_capacity']) && $_POST['mad4b_seat_capacity'] !== '') {
        update_post_meta($post_id, 'mad4b_seat_capacity', (string) max(1, (int)$_POST['mad4b_seat_capacity']));
    }
    if (isset($_POST['mad4b_luggage_capacity']) && $_POST['mad4b_luggage_capacity'] !== '') {
        update_post_meta($post_id, 'mad4b_luggage_capacity', (string) max(0, (int)$_POST['mad4b_luggage_capacity']));
    }
    $om = isset($_POST['mad4b_overflow_mode']) ? sanitize_key((string)$_POST['mad4b_overflow_mode']) : 'separate_vehicle';
    if (!in_array($om, ['separate_vehicle', 'seat_swap'], true)) $om = 'separate_vehicle';
    update_post_meta($post_id, 'mad4b_overflow_mode', $om);
    update_post_meta($post_id, 'mad4b_bags_per_seat', (string) max(1, min(5, (int)($_POST['mad4b_bags_per_seat'] ?? 1))));
});
