<?php
/**
 * MAD4B Dynamic Completeness & Integrity Gates V1
 * Configurable minimum required fields (meta / taxonomy) per post type and condition.
 */
if (!defined("ABSPATH")) {
    exit;
}

class MAD4B_Completeness_Gates_V1 {
    const RULES_OPTION = "mad4b_completeness_gate_rules_v1";
    const SNAPSHOT_OPTION = "mad4b_completeness_gate_snapshot_v1";

    public static function boot() {
        add_action("rest_api_init", [__CLASS__, "register_routes"]);
        add_action("add_meta_boxes", [__CLASS__, "register_metaboxes"]);
        add_action("admin_menu", [__CLASS__, "register_admin_page"]);
    }

    public static function default_rules() {
        return [
            [
                "id" => "properties_cruise_minimum",
                "label" => "Cruise Properties — Minimum Operational Data",
                "post_type" => "properties",
                "enabled" => true,
                "severity" => "P0",
                "condition" => [
                    "type" => "taxonomy_any",
                    "taxonomy" => "property-types",
                    "slugs" => ["cruise", "nile-cruise", "dahabiya-nile-cruise", "deluxe-nile-cruises", "standard-nile-cruises", "ultra-luxury-nile-cruises", "lake-nasser-cruises", "felucca-nile-cruise"],
                ],
                "required" => [
                    ["type" => "meta", "key" => "mad4b_property_cruise_runs_v1", "label" => "Cruise Sailing Runs", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "amenities", "label" => "Amenities", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "destinations", "label" => "Destinations / Ports", "min_count" => 1],
                ],
            ],
            [
                "id" => "properties_hotel_minimum",
                "label" => "Hotel & Resort Properties — Minimum Data",
                "post_type" => "properties",
                "enabled" => true,
                "severity" => "P1",
                "condition" => [
                    "type" => "taxonomy_any",
                    "taxonomy" => "property-types",
                    "slugs" => ["hotel", "resort"],
                ],
                "required" => [
                    ["type" => "taxonomy", "key" => "amenities", "label" => "Amenities", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "destinations", "label" => "Destinations", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "stars", "label" => "Star Rating", "min_count" => 1],
                ],
            ],
            [
                "id" => "tours_cruise_minimum",
                "label" => "Specific Vessel Cruises — Minimum Data",
                "post_type" => "tours-and-activities",
                "enabled" => true,
                "severity" => "P0",
                "condition" => [
                    "type" => "meta_equals",
                    "key" => "_mad4b_is_specific_vessel_cruise",
                    "value" => "1",
                ],
                "required" => [
                    ["type" => "meta", "key" => "tour_mode", "label" => "Tour Mode", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "destinations", "label" => "Destinations", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "programs", "label" => "Programs", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "schudle-days-of-weak", "label" => "Schedule Days", "min_count" => 1],
                ],
            ],
            [
                "id" => "tours_general_minimum",
                "label" => "All Tours & Activities — Minimum Data",
                "post_type" => "tours-and-activities",
                "enabled" => true,
                "severity" => "P1",
                "condition" => ["type" => "always"],
                "required" => [
                    ["type" => "meta", "key" => "tour_mode", "label" => "Tour Mode", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "destinations", "label" => "Destinations", "min_count" => 1],
                ],
            ],
            [
                "id" => "tour_rates_minimum",
                "label" => "Tour Rates — Minimum Integrity Data",
                "post_type" => "tour-rates",
                "enabled" => true,
                "severity" => "P0",
                "condition" => ["type" => "always"],
                "required" => [
                    ["type" => "meta", "key" => "related_tour_id", "label" => "Related Tour ID", "min_count" => 1],
                    ["type" => "meta", "key" => "_mad4b_canonical_key", "label" => "Canonical Key", "min_count" => 1],
                    ["type" => "taxonomy", "key" => "season", "label" => "Season Term", "min_count" => 1],
                ],
            ],
        ];
    }

    public static function get_rules() {
        $rules = get_option(self::RULES_OPTION, null);
        if (!is_array($rules)) {
            $rules = self::default_rules();
            update_option(self::RULES_OPTION, $rules, false);
        }
        return $rules;
    }

    public static function save_rule(array $rule) {
        $id = isset($rule["id"]) ? sanitize_key($rule["id"]) : "";
        if (!$id || empty($rule["post_type"])) {
            return new WP_Error("invalid_rule", "Rule id and post_type are required.");
        }
        $clean = [
            "id" => $id,
            "label" => sanitize_text_field($rule["label"] ?? $id),
            "post_type" => sanitize_key($rule["post_type"]),
            "enabled" => isset($rule["enabled"]) ? (bool)$rule["enabled"] : true,
            "severity" => in_array($rule["severity"] ?? "P1", ["P0", "P1", "P2", "P3"], true) ? $rule["severity"] : "P1",
            "condition" => is_array($rule["condition"] ?? null) ? $rule["condition"] : ["type" => "always"],
            "required" => array_values(array_filter(array_map(function($req) {
                if (!is_array($req) || empty($req["type"]) || empty($req["key"])) return null;
                return [
                    "type" => ($req["type"] === "taxonomy") ? "taxonomy" : "meta",
                    "key" => sanitize_key($req["key"]),
                    "label" => sanitize_text_field($req["label"] ?? $req["key"]),
                    "min_count" => max(1, (int)($req["min_count"] ?? 1)),
                ];
            }, is_array($rule["required"] ?? null) ? $rule["required"] : []))),
        ];

        $rules = self::get_rules();
        $found = false;
        foreach ($rules as $i => $r) {
            if (($r["id"] ?? "") === $id) {
                $rules[$i] = $clean;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $rules[] = $clean;
        }
        update_option(self::RULES_OPTION, array_values($rules), false);
        return $clean;
    }

    public static function matches_condition($post_id, array $cond) {
        $type = $cond["type"] ?? "always";
        if ($type === "always") {
            return true;
        }
        if ($type === "meta_equals") {
            $val = get_post_meta($post_id, $cond["key"] ?? "", true);
            return (string)$val === (string)($cond["value"] ?? "");
        }
        if ($type === "taxonomy_any") {
            $tax = $cond["taxonomy"] ?? "";
            $slugs = (array)($cond["slugs"] ?? []);
            if (!$tax || empty($slugs)) return false;
            return has_term($slugs, $tax, $post_id);
        }
        return false;
    }

    public static function check_requirement($post_id, array $req) {
        $min = max(1, (int)($req["min_count"] ?? 1));
        if (($req["type"] ?? "") === "taxonomy") {
            $terms = wp_get_object_terms($post_id, $req["key"], ["fields" => "ids"]);
            $cnt = (is_array($terms) && !is_wp_error($terms)) ? count($terms) : 0;
            return ["ok" => $cnt >= $min, "actual_count" => $cnt, "min_count" => $min];
        }
        $val = get_post_meta($post_id, $req["key"], true);
        if (is_array($val)) {
            $cnt = count(array_filter($val, function($item) {
                return $item !== "" && $item !== null && $item !== [];
            }));
            return ["ok" => $cnt >= $min, "actual_count" => $cnt, "min_count" => $min];
        }
        $s = is_string($val) ? trim($val) : $val;
        $ok = ($s !== "" && $s !== null && $s !== false);
        return ["ok" => $ok, "actual_count" => $ok ? 1 : 0, "min_count" => $min];
    }


    public static function resolve_occupancy_mode($post_id, $mode = null) {
        if (is_string($mode) && trim($mode) !== "") {
            $m = strtolower(trim($mode));
        } else {
            $pid = (int)$post_id;
            $pt = $pid > 0 ? get_post_type($pid) : "";
            $m = "";
            if ($pt === "tour-rates") {
                $tour_id = (int)get_post_meta($pid, "related_tour_id", true);
                if ($tour_id > 0) {
                    $m = strtolower(trim((string)get_post_meta($tour_id, "tour_mode", true)));
                }
                if ($m === "") {
                    $m = strtolower(trim((string)get_post_meta($pid, "tour_mode", true)));
                }
            } elseif ($pt === "tours-and-activities") {
                $m = strtolower(trim((string)get_post_meta($pid, "tour_mode", true)));
            } else {
                $m = $pt ?: "package";
            }
        }
        $pax_modes = ["day_tour", "day-tour", "activity", "excursion", "transfer", "pax_tier"];
        if (in_array($m, $pax_modes, true)) {
            return ["raw" => $m, "family" => "pax_tier"];
        }
        return ["raw" => ($m !== "" ? $m : "package"), "family" => "room_occupancy"];
    }

    public static function check_occupancy_monotonicity_values(array $values, $mode = "room_occupancy") {
        $family = (strtolower((string)$mode) === "pax_tier") ? "pax_tier" : "room_occupancy";
        $sgl = isset($values["single_price"]) && is_numeric($values["single_price"]) ? (float)$values["single_price"] : 0.0;
        $dbl = isset($values["double_price"]) && is_numeric($values["double_price"]) ? (float)$values["double_price"] : 0.0;
        $trp = isset($values["triple_price"]) && is_numeric($values["triple_price"]) ? (float)$values["triple_price"] : 0.0;
        $adt = isset($values["adult_price"]) && is_numeric($values["adult_price"]) ? (float)$values["adult_price"] : 0.0;
        $chd = isset($values["child_price"]) && is_numeric($values["child_price"]) ? (float)$values["child_price"] : 0.0;
        $inf = isset($values["infant_price"]) && is_numeric($values["infant_price"]) ? (float)$values["infant_price"] : 0.0;

        $has_room = ($sgl > 0 || $dbl > 0 || $trp > 0);
        $has_pax = ($adt > 0 || $chd > 0 || $inf > 0);
        $violations = [];
        $checked = "none";

        if ($has_room) {
            $checked = "room_occupancy";
            if ($sgl > 0 && $dbl > 0 && $sgl < $dbl) {
                $violations[] = "single_below_double";
            }
            if ($dbl > 0 && $trp > 0 && $trp > $dbl) {
                $violations[] = "triple_above_double";
            }
            if ($sgl > 0 && $trp > 0 && $trp > $sgl) {
                $violations[] = "triple_above_single";
            }
        }
        if ($family === "pax_tier" || $has_pax) {
            if ($has_pax) {
                $checked = $has_room ? "both" : "pax_tier";
                if ($adt > 0 && $chd > 0 && $chd > $adt) {
                    $violations[] = "child_above_adult";
                }
                if ($chd > 0 && $inf > 0 && $inf > $chd) {
                    $violations[] = "infant_above_child";
                }
                if ($adt > 0 && $inf > 0 && $inf > $adt) {
                    $violations[] = "infant_above_adult";
                }
            }
        }

        return [
            "ok" => empty($violations),
            "guard" => empty($violations) ? "" : "occupancy_monotonicity_violation",
            "mode_family" => $family,
            "rule_checked" => $checked,
            "values" => [
                "single_price" => $sgl,
                "double_price" => $dbl,
                "triple_price" => $trp,
                "adult_price" => $adt,
                "child_price" => $chd,
                "infant_price" => $inf,
            ],
            "violations" => $violations,
            "severity" => empty($violations) ? null : "P0",
        ];
    }

    public static function check_occupancy_monotonicity($post_id, $prices = null, $mode = null) {
        $pid = (int)$post_id;
        $resolved = self::resolve_occupancy_mode($pid, $mode);
        if (is_array($prices)) {
            $vals = $prices;
        } else {
            $vals = [
                "single_price" => get_post_meta($pid, "single_price", true),
                "double_price" => get_post_meta($pid, "double_price", true),
                "triple_price" => get_post_meta($pid, "triple_price", true),
                "adult_price" => get_post_meta($pid, "adult_price", true),
                "child_price" => get_post_meta($pid, "child_price", true),
                "infant_price" => get_post_meta($pid, "infant_price", true),
            ];
            if (!is_numeric($vals["adult_price"])) {
                $alt = get_post_meta($pid, "price_per_adult", true);
                if (is_numeric($alt)) $vals["adult_price"] = $alt;
            }
            if (!is_numeric($vals["child_price"])) {
                $alt = get_post_meta($pid, "price_per_child", true);
                if (is_numeric($alt)) $vals["child_price"] = $alt;
            }
            if (!is_numeric($vals["infant_price"])) {
                $alt = get_post_meta($pid, "price_per_infant", true);
                if (is_numeric($alt)) $vals["infant_price"] = $alt;
            }
        }
        $res = self::check_occupancy_monotonicity_values($vals, $resolved["family"]);
        $res["post_id"] = $pid;
        $res["tour_mode"] = $resolved["raw"];
        return $res;
    }

    public static function evaluate_post($post_id) {
        $post = get_post((int)$post_id);
        if (!$post) {
            return ["error" => "post_not_found", "post_id" => (int)$post_id];
        }
        $rules = self::get_rules();
        $matched = [];
        $missing = [];
        $highest_severity = null;
        $rank = ["P0" => 0, "P1" => 1, "P2" => 2, "P3" => 3];

        foreach ($rules as $rule) {
            if (empty($rule["enabled"]) || ($rule["post_type"] ?? "") !== $post->post_type) {
                continue;
            }
            if (!self::matches_condition($post->ID, (array)($rule["condition"] ?? []))) {
                continue;
            }
            $rule_missing = [];
            foreach ((array)($rule["required"] ?? []) as $req) {
                $chk = self::check_requirement($post->ID, $req);
                if (!$chk["ok"]) {
                    $m = array_merge($req, $chk, ["rule_id" => $rule["id"], "severity" => $rule["severity"] ?? "P1"]);
                    $rule_missing[] = $m;
                    $missing[] = $m;
                    $sev = $rule["severity"] ?? "P1";
                    if ($highest_severity === null || ($rank[$sev] ?? 9) < ($rank[$highest_severity] ?? 9)) {
                        $highest_severity = $sev;
                    }
                }
            }
            $matched[] = [
                "rule_id" => $rule["id"],
                "label" => $rule["label"],
                "severity" => $rule["severity"] ?? "P1",
                "passed" => empty($rule_missing),
                "missing_count" => count($rule_missing),
            ];
        }

        $occ = null;
        if (in_array($post->post_type, ["tour-rates", "tours-and-activities"], true)) {
            $occ = self::check_occupancy_monotonicity($post->ID);
            if (!$occ["ok"]) {
                $missing[] = [
                    "type" => "integrity",
                    "key" => "occupancy_monotonicity_gate",
                    "label" => "Occupancy Monotonicity Gate (" . implode(", ", $occ["violations"]) . ")",
                    "rule_id" => "occupancy_monotonicity_gate",
                    "severity" => "P0",
                    "ok" => false,
                ];
                $highest_severity = "P0";
            }
        }

        return [
            "post_id" => $post->ID,
            "post_type" => $post->post_type,
            "title" => $post->post_title,
            "passed" => empty($missing),
            "highest_severity" => $highest_severity,
            "matched_rules" => $matched,
            "missing" => $missing,
            "occupancy_monotonicity_gate" => $occ,
        ];
    }

    public static function audit_all($filter_post_type = null, $sample_limit = 10) {
        global $wpdb;
        $rules = self::get_rules();
        $by_rule = [];
        $has_wpml = has_filter("wpml_object_id");

        foreach ($rules as $rule) {
            if (empty($rule["enabled"])) continue;
            $pt = $rule["post_type"];
            if ($filter_post_type && $pt !== $filter_post_type) continue;

            if ($has_wpml) {
                $ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT p.ID FROM {$wpdb->posts} p
                     JOIN {$wpdb->prefix}icl_translations t ON t.element_id = p.ID AND t.element_type = %s
                     WHERE p.post_type = %s AND p.post_status = \"publish\" AND t.language_code = \"en\"
                     ORDER BY p.ID ASC",
                    "post_" . $pt, $pt
                ));
            } else {
                $ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = \"publish\" ORDER BY ID ASC",
                    $pt
                ));
            }

            $matched_count = 0;
            $passed_count = 0;
            $failed_count = 0;
            $field_gaps = [];
            $samples = [];

            foreach ($ids as $pid) {
                $pid = (int)$pid;
                if (!self::matches_condition($pid, (array)($rule["condition"] ?? []))) {
                    continue;
                }
                $matched_count++;
                $missing_keys = [];
                foreach ((array)($rule["required"] ?? []) as $req) {
                    $chk = self::check_requirement($pid, $req);
                    if (!$chk["ok"]) {
                        $rk = $req["type"] . ":" . $req["key"];
                        $field_gaps[$rk] = ($field_gaps[$rk] ?? 0) + 1;
                        $missing_keys[] = $req["key"];
                    }
                }
                if (empty($missing_keys)) {
                    $passed_count++;
                } else {
                    $failed_count++;
                    if (count($samples) < $sample_limit) {
                        $samples[] = [
                            "id" => $pid,
                            "title" => get_the_title($pid),
                            "missing" => $missing_keys,
                        ];
                    }
                }
            }

            $by_rule[$rule["id"]] = [
                "rule_id" => $rule["id"],
                "label" => $rule["label"],
                "post_type" => $pt,
                "severity" => $rule["severity"] ?? "P1",
                "matched" => $matched_count,
                "passed" => $passed_count,
                "failed" => $failed_count,
                "completeness_pct" => $matched_count > 0 ? round(($passed_count / $matched_count) * 100, 1) : 100.0,
                "field_gaps" => $field_gaps,
                "sample_failed" => $samples,
            ];
        }

        $snapshot = [
            "schema" => "mad4b.completeness-gates.snapshot.v1",
            "generated_at" => gmdate("c"),
            "rules_count" => count($by_rule),
            "results" => $by_rule,
        ];
        if (!$filter_post_type) {
            update_option(self::SNAPSHOT_OPTION, $snapshot, false);
            do_action("mad4b/scp/completeness-gate-audit-updated", $snapshot);
        }
        return $snapshot;
    }

    public static function register_routes() {
        register_rest_route("mad4b-pricing/v1", "/ops/completeness-gates/rules", [
            [
                "methods" => "GET",
                "permission_callback" => function() { return current_user_can("manage_options"); },
                "callback" => function() { return new WP_REST_Response(["rules" => self::get_rules()], 200); },
            ],
            [
                "methods" => "POST",
                "permission_callback" => function() { return current_user_can("manage_options"); },
                "callback" => function(WP_REST_Request $req) {
                    $params = $req->get_json_params() ?: $req->get_params();
                    if (!empty($params["delete_id"])) {
                        $del = sanitize_key($params["delete_id"]);
                        $rules = array_values(array_filter(self::get_rules(), function($r) use ($del) {
                            return ($r["id"] ?? "") !== $del;
                        }));
                        update_option(self::RULES_OPTION, $rules, false);
                        return new WP_REST_Response(["deleted" => $del, "rules_count" => count($rules)], 200);
                    }
                    $saved = self::save_rule($params);
                    if (is_wp_error($saved)) {
                        return new WP_REST_Response(["error" => $saved->get_error_message()], 400);
                    }
                    return new WP_REST_Response(["saved" => $saved], 200);
                },
            ],
        ]);

        register_rest_route("mad4b-pricing/v1", "/ops/completeness-gates/audit", [
            "methods" => "GET",
            "permission_callback" => function() { return current_user_can("manage_options"); },
            "callback" => function(WP_REST_Request $req) {
                $pt = $req->get_param("post_type") ? sanitize_key($req->get_param("post_type")) : null;
                return new WP_REST_Response(self::audit_all($pt, 10), 200);
            },
        ]);

        register_rest_route("mad4b-pricing/v1", "/ops/completeness-gates/post/(?P<id>\d+)", [
            "methods" => "GET",
            "permission_callback" => function() { return current_user_can("edit_posts"); },
            "callback" => function(WP_REST_Request $req) {
                return new WP_REST_Response(self::evaluate_post((int)$req["id"]), 200);
            },
        ]);
        register_rest_route("mad4b-pricing/v1", "/ops/completeness-gates/discover", [
            "methods" => "GET",
            "permission_callback" => function() { return current_user_can("manage_options"); },
            "callback" => [__CLASS__, "rest_discover"],
        ]);
        register_rest_route("mad4b-pricing/v1", "/ops/completeness-gates/occupancy-check/(?P<id>\d+)", [
            "methods" => "GET",
            "permission_callback" => function() { return current_user_can("edit_posts"); },
            "callback" => function(WP_REST_Request $req) {
                $mode = $req->get_param("mode") ? sanitize_key($req->get_param("mode")) : null;
                return new WP_REST_Response(self::check_occupancy_monotonicity((int)$req["id"], null, $mode), 200);
            },
        ]);
    }

    public static function rest_discover(WP_REST_Request $req) {
        global $wpdb;
        $kind = sanitize_key($req->get_param("kind") ?: "post_types");
        $pt = sanitize_key($req->get_param("post_type") ?: "");
        $tax = sanitize_key($req->get_param("taxonomy") ?: "");
        $q = trim((string)($req->get_param("q") ?: ""));
        if ($kind === "post_types") {
            $objs = get_post_types(["show_ui" => true], "objects");
            $out = [];
            foreach ($objs as $slug => $o) {
                if ($q !== "" && stripos($slug . " " . $o->label, $q) === false) continue;
                $out[] = ["value" => $slug, "label" => $o->label];
            }
            return new WP_REST_Response(["items" => $out], 200);
        }
        if ($kind === "taxonomies" && $pt) {
            $objs = get_object_taxonomies($pt, "objects");
            $out = [];
            foreach ($objs as $slug => $o) {
                if ($q !== "" && stripos($slug . " " . $o->label, $q) === false) continue;
                $out[] = ["value" => $slug, "label" => $o->label];
            }
            return new WP_REST_Response(["items" => $out], 200);
        }
        if ($kind === "terms" && $tax) {
            $terms = get_terms(["taxonomy" => $tax, "hide_empty" => false, "number" => 30, "search" => $q]);
            $out = [];
            if (is_array($terms)) {
                foreach ($terms as $t) $out[] = ["value" => $t->slug, "label" => $t->name . " (" . $t->count . ")"];
            }
            return new WP_REST_Response(["items" => $out], 200);
        }
        if ($kind === "meta" && $pt) {
            $keys = [];
            $cpt = $wpdb->get_row($wpdb->prepare("SELECT meta_fields FROM {$wpdb->prefix}jet_post_types WHERE slug=%s", $pt));
            if ($cpt && !empty($cpt->meta_fields)) {
                foreach ((array)maybe_unserialize($cpt->meta_fields) as $f) {
                    if (!empty($f["name"])) $keys[$f["name"]] = $f["title"] ?? $f["name"];
                }
            }
            $like = "%" . $wpdb->esc_like($q) . "%";
            $db_keys = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT pm.meta_key FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type=%s AND pm.meta_key LIKE %s ORDER BY pm.meta_key LIMIT 40",
                $pt, $like
            ));
            foreach ((array)$db_keys as $k) { if (!isset($keys[$k])) $keys[$k] = $k; }
            $out = [];
            foreach ($keys as $k => $lbl) {
                if ($q !== "" && stripos($k . " " . $lbl, $q) === false) continue;
                $out[] = ["value" => $k, "label" => $lbl];
            }
            return new WP_REST_Response(["items" => array_slice($out, 0, 50)], 200);
        }
        return new WP_REST_Response(["items" => []], 200);
    }

    public static function register_metaboxes() {
        foreach (["properties", "tours-and-activities", "tour-rates"] as $pt) {
            add_meta_box(
                "mad4b_completeness_gate_box",
                "Integrity Gate — Minimum Data",
                [__CLASS__, "render_metabox"],
                $pt,
                "side",
                "high"
            );
        }
    }

    public static function render_metabox($post) {
        $eval = self::evaluate_post($post->ID);
        if (empty($eval["matched_rules"])) {
            echo "<p>No completeness gate rules apply to this post.</p>";
            return;
        }
        $color = $eval["passed"] ? "#0f7b3a" : "#b3261e";
        $status = $eval["passed"] ? "PASS (Complete)" : ("INCOMPLETE (" . ($eval["highest_severity"] ?: "P1") . ")");
        echo "<p style=\"font-weight:600;color:{$color};margin-top:0;\">{$status}</p>";
        if (!empty($eval["missing"])) {
            echo "<ul style=\"margin:0 0 0 16px;list-style:disc;\">";
            foreach ($eval["missing"] as $m) {
                echo "<li><strong>" . esc_html($m["label"]) . "</strong> (<code>" . esc_html($m["key"]) . "</code>)</li>";
            }
            echo "</ul>";
        }
    }

    public static function register_admin_page() {
        add_options_page(
            "MAD4B Completeness Gates",
            "Completeness Gates",
            "manage_options",
            "mad4b-completeness-gates",
            [__CLASS__, "render_admin_page"]
        );
    }

    public static function render_admin_page() {
        $snap = get_option(self::SNAPSHOT_OPTION);
        if (!is_array($snap) || isset($_GET["refresh"])) {
            $snap = self::audit_all(null, 5);
        }
        echo "<div class=\"wrap\"><h1>MAD4B Completeness &amp; Integrity Gates</h1>";
        echo "<p>Last audit: <code>" . esc_html($snap["generated_at"] ?? "") . "</code> | <a class=\"button\" href=\"" . esc_url(add_query_arg("refresh", "1")) . "\">Re-run Audit</a></p>";
        echo "<table class=\"widefat striped\"><thead><tr><th>Rule</th><th>Severity</th><th>Post Type</th><th>Matched</th><th>Passed</th><th>Failed</th><th>Completeness</th><th>Field Gaps</th></tr></thead><tbody>";
        foreach ((array)($snap["results"] ?? []) as $r) {
            echo "<tr><td>" . esc_html($r["label"]) . "<br><code>" . esc_html($r["rule_id"]) . "</code></td>";
            echo "<td><strong>" . esc_html($r["severity"]) . "</strong></td>";
            echo "<td><code>" . esc_html($r["post_type"]) . "</code></td>";
            echo "<td>" . (int)$r["matched"] . "</td>";
            echo "<td style=\"color:#0f7b3a;\">" . (int)$r["passed"] . "</td>";
            echo "<td style=\"color:#b3261e;\">" . (int)$r["failed"] . "</td>";
            echo "<td><strong>" . esc_html($r["completeness_pct"]) . "%</strong></td>";
            echo "<td><code>" . esc_html(json_encode($r["field_gaps"])) . "</code></td></tr>";
        }
        echo "</tbody></table>";
        ?>        <hr style="margin:24px 0;">
        <h2>Dynamic Rule Builder (AJAX Search)</h2>
        <div id="mad4b-cg-builder" style="background:#fff;border:1px solid #c3c4c7;padding:16px;max-width:960px;">
          <p style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
            <label>Rule ID <input type="text" id="cg-id" placeholder="e.g. properties_dahabiya_min" class="regular-text"></label>
            <label>Label <input type="text" id="cg-label" placeholder="Rule label" class="regular-text"></label>
            <label>Severity <select id="cg-sev"><option value="P0">P0</option><option value="P1" selected>P1</option><option value="P2">P2</option><option value="P3">P3</option></select></label>
            <label>Post Type <select id="cg-pt"></select></label>
          </p>
          <p>
            <strong>Condition:</strong>
            <select id="cg-cond-type"><option value="always">Always</option><option value="taxonomy_any">Taxonomy Any</option><option value="meta_equals">Meta Equals</option></select>
            <input type="text" id="cg-cond-key" list="cg-tax-list" placeholder="taxonomy or meta key" style="width:220px;">
            <input type="text" id="cg-cond-val" list="cg-term-list" placeholder="term slugs (comma) or meta value" style="width:260px;">
          </p>
          <div id="cg-req-rows"></div>
          <p>
            <button type="button" class="button" id="cg-add-req">+ Add Required Field</button>
            <button type="button" class="button button-primary" id="cg-save">Save Rule</button>
            <span id="cg-msg" style="margin-left:10px;font-weight:600;"></span>
          </p>
          <datalist id="cg-tax-list"></datalist>
          <datalist id="cg-meta-list"></datalist>
          <datalist id="cg-term-list"></datalist>
        </div>
        <script>
        (function(){
          const base = "<?php echo esc_js(rest_url("mad4b-pricing/v1/ops/completeness-gates")); ?>";
          const nonce = "<?php echo esc_js(wp_create_nonce("wp_rest")); ?>";
          const h = {"X-WP-Nonce": nonce, "Content-Type": "application/json"};
          const ptSel = document.getElementById("cg-pt");
          const taxList = document.getElementById("cg-tax-list");
          const metaList = document.getElementById("cg-meta-list");
          const termList = document.getElementById("cg-term-list");
          const reqBox = document.getElementById("cg-req-rows");
          const msg = document.getElementById("cg-msg");
          async function discover(params){
            const r = await fetch(base + "/discover?" + new URLSearchParams(params), {headers: h});
            return (await r.json()).items || [];
          }
          function fillDatalist(el, items){
            el.innerHTML = items.map(function(i){ return "<option value=\"" + i.value + "\">" + i.label + "</option>"; }).join("");
          }
          async function refreshFields(){
            const pt = ptSel.value;
            if (!pt) return;
            fillDatalist(taxList, await discover({kind:"taxonomies", post_type: pt}));
            fillDatalist(metaList, await discover({kind:"meta", post_type: pt}));
          }
          function addReqRow(type, key){
            type = type || "meta"; key = key || "";
            const row = document.createElement("p");
            row.innerHTML = "<select class=\"req-type\"><option value=\"meta\">meta</option><option value=\"taxonomy\">taxonomy</option></select> "
              + "<input type=\"text\" class=\"req-key\" value=\"" + key + "\" list=\"" + (type==="taxonomy"?"cg-tax-list":"cg-meta-list") + "\" placeholder=\"field key\" style=\"width:260px;\"> "
              + "<input type=\"text\" class=\"req-label\" placeholder=\"label\" style=\"width:180px;\"> "
              + "<button type=\"button\" class=\"button\" onclick=\"this.parentElement.remove()\">Remove</button>";
            const sel = row.querySelector(".req-type");
            const inp = row.querySelector(".req-key");
            sel.value = type;
            sel.onchange = function(){ inp.setAttribute("list", sel.value==="taxonomy"?"cg-tax-list":"cg-meta-list"); };
            reqBox.appendChild(row);
          }
          document.getElementById("cg-cond-key").addEventListener("blur", async function(e){
            if (document.getElementById("cg-cond-type").value === "taxonomy_any" && e.target.value) {
              fillDatalist(termList, await discover({kind:"terms", taxonomy: e.target.value}));
            }
          });
          ptSel.onchange = refreshFields;
          document.getElementById("cg-add-req").onclick = function(){ addReqRow("meta", ""); };
          document.getElementById("cg-save").onclick = async function(){
            const ct = document.getElementById("cg-cond-type").value;
            const ck = document.getElementById("cg-cond-key").value.trim();
            const cv = document.getElementById("cg-cond-val").value.trim();
            const cond = ct === "always" ? {type:"always"} : (ct === "meta_equals" ? {type:"meta_equals", key: ck, value: cv} : {type:"taxonomy_any", taxonomy: ck, slugs: cv.split(",").map(function(s){return s.trim();}).filter(Boolean)});
            const required = Array.from(reqBox.querySelectorAll("p")).map(function(p){
              return {type: p.querySelector(".req-type").value, key: p.querySelector(".req-key").value.trim(), label: p.querySelector(".req-label").value.trim() || p.querySelector(".req-key").value.trim(), min_count: 1};
            }).filter(function(x){ return x.key; });
            const payload = {id: document.getElementById("cg-id").value.trim(), label: document.getElementById("cg-label").value.trim(), post_type: ptSel.value, severity: document.getElementById("cg-sev").value, enabled: true, condition: cond, required: required};
            const r = await fetch(base + "/rules", {method:"POST", headers: h, body: JSON.stringify(payload)});
            const j = await r.json();
            msg.style.color = r.ok ? "#0f7b3a" : "#b3261e";
            msg.textContent = r.ok ? ("Saved: " + (j.saved ? j.saved.id : "ok")) : (j.error || "Error");
          };
          (async function(){
            const pts = await discover({kind:"post_types"});
            ptSel.innerHTML = pts.map(function(p){ return "<option value=\"" + p.value + "\">" + p.label + " (" + p.value + ")</option>"; }).join("");
            if (pts.some(function(p){ return p.value === "properties"; })) ptSel.value = "properties";
            await refreshFields();
            addReqRow("meta", "");
          })();
        })();
        </script>
<?php
        echo "</div>";
    }
}

MAD4B_Completeness_Gates_V1::boot();

require_once __DIR__ . '/mad4b-tour-architecture-policy-v1.php';
