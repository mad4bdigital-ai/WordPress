import tempfile
import pathlib
import reconciliation_post_apply_guards as guards
import unittest
from reconciliation_post_apply_guards import (
    CAS_POSTMETA_FALLBACK_PHP,
    CAS_PUBLISH_ELEMENTOR_POST_PHP,
    HTACCESS_WPML_GUARD_PHP,
    audit_elementor_breakpoints_parity,
    audit_elementor_tree_broken_refs,
    audit_foreign_central_urls,
    audit_reviews_section_contract,
    FEATURE009_CANONICAL_CSS_SHA256,
    FEATURE009_CANONICAL_JS_SHA256,
    FEATURE009_CANONICAL_PHP_SHA256,
    audit_additional_css_search_surface,
    audit_feature009_mobile_filters_contract,
    audit_search_box_modern_contract,
    audit_search_taxonomy_sources,
    audit_service_visibility_policy_contract,
    htaccess_wpml_guard_shell,
)


class TestReconciliationPostApplyGuards(unittest.TestCase):
    def test_non_reviews_tree_is_empty(self):
        tree = [{"id": "a1", "elType": "container", "settings": {"flex_direction": "row"}, "elements": []}]
        self.assertEqual(audit_reviews_section_contract(tree), [])

    def test_reviews_tree_catches_all_drifts(self):
        tree = [{
            "id": "r1",
            "elType": "container",
            "settings": {"css_classes": "mad4b-role-reviews-section", "flex_direction": "row"},
            "elements": [
                {"id": "g1", "elType": "container", "settings": {"css_classes": "mad4b-role-reviews-gallery-container"}, "elements": []},
                {"id": "t1", "elType": "container", "settings": {"jedv_conditions": [{"jedv_condition": "query-has-items"}]}, "elements": [
                    {"id": "w1", "elType": "widget", "widgetType": "nested-tabs", "settings": {}, "elements": []}
                ]},
            ],
        }]
        self.assertEqual(
            audit_reviews_section_contract(tree),
            ["flex_direction_not_column", "gallery_jedv_disabled", "tabs_jedv_disabled", "tabs_jedv_relation_not_OR", "tabs_missing_query_id"],
        )

    def test_reviews_tree_clean_passes(self):
        tree = [{
            "id": "r1",
            "elType": "container",
            "settings": {"css_classes": "mad4b-role-reviews-section", "flex_direction": "column"},
            "elements": [
                {"id": "g1", "elType": "container", "settings": {"css_classes": "mad4b-role-reviews-gallery-container", "jedv_enabled": "yes"}, "elements": []},
                {"id": "t1", "elType": "container", "settings": {"jedv_enabled": "yes", "jedv_relation": "OR", "jedv_conditions": [{"jedv_condition": "query-has-items", "query_id": "257"}]}, "elements": [
                    {"id": "w1", "elType": "widget", "widgetType": "nested-tabs", "settings": {}, "elements": []}
                ]},
            ],
        }]
        self.assertEqual(audit_reviews_section_contract(tree), [])

    def test_foreign_central_urls_detected_and_suppressed_on_central(self):
        tree = [{"id": "x1", "settings": {"image": {"url": "https://tours.dev.mad4b.com/wp-content/uploads/2026/05/a.png"}}}]
        self.assertEqual(
            audit_foreign_central_urls(tree, site_origin="https://staging.allroyalegypt.com"),
            ["https://tours.dev.mad4b.com/wp-content/uploads/2026/05/a.png"],
        )
        self.assertEqual(audit_foreign_central_urls(tree, site_origin="https://tours.dev.mad4b.com"), [])

    def test_breakpoints_parity_detects_mobile_drift(self):
        en = [{"id": "b1", "settings": {"flex_direction_mobile": "column", "gap_tablet": {"size": 12}}}]
        tr = [{"id": "b1", "settings": {"flex_direction_mobile": "row", "gap_tablet": {"size": 12}}}]
        drifts = audit_elementor_breakpoints_parity(en, tr)
        self.assertEqual(len(drifts), 1)
        self.assertEqual(drifts[0]["key"], "flex_direction_mobile")

    def test_broken_refs_include_lisitng_id_and_draft_status(self):
        tree = [{"id": "w1", "settings": {"lisitng_id": "999", "template_id": "50", "popup_id": "10"}}]
        broken = audit_elementor_tree_broken_refs(tree, existing_ids={10, 50}, published_ids={10})
        self.assertEqual(
            [(b["key"], b["ref_id"], b["reason"]) for b in broken],
            [("template_id", 50, "not_published"), ("lisitng_id", 999, "missing")],
        )

    def test_php_and_shell_helpers_present(self):
        self.assertIn("RewriteBase /es/", HTACCESS_WPML_GUARD_PHP)
        self.assertIn("RewriteBase /es/", htaccess_wpml_guard_shell("/var/www/html"))
        self.assertIn("BINARY meta_value=BINARY", CAS_POSTMETA_FALLBACK_PHP)
        self.assertIn("UPDATE {$wpdb->posts} SET post_status='publish'", CAS_PUBLISH_ELEMENTOR_POST_PHP)



    def test_search_box_modern_contract_catches_legacy_and_mobile(self):
        legacy_tree = [
            {"id": "43c5b45", "elType": "container", "settings": {}, "elements": [
                {"id": "s1", "widgetType": "jet-smart-filters-select", "settings": {}},
            ]},
        ]
        issues = audit_search_box_modern_contract(legacy_tree)
        self.assertEqual([i["reason"] for i in issues], ["legacy_search_box_without_jet_ajax_search"])

        modern_bad = [
            {"id": "5e7a882", "elType": "container", "settings": {}, "elements": [
                {"id": "w1", "widgetType": "jet-ajax-search", "settings": {}},
            ]},
        ]
        self.assertEqual(
            {i["reason"] for i in audit_search_box_modern_contract(modern_bad)},
            {"missing_search_container_border_radius_mobile", "missing_search_form_responsive_on_mobile"},
        )

        modern_ok = [
            {"id": "5e7a882", "elType": "container", "settings": {"border_radius_mobile": {"size": 11}}, "elements": [
                {"id": "w1", "widgetType": "jet-ajax-search", "settings": {"search_form_responsive_on_mobile": "yes"}},
            ]},
        ]
        self.assertEqual(audit_search_box_modern_contract(modern_ok), [])

    def test_search_taxonomy_sources_detects_nonexistent_slug(self):
        tree = [{"id": "w1", "widgetType": "jet-ajax-search", "settings": {"search_in_taxonomy_source": ["tour-types_jet", "destinations"]}}]
        issues = audit_search_taxonomy_sources(tree, {"tour-types", "destinations"})
        self.assertEqual([(i["taxonomy"], i["reason"]) for i in issues], [("tour-types_jet", "nonexistent_search_taxonomy_source")])

    def test_service_visibility_policy_contract_checks_keys_and_policy(self):
        tree = [
            {"id": "f976ec7", "elType": "container", "settings": {}},
            {"id": "t1", "widgetType": "nested-tabs", "settings": {"tabs": [{"service_visibility_key": "bogus"}]}},
        ]
        issues = audit_service_visibility_policy_contract(
            tree,
            service_activation={"active_services": ["tours"], "tours_channel_mode": "disabled"},
            required_element_keys={"f976ec7": "tours"},
        )
        reasons = {i["reason"] for i in issues}
        self.assertEqual(
            reasons,
            {"invalid_tab_service_visibility_key", "missing_or_mismatched_required_service_visibility_key", "service_active_but_channel_disabled"},
        )

    def test_additional_css_search_surface_marker(self):
        self.assertTrue(audit_additional_css_search_surface("/* MAD4B-SEARCH-SURFACE-V1 */"))
        self.assertFalse(audit_additional_css_search_surface("/* clean */"))


    def test_feature009_mobile_filters_contract_canonical_ok(self):
        state = {
            "php_exists": True,
            "php_sha256": FEATURE009_CANONICAL_PHP_SHA256,
            "has_native_popup_suppression": False,
            "css_exists": True,
            "css_sha256": FEATURE009_CANONICAL_CSS_SHA256,
            "js_exists": True,
            "js_sha256": FEATURE009_CANONICAL_JS_SHA256,
        }
        self.assertEqual(audit_feature009_mobile_filters_contract(state), [])

    def test_feature009_mobile_filters_contract_detects_missing_assets_and_suppression(self):
        state = {
            "php_exists": True,
            "has_native_popup_suppression": True,
            "css_exists": False,
            "js_exists": False,
        }
        reasons = {i["reason"] for i in audit_feature009_mobile_filters_contract(state)}
        self.assertEqual(
            reasons,
            {
                "feature009_native_popup_suppression_enabled",
                "missing_feature009_css_asset",
                "missing_feature009_js_asset",
            },
        )

    def test_feature009_mobile_filters_contract_detects_hash_mismatch(self):
        state = {
            "php_exists": True,
            "php_sha256": "deadbeef",
            "has_native_popup_suppression": False,
            "css_exists": True,
            "css_sha256": FEATURE009_CANONICAL_CSS_SHA256,
            "js_exists": True,
            "js_sha256": "cafebabe",
        }
        reasons = {i["reason"] for i in audit_feature009_mobile_filters_contract(state)}
        self.assertEqual(
            reasons,
            {"feature009_php_sha256_mismatch", "feature009_js_sha256_mismatch"},
        )



class TestMediaAndNotificationGuards(unittest.TestCase):
    def test_media_permissions_and_mime_contract_catches_403_and_avif(self):
        from reconciliation_post_apply_guards import audit_media_permissions_and_mime_contract
        records = [
            {"post_id": 101, "attachment_id": 1, "file": "/wp-content/uploads/2026/01/ok.jpg", "exists": True, "mode": 0o644, "world_readable": True, "detected_mime": "image/jpeg"},
            {"post_id": 102, "attachment_id": 2, "file": "/wp-content/uploads/mad4b-reconcile/secret.jpg", "exists": True, "mode": 0o640, "world_readable": False, "detected_mime": "image/jpeg"},
            {"post_id": 103, "attachment_id": 3, "file": "/wp-content/uploads/2026/02/fake.png", "exists": True, "mode": 0o644, "world_readable": True, "detected_mime": "image/avif", "clean_gallery_candidates": [{"attachment_id": 99}]},
            {"post_id": 104, "attachment_id": 4, "file": "/wp-content/uploads/2026/02/gone.webp", "exists": False},
        ]
        drifts = audit_media_permissions_and_mime_contract(records)
        issues = {d["object_id"]: d["issue"] for d in drifts}
        self.assertNotIn(101, issues)
        self.assertEqual(issues[102], "unreadable_permissions_403_risk")
        self.assertEqual(issues[103], "mime_extension_mismatch")
        self.assertEqual(issues[104], "missing_file")
        avif_drift = [d for d in drifts if d["object_id"] == 103][0]
        self.assertEqual(avif_drift["recommended_action"], "fallback_to_clean_gallery_image")

    def test_cross_site_media_urls_catches_any_foreign_fleet_host(self):
        from reconciliation_post_apply_guards import audit_cross_site_media_urls
        records = [
            {"post_id": 10, "meta_key": "gallery", "value": "https://staging.egypttourgates.com/wp-content/uploads/2025/09/a.jpg"},
            {"post_id": 11, "meta_key": "image_vertical", "value": "https://tours.dev.mad4b.com/wp-content/uploads/2025/09/b.jpg"},
            {"term_id": 20, "meta_key": "tour_types_image", "value": "https://staging.allroyalegypt.com/wp-content/uploads/2025/09/c.jpg"},
        ]
        drifts = audit_cross_site_media_urls(records, expected_host="tours.dev.mad4b.com")
        hosts = {d["foreign_host"] for d in drifts}
        self.assertEqual(hosts, {"staging.egypttourgates.com", "staging.allroyalegypt.com"})

    def test_tour_six_field_and_term_media_contract(self):
        from reconciliation_post_apply_guards import audit_tour_six_field_and_term_media_contract, TOUR_MEDIA_META_KEYS
        full = {k: True for k in TOUR_MEDIA_META_KEYS}
        partial = dict(full, grid_image_4_=False)
        res = audit_tour_six_field_and_term_media_contract(
            [
                {"post_id": 1, "lang": "en", "trid": 500, "fields": full},
                {"post_id": 2, "lang": "ar", "trid": 500, "fields": partial},
            ],
            [
                {"term_id": 30, "taxonomy": "tour-types", "slug": "nile-cruises", "lang": "en", "fields": {"tour_types_image": False}},
                {"term_id": 31, "taxonomy": "destinations", "slug": "cairo", "lang": "en", "fields": {"featured_image": True, "thumbnail_id": False}},
            ],
        )
        self.assertFalse(res["ok"])
        self.assertEqual(res["tour_missing_count"], 1)
        self.assertTrue(res["tour_missing"][0]["sibling_has_value"])
        self.assertEqual(res["term_missing_count"], 1)
        self.assertEqual(res["term_missing"][0]["term_id"], 30)

    def test_build_reconciliation_notifications_deduplicates_and_ranks(self):
        from reconciliation_post_apply_guards import build_reconciliation_notifications
        report = {
            "timestamp_utc": "2026-12-20T09:00:00+00:00",
            "runtime_contracts": {
                "ok": False,
                "sites": {
                    "are_staging": {
                        "domain": "staging.allroyalegypt.com",
                        "media_permissions_drifts_count": 2,
                        "media_permissions_drifts": [{"object_id": 1}],
                        "media_mime_drifts_count": 1,
                        "media_mime_drifts": [{"object_id": 2}],
                    }
                },
            },
        }
        notifs = build_reconciliation_notifications(report)
        self.assertEqual(len(notifs), 2)
        by_code = {n["code"]: n for n in notifs}
        self.assertEqual(by_code["media_permission_403_risk"]["severity"], "critical")
        self.assertEqual(by_code["media_mime_extension_mismatch"]["severity"], "high")
        self.assertEqual(len(by_code["media_permission_403_risk"]["fingerprint"]), 32)




from reconciliation_post_apply_guards import audit_filter_and_listing_reference_collisions

class TestFilterMissingTranslationAndNestedRefs(unittest.TestCase):
    def test_detects_missing_wpml_translation_when_no_candidate_exists(self):
        els = [{"id": "w1", "settings": {"filter_id": "46356"}}]
        targets = {
            "46356": {"status": "publish", "lang": "en", "trid": "419041", "title": "Select Program"},
        }
        res = audit_filter_and_listing_reference_collisions(els, targets, doc_lang="it", template_id=56054)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues_count"], 1)
        self.assertEqual(res["issues"][0]["code"], "filter_id_missing_translation")
        self.assertEqual(res["issues"][0]["doc_lang"], "it")
        self.assertEqual(res["issues"][0]["target_lang"], "en")

    def test_detects_nested_filter_id_in_settings_repeater(self):
        els = [{"id": "w2", "settings": {"filters_list": [{"filter_id": "16076"}]}}]
        targets = {
            "16076": {"status": "publish", "lang": "en", "trid": "103762", "title": "Attractions By Types"},
            "24057": {"status": "publish", "lang": "fr", "trid": "103762", "title": "Attractions FR"},
        }
        res = audit_filter_and_listing_reference_collisions(els, targets, doc_lang="fr", template_id=999)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues_count"], 1)
        self.assertEqual(res["issues"][0]["code"], "filter_id_locale_mismatch")
        self.assertEqual(res["issues"][0]["local_candidate_id"], "24057")


    def test_audit_fluent_forms_tenant_contract(self):
        ok = guards.audit_fluent_forms_tenant_contract(
            [{"id": 6, "notification_emails": ["booking@almallahgroup-mg.com"]}, {"id": 7, "notification_emails": []}],
            expected_required_ids=[6, 7],
            forbidden_email_substrings=["wovacation.com"],
        )
        self.assertTrue(ok["passed"])
        bad = guards.audit_fluent_forms_tenant_contract(
            [{"id": 6, "notification_emails": ["info@wovacation.com"]}],
            expected_required_ids=[6, 7],
            forbidden_email_substrings=["wovacation.com"],
        )
        self.assertFalse(bad["passed"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("missing_required_fluent_form", codes)
        self.assertIn("leaked_foreign_fluent_form_email", codes)

    def test_audit_active_kit_brand_contract(self):
        ok = guards.audit_active_kit_brand_contract(6, {"body_typography_font_family": "Cairo"}, expected_kit_id=6, expected_font="Cairo")
        self.assertTrue(ok["passed"])
        bad = guards.audit_active_kit_brand_contract(9, {"body_typography_font_family": "Roboto"}, expected_kit_id=6, expected_font="Cairo")
        self.assertFalse(bad["passed"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("active_kit_id_drift", codes)
        self.assertIn("active_kit_brand_font_drift", codes)

    def test_audit_live_tour_html_contract(self):
        big = "<html><head><title>Giftun Island - Dream Desert Tours</title></head><body>" + ("x" * 25000) + "</body></html>"
        ok = guards.audit_live_tour_html_contract("https://dreamdeserttours.com/t/", 200, big, forbidden_brands=["Wo Vacation"])
        self.assertTrue(ok["passed"])
        bad_html = "<html><head><title>Giftun - Wo Vacation</title></head><body>Fatal error: boom</body></html>"
        bad = guards.audit_live_tour_html_contract("https://dreamdeserttours.com/t/", 200, bad_html, forbidden_brands=["Wo Vacation"])
        self.assertFalse(bad["passed"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("html_payload_too_small", codes)
        self.assertIn("php_fatal_in_html", codes)
        self.assertIn("foreign_brand_in_title", codes)




class TestJetQueryTypeParityGuard(unittest.TestCase):
    def test_matching_queries_pass(self):
        c = {"60": {"query_type": "terms", "taxonomy": ["destinations"], "post_type": None}}
        t = {"60": {"query_type": "terms", "taxonomy": ["destinations"], "post_type": None}}
        res = guards.audit_jet_query_type_parity(c, t)
        self.assertTrue(res["ok"])
        self.assertEqual(res["mismatches_count"], 0)

    def test_drifted_query_type_fails(self):
        c = {"60": {"query_type": "terms", "taxonomy": ["destinations"], "post_type": None}}
        t = {"60": {"query_type": "posts", "taxonomy": None, "post_type": ["cities"]}}
        res = guards.audit_jet_query_type_parity(c, t)
        self.assertFalse(res["ok"])
        self.assertEqual(res["mismatches_count"], 1)
        self.assertEqual(res["mismatches"][0]["query_id"], "60")

    def test_empty_meta_key_fails(self):
        c = {"182": {"query_type": "terms", "taxonomy": ["destinations"], "post_type": None, "has_empty_meta_key": True}}
        t = {"182": {"query_type": "terms", "taxonomy": ["destinations"], "post_type": None, "has_empty_meta_key": True}}
        res = guards.audit_jet_query_type_parity(c, t)
        self.assertFalse(res["ok"])
        self.assertEqual(res["empty_meta_keys_count"], 2)




class TestMenuAndCanonicalHygieneGuards(unittest.TestCase):
    def test_nav_menu_items_parity_flags_missing_highlights(self):
        canonical = [
            {"title": "About", "url": "#about"},
            {"title": "Highlights", "url": "#mad4b-tour-section-d90c3d1"},
            {"title": "Prices", "url": "#prices"},
        ]
        target = [{"title": "About", "url": "#about"}]
        res = guards.audit_nav_menu_items_parity(canonical, target)
        self.assertFalse(res["ok"])
        self.assertEqual(len(res["missing"]), 2)
        self.assertEqual(res["missing"][0]["url"], "#mad4b-tour-section-d90c3d1")

    def test_nav_menu_items_parity_ok_when_all_present(self):
        canonical = [{"title": "About", "url": "#about"}]
        res = guards.audit_nav_menu_items_parity(canonical, canonical)
        self.assertTrue(res["ok"])
        self.assertEqual(res["missing"], [])

    def test_template_canonical_hygiene_catches_all_three(self):
        tree = [
            {"id": "1ba3b9e", "widgetType": "text-editor", "settings": {"editor": "<p>(Associated)</p>"}},
            {"id": "d723ae3", "widgetType": "heading", "settings": {"__dynamic__": {"title": '[elementor-tag name="post-title" settings="%7B%22after%22%3A%22%20Tour%20Cities%22%7D"]'}}},
            {"id": "f846cdc", "elType": "container", "settings": {"sticky": "top", "z_index": None}},
        ]
        res = guards.audit_template_canonical_hygiene(tree, template_id=48366)
        self.assertFalse(res["ok"])
        reasons = {i["reason"] for i in res["issues"]}
        self.assertEqual(reasons, {"leftover_associated_widget", "duplicate_tour_cities_suffix", "sticky_missing_z_index"})

    def test_template_canonical_hygiene_clean(self):
        tree = [
            {"id": "d723ae3", "widgetType": "heading", "settings": {"__dynamic__": {"title": '[elementor-tag name="post-title" settings="%7B%22after%22%3A%22%20Cities%22%7D"]'}}},
            {"id": "f846cdc", "elType": "container", "settings": {"sticky": "top", "z_index": 30}},
        ]
        res = guards.audit_template_canonical_hygiene(tree, template_id=48366)
        self.assertTrue(res["ok"])




class TestElementorNavMenuRefsGuard(unittest.TestCase):
    def test_catches_plural_typo_slug_fallback(self):
        tree = [{"id": "df99918", "widgetType": "nav-menu", "settings": {"menu": "destinations-term-archive-manu"}}]
        res = guards.audit_elementor_nav_menu_refs(tree, {"destination-term-archive-manu", "main-menu"}, template_id=45774)
        self.assertFalse(res["ok"])
        self.assertEqual(res["issues"][0]["menu_slug"], "destinations-term-archive-manu")

    def test_ok_when_slug_exists(self):
        tree = [{"id": "df99918", "widgetType": "nav-menu", "settings": {"menu": "destination-term-archive-manu"}}]
        res = guards.audit_elementor_nav_menu_refs(tree, {"destination-term-archive-manu"}, template_id=45774)
        self.assertTrue(res["ok"])
        self.assertEqual(res["checked_count"], 1)


class DropbarAndEquivalenceGuardTests(unittest.TestCase):
    def test_floating_dropbar_contract_passes_when_complete(self):
        html = """
        <style id="mad4b-dropdown-ux-parity-css">
          .wpml-ls-legacy-dropdown .wpml-ls-sub-menu {
            position: absolute !important;
          }
          .mad4b-drop-up .wpml-ls-sub-menu {
            bottom: 100% !important;
          }
        </style>
        <script id="mad4b-dropdown-ux-parity-js">
          var r = el.getBoundingClientRect();
          root.classList.toggle('mad4b-drop-up', true);
        </script>
        """
        res = guards.audit_floating_dropbar_contract(html)
        self.assertTrue(res["ok"])
        self.assertEqual(res["issues"], [])

    def test_floating_dropbar_contract_flags_missing_js_or_absolute(self):
        html = '<style id="mad4b-dropdown-ux-parity-css">.wpml-ls-sub-menu{top:auto;}</style>'
        res = guards.audit_floating_dropbar_contract(html)
        self.assertFalse(res["ok"])
        self.assertIn("submenu_not_position_absolute", res["issues"])
        self.assertIn("missing_drop_up_rule", res["issues"])
        self.assertIn("missing_dropdown_parity_js", res["issues"])

    def test_fluent_form_equivalent_shifted_id_skips_reconcile(self):
        forms = [
            {"id": 5, "title": "Single Tour Order Form (#6)"},
            {"id": 6, "title": "Tour Order Form (#7)"},
        ]
        res = guards.resolve_fluent_form_equivalent(
            "Single Tour Order Form (#6)", forms, canonical_id=6
        )
        self.assertTrue(res["ok"])
        self.assertTrue(res["equivalent_id_shifted"])
        self.assertTrue(res["skip_reconcile"])
        self.assertEqual(res["target_id"], "5")
        self.assertEqual(res["status"], "equivalent_id_shifted")

    def test_fluent_form_equivalent_missing_role_fails(self):
        forms = [{"id": 6, "title": "Tour Order Form (#7)"}]
        res = guards.resolve_fluent_form_equivalent(
            "Single Tour Order Form (#6)", forms, canonical_id=6
        )
        self.assertFalse(res["ok"])
        self.assertFalse(res["skip_reconcile"])
        self.assertEqual(res["status"], "missing_by_role")


class JetEngineAndSmartFilterGuardTests(unittest.TestCase):
    def test_jet_engine_config_parity_normalizes_brand_prefixes(self):
        res = guards.audit_jet_engine_config_parity(
            ["calendar", "maps-listings"],
            ["calendar", "maps-listings"],
            ["ETG Tour Season Calendar", "MAD4B — Dynamic Taxonomy FAQs"],
            ["Tour Season Calendar", "Dynamic Taxonomy FAQs"],
        )
        self.assertTrue(res["ok"])
        self.assertEqual(res["missing_modules"], [])
        self.assertEqual(res["missing_meta_boxes"], [])

    def test_jet_engine_config_parity_detects_missing_modules_and_mbs(self):
        res = guards.audit_jet_engine_config_parity(
            ["calendar", "maps-listings"],
            ["calendar"],
            ["ETG Tour Season Calendar", "User Settings"],
            ["User Settings"],
        )
        self.assertFalse(res["ok"])
        self.assertEqual(res["missing_modules"], ["maps-listings"])
        self.assertIn("season calendar", res["missing_meta_boxes"][0])

    def test_taxonomy_terms_presence_flags_empty_season(self):
        res = guards.audit_taxonomy_terms_presence({"season": 0, "programs": 6})
        self.assertFalse(res["ok"])
        self.assertIn("season", res["empty_taxonomies"])
        self.assertNotIn("programs", res["empty_taxonomies"])

    def test_jsf_filter_meta_drift_detects_query_var_mismatch(self):
        canon = {"select-filter-duration": {"source_tax": "duration-options", "query_var": "_tax_query::duration-options", "data_source": "taxonomies"}}
        target = {"select-filter-duration": {"source_tax": "duration-options", "query_var": "_tax_query::durations", "data_source": "taxonomies"}}
        res = guards.audit_jsf_filter_meta_drift(canon, target)
        self.assertFalse(res["ok"])
        self.assertEqual(res["drift_count"], 1)
        self.assertEqual(res["drifted"][0]["slug"], "select-filter-duration")


class MetaBoxFieldsParityGuardTests(unittest.TestCase):
    def test_mb_fields_parity_passes_when_superset(self):
        canon = {"ETG Tour Page": ["a", "b"]}
        target = {"Tour Page": ["a", "b", "legacy_custom"]}
        res = guards.audit_jet_engine_meta_box_fields_parity(canon, target)
        self.assertTrue(res["ok"])
        self.assertEqual(res["missing_by_box"], {})

    def test_mb_fields_parity_detects_missing_inner_field(self):
        canon = {"User Settings": ["profile-picture", "phone"]}
        target = {"User Settings": ["profile-picture"]}
        res = guards.audit_jet_engine_meta_box_fields_parity(canon, target)
        self.assertFalse(res["ok"])
        self.assertEqual(res["missing_by_box"]["User Settings"], ["phone"])


class GuardWiringCoverageTests(unittest.TestCase):
    def test_recent_guards_are_wired_into_suite_or_loop(self):
        from pathlib import Path
        base = Path(__file__).parent
        suite_src = (base / "mad4b_fleet_health_suite.py").read_text(encoding="utf-8")
        loop_src = (base / "reconcile_closed_loop_v1.py").read_text(encoding="utf-8")
        required = [
            "audit_floating_dropbar_contract",
            "resolve_fluent_form_equivalent",
            "audit_jet_engine_config_parity",
            "audit_jet_engine_meta_box_fields_parity",
            "audit_taxonomy_terms_presence",
            "audit_jsf_filter_meta_drift",
            "audit_live_home_empty_grids",
            "audit_jet_query_meta_query_ui_schema",
            "audit_unified_travel_date_contract",
            "audit_template_page_settings_custom_css_parity",
            "audit_all_foreign_domains_in_elementor_data",
            "audit_template_revision_refs",
            "audit_template_brand_leaks",
        ]
        missing = [fn for fn in required if fn not in suite_src and fn not in loop_src]
        self.assertEqual(missing, [], f"Unwired guards: {missing}")




class TestCompiledElementorCssParity(unittest.TestCase):
    def test_detects_truncated_popup_css_and_missing_custom_css_marker(self):
        canonical = {
            "tours_single_images_gellery_popup": {
                "css_bytes": 8906,
                "css_text": ".dialog-widget-content{border-radius:25px}/* End custom CSS */",
            }
        }
        target_broken = {
            "tours_single_images_gellery_popup": {
                "css_bytes": 3149,
                "css_text": ".elementor-15284{display:flex}",
            }
        }
        res = guards.audit_compiled_elementor_css_parity(canonical, target_broken)
        self.assertFalse(res["ok"])
        reasons = {i["reason"] for i in res["issues"]}
        self.assertIn("compiled_css_truncated", reasons)
        self.assertIn("missing_compiled_css_markers", reasons)

    def test_detects_missing_hover_and_bmen_tokens(self):
        canonical = {
            "mega_menu_card": {
                "css_bytes": 6978,
                "css_text": ".a:hover{background:var(--e-global-color-bmenhov);color:var(--e-global-color-bmenmut)}",
            }
        }
        target_stale = {
            "mega_menu_card": {
                "css_bytes": 6500,
                "css_text": ".a{background:#fff}",
            }
        }
        res = guards.audit_compiled_elementor_css_parity(canonical, target_stale)
        self.assertFalse(res["ok"])
        missing = res["issues"][0]["missing_markers"]
        self.assertIn(":hover", missing)
        self.assertIn("bmenhov", missing)
        self.assertIn("bmenmut", missing)

    def test_passes_when_complete_and_matching(self):
        canonical = {
            "popup": {"css_bytes": 8906, "css_text": "/* End custom CSS */"},
            "menu": {"css_bytes": 6978, "css_text": ".x:hover{color:var(--e-global-color-bmenmut);background:var(--e-global-color-bmenhov)}"},
        }
        target = {
            "popup": {"css_bytes": 8912, "css_text": "/* End custom CSS */"},
            "menu": {"css_bytes": 7373, "css_text": ".x:hover{color:var(--e-global-color-bmenmut);background:var(--e-global-color-bmenhov)}"},
        }
        res = guards.audit_compiled_elementor_css_parity(canonical, target)
        self.assertTrue(res["ok"])
        self.assertEqual(res["issues_count"], 0)




class TestThemeBuilderConditionSlotsParity(unittest.TestCase):
    def test_slot_parity_ignores_localized_template_and_page_ids(self):
        from reconciliation_post_apply_guards import audit_theme_builder_condition_slots_parity
        central = {
            68952: ["include/general"],
            69176: ["include/singular/not_found404"],
            69521: ["include/singular/page/69520"],
        }
        target = {
            69052: ["include/general"],
            69106: ["include/singular/not_found404"],
            69629: ["include/singular/page/69626"],
        }
        res = audit_theme_builder_condition_slots_parity(central, target)
        self.assertTrue(res["ok"])
        self.assertEqual(res["missing_slots"], [])
        self.assertEqual(res["extra_slots"], [])

    def test_slot_parity_flags_missing_condition_slot(self):
        from reconciliation_post_apply_guards import audit_theme_builder_condition_slots_parity
        central = {68952: ["include/general"], 57145: ["include/singular/help-center"]}
        target = {69052: ["include/general"]}
        res = audit_theme_builder_condition_slots_parity(central, target)
        self.assertFalse(res["ok"])
        self.assertEqual(res["missing_slots"], ["include/singular/help-center"])




class TestEmptyQueryAndPopupParity(unittest.TestCase):
    def test_empty_query_hide_policy_flags_missing(self):
        from reconciliation_post_apply_guards import audit_empty_query_hide_policy
        res = audit_empty_query_hide_policy([
            {"post_id": 25102, "widget_id": "30e3360", "listing_id": "48562", "hide_widget_if": "empty_query"},
            {"post_id": 25112, "widget_id": "30e3360", "listing_id": "48562", "hide_widget_if": ""},
        ])
        self.assertFalse(res["ok"])
        self.assertEqual(res["violations_count"], 1)
        self.assertEqual(res["violations"][0]["post_id"], 25112)

    def test_popup_custom_css_parity_flags_truncated_popup(self):
        from reconciliation_post_apply_guards import audit_popup_custom_css_parity
        central = {"15284": {"custom_css_bytes": 5715, "compiled_css_bytes": 8906}}
        target = {"15284": {"custom_css_bytes": 0, "compiled_css_bytes": 3149}}
        res = audit_popup_custom_css_parity(central, target)
        self.assertFalse(res["ok"])
        self.assertEqual(res["issues_count"], 2)




class TestBrandWhyUsAndDynamicTagGuards(unittest.TestCase):
    def test_image_dynamic_tag_subclass_passes_data_tag(self):
        php = """
        class MAD4B_JetEngine_Option_Image_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
            public function get_categories() { return [ \Elementor\Modules\DynamicTags\Module::IMAGE_CATEGORY ]; }
        }
        """
        res = guards.verify_elementor_image_dynamic_tag_subclass(php)
        self.assertTrue(res["ok"])
        self.assertEqual(res["checked_image_tag_classes"], 1)

    def test_image_dynamic_tag_subclass_flags_tag(self):
        php = """
        class MAD4B_JetEngine_Option_Image_Tag extends \Elementor\Core\DynamicTags\Tag {
            public function get_categories() { return [ \Elementor\Modules\DynamicTags\Module::IMAGE_CATEGORY ]; }
        }
        """
        res = guards.verify_elementor_image_dynamic_tag_subclass(php)
        self.assertFalse(res["ok"])
        self.assertTrue(any("image_dynamic_tag_must_extend_data_tag:MAD4B_JetEngine_Option_Image_Tag" in i for i in res["issues"]))

    def test_brand_why_us_integrity_clean(self):
        opts = {}
        for i in range(1, 7):
            opts[f"mad4b_ux_why_{i}_title_en"] = f"Title {i}"
            opts[f"mad4b_ux_why_{i}_desc_en"] = f"Desc {i}"
        res = guards.verify_brand_why_us_integrity(
            "are",
            why_icon_ids=[24631, 24623, 24625, 24624, 24620, 24622],
            active_langs=["en"],
            lookfeel_options=opts,
            template_widget_count=13,
            template_dynamic_count=13,
            template_raw_text="Why travel with All Royal Egypt",
            has_brand_context_profile=True,
        )
        self.assertTrue(res["ok"])

    def test_brand_why_us_integrity_catches_all_regressions(self):
        res = guards.verify_brand_why_us_integrity(
            "are",
            why_icon_ids=[24631, "", 0, 24624, 24620, 24622],
            active_langs=["en"],
            lookfeel_options={"mad4b_ux_why_6_title_en": "Demo, Clearly Marked"},
            template_widget_count=13,
            template_dynamic_count=1,
            template_raw_text="wayfademo25921 brand-feature-icon From the Places on Your Mind to Tours You Can Choose",
            has_brand_context_profile=False,
        )
        self.assertFalse(res["ok"])
        self.assertIn("empty_why_icon_options:2,3", res["issues"])
        self.assertIn("missing_why_copy_options:en:11", res["issues"])
        self.assertIn("unbound_why_us_widgets:12", res["issues"])
        self.assertIn("legacy_brand_feature_icon_residue", res["issues"])
        self.assertIn("cross_brand_wayfa_leakage", res["issues"])
        self.assertIn("missing_brand_context_profile_with_demo_copy", res["issues"])




class TestAtfElementorCssAndScenicAlignmentGuard(unittest.TestCase):
    def test_atf_promotion_ok(self):
        from reconciliation_post_apply_guards import audit_atf_elementor_css_promotion
        html = (
            '<html><head><style id="mad4b-atf-elementor-css-v1" data-post-ids="41727,25909,45927">'
            '.x{color:#000}</style></head><body><div>ok</div></body></html>'
        )
        res = audit_atf_elementor_css_promotion(html)
        self.assertTrue(res["ok"])
        self.assertEqual(res["promoted_ids"], [41727, 25909, 45927])
        self.assertEqual(res["duplicate_body_ids"], [])

    def test_atf_promotion_detects_missing_and_duplicate(self):
        from reconciliation_post_apply_guards import audit_atf_elementor_css_promotion
        missing = audit_atf_elementor_css_promotion("<html><head></head><body></body></html>")
        self.assertFalse(missing["ok"])
        self.assertEqual(missing["code"], "atf_elementor_css_missing_head_promotion")
        dup_html = (
            '<html><head><style id="mad4b-atf-elementor-css-v1" data-post-ids="41727"></style></head>'
            '<body><link id="elementor-post-41727-css" rel="stylesheet"></body></html>'
        )
        dup = audit_atf_elementor_css_promotion(dup_html)
        self.assertFalse(dup["ok"])
        self.assertEqual(dup["duplicate_body_ids"], [41727])

    def test_scenic_card_alignment_detects_circle_conflict(self):
        from reconciliation_post_apply_guards import audit_scenic_card_look_and_feel_alignment
        laf = {"mad4b_city_card_shape_v1": "landscape", "top_cities_card_shape": "rounded_bottom"}
        bad = audit_scenic_card_look_and_feel_alignment(
            laf,
            {45927: ".elementor-element-95d1c9c { border-radius: 50% !important; aspect-ratio: 1 / 1 !important; }"},
        )
        self.assertFalse(bad["ok"])
        self.assertEqual(bad["conflict_listing_ids"], [45927])
        good = audit_scenic_card_look_and_feel_alignment(
            laf,
            {45927: ".elementor-element-95d1c9c { border-radius: 16px !important; aspect-ratio: 16 / 10 !important; }"},
        )
        self.assertTrue(good["ok"])


class TestPerfLayersGuards(unittest.TestCase):
    def test_audit_vary_header_hygiene(self):
        from reconciliation_post_apply_guards import audit_vary_header_hygiene
        clean = audit_vary_header_hygiene([
            "vary: Accept-Encoding",
            "vary: Cookie",
            "vary: User-Agent",
        ])
        self.assertTrue(clean["ok"])
        dup = audit_vary_header_hygiene([
            "vary: Accept-Encoding",
            "vary: Cookie",
            "vary: Cookie",
            "vary: User-Agent",
        ])
        self.assertFalse(dup["ok"])
        self.assertEqual(dup["code"], "vary_header_duplicate")
        self.assertEqual(dup["duplicates"][0]["token"], "cookie")

    def test_audit_mobile_cache_readiness(self):
        from reconciliation_post_apply_guards import audit_mobile_cache_readiness
        ok = audit_mobile_cache_readiness([
            "cache-control: public, max-age=1800, must-revalidate",
            "x-mad4b-mobile-css-native-complete: 1",
            "x-wayfa-origin-cache: HIT",
        ])
        self.assertTrue(ok["ok"])
        bad = audit_mobile_cache_readiness([
            "cache-control: private, no-store, max-age=0",
            "x-wayfa-origin-cache: MISS",
        ])
        self.assertFalse(bad["ok"])
        self.assertEqual(bad["code"], "mobile_home_cache_vetoed")

    def test_audit_invisible_listing_grids(self):
        from reconciliation_post_apply_guards import audit_invisible_listing_grids
        ok = audit_invisible_listing_grids(
            '<div class="elementor-element elementor-widget-jet-listing-grid"></div>'
        )
        self.assertTrue(ok["ok"])
        bad = audit_invisible_listing_grids(
            '<div class="elementor-element animated-slow elementor-invisible elementor-widget-jet-listing-grid"></div>'
        )
        self.assertFalse(bad["ok"])
        self.assertEqual(bad["code"], "invisible_listing_grid")
        self.assertEqual(bad["count"], 1)


    def test_atf_inline_css_budget(self):
        from reconciliation_post_apply_guards import audit_atf_inline_css_budget
        self.assertTrue(audit_atf_inline_css_budget('<style id="mad4b-atf-elementor-css-v1">' + 'a'*100 + '</style>')["ok"])
        self.assertFalse(audit_atf_inline_css_budget('<style id="mad4b-atf-elementor-css-v1">' + 'a'*270000 + '</style>')["ok"])

    def test_carousel_aria_contract(self):
        from reconciliation_post_apply_guards import audit_carousel_aria_contract
        self.assertFalse(audit_carousel_aria_contract('<ul class="jet-listing-grid__items" role="region"></ul>')["ok"])
        self.assertFalse(audit_carousel_aria_contract('<ul class="jet-listing-grid__items" role="presentation"></ul>')["ok"])
        self.assertTrue(audit_carousel_aria_contract("<script id='mad4b-carousel-aria-v1'>ul.removeAttribute('role')</script>")["ok"])
        self.assertFalse(audit_carousel_aria_contract("<script id='mad4b-carousel-aria-v1'>ul.setAttribute('role','region')</script>")["ok"])

    def test_cls_sensitive_css_not_deferred(self):
        from reconciliation_post_apply_guards import audit_cls_sensitive_css_not_deferred
        self.assertTrue(audit_cls_sensitive_css_not_deferred('<link id="uael-frontend-css" media="all" />')["ok"])
        self.assertFalse(audit_cls_sensitive_css_not_deferred('<link id="uael-frontend-css" media="print" onload="x" />')["ok"])


class TestPricingPolicyAndFallbackReconciliation(unittest.TestCase):
    def test_pricing_policy_options_detects_missing_and_partial(self):
        src = {
            "commerce_company_policy_registry_v1": {"contract": "v1"},
            "mad4b_cost_source_registry_v1": {"a": 1, "b": 2},
            "mad4b_dynamic_dimension_markup_v1": {"enabled": True},
            "etg-dynamic-pricing-controls_shared_price_source_tie_break": "rate",
        }
        tgt = {
            "mad4b_cost_source_registry_v1": {"a": 1},
            "etg-dynamic-pricing-controls_shared_price_source_tie_break": "rate",
        }
        res = guards.audit_and_plan_pricing_policy_options_parity(src, tgt)
        self.assertFalse(res["ok"])
        codes = {(g["option_name"], g["code"]): g for g in res["gaps"]}
        self.assertIn(("commerce_company_policy_registry_v1", "missing_pricing_policy_option"), codes)
        self.assertTrue(codes[("commerce_company_policy_registry_v1", "missing_pricing_policy_option")]["requires_site_scoping"])
        self.assertIn(("mad4b_dynamic_dimension_markup_v1", "missing_pricing_policy_option"), codes)
        self.assertFalse(codes[("mad4b_dynamic_dimension_markup_v1", "missing_pricing_policy_option")]["requires_site_scoping"])
        self.assertEqual(
            codes[("mad4b_cost_source_registry_v1", "partial_pricing_policy_registry")]["missing_keys"],
            ["b"],
        )

    def test_tour_pricing_fallback_reconciles_all_wpml_siblings(self):
        tours = [
            {
                "post_id": 100,
                "trid": 10,
                "language": "en",
                "status": "publish",
                "meta": {
                    "start_price": "70",
                    "tour_cost_currency": "USD",
                    "tour_cost_basis": "per_person",
                    "tour_cost_sync_status": "error",
                },
            },
            {
                "post_id": 101,
                "trid": 10,
                "language": "fr",
                "status": "publish",
                "meta": {},
            },
            {
                "post_id": 102,
                "trid": 11,
                "language": "en",
                "status": "publish",
                "meta": {
                    "tour_base_currency": "ERU",
                    "start_price": "0",
                },
            },
        ]
        res = guards.audit_and_plan_tour_pricing_fallback_reconciliation(
            tours, metadata_write_guards_active=True
        )
        self.assertFalse(res["ok"])
        actions = {a["post_id"]: a for a in res["repair_actions"]}
        self.assertEqual(actions[100]["updates"], {
            "tour_base_currency": "USD",
            "tour_price_unit": "per_person",
        })
        self.assertEqual(actions[100]["write_strategy"], "direct_wpdb_cas_with_cache_delete")
        self.assertEqual(actions[101]["updates"], {
            "tour_base_currency": "USD",
            "tour_price_unit": "per_person",
            "start_price": "70",
        })
        self.assertEqual(res["sync_error_post_ids"], [100])
        self.assertEqual(res["invalid_currency_post_ids"], [102])
        self.assertTrue(bool(res["invalidation_plan"].get("steps") or res["invalidation_plan"].get("actions") or res["invalidation_plan"]))

    def test_tour_pricing_fallback_passes_when_complete(self):
        tours = [
            {
                "post_id": 200,
                "trid": 20,
                "language": "en",
                "status": "publish",
                "meta": {
                    "start_price": "95",
                    "tour_base_currency": "USD",
                    "tour_price_unit": "per_person",
                    "tour_cost_sync_status": "synced",
                },
            },
        ]
        res = guards.audit_and_plan_tour_pricing_fallback_reconciliation(tours)
        self.assertTrue(res["ok"])
        self.assertEqual(res["repair_actions_count"], 0)
        self.assertEqual(res["unresolved_posts"], [])

    def test_pricing_policy_code_hashes_and_unverified_role(self):
        src = {
            "mad4b_cost_source_registry_v1": {"tour_start_cost": {"role": "verified_cost"}},
            "mad4b_dynamic_dimension_markup_v1": {"enabled": True, "version": 2},
        }
        tgt = {
            "mad4b_cost_source_registry_v1": {"tour_start_cost": {"role": "unverified_cost_reference"}},
            "mad4b_dynamic_dimension_markup_v1": {"enabled": False, "version": 1},
        }
        res = guards.audit_and_plan_pricing_policy_options_parity(
            src,
            tgt,
            source_code_hashes={"a.php": "111", "b.php": "222"},
            target_code_hashes={"a.php": "999"},
        )
        self.assertFalse(res["ok"])
        codes = {g["code"] for g in res["gaps"]}
        self.assertIn("unverified_cost_source_role", codes)
        self.assertIn("pricing_policy_value_drift", codes)
        self.assertIn("pricing_code_sha_drift", codes)
        self.assertIn("missing_pricing_code_file", codes)

    def test_tour_pricing_fallback_catches_divergence_orphan_and_dirty_format(self):
        tours = [
            {
                "post_id": 300,
                "trid": 30,
                "language": "en",
                "status": "publish",
                "meta": {"start_price": "85", "tour_base_currency": "USD", "tour_price_unit": "per_person"},
            },
            {
                "post_id": 301,
                "trid": 30,
                "language": "fr",
                "status": "publish",
                "meta": {"start_price": "70", "tour_base_currency": "EUR", "tour_price_unit": "per_group"},
            },
            {
                "post_id": 302,
                "trid": 0,
                "language": "en",
                "status": "publish",
                "meta": {"start_price": "$70", "tour_base_currency": "USD", "tour_price_unit": "per_person"},
            },
        ]
        res = guards.audit_and_plan_tour_pricing_fallback_reconciliation(
            tours, metadata_write_guards_active=True
        )
        self.assertFalse(res["ok"])
        self.assertEqual(res["diverged_sibling_post_ids"], [301])
        self.assertEqual(res["orphan_trid_post_ids"], [302])
        self.assertEqual(res["dirty_format_post_ids"], [302])
        self.assertEqual(res["invalidation_plan"]["post_meta_cache_delete_ids"], [301])
        actions = {a["post_id"]: a for a in res["repair_actions"]}
        self.assertEqual(actions[301]["updates"], {
            "start_price": "85",
            "tour_base_currency": "USD",
            "tour_price_unit": "per_person",
        })

    def test_pricing_widget_consumer_parity_catches_raw_start_price(self):
        templates = [
            {
                "post_id": 14962,
                "trid": 99,
                "language": "en",
                "elements": [{"id": "3f2b785", "widgetType": "jet-listing-dynamic-field", "settings": {"dynamic_field_post_meta": ""}}],
            },
            {
                "post_id": 39900,
                "trid": 99,
                "language": "fr",
                "elements": [{"id": "3f2b785", "widgetType": "jet-listing-dynamic-field", "settings": {"dynamic_field_post_meta": "start_price"}}],
            },
        ]
        res = guards.audit_pricing_widget_consumer_parity(templates)
        self.assertFalse(res["ok"])
        codes = {f["code"] for f in res["findings"]}
        self.assertIn("raw_start_price_consumer", codes)
        self.assertIn("sibling_dynamic_field_drift", codes)


class TestNestedListingRelinkAndDomClosure(unittest.TestCase):
    def test_nested_listing_plans_clone_and_rebind(self):
        consumers = [
            {
                "post_id": 35070,
                "trid": 235972,
                "language": "fr",
                "elements": [{"id": "30e3360", "widgetType": "jet-listing-grid", "settings": {"lisitng_id": "48562"}}],
            },
            {
                "post_id": 35084,
                "trid": 235972,
                "language": "es",
                "elements": [{"id": "30e3360", "widgetType": "jet-listing-grid", "settings": {"lisitng_id": "48562"}}],
            },
        ]
        trid_map = {560635: {"en": 48562, "es": 56177, "ar": 48648}}
        res = guards.audit_and_plan_nested_listing_wpml_relink(consumers, trid_map)
        self.assertFalse(res["ok"])
        actions = {a["language"]: a["action"] for a in res["repair_actions"]}
        self.assertEqual(actions["fr"], "clone_and_rebind_nested_listing")
        self.assertEqual(actions["es"], "rebind_nested_listing_id")

    def test_live_dom_closure_detects_lazy_spinner_and_wrong_lang_id(self):
        bad_html = '<div id="single_tour_government"><div class="jet-listing-grid--lazy-load"></div><div data-listing-id="48562"></div></div>'
        res = guards.audit_live_nested_listing_dom_closure(
            bad_html,
            expected_lang_listing_ids={99901},
            forbidden_listing_ids={48562},
            widget_element_id="single_tour_government",
        )
        self.assertFalse(res["ok"])
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("unresolved_lazy_load_listing_spinner", codes)
        self.assertIn("wrong_language_listing_in_dom", codes)

    def test_live_dom_closure_passes_when_localized_rendered(self):
        good_html = '<div id="single_tour_government"><div class="jet-listing-grid" data-listing-id="99901">Louxor</div></div>'
        res = guards.audit_live_nested_listing_dom_closure(
            good_html,
            expected_lang_listing_ids={99901},
            forbidden_listing_ids={48562},
            widget_element_id="single_tour_government",
        )
        self.assertTrue(res["ok"])
        self.assertEqual(res["expected_hits"], [99901])


if __name__ == "__main__":
    unittest.main()


class DuplicateTourThumbnailsContractTest(unittest.TestCase):
    def test_duplicate_tour_thumbnails_contract(self):
        from reconciliation_post_apply_guards import audit_duplicate_tour_thumbnails_contract as fn
        clean = fn({
            "1": {"post_id": 10, "thumb_id": 101, "attached_file": "2025/11/dubai.jpg"},
            "2": {"post_id": 20, "thumb_id": 102, "attached_file": "2025/10/jordan.webp"},
        })
        self.assertTrue(clean["passed"])
        self.assertEqual(clean["duplicate_thumb_groups_count"], 0)
        dup = fn({
            "1": {"post_id": 10, "thumb_id": 40977, "attached_file": "2025/11/shared.webp"},
            "2": {"post_id": 20, "thumb_id": 40977, "attached_file": "2025/11/shared.webp"},
        })
        self.assertFalse(dup["passed"])
        self.assertEqual(dup["duplicate_thumb_groups_count"], 1)


class DeepThemeBuilderAndFloatingBarGuardsTest(unittest.TestCase):
    def test_deep_tree_detects_revision_collision_and_cycles(self):
        from reconciliation_post_apply_guards import audit_deep_theme_builder_dependency_tree
        tpls = {
            10: {"status": "publish", "title": "Hero", "post_type": "elementor_library",
                 "elementor_data": '[elementor-template id="11"] {"popup":"66125"}',
                 "expected_titles": {"66125": "Visa availability — EN"}},
            11: {"status": "publish", "title": "CycleChild", "post_type": "elementor_library",
                 "elementor_data": '[elementor-template id="10"]'},
            66125: {"status": "inherit", "title": "Old Revision", "post_type": "revision", "elementor_data": ""},
            46628: {"status": "publish", "title": "Visa availability — EN", "post_type": "elementor_library", "elementor_data": ""},
        }
        res = audit_deep_theme_builder_dependency_tree(tpls, [10])
        self.assertFalse(res["passed"])
        self.assertEqual(res["collisions_count"], 1)
        self.assertEqual(res["reachable_count"], 2)
        self.assertEqual(res["broken_refs"][0]["local_equivalent_ids"], [46628])

    def test_floating_bar_and_module342_guard(self):
        from reconciliation_post_apply_guards import audit_archive_floating_bar_and_module342_contract
        bad = audit_archive_floating_bar_and_module342_contract(
            {"scope_342": False},
            [{"id": 34607, "nodes": [
                {"id": "5194c112", "settings": {"sticky_on": ["tablet"], "z_index": 2}},
                {"id": "5f71a5d5", "settings": {"min_height_mobile": {"size": 80}}},
                {"id": "b512fea", "settings": {"jedv_conditions": [{"jedv_condition": "exists", "__dynamic__": {"jedv_field": "start_price"}}]}},
            ]}],
        )
        self.assertFalse(bad["passed"])
        self.assertEqual(bad["issues_count"], 5)

        good = audit_archive_floating_bar_and_module342_contract(
            {"scope_342": True},
            [{"id": 34607, "nodes": [
                {"id": "5194c112", "settings": {"sticky_on": ["tablet", "mobile"], "z_index": 50}},
                {"id": "5f71a5d5", "settings": {"min_height_mobile": {"size": 0}}},
                {"id": "b512fea", "settings": {"jedv_conditions": [{"jedv_condition": "greater-than", "jedv_value": "0"}]}},
            ]}],
        )
        self.assertTrue(good["passed"])
        self.assertEqual(good["issues_count"], 0)


class QueryAndBlogCategoryCollisionGuardsTest(unittest.TestCase):
    def test_detects_same_number_query_collision_and_resolves_candidate(self):
        from reconciliation_post_apply_guards import audit_jet_query_semantic_collisions
        central_els = [
            {"id": "30a4995", "settings": {"jedv_conditions": [
                {"jedv_condition": "query-has-items", "query_id": "311"}
            ]}},
            {"id": "7dfa55e", "settings": {"custom_query_id": "308"}},
        ]
        central_queries = {
            "311": "query of Tour Programs Single",
            "308": "Query of Tour Cruise Runs Repeater",
        }
        local_queries = {
            "311": "Query of Tour | Rates",
            "291": "query of Tour Programs Single",
            "308": "Query of Current Tour Duration (Terms)",
            "292": "Query of Tour Cruise Runs Repeater",
        }
        res = audit_jet_query_semantic_collisions(central_els, local_queries, central_els, central_queries, template_id=39689)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues_count"], 2)
        by_wid = {i["element_id"]: i for i in res["issues"]}
        self.assertEqual(by_wid["30a4995"]["code"], "query_id_semantic_collision")
        self.assertEqual(by_wid["30a4995"]["local_candidate_ids"], ["291"])
        self.assertEqual(by_wid["7dfa55e"]["local_candidate_ids"], ["292"])

    def test_multi_condition_widget_has_zero_false_positives(self):
        from reconciliation_post_apply_guards import audit_jet_query_semantic_collisions
        central_els = [
            {"id": "231eb37", "settings": {"jedv_conditions": [
                {"jedv_condition": "query-has-items", "query_id": "60"},
                {"jedv_condition": "query-has-items", "query_id": "329"},
            ]}},
        ]
        local_els = [
            {"id": "231eb37", "settings": {"jedv_conditions": [
                {"jedv_condition": "query-has-items", "query_id": "332"},
                {"jedv_condition": "query-has-items", "query_id": "93"},
            ]}},
        ]
        central_q = {"60": "Query of Single tour Cities List", "329": "Query of Single tour Countries"}
        local_q = {"332": "Query of Single tour Cities List", "93": "Query of Single tour Countries"}
        res = audit_jet_query_semantic_collisions(local_els, local_q, central_els, central_q, template_id=43353)
        self.assertTrue(res["passed"])
        self.assertEqual(res["issues_count"], 0)

    def test_distinguishes_upstream_dangling_vs_local_missing_query(self):
        from reconciliation_post_apply_guards import audit_jet_query_semantic_collisions
        central_els = [
            {"id": "b1505d7", "settings": {"jedv_conditions": [
                {"jedv_condition": "query-has-items", "query_id": "322"}
            ]}},
            {"id": "x1", "settings": {"custom_query_id": "999"}},
        ]
        central_q = {"999": "Real Central Query"}
        local_q = {}
        res = audit_jet_query_semantic_collisions(central_els, local_q, central_els, central_q, template_id=46193)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues_count"], 1)
        self.assertEqual(res["issues"][0]["code"], "missing_query_target")
        self.assertEqual(res["issues"][0]["query_id"], "999")
        self.assertEqual(res["warnings_count"], 1)
        self.assertEqual(res["warnings"][0]["code"], "upstream_dangling_query_ref")

    def test_detects_blog_category_slug_collision_and_resolves_candidate(self):
        from reconciliation_post_apply_guards import audit_blog_category_ids_slug_parity
        central_els = [{"id": "b44fd5b", "widgetType": "jet-blog-smart-listing", "settings": {"category_ids": ["1"]}}]
        central_terms = {"1": "interests"}
        local_terms = {"1": "uncategorized", "2943": "interests"}
        bad = audit_blog_category_ids_slug_parity(central_els, local_terms, central_els, central_terms, template_id=43704)
        self.assertFalse(bad["passed"])
        self.assertEqual(bad["issues"][0]["code"], "blog_category_slug_collision")
        self.assertEqual(bad["issues"][0]["local_candidate_ids"], ["2943"])

        fixed_els = [{"id": "b44fd5b", "widgetType": "jet-blog-smart-listing", "settings": {"category_ids": ["2943"]}}]
        good = audit_blog_category_ids_slug_parity(fixed_els, local_terms, central_els, central_terms, template_id=43704)
        self.assertTrue(good["passed"])
        self.assertEqual(good["issues_count"], 0)


class FilterAndListingRefGuardAndNotificationsTest(unittest.TestCase):
    def test_detects_non_publish_missing_and_locale_mismatch(self):
        from reconciliation_post_apply_guards import (
            audit_filter_and_listing_reference_collisions,
            build_reconciliation_notifications,
        )
        els = [
            {"id": "139b15f", "settings": {"filter_id": ["66030"]}},
            {"id": "0c13fa6", "settings": {"filter_id": ["66250"]}},
            {"id": "dead1", "settings": {"lisitng_id": "99999"}},
        ]
        targets = {
            "66030": {"title": "Design Reference", "status": "draft", "type": "jet-smart-filters", "lang": "es", "trid": "100"},
            "66250": {"title": "ETG Catalog Tour Season", "status": "publish", "type": "jet-smart-filters", "lang": "en", "trid": "200"},
            "66302": {"title": "ETG Catalog Tour Season - IT", "status": "publish", "type": "jet-smart-filters", "lang": "it", "trid": "200"},
        }
        res = audit_filter_and_listing_reference_collisions(els, targets, doc_lang="it", template_id=40148)
        self.assertFalse(res["passed"])
        codes = {i["code"] for i in res["issues"]}
        self.assertEqual(codes, {"non_publish_filter_id_target", "filter_id_locale_mismatch", "missing_lisitng_id_target"})
        loc_issue = next(i for i in res["issues"] if i["code"] == "filter_id_locale_mismatch")
        self.assertEqual(loc_issue["local_candidate_id"], "66302")

        notifs = build_reconciliation_notifications({
            "runtime_contracts": {
                "sites": {
                    "etg_staging": {
                        "domain": "staging.egypttourgates.com",
                        "query_collision_drifts_count": 1,
                        "query_collision_drifts": [{"code": "query_id_semantic_collision"}],
                        "blog_category_drifts_count": 1,
                        "blog_category_drifts": [{"code": "blog_category_slug_collision"}],
                        "filter_listing_drifts_count": len(res["issues"]),
                        "filter_listing_drifts": res["issues"],
                    }
                }
            }
        })
        ncodes = {n["code"] for n in notifs}
        self.assertTrue({"jet_query_semantic_collision", "blog_category_slug_collision", "filter_or_listing_ref_drift"}.issubset(ncodes))


class NeutralAndLegacyGuardsTest(unittest.TestCase):
    def test_legacy_etg_plugins_absent(self):
        from reconciliation_post_apply_guards import audit_legacy_etg_plugins_absent
        ok = audit_legacy_etg_plugins_absent(["dynamic-filter-seo-bridge", "mad4b-platform"])
        self.assertTrue(ok["passed"])
        bad = audit_legacy_etg_plugins_absent(["dynamic-filter-seo-bridge", "etg-traveller-nationality-switcher/etg-traveller-nationality-switcher.php"])
        self.assertFalse(bad["passed"])
        self.assertEqual(bad["found_legacy_plugins"], ["etg-traveller-nationality-switcher"])

    def test_dfsb_neutral_tags_contract(self):
        from reconciliation_post_apply_guards import audit_dfsb_neutral_tags_contract
        self.assertTrue(audit_dfsb_neutral_tags_contract('[elementor-tag id="1" name="dfsb-filter-image" settings="{}"]')["passed"])
        res = audit_dfsb_neutral_tags_contract('[elementor-tag id="1" name="etg-filter-image" settings="{}"]')
        self.assertFalse(res["passed"])
        self.assertEqual(res["legacy_tags"], ["etg-filter-image"])

    def test_hero_fallback_contract(self):
        import json
        from urllib.parse import quote
        from reconciliation_post_apply_guards import audit_hero_fallback_contract
        good_cfg = quote(json.dumps({"fallback_image": {"id": 30785, "url": "https://example.com/b.jpg"}}))
        good = [{"id": "6cda41f5", "settings": {"__dynamic__": {"background_image": f'[elementor-tag id="a" name="dfsb-filter-image" settings="{good_cfg}"]'}}}]
        self.assertTrue(audit_hero_fallback_contract(good)["passed"])
        bad_cfg = quote(json.dumps({"preview_url": "/tours/"}))
        bad = [{"id": "6cda41f5", "settings": {"__dynamic__": {"background_image": f'[elementor-tag id="a" name="dfsb-filter-image" settings="{bad_cfg}"]', "background_image_mobile": '[elementor-tag id="b" name="jet-options-image" settings="{}"]'}}}]
        res = audit_hero_fallback_contract(bad)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues_count"], 2)


class TemplateAndNeutralRefGuardTest(unittest.TestCase):
    def test_detects_listing_and_template_locale_mismatch_and_respects_neutral_ids(self):
        from reconciliation_post_apply_guards import audit_filter_and_listing_reference_collisions
        els = [
            {"id": "w1", "settings": {"lisitng_id": "45927"}},
            {"id": "w2", "settings": {"template_id": "27219"}},
            {"id": "w3", "settings": {"item_template_id": "46287"}},
            {"id": "w4", "settings": {"template_id": "25031"}},
        ]
        targets = {
            "45927": {"title": "Destination Terms Listing", "status": "publish", "type": "jet-engine", "lang": "en", "trid": "10"},
            "66225": {"title": "Destination Terms Listing AR", "status": "publish", "type": "jet-engine", "lang": "ar", "trid": "10"},
            "27219": {"title": "Reviews", "status": "publish", "type": "elementor_library", "lang": "en", "trid": "20"},
            "27280": {"title": "Reviews ES", "status": "publish", "type": "elementor_library", "lang": "es", "trid": "20"},
            "46287": {"title": "Neutral Card", "status": "publish", "type": "elementor_library", "lang": "en", "trid": "30"},
            "25031": {"title": "Social Icons", "status": "publish", "type": "elementor_library", "lang": "en", "trid": "40"},
        }
        res_ar = audit_filter_and_listing_reference_collisions(
            els, targets, doc_lang="ar", template_id=100, neutral_target_ids={"46287", "25031"}
        )
        codes = {i["code"] for i in res_ar["issues"]}
        self.assertEqual(codes, {"lisitng_id_locale_mismatch", "template_id_missing_translation"})
        loc_l = next(i for i in res_ar["issues"] if i["code"] == "lisitng_id_locale_mismatch")
        self.assertEqual(loc_l["local_candidate_id"], "66225")


class ItemTemplatePostTypeCollisionTest(unittest.TestCase):
    def test_flags_item_template_id_pointing_to_jet_engine_listing(self):
        from reconciliation_post_apply_guards import audit_filter_and_listing_reference_collisions, REF_KEYS
        self.assertIn("item_template_id", REF_KEYS)
        self.assertIn("filter_id", REF_KEYS)
        els = [{"id": "it1", "settings": {"item_template_id": "46287"}}]
        targets = {
            "46287": {"title": "Destination/Country Terms Listing", "status": "publish", "type": "jet-engine", "lang": "en", "trid": "1"},
        }
        res = audit_filter_and_listing_reference_collisions(els, targets, doc_lang="en", template_id=24784)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues"][0]["code"], "item_template_id_wrong_post_type")
        self.assertEqual(res["issues"][0]["actual_post_type"], "jet-engine")


class HeadingParagraphTypographyGuardTest(unittest.TestCase):
    def test_flags_heading_p_without_font_size_and_passes_when_explicit(self):
        from reconciliation_post_apply_guards import audit_heading_paragraph_missing_typography
        bad = [{"id": "ab47c1d", "widgetType": "heading", "settings": {"header_size": "p", "title": "Private Egypt tours"}}]
        res_bad = audit_heading_paragraph_missing_typography(bad, template_id=41727)
        self.assertFalse(res_bad["passed"])
        self.assertEqual(res_bad["issues"][0]["code"], "heading_paragraph_missing_typography")

        good = [{"id": "ab47c1d", "widgetType": "heading", "settings": {"header_size": "p", "typography_font_size": {"unit": "px", "size": 18}}}]
        self.assertTrue(audit_heading_paragraph_missing_typography(good, template_id=41727)["passed"])

        good_glob = [{"id": "x1", "widgetType": "heading", "settings": {"header_size": "span", "__globals__": {"typography_typography": "globals/typography?id=text"}}}]
        self.assertTrue(audit_heading_paragraph_missing_typography(good_glob, template_id=41727)["passed"])


class SessionHardeningGuardsTest(unittest.TestCase):
    def test_brand_specific_css_classes_flags_classes_and_skips_assets(self):
        from reconciliation_post_apply_guards import audit_brand_specific_css_classes
        els = [
            {
                "id": "e1",
                "settings": {
                    "html": '<nav class="wayfa-home-hub-links"></nav><img src="/company-brands/wayfa/pattern-library/wayfa-pattern-orbit-ivory.png">',
                    "custom_css": ".etg-switchers-toolbar{display:flex}",
                },
            }
        ]
        res = audit_brand_specific_css_classes(els, template_id=68807)
        self.assertFalse(res["passed"])
        toks = {i["token"] for i in res["issues"]}
        self.assertIn("wayfa-home-hub-links", toks)
        self.assertIn("etg-switchers-toolbar", toks)
        self.assertNotIn("wayfa-pattern-orbit-ivory", toks)

        clean = [{"id": "e1", "settings": {"html": '<nav class="home-hub-links"></nav>'}}]
        self.assertTrue(audit_brand_specific_css_classes(clean, template_id=68807)["passed"])

    def test_hero_video_native_cover_contract(self):
        from reconciliation_post_apply_guards import audit_hero_video_native_cover_contract
        bad = [{"id": "h1", "elType": "container", "settings": {"background_background": "video"}}]
        res = audit_hero_video_native_cover_contract(bad, template_id=35138)
        self.assertFalse(res["passed"])
        self.assertIn("overflow:hidden", res["issues"][0]["missing"])
        self.assertIn("custom_css:mad4b-hero-video-cover", res["issues"][0]["missing"])

        good = [{"id": "h1", "elType": "container", "settings": {"background_background": "video", "overflow": "hidden", "custom_css": "/* mad4b-hero-video-cover */"}} ]
        self.assertTrue(audit_hero_video_native_cover_contract(good, template_id=35138)["passed"])

    def test_translated_custom_css_parity(self):
        from reconciliation_post_apply_guards import audit_translated_custom_css_parity
        en = [{"id": "e6f1a27", "settings": {"custom_css": "/* home-hub-links-native */ .home-hub-links{display:flex}"}}]
        tr_bad = [{"id": "e6f1a27", "settings": {"custom_css": ""}}]
        res = audit_translated_custom_css_parity(en, tr_bad, template_id=68873)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues"][0]["missing_markers"], ["home-hub-links-native"])

        tr_ok = [{"id": "e6f1a27", "settings": {"custom_css": "/* home-hub-links-native */"}}]
        self.assertTrue(audit_translated_custom_css_parity(en, tr_ok, template_id=68873)["passed"])

    def test_excessive_mobile_section_gap(self):
        from reconciliation_post_apply_guards import audit_excessive_mobile_section_gap
        bad = [{"id": "22e88af", "elType": "container", "settings": {"padding_mobile": {"top": "70", "unit": "px"}}}]
        res = audit_excessive_mobile_section_gap(bad, template_id=35138)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues"][0]["top_px"], 70.0)

        good = [{"id": "22e88af", "elType": "container", "settings": {"padding_mobile": {"top": "8", "unit": "px"}}}]
        self.assertTrue(audit_excessive_mobile_section_gap(good, template_id=35138)["passed"])


import reconciliation_post_apply_guards as _cl_guards

class ClosedLoopHardeningGuardsTests(unittest.TestCase):
    def test_repeater_query_clause_parity_catches_extra_image_clause_and_id_collision(self):
        central = {
            "18": {"query_type": "repeater", "name": "Query of Tours and Activities itenary", "field": "tours-and-activities::itinerary_item", "clauses": ["title:EXISTS", "description:EXISTS"]},
            "187": {"query_type": "repeater", "name": "Extras", "field": "tours-and-activities::extra_items", "clauses": ["title:EXISTS"]},
        }
        target = {
            "18": {"query_type": "repeater", "name": "Query of Tours and Activities itenary", "field": "tours-and-activities::itinerary_item", "clauses": ["title:EXISTS", "description:EXISTS", "image:EXISTS"]},
            "187": {"query_type": "repeater", "name": "Price Package 1", "field": "tours-and-activities::tours_package_1_prices", "clauses": ["valid:>"]},
            "285": {"query_type": "repeater", "name": "Duplicate Itinerary", "field": "tours-and-activities::itinerary_item", "clauses": ["title:EXISTS"]},
        }
        res = _cl_guards.audit_repeater_query_clause_parity(central, target)
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues_count"], 1)
        self.assertEqual(res["issues"][0]["extra_clauses"], ["image:EXISTS"])
        self.assertEqual(res["id_shifted_count"], 2)

    def test_astra_and_wcml_runtime_contract(self):
        bad = _cl_guards.audit_astra_and_wcml_runtime_contract(
            {"ast-site-content-layout": "normal-width-container"},
            {"enable_multi_currency": 0, "currency_options": {"USD": {}}},
            rates_file_exists=False,
        )
        self.assertFalse(bad["passed"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("astra_settings_incomplete", codes)
        self.assertIn("wcml_multi_currency_disabled", codes)
        self.assertIn("currency_public_rates_missing", codes)

        ok_astra = {f"k{i}": 1 for i in range(60)}
        ok_astra.update({
            "ast-site-content-layout": "full-width-container",
            "site-content-style": "unboxed",
            "site-sidebar-layout": "no-sidebar",
        })
        ok = _cl_guards.audit_astra_and_wcml_runtime_contract(
            ok_astra,
            {"enable_multi_currency": 2, "currency_options": {c: {} for c in ("USD", "EUR", "EGP", "GBP")}},
            rates_file_exists=True,
        )
        self.assertTrue(ok["passed"])

    def test_look_and_feel_and_brand_hygiene(self):
        lf = {f"k{i}": "ok" for i in range(160)}
        lf["newsletter_signup_image"] = "https://dreamdeserttours.com/img.jpg"
        lf["mad4b_home_seo_description"] = "Explore Egypt with Wo Vacation."
        bad = _cl_guards.audit_look_and_feel_and_brand_hygiene(lf, expected_brand="Dream Desert Tours")
        self.assertFalse(bad["passed"])
        self.assertEqual(bad["issues"][0]["code"], "look_and_feel_foreign_brand")

        # Central brand IS Wo Vacation -> allowed
        ok_central = _cl_guards.audit_look_and_feel_and_brand_hygiene(lf, expected_brand="Wo Vacation")
        self.assertTrue(ok_central["passed"])

    def test_tour_canonical_meta_and_currency_contract(self):
        res = _cl_guards.audit_tour_canonical_meta_and_currency_contract([
            {"post_id": 10, "slug": "t1", "tour_base_currency": "ERU", "tour_highlights_content": "<ul><li>x</li></ul>"},
            {"post_id": 11, "slug": "t2", "tour_base_currency": "USD", "tour_highlights_content": "", "highlight": "legacy text"},
            {"post_id": 12, "slug": "t3", "tour_base_currency": "EUR", "tour_highlights_content": "<ul><li>ok</li></ul>"},
        ])
        self.assertFalse(res["passed"])
        self.assertEqual([i["code"] for i in res["issues"]], ["invalid_tour_base_currency", "unmigrated_legacy_highlights"])

    def test_presentation_bootstrap_dependencies(self):
        bad = _cl_guards.audit_presentation_bootstrap_dependencies([], has_financial_choices_fn=False)
        self.assertFalse(bad["passed"])
        ok = _cl_guards.audit_presentation_bootstrap_dependencies(["000-mad4b-presentation-financial-choices.php"], has_financial_choices_fn=True)
        self.assertTrue(ok["passed"])

    def test_wpml_template_revision_collisions(self):
        res = _cl_guards.audit_wpml_template_revision_collisions(
            [{"central_id": 56054, "lang": "it", "target_trid": 513058, "post_type": "elementor_library"}],
            target_posts_by_id={"56054": {"post_type": "revision"}},
            target_translations_by_trid={},
        )
        self.assertFalse(res["passed"])
        self.assertEqual(res["issues"][0]["code"], "template_id_occupied_by_other_post_type")

        ok = _cl_guards.audit_wpml_template_revision_collisions(
            [{"central_id": 56054, "lang": "it", "target_trid": 513058, "post_type": "elementor_library"}],
            target_posts_by_id={"56054": {"post_type": "revision"}},
            target_translations_by_trid={"513058": {"en": 48317, "it": 81383}},
        )
        self.assertTrue(ok["passed"])

class TestDeepAuditFourNewGuards(unittest.TestCase):
    def test_audit_all_foreign_domains_catches_etg_staging(self):
        from reconciliation_post_apply_guards import audit_all_foreign_domains_in_elementor_data
        docs = [
            {"id": 45864, "post_type": "elementor_library", "slug": "related", "elementor_data": "https://staging.egypttourgates.com/wp-content/uploads/2026/02/pla.jpg"},
            {"id": 100, "post_type": "elementor_library", "slug": "own", "elementor_data": "https://tourism.almallahgroup-mg.com/img.jpg"},
        ]
        res = audit_all_foreign_domains_in_elementor_data("tourism.almallahgroup-mg.com", docs)
        self.assertFalse(res["ok"])
        self.assertEqual(res["hits_count"], 1)
        self.assertEqual(res["hits"][0]["domain"], "egypttourgates.com")

    def test_audit_template_revision_refs_flags_inherit_revision(self):
        from reconciliation_post_apply_guards import audit_template_revision_refs
        posts_by_id = {
            56052: {"post_status": "inherit", "post_type": "revision"},
            81306: {"post_status": "publish", "post_type": "elementor_library"},
        }
        docs = [
            {"id": 40121, "slug": "sezione", "elementor_data": '[{"elType":"widget","widgetType":"template","settings":{"template_id":"56052"}}]'},
            {"id": 40122, "slug": "ok", "elementor_data": '[{"elType":"widget","widgetType":"template","settings":{"template_id":"81306"}}]'},
        ]
        res = audit_template_revision_refs(posts_by_id, docs)
        self.assertFalse(res["ok"])
        self.assertEqual(res["broken_count"], 1)
        self.assertEqual(res["broken_refs"][0]["target_id"], 56052)

    def test_audit_template_brand_leaks_flags_wo_vacation_on_tenant(self):
        from reconciliation_post_apply_guards import audit_template_brand_leaks
        tpls = [{"id": 69176, "slug": "native-404-en", "elementor_data": '{"text":"Wo Vacation homepage"}'}]
        res_tenant = audit_template_brand_leaks("tourism.almallahgroup-mg.com", tpls)
        self.assertFalse(res_tenant["ok"])
        self.assertEqual(res_tenant["leaks"][0]["term"], "wo vacation")
        res_central = audit_template_brand_leaks("tours.dev.mad4b.com", tpls)
        self.assertTrue(res_central["ok"])


    def test_audit_elementor_css_completeness_detects_truncation(self):
        from reconciliation_post_apply_guards import audit_elementor_css_completeness
        bad = [{"id": 45929, "css_bytes": 936, "expected_child_ids": ["03d486d", "85bc6bc"], "css_text": ".elementor-element-03d486d{}"}]
        res_bad = audit_elementor_css_completeness(bad)
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["issues"][0]["missing_ids"], ["85bc6bc"])

        good = [{"id": 45929, "css_bytes": 14453, "expected_child_ids": ["03d486d", "85bc6bc"], "css_text": ".elementor-element-03d486d{}.elementor-element-85bc6bc{}"}]
        res_good = audit_elementor_css_completeness(good)
        self.assertTrue(res_good["ok"])

    def test_audit_elementor_css_completeness_detects_missing_file(self):
        from reconciliation_post_apply_guards import audit_elementor_css_completeness
        res = audit_elementor_css_completeness([{"id": 34645, "css_bytes": 0, "expected_child_ids": ["e8501fc"], "css_text": ""}])
        self.assertFalse(res["ok"])
        self.assertEqual(res["issues"][0]["reason"], "missing_css_file")

    def test_audit_theme_builder_conditions_parity(self):
        from reconciliation_post_apply_guards import audit_theme_builder_conditions_parity
        central = {100: ["include/general"]}
        target = {100: ["include/general"], 15518: ["include/singular/cities"]}
        res = audit_theme_builder_conditions_parity(central, target)
        self.assertFalse(res["ok"])
        self.assertEqual(res["extra_on_target"][0]["template_id"], 15518)


    def test_audit_jet_query_args_parity_flags_child_of_and_empty_meta_key(self):
        from reconciliation_post_apply_guards import audit_jet_query_args_parity
        central = {
            "254": {"query_type": "terms", "taxonomy": ["tour-types"], "hide_empty": True, "hierarchical": False, "child_of": ""},
            "288": {"query_type": "terms", "taxonomy": ["destinations"], "hide_empty": False, "meta_query": [{"key": "destination_public_status"}]},
        }
        target_bad = {
            "254": {"query_type": "terms", "taxonomy": ["tour-types"], "hide_empty": True, "hierarchical": False, "child_of": "193"},
            "288": {"query_type": "terms", "taxonomy": ["destinations"], "hide_empty": False, "meta_query": [{"key": ""}]},
        }
        res_bad = audit_jet_query_args_parity(central, target_bad)
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["mismatches"][0]["field"], "child_of")
        self.assertEqual(res_bad["empty_meta_keys"][0]["query_id"], "288")
        self.assertEqual(res_bad["hide_empty_warnings"][0]["query_id"], "288")

        res_ok = audit_jet_query_args_parity(central, central)
        self.assertTrue(res_ok["ok"])

    def test_audit_kit_global_color_refs_detects_missing_nav_colors(self):
        from reconciliation_post_apply_guards import audit_kit_global_color_refs
        elements = [{"id": "23d5a06", "settings": {"__globals__": {"color": "globals/colors?id=bmenmut", "background_color": "globals/colors?id=btop001"}}}]
        res_bad = audit_kit_global_color_refs(
            elements,
            ["btop001", "bmentxt"],
            central_kit_color_ids=["btop001", "bmentxt", "bmenu01", "bmenmut"],
            template_id=26212,
        )
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["missing_refs"][0]["color_id"], "bmenmut")
        self.assertEqual(res_bad["missing_from_central"], ["bmenmut", "bmenu01"])

        res_ok = audit_kit_global_color_refs(
            elements,
            ["btop001", "bmentxt", "bmenu01", "bmenmut"],
            central_kit_color_ids=["btop001", "bmentxt", "bmenu01", "bmenmut"],
            template_id=26212,
        )
        self.assertTrue(res_ok["ok"])

    def test_audit_elementor_css_entities_flags_escaped_gt_and_missing(self):
        from reconciliation_post_apply_guards import audit_elementor_css_entities
        res = audit_elementor_css_entities([
            {"id": 26212, "css_bytes": 109000, "css_text": ".a &gt; .b { color: red; }"},
            {"id": 80765, "css_bytes": 0, "css_text": ""},
        ])
        self.assertFalse(res["ok"])
        self.assertEqual(res["issues"][0]["reason"], "html_escaped_css_entity")
        self.assertEqual(res["issues"][0]["entities"]["&gt;"], 1)
        self.assertEqual(res["issues"][1]["reason"], "missing_css_file")

    def test_audit_static_asset_permissions_flags_0700_dir_and_0600_file(self):
        from reconciliation_post_apply_guards import audit_static_asset_permissions
        res_bad = audit_static_asset_permissions([
            {"path": "/wp-content/plugins/mad4b-site-control-plane/assets", "kind": "dir", "mode": 0o700},
            {"path": "/wp-content/plugins/mad4b-site-control-plane/assets/tour-journey-split-v3.css", "kind": "file", "mode": 0o600},
        ])
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["issues_count"], 2)

        res_ok = audit_static_asset_permissions([
            {"path": "/wp-content/plugins/mad4b-site-control-plane/assets", "kind": "dir", "mode": 0o755},
            {"path": "/wp-content/plugins/mad4b-site-control-plane/assets/tour-journey-split-v3.css", "kind": "file", "mode": 0o644},
        ])
        self.assertTrue(res_ok["ok"])


    def test_equivalence_aware_parity_skips_bound_and_catches_real_gaps(self):
        from reconciliation_post_apply_guards import audit_equivalence_aware_parity
        central = {
            "254": {"semantic_key": "home_tour_types", "content_hash": "aaa"},
            "60050": {"semantic_key": "active_kit", "content_hash": "bbb"},
            "48366": {"semantic_key": "tour_related_dests", "content_hash": "ccc"},
            "99999": {"semantic_key": "new_template", "content_hash": "ddd"},
        }
        target = {
            "158": {"semantic_key": "home_tour_types", "content_hash": "aaa"},
            "6": {"semantic_key": "active_kit", "content_hash": "bbb_drifted"},
        }
        bindings = {
            "query": {"254": {"local_id": "158"}},
            "kit": {"60050": {"local_id": "6"}},
            "template": {"48366": {"local_id": "77777"}},
        }
        res_q = audit_equivalence_aware_parity("query", {"254": central["254"]}, target, bindings)
        self.assertTrue(res_q["ok"])
        self.assertEqual(res_q["already_reconciled"][0]["local_id"], "158")
        self.assertEqual(res_q["already_reconciled"][0]["status"], "equivalent_bound")

        res_k = audit_equivalence_aware_parity("kit", {"60050": central["60050"]}, target, bindings)
        self.assertFalse(res_k["ok"])
        self.assertEqual(res_k["drifted"][0]["local_id"], "6")
        self.assertIn("content_hash", res_k["drifted"][0]["diffs"])

        res_t = audit_equivalence_aware_parity(
            "template",
            {"48366": central["48366"], "99999": central["99999"]},
            target,
            bindings,
        )
        self.assertFalse(res_t["ok"])
        self.assertEqual(res_t["dangling_bindings"][0]["local_id"], "77777")
        self.assertEqual(res_t["missing_on_target"], ["99999"])


    def test_listing_query_compatibility_catches_terms_in_posts_card(self):
        from reconciliation_post_apply_guards import audit_listing_query_compatibility
        queries = {
            "158": {"query_type": "terms", "taxonomy": ["tour-types"]},
            "199": {"query_type": "posts", "post_type": ["tours-and-activities"]},
        }
        listings = {
            "25102": {"source": "posts", "post_type": "tours-and-activities", "title": "Tours List"},
        }
        bad_els = [{
            "id": "f7aad8",
            "widgetType": "jet-listing-grid",
            "settings": {
                "lisitng_id": "25102",
                "custom_query": "yes",
                "custom_query_id": "158",
                "posts_query": [{"type": "tax_query", "tax_query_taxonomy": "tour-types"}],
            },
        }]
        res_bad = audit_listing_query_compatibility(bad_els, queries, listings)
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["issues"][0]["code"], "query_listing_source_mismatch")

        ok_els = [{
            "id": "f7aad8",
            "widgetType": "jet-listing-grid",
            "settings": {"lisitng_id": "25102", "custom_query": "yes", "custom_query_id": "199"},
        }]
        self.assertTrue(audit_listing_query_compatibility(ok_els, queries, listings)["ok"])

    def test_listing_card_role_parity_catches_country_zone_swap(self):
        from reconciliation_post_apply_guards import audit_listing_card_role_parity
        central_l = {
            "45928": {"title": "Destination/Country Terms Listing", "source": "terms", "taxonomy": "destinations"},
        }
        target_l = {
            "45928": {"title": "Destination/Country Terms Listing", "source": "terms", "taxonomy": "destinations"},
            "45929": {"title": "Destination/Zone Terms Listing", "source": "terms", "taxonomy": "destinations"},
        }
        res_bad = audit_listing_card_role_parity(
            {"24271:ce5bec9": "45928"},
            {"24271:ce5bec9": "45929"},
            central_l,
            target_l,
        )
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["mismatches"][0]["code"], "listing_card_role_mismatch")

        res_ok = audit_listing_card_role_parity(
            {"24271:ce5bec9": "45928"},
            {"24271:ce5bec9": "45928"},
            central_l,
            target_l,
        )
        self.assertTrue(res_ok["ok"])

    def test_nginx_fastcgi_cache_persistence_guard(self):
        from reconciliation_post_apply_guards import audit_nginx_fastcgi_cache_persistence
        good_conf = "fastcgi_cache_path /var/cache/nginx/almallah levels=1:2; wp-admin wordpress_logged_in woocommerce_items_in_cart"
        res_ok = audit_nginx_fastcgi_cache_persistence({"site": "almallah", "nginx_conf": good_conf, "conf_mounted_ro": True})
        self.assertTrue(res_ok["ok"])

        res_bad = audit_nginx_fastcgi_cache_persistence({"site": "almallah", "nginx_conf": "server {}", "conf_mounted_ro": False})
        self.assertFalse(res_bad["ok"])
        self.assertIn("missing_fastcgi_cache_path", res_bad["issues"])
        self.assertIn("nginx_conf_not_mounted_persistently", res_bad["issues"])


    def test_elementor_shortcode_consumers_catches_missing_handlers(self):
        from reconciliation_post_apply_guards import audit_elementor_shortcode_consumers
        els = [
            {"id": "1", "widgetType": "shortcode", "settings": {"shortcode": "[global_offer_template slot=badge]"}},
            {"id": "2", "widgetType": "shortcode", "settings": {"shortcode": "[elementor-tag id=\"abc\" name=\"post-title\"]"}},
            {"id": "3", "widgetType": "shortcode", "settings": {"shortcode": "[known_sc]"}},
        ]
        res_bad = audit_elementor_shortcode_consumers(els, {"known_sc"})
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["missing_shortcodes"], {"global_offer_template": 1})

        res_ok = audit_elementor_shortcode_consumers(els, {"known_sc", "global_offer_template"})
        self.assertTrue(res_ok["ok"])


class TestRuntimeAndUiGuards(unittest.TestCase):
    def test_mu_plugin_runtime_dependencies_flags_missing(self):
        res_bad = guards.audit_mu_plugin_runtime_dependencies([])
        self.assertFalse(res_bad["ok"])
        self.assertIn("shared_presentation_public_tour_query_args_v1", res_bad["missing_functions"])
        res_ok = guards.audit_mu_plugin_runtime_dependencies(["shared_presentation_public_tour_query_args_v1"])
        self.assertTrue(res_ok["ok"])

    def test_live_home_empty_grids_detects_not_found(self):
        bad_html = '<div data-id="f7aad8"><div class="jet-listing-not-found">No data was found</div></div>'
        res_bad = guards.audit_live_home_empty_grids(bad_html, section_ids=("f7aad8",))
        self.assertFalse(res_bad["ok"])
        self.assertEqual(len(res_bad["section_hits"]), 1)
        ok_html = '<div data-id="f7aad8"><div class="jet-listing-grid__slider">Tour</div></div>'
        res_ok = guards.audit_live_home_empty_grids(ok_html, section_ids=("f7aad8",))
        self.assertTrue(res_ok["ok"])

    def test_jet_query_meta_query_ui_schema_flags_relation_and_missing_id(self):
        bad_queries = [{
            "id": 429,
            "query_id": "mad4b-home-zones-static",
            "args": {
                "terms": {
                    "meta_query": {
                        "relation": "AND",
                        "0": {"key": "destination_type", "value": "zone_area", "compare": "="},
                        "1": {"key": "is_featured", "value": ["true", "1"], "compare": "="},
                    }
                }
            },
        }]
        res_bad = guards.audit_jet_query_meta_query_ui_schema(bad_queries)
        self.assertFalse(res_bad["ok"])
        self.assertIn("relation_inside_meta_query", res_bad["issues"][0]["issues"])
        self.assertIn("missing_clause_id", res_bad["issues"][0]["issues"])
        self.assertIn("array_clause_value", res_bad["issues"][0]["issues"])

        ok_queries = [{
            "id": 8,
            "query_id": "tour_related_gov",
            "args": {
                "__dynamic_terms": {"meta_query": []},
                "terms": {
                    "meta_query_relation": "and",
                    "meta_query": [{"_id": 148205, "collapsed": False, "key": "destination_type", "value": "state_governorate", "compare": "=", "type": "CHAR"}],
                }
            },
        }]
        res_ok = guards.audit_jet_query_meta_query_ui_schema(ok_queries)
        self.assertTrue(res_ok["ok"])


class TestUnifiedTravelDateGuard(unittest.TestCase):
    def test_flags_disabled_option_and_missing_flatpickr(self):
        res_bad = guards.audit_unified_travel_date_contract(
            option_enabled="off",
            home_html="<div class='jet-ajax-search'></div>",
        )
        self.assertFalse(res_bad["ok"])
        self.assertIn("mad4b_unified_date_enabled_v1_not_on", res_bad["issues"])
        self.assertIn("flatpickr_missing_in_live_html", res_bad["issues"])

        res_ok = guards.audit_unified_travel_date_contract(
            option_enabled="on",
            home_html="<script src='/wp-content/plugins/elementor/assets/lib/flatpickr/flatpickr.min.js'></script>",
        )
        self.assertTrue(res_ok["ok"])


class TestTemplatePageSettingsCustomCssGuard(unittest.TestCase):
    def test_flags_zero_custom_css_on_header_26212(self):
        res_bad = guards.audit_template_page_settings_custom_css_parity(
            5715, {"26212": 0, "43484": 0}
        )
        self.assertFalse(res_bad["ok"])
        self.assertEqual(res_bad["missing_count"], 2)

        res_ok = guards.audit_template_page_settings_custom_css_parity(
            5715, {"26212": 5715, "43484": 5715}
        )
        self.assertTrue(res_ok["ok"])


class TestJetQueryTermsUiSchemaHardened(unittest.TestCase):
    def test_flags_uppercase_relation_array_in_and_missing_type(self):
        bad = [{
            "id": 417,
            "slug": "mad4b-home-active-countries",
            "args": {
                "query_type": "terms",
                "terms": {
                    "meta_query_relation": "AND",
                    "meta_query": [
                        {"_id": 1, "key": "is_featured", "compare": "IN", "value": ["true", "1"]},
                        {"_id": 2, "key": "destination_type", "compare": "=", "value": "country"},
                    ],
                },
            },
        }]
        res = guards.audit_jet_query_meta_query_ui_schema(bad)
        self.assertFalse(res["ok"])
        found = set(res["issues"][0]["issues"])
        self.assertIn("uppercase_meta_query_relation", found)
        self.assertIn("missing_dynamic_terms", found)
        self.assertIn("array_clause_value", found)
        self.assertIn("missing_clause_type", found)

    def test_passes_normalized_terms_query(self):
        ok = [{
            "id": 417,
            "slug": "mad4b-home-active-countries",
            "args": {
                "query_type": "terms",
                "__dynamic_terms": {"meta_query": []},
                "terms": {
                    "meta_query_relation": "and",
                    "meta_query": [
                        {"_id": 1, "key": "is_featured", "compare": "IN", "value": "true,1", "type": "CHAR"},
                        {"_id": 2, "key": "destination_type", "compare": "=", "value": "country", "type": "CHAR"},
                    ],
                },
            },
        }]
        res = guards.audit_jet_query_meta_query_ui_schema(ok)
        self.assertTrue(res["ok"])


class TestTaxonomyWpmlLinkageGuard(unittest.TestCase):
    def test_flags_unlinked_season_terms_and_disabled_sync(self):
        bad_terms = [
            {"slug": "summer", "language_code": None, "trid": None},
            {"slug": "summer-de", "language_code": None, "trid": None},
        ]
        res = guards.audit_taxonomy_wpml_linkage(bad_terms, taxonomy="season", wpml_sync_enabled=False)
        self.assertFalse(res["ok"])
        reasons = {i["reason"] for i in res["issues"]}
        self.assertIn("wpml_tax_sync_disabled", reasons)
        self.assertIn("unlinked_term_language", reasons)
        self.assertIn("missing_trid_linkage", reasons)

    def test_passes_linked_season_terms(self):
        ok_terms = [
            {"slug": "summer", "language_code": "en", "trid": 100},
            {"slug": "summer-de", "language_code": "de", "trid": 100},
            {"slug": "winter", "language_code": "en", "trid": 101},
            {"slug": "winter-es", "language_code": "es", "trid": 101},
        ]
        res = guards.audit_taxonomy_wpml_linkage(ok_terms, taxonomy="season", wpml_sync_enabled=True)
        self.assertTrue(res["ok"])


class TestTourStoryGalleryContractGuard(unittest.TestCase):
    def test_flags_all_gallery_regressions(self):
        res = guards.audit_tour_story_gallery_contract(
            has_story_php=True,
            has_story_css=True,
            css_mode_octal="0600",
            php_has_numeric_id_host_fix=False,
            css_has_button_specificity=False,
            uael_tour_gallery_mode="active",
            sample_held_for_review=105,
        )
        self.assertFalse(res["ok"])
        found = set(res["issues"])
        self.assertIn("story_gallery_css_not_world_readable", found)
        self.assertIn("missing_numeric_id_host_resolution", found)
        self.assertIn("low_specificity_tab_button_css", found)
        self.assertIn("uael_addon_suppresses_story_gallery", found)
        self.assertIn("local_tour_gallery_ids_held_for_review", found)

    def test_flags_missing_assets(self):
        res = guards.audit_tour_story_gallery_contract(
            has_story_php=False,
            has_story_css=False,
            css_mode_octal="",
            php_has_numeric_id_host_fix=False,
            css_has_button_specificity=False,
            uael_tour_gallery_mode="off",
            sample_held_for_review=0,
        )
        self.assertFalse(res["ok"])
        self.assertIn("missing_story_gallery_php", res["issues"])
        self.assertIn("missing_story_gallery_css", res["issues"])

    def test_passes_hardened_story_gallery_contract(self):
        res = guards.audit_tour_story_gallery_contract(
            has_story_php=True,
            has_story_css=True,
            css_mode_octal="0644",
            php_has_numeric_id_host_fix=True,
            css_has_button_specificity=True,
            uael_tour_gallery_mode="off",
            sample_held_for_review=0,
        )
        self.assertTrue(res["ok"])
        self.assertEqual(res["issues"], [])

    def test_flags_missing_story_dependencies_and_raw_nonzero_story_zero(self):
        res = guards.audit_tour_story_gallery_contract(
            has_story_php=True,
            has_story_css=True,
            css_mode_octal="0644",
            php_has_numeric_id_host_fix=True,
            css_has_button_specificity=True,
            uael_tour_gallery_mode="off",
            sample_held_for_review=0,
            has_photo_quality_php=False,
            has_watermark_guard_php=False,
            has_lineage_class=False,
            has_resolution_engine_class=False,
            sample_raw_gallery_count=5,
            sample_story_image_count=0,
        )
        self.assertFalse(res["ok"])
        found = set(res["issues"])
        self.assertIn("missing_photo_quality_php", found)
        self.assertIn("missing_watermark_guard_php", found)
        self.assertIn("missing_visual_lineage_class", found)
        self.assertIn("missing_gallery_resolution_engine_class", found)
        self.assertIn("gallery_raw_nonzero_but_story_zero", found)


class TestFleetCacheCoherenceContract(unittest.TestCase):
    def test_fleet_cache_coherence_contract(self):
        from reconciliation_post_apply_guards import audit_fleet_cache_coherence_contract

        bad_nginx = audit_fleet_cache_coherence_contract({
            "site": "almallah",
            "server_software": "nginx/1.28.3",
            "active_plugins": ["litespeed-cache/litespeed-cache.php"],
            "ttl_pub": 6004800,
            "response_headers": [("Vary", "User-Agent"), ("Vary", "User-Agent")],
            "unreadable_plugin_php_count": 7,
        })
        self.assertFalse(bad_nginx["ok"])
        codes_n = {f["code"] for f in bad_nginx["findings"]}
        self.assertIn("cache_litespeed_active_on_nginx", codes_n)
        self.assertIn("cache_ttl_out_of_bounds", codes_n)
        self.assertIn("cache_duplicate_vary_header", codes_n)
        self.assertIn("cache_unreadable_plugin_php", codes_n)

        bad_ls = audit_fleet_cache_coherence_contract({
            "site": "dreamdesert",
            "server_software": "LiteSpeed",
            "active_plugins": [],
            "litespeed_file_present": True,
            "wp_cache_enabled": True,
            "object_cache_enabled": True,
            "object_cache_dropin_present": False,
        })
        self.assertFalse(bad_ls["ok"])
        codes_l = {f["code"] for f in bad_ls["findings"]}
        self.assertIn("cache_litespeed_inactive_on_litespeed", codes_l)
        self.assertIn("cache_object_dropin_missing", codes_l)

        good_ls_guarded = audit_fleet_cache_coherence_contract({
            "site": "are",
            "server_software": "LiteSpeed",
            "active_plugins": ["litespeed-cache/litespeed-cache.php"],
            "litespeed_file_present": True,
            "ttl_pub": 86400,
            "ttl_frontpage": 86400,
            "wp_cache_enabled": True,
            "object_cache_enabled": True,
            "object_cache_dropin_present": True,
            "edge_isolation_verified": False,
            "response_headers": [("Vary", "Accept-Encoding, Cookie")],
            "unreadable_plugin_php_count": 0,
        })
        self.assertTrue(good_ls_guarded["ok"])
        self.assertEqual([f["code"] for f in good_ls_guarded["findings"]], ["cache_edge_isolation_unverified"])


class TestCssUnificationContract(unittest.TestCase):
    def test_clean_state_passes(self):
        res = guards.audit_css_unification_contract({
            "site": "wayfatours",
            "duplicate_stylesheet_hrefs": [],
            "stale_hfe_override_handles": [],
            "duplicate_inline_dynamic_style_count": 0,
            "elementor_active": True,
            "elementor_kit_css_bytes": 68608,
            "css_unification_policy_configured": True,
        })
        self.assertTrue(res["ok"])
        self.assertEqual(res["finding_count"], 0)

    def test_detects_all_css_violations(self):
        res = guards.audit_css_unification_contract({
            "site": "wayfatours",
            "duplicate_stylesheet_hrefs": ["https://example.com/a.css"],
            "stale_hfe_override_handles": ["hfe-icons-list", "hfe-mega-menu"],
            "duplicate_inline_dynamic_style_count": 12,
            "elementor_active": True,
            "elementor_kit_css_bytes": 0,
            "css_unification_policy_configured": False,
        })
        self.assertFalse(res["ok"])
        codes = {f["code"] for f in res["findings"]}
        self.assertEqual(codes, {
            "css_duplicate_stylesheet_href",
            "css_stale_hfe_elementor_override",
            "css_duplicate_inline_dynamic_style",
            "css_elementor_kit_missing_or_empty",
            "css_unification_policy_unconfigured",
        })


class TestMuPluginAssetIntegrityGuard(unittest.TestCase):
    def test_clean_assets_pass(self):
        res = guards.audit_mu_plugin_enqueued_asset_integrity({
            "site": "wayfatours",
            "missing_assets": [],
            "unreadable_assets": [],
        })
        self.assertTrue(res["ok"])
        self.assertEqual(res["finding_count"], 0)

    def test_detects_missing_and_unreadable_assets(self):
        res = guards.audit_mu_plugin_enqueued_asset_integrity({
            "site": "wayfatours",
            "missing_assets": ["header-context-mobile-layer.20261106.css"],
            "unreadable_assets": ["header-context-controls.css"],
        })
        self.assertFalse(res["ok"])
        codes = {f["code"] for f in res["findings"]}
        self.assertEqual(codes, {
            "mu_plugin_missing_css_asset_404",
            "mu_plugin_asset_unreadable_mode",
        })


class TestElementorCssCompletenessAndTermmetaGuard(unittest.TestCase):
    def test_detects_truncated_elementor_css_like_45928(self):
        res = guards.audit_elementor_css_element_completeness({
            "post_id": 45928,
            "element_ids": ["40cda4a", "72ce2a0", "b73df90", "09b421f"],
            "css_text": ".elementor-45928 .elementor-element-40cda4a{display:flex;}",
        })
        self.assertFalse(res["ok"])
        self.assertEqual(res["missing_count"], 3)
        codes = [i["code"] for i in res["issues"]]
        self.assertIn("ELEMENTOR_CSS_TRUNCATED_MISSING_ELEMENTS", codes)

    def test_passes_complete_elementor_css(self):
        res = guards.audit_elementor_css_element_completeness({
            "post_id": 45928,
            "element_ids": ["40cda4a", "72ce2a0", "b73df90"],
            "css_text": ".elementor-element-40cda4a{} .elementor-element-72ce2a0{} .elementor-element-b73df90{}",
        })
        self.assertTrue(res["ok"])
        self.assertEqual(res["missing_count"], 0)

    def test_detects_css_syntax_typo(self):
        res = guards.audit_elementor_css_element_completeness({
            "post_id": 45928,
            "element_ids": ["40cda4a", "72ce2a0", "b73df90"],
            "css_text": ".elementor-element-40cda4a{color:#fff !importamt;} .elementor-element-72ce2a0{} .elementor-element-b73df90{}",
        })
        self.assertFalse(res["ok"])
        self.assertIn("ELEMENTOR_CSS_SYNTAX_TYPO", [i["code"] for i in res["issues"]])

    def test_detects_foreign_staging_termmeta_url(self):
        res = guards.audit_termmeta_foreign_media_urls({
            "expected_host": "wayfatours.com",
            "rows": [
                {
                    "term_id": 665,
                    "meta_key": "featured_image",
                    "meta_value": "https://staging.egypttourgates.com/wp-content/uploads/2026/02/Giza_Egypt_KIDS_0123-scaled.avif",
                    "local_thumb_url": "https://wayfatours.com/wp-content/uploads/2025/09/Egypt-scaled-1.webp",
                },
                {
                    "term_id": 100,
                    "meta_key": "featured_image",
                    "meta_value": "https://wayfatours.com/wp-content/uploads/2025/09/cairo.webp",
                },
            ],
        })
        self.assertFalse(res["ok"])
        self.assertEqual(res["foreign_count"], 1)
        self.assertEqual(res["issues"][0]["code"], "TERMMETA_FOREIGN_MEDIA_URL")


    def test_session_gap_footer_dropbar_clipping_guard(self):
        self.assertFalse(guards.audit_footer_dropbar_clipping_guard("footer { overflow: visible; }")["ok"])
        self.assertTrue(guards.audit_footer_dropbar_clipping_guard(
            "footer:has(.open) { content-visibility: visible !important; contain: none !important; }",
            "<style>footer{content-visibility: visible !important;}</style>",
        )["ok"])

    def test_session_gap_tour_gallery_popup_hydration(self):
        bad = guards.audit_tour_gallery_popup_hydration_contract("/* old */", {"mad4b_uael_tour_gallery_mode": "off"})
        self.assertFalse(bad["ok"])
        self.assertIn("mad4b_uael_tour_gallery_mode", bad["inactive_options"])
        good = guards.audit_tour_gallery_popup_hydration_contract(
            "min-height: min(320px, 50dvh) !important; /* mad4b-tour-gallery-popup-hydrate elementor/popup/show */",
            {"mad4b_uael_tour_gallery_mode": "active", "mad4b_uael_server_defer_mode": "active"},
        )
        self.assertTrue(good["ok"])

    def test_session_gap_header_deps_and_runtime_and_redecl(self):
        self.assertFalse(guards.audit_header_market_preferences_deps("['mad4b-browser-journey-v1']")["ok"])
        self.assertTrue(guards.audit_header_market_preferences_deps(
            "if (wp_script_is('mad4b-browser-journey-v1', 'registered')) {}"
        )["ok"])
        self.assertFalse(guards.audit_presentation_runtime_gate("<?php return true;", "presentation")["ok"])
        self.assertTrue(guards.audit_presentation_runtime_gate(
            "<?php if (defined('MAD4B_PRESENTATION_RUNTIME_ENABLED')) {}", "presentation"
        )["ok"])
        self.assertFalse(guards.audit_redeclaration_guard(
            "function shared_presentation_public_tour_query_args_v1() {}"
        )["ok"])
        self.assertTrue(guards.audit_redeclaration_guard(
            "if (!function_exists('shared_presentation_public_tour_query_args_v1')) { function shared_presentation_public_tour_query_args_v1() {} }"
        )["ok"])

    def test_session_gap_wpml_cross_locale_linkage_hygiene(self):
        bad = guards.audit_wpml_cross_locale_linkage_hygiene({
            "unlinked_non_default_rows": [{"element_id": 40637, "lang": "ar"}],
            "foreign_term_links": [{"object_id": 81341, "old_ttid": 499, "new_ttid": 659}],
            "taxonomy_counts": [{"term_taxonomy_id": 128, "stored_cnt": 0, "pub_cnt": 4}],
        })
        self.assertFalse(bad["ok"])
        self.assertEqual(bad["unlinked_count"], 1)
        self.assertEqual(bad["foreign_term_link_count"], 1)
        self.assertEqual(bad["stale_zero_count"], 1)
        good = guards.audit_wpml_cross_locale_linkage_hygiene({
            "unlinked_non_default_rows": [],
            "foreign_term_links": [],
            "taxonomy_counts": [{"term_taxonomy_id": 128, "stored_cnt": 4, "pub_cnt": 4}],
        })
        self.assertTrue(good["ok"])

    def test_wpml_trid_language_collisions(self):
        bad = guards.audit_wpml_trid_language_collisions([
            {"element_type": "tax_tour-types", "element_id": 2891, "trid": 638918, "language_code": "en", "source_language_code": None, "parent_element_id": 0},
            {"element_type": "tax_tour-types", "element_id": 2896, "trid": 638918, "language_code": "de", "source_language_code": "en", "parent_element_id": 2891},
            {"element_type": "tax_tour-types", "element_id": 2901, "trid": 638918, "language_code": "de", "source_language_code": "en", "parent_element_id": 2891},
            {"element_type": "tax_tour-types", "element_id": 2999, "trid": 0, "language_code": "", "source_language_code": None},
        ])
        self.assertFalse(bad["ok"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("WPML_TRID_ROOT_CHILD_COLLISION", codes)
        self.assertIn("WPML_DUPLICATE_LANG_IN_TRID", codes)
        self.assertIn("WPML_MISSING_ICL_BINDING", codes)

        good = guards.audit_wpml_trid_language_collisions([
            {"element_type": "tax_tour-types", "element_id": 2895, "trid": 825689, "language_code": "en", "source_language_code": None, "parent_element_id": 2891},
            {"element_type": "tax_tour-types", "element_id": 2911, "trid": 638922, "language_code": "en", "source_language_code": None, "parent_element_id": 2891},
            {"element_type": "tax_tour-types", "element_id": 2939, "trid": 638922, "language_code": "de", "source_language_code": "en", "parent_element_id": 2891},
        ])
        self.assertTrue(good["ok"])

    def test_agentic_browsing_contract(self):
        bad = guards.audit_agentic_browsing_contract(
            ard_payload={"entries": [{"id": "bad-id"}]},
            llms_status=404,
            html='<select data-placeholder="Country"></select><img src="a.svg"><a href="https://tours.dev.mad4b.com/.well-known/ard.json">x</a>',
            expected_host="www.allroyalegypt.com",
        )
        self.assertFalse(bad["ok"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("ARD_MISSING_SPEC_VERSION", codes)
        self.assertIn("ARD_INVALID_ENTRY_URN", codes)
        self.assertIn("ARD_MISSING_REP_QUERIES", codes)
        self.assertIn("LLMS_TXT_NON_200", codes)
        self.assertIn("SELECT_PLACEHOLDER_MISSING_ARIA_LABEL", codes)
        self.assertIn("IMG_MISSING_WIDTH_HEIGHT", codes)
        self.assertIn("HARDCODED_TOURS_DEV_HOST", codes)

        good = guards.audit_agentic_browsing_contract(
            ard_payload={"specVersion": "1.0", "entries": [{"id": "urn:air:allroyalegypt", "representativeQueries": ["egypt tours"]}]},
            llms_status=200,
            html='<select data-placeholder="Country" aria-label="Country"></select><img src="a.svg" width="40" height="40">',
            expected_host="www.allroyalegypt.com",
        )
        self.assertTrue(good["ok"])

    def test_hero_mobile_min_height_contract(self):
        bad = guards.audit_hero_mobile_min_height_contract([
            {"id": "e991bc9", "settings": {"background_background": "video", "min_height_mobile": {"unit": "px", "size": 0}}},
        ])
        self.assertFalse(bad["ok"])
        self.assertEqual(bad["issues"][0]["element_id"], "e991bc9")

        good = guards.audit_hero_mobile_min_height_contract([
            {"id": "e991bc9", "settings": {"background_background": "video", "min_height_mobile": {"unit": "px", "size": 300}}},
            {"id": "dup1", "settings": {"background_background": "video", "hide_mobile": "hidden-mobile"}},
        ])
        self.assertTrue(good["ok"])

    def test_combined_tours_operating_scope(self):
        bad = guards.audit_combined_tours_operating_scope(
            rows=[
                {"id": 80962, "slug": "egypt-jordan", "required_country_ids": []},
                {"id": 46011, "slug": "egypt-jordan-are", "required_country_ids": [2396, 2416]},
            ],
            operating_country_ids=[2396],
        )
        self.assertFalse(bad["ok"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("HOLD_COUNTRY_EVIDENCE_MISSING", codes)
        self.assertIn("HOLD_COUNTRY_NOT_ENABLED", codes)

        good = guards.audit_combined_tours_operating_scope(
            rows=[
                {"id": 46011, "slug": "egypt-jordan-are", "required_country_ids": [2396, 2416]},
                {"id": 25679, "slug": "egypt-saudi", "required_country_ids": [2396, 2461]},
            ],
            operating_country_ids=[2396, 2416, 2461, 2473],
        )
        self.assertTrue(good["ok"])
        self.assertEqual(good["checked"], 2)

    def test_runtime_invariants_contract(self):
        bad = guards.audit_runtime_invariants_contract({
            "agentic_readable": True,
            "signed_362_loaded": True,
            "guard_allows_nav_lazy": True,
            "pnd_lazy_sites": 2,
            "pnd_requires_362": True,
            "currency_hydrated": True,
            "lazy445_sitewide": True,
            "lazy445_protects_journey_ssr": True,
            "highlights_group_api_ready": True,
            "lazy445_class_loaded": False,
            "head_lcp_css_trim_active": False,
            "theme_is_astra_child": False,
            "combined_tours_scope_ready": False,
            "combined_tours_missing_evidence": 1,
            "combined_tours_out_of_scope": 2,
        })
        self.assertFalse(bad["ok"])
        codes = {i["code"] for i in bad["issues"]}
        self.assertIn("INVARIANT_FALSE_LAZY445_CLASS_LOADED", codes)
        self.assertIn("INVARIANT_FALSE_HEAD_LCP_CSS_TRIM_ACTIVE", codes)
        self.assertIn("INVARIANT_FALSE_THEME_IS_ASTRA_CHILD", codes)
        self.assertIn("INVARIANT_PND_LAZY_SITES_LOW", codes)
        self.assertIn("COMBINED_TOURS_MISSING_EVIDENCE", codes)
        self.assertIn("COMBINED_TOURS_OUT_OF_SCOPE", codes)

        good = guards.audit_runtime_invariants_contract({
            "agentic_readable": True,
            "signed_362_loaded": True,
            "guard_allows_nav_lazy": True,
            "pnd_lazy_sites": 3,
            "pnd_requires_362": True,
            "currency_hydrated": True,
            "lazy445_sitewide": True,
            "lazy445_protects_journey_ssr": True,
            "highlights_group_api_ready": True,
            "lazy445_class_loaded": True,
            "head_lcp_css_trim_active": True,
            "theme_is_astra_child": True,
            "combined_tours_scope_ready": True,
            "combined_tours_missing_evidence": 0,
            "combined_tours_out_of_scope": 0,
        })
        self.assertTrue(good["ok"])


class TestPR1351And1352Guards(unittest.TestCase):
    def _build_compliant_plugins_tree(self, base: pathlib.Path) -> pathlib.Path:
        plugins = base / "plugins"
        pres = plugins / "mad4b-platform" / "modules" / "presentation"
        scp = plugins / "mad4b-site-control-plane"
        scp_inc = scp / "includes"
        for d in (pres, pres / "mu-batch", scp_inc):
            d.mkdir(parents=True, exist_ok=True)
        (pres / "mad4b-device-aware-render-guard-v1.php").write_text(
            "<?php\nclass X { const VERSION = '1.2.0'; }\nadd_filter('pre_option_elementor_element_cache_ttl', fn() => 'disable');\n",
            encoding="utf-8",
        )
        (plugins / "mad4b-platform" / "mad4b-platform.php").write_text(
            "<?php\nif ( file_exists( __DIR__ . '/modules/presentation/mad4b-device-aware-render-guard-v1.php' ) ) {\n    require_once __DIR__ . '/modules/presentation/mad4b-device-aware-render-guard-v1.php';\n}\n",
            encoding="utf-8",
        )
        (pres / "mad4b-head-lcp-and-render-optimizer-v1.php").write_text(
            "<?php\n/* Version: 1.37.0 */\nfunction suppress_faint_overlay_bg_on_mobile($css) {\n  $css = preg_replace('#/\\*.*?\\*/#s', '', $css);\n  return $css;\n}\n// data-mad4b-hero-poster data-mad4b-static-lcp 'wpml-browser-redirect'\n// [data-elementor-type=\"single-post\"] [data-elementor-type=\"archive\"] :not(:has(.mad4b-mobile-cta-dock))\n",
            encoding="utf-8",
        )
        (pres / "mad4b-atf-elementor-css-v1.php").write_text("<?php\n/* Version: 1.3.3 */\n", encoding="utf-8")
        (pres / "secondary-listing-lazy.php").write_text("<?php\n/* Version: 1.0.16 */\n", encoding="utf-8")
        (pres / "native-listing-background-lazy.php").write_text("<?php\n/* Version: 1.1.0 */\n", encoding="utf-8")
        (pres / "mu-batch" / "428-mad4b-mobile-bottom-action-nav-visibility.php").write_text(
            "<?php\n/* contain:style!important z-index:auto!important safe-area-inset-bottom */\n",
            encoding="utf-8",
        )
        (scp_inc / "class-mad4b-scp-perf-parity-audit.php").write_text(
            "<?php\n'/perf-parity' 'mad4b perf-parity' 'mad4b/perf-parity-audit'\n",
            encoding="utf-8",
        )
        (scp_inc / "class-mad4b-scp-site-optimization-planner.php").write_text(
            "<?php\n'/optimization-plan' '/optimization-plan/apply' 'mad4b optimization-plan' 'mad4b/site-optimization-plan' 'mad4b/site-optimization-apply'\n",
            encoding="utf-8",
        )
        (scp / "mad4b-site-control-plane.php").write_text(
            "<?php\nrequire 'class-mad4b-scp-perf-parity-audit.php';\nrequire 'class-mad4b-scp-site-optimization-planner.php';\n",
            encoding="utf-8",
        )
        pol_lines = ["<?php", "$keys = array("]
        for k in guards.PR1352_REQUIRED_POLICY_KEYS:
            pol_lines.append(f"  '{k}' => array(),")
        pol_lines.append(");")
        (scp_inc / "class-mad4b-scp-site-policy-operations.php").write_text("\n".join(pol_lines), encoding="utf-8")
        return plugins

    def test_pr1352_perf_parity_guards_pass(self):
        with tempfile.TemporaryDirectory() as td:
            plugins = self._build_compliant_plugins_tree(pathlib.Path(td))
            res = guards.audit_pr1352_perf_parity_guards(plugins)
            self.assertTrue(res["ok"], msg=res)
            self.assertEqual(res["issues_count"], 0)
            self.assertEqual(res["policy_keys_checked"], 9)

    def test_pr1352_perf_parity_guards_catches_forbidden_and_drift(self):
        with tempfile.TemporaryDirectory() as td:
            plugins = self._build_compliant_plugins_tree(pathlib.Path(td))
            planner = plugins / "mad4b-site-control-plane" / "includes" / "class-mad4b-scp-site-optimization-planner.php"
            planner.write_text(planner.read_text(encoding="utf-8") + "\nflushall litespeed_purge_all wayfatours.com\n", encoding="utf-8")
            guard = plugins / "mad4b-platform" / "modules" / "presentation" / "mad4b-device-aware-render-guard-v1.php"
            guard.write_text("<?php\nclass X { const VERSION = '1.1.0'; }\n", encoding="utf-8")
            res = guards.audit_pr1352_perf_parity_guards(plugins)
            self.assertFalse(res["ok"])
            codes = {i["code"] for i in res["issues"]}
            self.assertIn("SCP_PLANNER_FORBIDDEN_FLUSHALL", codes)
            self.assertIn("SCP_PLANNER_FORBIDDEN_PURGE_ALL", codes)
            self.assertIn("SCP_PLANNER_FORBIDDEN_HARDCODED_HOST", codes)
            self.assertIn("DEVICE_RENDER_GUARD_VERSION_LOW", codes)

    def test_cross_site_perf_feature_parity_pass_and_drift(self):
        with tempfile.TemporaryDirectory() as td:
            plugins = self._build_compliant_plugins_tree(pathlib.Path(td))
            ok_res = guards.audit_cross_site_perf_feature_parity(plugins)
            self.assertTrue(ok_res["ok"], msg=ok_res)
            self.assertTrue(ok_res["cv_all_templates"])
            self.assertTrue(ok_res["mobile_cta_dock_ok"])

            opt = plugins / "mad4b-platform" / "modules" / "presentation" / "mad4b-head-lcp-and-render-optimizer-v1.php"
            opt.write_text("<?php\n/* Version: 1.35.0 */\n", encoding="utf-8")
            fail_res = guards.audit_cross_site_perf_feature_parity(plugins)
            self.assertFalse(fail_res["ok"])
            codes = {i["code"] for i in fail_res["issues"]}
            self.assertIn("PERF_MODULE_VERSION_DRIFT", codes)
            self.assertIn("CONTENT_VISIBILITY_MISSING_ALL_TEMPLATES", codes)

    def test_hidden_runtime_gates_summary(self):
        self.assertTrue(guards.audit_hidden_runtime_gates_summary({"ok": True, "new_unowned_keys": []})["ok"])
        bad = guards.audit_hidden_runtime_gates_summary({"ok": False, "new_unowned_keys": ["_mad4b_orphan_flag"]})
        self.assertFalse(bad["ok"])
        self.assertEqual(bad["issues"][0]["code"], "HIDDEN_RUNTIME_GATES_REGRESSION")


class TestWpmlTaxTermmetaAndAbilitiesGuards(unittest.TestCase):
    def test_wpml_taxonomy_relationship_language_parity_pass_and_drift(self):
        clean = [
            {"post_id": 10, "post_lang": "es", "taxonomy": "amenities", "term_id": 201, "term_lang": "es", "term_trid": 50},
            {"post_id": 11, "post_lang": "ar", "taxonomy": "destinations", "term_id": 301, "term_lang": "ar", "term_trid": 99},
        ]
        ok_res = guards.audit_wpml_taxonomy_relationship_language_parity(clean)
        self.assertTrue(ok_res["ok"])
        self.assertEqual(ok_res["wrong_lang_total"], 0)

        dirty = [
            {
                "post_id": 10,
                "post_lang": "es",
                "taxonomy": "amenities",
                "term_id": 101,
                "term_lang": "en",
                "term_trid": 50,
                "has_target_translation": True,
                "target_term_id": 201,
            },
            {
                "post_id": 12,
                "post_lang": "de",
                "taxonomy": "destinations",
                "term_id": 401,
                "term_lang": "en",
                "term_trid": 77,
                "has_target_translation": False,
            },
        ]
        fail_res = guards.audit_wpml_taxonomy_relationship_language_parity(dirty)
        self.assertFalse(fail_res["ok"])
        self.assertEqual(fail_res["wrong_lang_total"], 2)
        self.assertEqual(fail_res["translatable_count"], 1)
        self.assertEqual(fail_res["missing_translation_count"], 1)
        self.assertEqual(fail_res["by_post_lang"], {"es": 1, "de": 1})
        codes = {i["code"] for i in fail_res["issues"]}
        self.assertIn("WPML_TAX_REL_WRONG_LANG_REMAP_REQUIRED", codes)
        self.assertIn("WPML_TAX_REL_MISSING_TRANSLATION", codes)

    def test_destination_termmeta_parity_detects_visibility_and_media_gaps(self):
        families = [
            {
                "trid": 1001,
                "taxonomy": "destinations",
                "terms": {
                    "en": {
                        "term_id": 2311,
                        "meta": {
                            "destination_public_status": "1",
                            "is_public": "1",
                            "is_featured": "1",
                            "destination_type": "city",
                            "thumbnail_id": "555",
                        },
                    },
                    "ar": {
                        "term_id": 2363,
                        "meta": {
                            "destination_type": "city",
                        },
                    },
                    "fr": {
                        "term_id": 2364,
                        "meta": {
                            "destination_public_status": "1",
                            "is_public": "1",
                            "is_featured": "1",
                            "destination_type": "city",
                            "thumbnail_id": "555",
                        },
                    },
                },
            }
        ]
        fail_res = guards.audit_destination_termmeta_parity(families)
        self.assertFalse(fail_res["ok"])
        self.assertEqual(fail_res["issues_count"], 1)
        self.assertEqual(fail_res["visibility_critical_gaps"], 2)
        self.assertEqual(fail_res["issues"][0]["code"], "DEST_TERMMETA_VISIBILITY_GAP")
        self.assertEqual(fail_res["issues"][0]["target_term_id"], 2363)
        self.assertIn("is_public", fail_res["issues"][0]["missing_keys"])
        self.assertIn("thumbnail_id", fail_res["issues"][0]["missing_keys"])

        families[0]["terms"]["ar"]["meta"] = dict(families[0]["terms"]["en"]["meta"])
        self.assertTrue(guards.audit_destination_termmeta_parity(families)["ok"])

        # Extra key support (e.g. amenity_icon)
        amen = [
            {
                "trid": 2001,
                "taxonomy": "amenities",
                "terms": {
                    "en": {"term_id": 1, "meta": {"amenity_icon": "wifi"}},
                    "es": {"term_id": 2, "meta": {}},
                },
            }
        ]
        amen_res = guards.audit_destination_termmeta_parity(
            amen, required_keys=(), extra_keys=("amenity_icon",)
        )
        self.assertFalse(amen_res["ok"])
        self.assertEqual(amen_res["issues"][0]["code"], "DEST_TERMMETA_PARITY_GAP")

    def test_jetengine_taxonomy_registry_parity(self):
        base = {f"tax_{i}" for i in range(35)} | {"durations"}
        ok_sites = {"tourism": sorted(base), "wayfa": sorted(base), "tours_dev": sorted(base)}
        ok_res = guards.audit_jetengine_taxonomy_registry_parity(ok_sites)
        self.assertTrue(ok_res["ok"])
        self.assertEqual(ok_res["counts_by_site"], {"tourism": 36, "wayfa": 36, "tours_dev": 36})

        bad_sites = {
            "tourism": sorted(base),
            "wayfa": sorted(base | {"st_tour_type"}),
            "tours_dev": sorted(base - {"durations"}),
        }
        fail_res = guards.audit_jetengine_taxonomy_registry_parity(bad_sites)
        self.assertFalse(fail_res["ok"])
        self.assertEqual(fail_res["retired_present"], {"wayfa": ["st_tour_type"]})
        self.assertEqual(fail_res["required_missing"], {"tours_dev": ["durations"]})
        self.assertIn("durations", fail_res["missing_by_site"]["tours_dev"])

    def test_wpml_post_language_binding(self):
        ok_posts = [
            {"post_id": 500, "expected_lang": "es", "actual_lang": "es", "expected_trid": 42, "actual_trid": 42},
        ]
        self.assertTrue(guards.audit_wpml_post_language_binding(ok_posts)["ok"])

        bad_posts = [
            {"post_id": 501, "expected_lang": "es", "actual_lang": "en", "expected_trid": 43, "actual_trid": 99},
            {"post_id": 502, "expected_lang": "ar", "actual_lang": None, "expected_trid": 44, "actual_trid": None},
            {"post_id": 503, "expected_lang": "fr", "actual_lang": "fr", "expected_trid": 45, "actual_trid": 0},
        ]
        res = guards.audit_wpml_post_language_binding(bad_posts)
        self.assertFalse(res["ok"])
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("WPML_POST_LEFT_ON_DEFAULT_LANG", codes)
        self.assertIn("WPML_POST_TRID_MISMATCH", codes)
        self.assertIn("WPML_POST_MISSING_ICL_ROW", codes)
        self.assertIn("WPML_POST_MISSING_TRID", codes)

    def test_abilities_api_notice_guard(self):
        ok_res = guards.audit_abilities_api_notice_guard(
            '{"ok": true, "policies": 9}',
            command_used="wp mad4b-property-cost audit-policy",
            has_category_guard=True,
            fallback_mu_plugin_present=True,
        )
        self.assertTrue(ok_res["ok"])
        self.assertTrue(ok_res["pure_json"])
        self.assertEqual(ok_res["notice_count"], 0)

        bad_res = guards.audit_abilities_api_notice_guard(
            'Notice: wp_register_ability called incorrectly\n{"ok": true}',
            command_used="wp mad4b-commerce audit-policy",
            has_category_guard=False,
            fallback_mu_plugin_present=False,
        )
        self.assertFalse(bad_res["ok"])
        codes = {i["code"] for i in bad_res["issues"]}
        self.assertIn("AUDIT_POLICY_LEGACY_COMMAND", codes)
        self.assertIn("ABILITIES_API_MISSING_CATEGORY_GUARD", codes)
        self.assertIn("ABILITIES_API_MISSING_FALLBACK_MU_PLUGIN", codes)
        self.assertIn("CLI_OUTPUT_CONTAINS_PHP_NOTICE", codes)
        self.assertIn("CLI_OUTPUT_NOT_PURE_JSON", codes)

    def test_jetengine_query_id_remapping_collision_and_missing(self):
        central = {
            "182": "query of single Tour Government",
            "193": "Query of Featured Tours & Activities (with Filter) (homepage)",
            "999": "Missing Query",
        }
        local = {
            "182": "query of property related units",
            "446": "query of single Tour Government",
            "199": "Query of Featured Tours & Activities (with Filter) (homepage)",
        }
        refs = [
            {"post_id": 40588, "title": "Tours Listing 2", "custom_query_id": "182"},
            {"post_id": 40545, "title": "Home Tours", "custom_query_id": "193"},
            {"post_id": 40546, "title": "Missing Ref", "custom_query_id": "999"},
        ]
        res = guards.audit_jetengine_query_id_remapping(refs, local, central)
        self.assertFalse(res["ok"])
        self.assertEqual(res["collision_count"], 1)
        self.assertEqual(res["missing_count"], 2)
        by_qid = {i["query_id"]: i for i in res["issues"]}
        self.assertEqual(by_qid["182"]["code"], "QUERY_ID_COLLISION_UNREMAPPED")
        self.assertEqual(by_qid["182"]["suggested_local_id"], "446")
        self.assertEqual(by_qid["193"]["suggested_local_id"], "199")
        self.assertEqual(by_qid["999"]["code"], "QUERY_ID_MISSING_LOCALLY")

        ok_refs = [
            {"post_id": 40588, "title": "Tours Listing 2", "custom_query_id": "446", "expected_query_name": "query of single Tour Government"},
        ]
        self.assertTrue(guards.audit_jetengine_query_id_remapping(ok_refs, local, central)["ok"])

    def test_extract_jetengine_query_id_refs_all_widgets(self):
        tree = [
            {
                "elType": "container",
                "elements": [
                    {
                        "elType": "widget",
                        "widgetType": "jet-listing-grid",
                        "settings": {"custom_query_id": "104", "query_id": "featured_home_tours_query"},
                    },
                    {
                        "elType": "widget",
                        "widgetType": "jet-smart-filters-checkboxes",
                        "settings": {"filter_query_id": 106, "data_source_query_id": "182"},
                    },
                    {
                        "elType": "widget",
                        "widgetType": "jet-listing-dynamic-field",
                        "settings": {"je_query_id": "193"},
                    },
                ],
            }
        ]
        refs = guards.extract_jetengine_query_id_refs(tree, post_id=99, title="Home")
        self.assertEqual(len(refs), 4)
        self.assertEqual({r["query_id"] for r in refs}, {"104", "106", "182", "193"})
        self.assertEqual({r["ref_key"] for r in refs}, {"custom_query_id", "filter_query_id", "data_source_query_id", "je_query_id"})

        raw_refs = guards.extract_jetengine_query_id_refs(
            'broken_json {"custom_query_id":"104","filter_query_id":106}', post_id=100
        )
        self.assertEqual({r["query_id"] for r in raw_refs}, {"104", "106"})

    def test_dynamic_query_ref_and_relation_and_termmeta_discovery(self):
        tree = [
            {
                "elType": "widget",
                "widgetType": "custom-slider-provider",
                "settings": {
                    "carousel_query_id": "446",
                    "sidebar_query_ref": 199,
                    "dynamic_src": "%rel_get_items|219|child_object|current_object%",
                },
            }
        ]
        discovered_keys = guards.discover_runtime_query_ref_keys(tree)
        self.assertEqual(discovered_keys, ["carousel_query_id", "sidebar_query_ref"])

        refs = guards.extract_jetengine_query_id_refs(tree, post_id=77, title="Dynamic")
        self.assertEqual(len(refs), 3)
        by_kind = {(r["ref_kind"], r["ref_key"]): r["query_id"] for r in refs}
        self.assertEqual(by_kind[("query", "carousel_query_id")], "446")
        self.assertEqual(by_kind[("query", "sidebar_query_ref")], "199")
        self.assertEqual(by_kind[("relation", "dynamic_src")], "219")

        # Dynamic termmeta key discovery skips internal prefixes and empty values
        fams = [{
            "trid": "1",
            "taxonomy": "destinations",
            "terms": {
                "en": {
                    "term_id": 10,
                    "meta": {
                        "is_public": "1",
                        "brand_new_custom_field": "yes",
                        "_edit_lock": "12345",
                        "empty_field": "",
                    },
                }
            },
        }]
        self.assertEqual(
            guards.discover_termmeta_keys_from_families(fams),
            ["brand_new_custom_field", "is_public"],
        )

    def test_wpml_field_translation_settings_discovery_and_drift(self):
        ref = {
            "translation-management": {
                "custom_fields_translation": {"tour_origin_location_term": 1, "is_fetured": 1},
                "custom_term_fields_translation": {"is_public": 1, "destination_public_status": 1},
            },
            "taxonomies_sync_option": {"destinations": 1, "amenities": 1},
        }
        other = {
            "translation-management": {
                "custom_fields_translation": {"tour_origin_location_term": 0, "is_fetured": 1},
                "custom_term_fields_translation": {"is_public": 1},
            },
            "taxonomies_sync_option": {"destinations": 1, "amenities": 1},
        }
        pol = guards.discover_wpml_translation_field_policy(ref)
        self.assertEqual(pol["custom_term_fields_translation"]["is_public"], 1)
        res = guards.audit_wpml_field_translation_settings({"central": ref, "child": other}, reference_site="central")
        self.assertFalse(res["ok"])
        self.assertEqual(res["drift_count"], 2)
        fields = {d["field"] for d in res["drifts"]}
        self.assertEqual(fields, {"tour_origin_location_term", "destination_public_status"})

    def test_template_post_type_collision_guard(self):
        ok_res = guards.audit_template_post_type_collision_guard(
            81527, "elementor_library", "post_elementor_library"
        )
        self.assertTrue(ok_res["ok"])
        bad_res = guards.audit_template_post_type_collision_guard(
            56127, "jet-smart-filters", "post_jet-smart-filters"
        )
        self.assertFalse(bad_res["ok"])
        self.assertIn("post_type_mismatch:jet-smart-filters!=elementor_library", bad_res["issues"])
        self.assertIn("icl_element_type_mismatch:post_jet-smart-filters!=post_elementor_library", bad_res["issues"])

    def test_translated_hero_template_parity(self):
        ref = {"template_id": 41727, "trid": 418257, "has_nested_tabs": True, "has_ajax_search": True}
        translated = {
            "ar": {"template_id": 47116, "trid": 418257, "post_type": "elementor_library", "has_nested_tabs": True, "has_ajax_search": True},
            "de": {"template_id": 25966, "trid": 261792, "post_type": "elementor_library", "has_nested_tabs": False, "has_ajax_search": False},
            "fr": {"template_id": 0, "trid": None, "post_type": None, "has_nested_tabs": False, "has_ajax_search": False},
            "es": {"template_id": 56127, "trid": 418257, "post_type": "jet-smart-filters", "has_nested_tabs": True, "has_ajax_search": True},
        }
        res = guards.audit_translated_hero_template_parity(ref, translated, legacy_template_ids={25904, 25966, 25964, 40096})
        self.assertFalse(res["ok"])
        self.assertEqual(res["drift_count"], 3)
        by_lang = {d["lang"]: d["reasons"] for d in res["drifts"]}
        self.assertIn("legacy_template_id:25966", by_lang["de"])
        self.assertIn("trid_mismatch:261792!=418257", by_lang["de"])
        self.assertIn("missing_nested_tabs_widget", by_lang["de"])
        self.assertIn("missing_or_zero_template_id", by_lang["fr"])
        self.assertIn("post_type_collision:jet-smart-filters", by_lang["es"])

    def test_hero_container_negative_margin_clip(self):
        clipped = guards.audit_hero_container_negative_margin_clip(
            "hidden",
            "selector { position: relative !important; overflow: hidden !important; }",
            -80,
        )
        self.assertFalse(clipped["ok"])
        self.assertTrue(clipped["clips_negative_margin_child"])
        fixed = guards.audit_hero_container_negative_margin_clip(
            "",
            "selector { position: relative !important; overflow: visible !important; } selector > .elementor-background-video-container { overflow: hidden !important; }",
            -80,
        )
        self.assertTrue(fixed["ok"])
        self.assertFalse(fixed["clips_negative_margin_child"])

    def test_jet_listing_term_card_parity(self):
        templates = {
            "almallah_43663_en": {
                "heading_title_tag": "jet-object-property",
                "heading_link_tag": "post-url",
                "counter_source": "query_var",
                "counter_filter_callback": "jet_engine_render_field_values_count",
                "counter_post_object": "jet_engine_related_items_children_47",
            },
            "are_46980_en": {
                "heading_title_tag": "jet-object-property",
                "heading_link_tag": "jet-term-field",
                "heading_link_taxonomy": "tour-types",
                "counter_source": "query_var",
                "counter_filter_callback": "",
                "counter_post_object": "",
                "jedv_query_id": "259",
                "fallback_query_id": "255",
            },
            "ok_43663_ar": {
                "heading_title_tag": "jet-object-property",
                "heading_link_tag": "jet-term-field",
                "heading_link_taxonomy": "tour-types",
                "counter_source": "query_var",
                "counter_filter_callback": "jet_engine_render_field_values_count",
                "counter_post_object": "jet_engine_related_items_children_47",
                "jedv_query_id": "259",
                "fallback_query_id": "259",
            },
        }
        res = guards.audit_jet_listing_term_card_parity(templates, expected_taxonomy="tour-types")
        self.assertFalse(res["ok"])
        self.assertEqual(res["drift_count"], 2)
        by_tpl = {d["template"]: d["reasons"] for d in res["drifts"]}
        self.assertIn("term_heading_uses_post_url_link", by_tpl["almallah_43663_en"])
        self.assertIn("counter_missing_filter_callback", by_tpl["are_46980_en"])
        self.assertIn("counter_missing_post_object", by_tpl["are_46980_en"])
        self.assertIn("counter_query_id_mismatch:259!=255", by_tpl["are_46980_en"])

    def test_nested_template_duplicate_element_ids(self):
        bad = guards.audit_nested_template_duplicate_element_ids(
            47563,
            {"fdd76fc", "511c907", "a3d9e38", "dcae8b6", "b9c2361", "b4a71b4"},
            {
                40063: {"fdd76fc", "511c907", "dcae8b6", "b4a71b4", "64dbc37"},
                47583: {"cb97681", "c8eae91"},
            },
        )
        self.assertFalse(bad["ok"])
        self.assertEqual(bad["collision_count"], 1)
        self.assertEqual(bad["collisions"][0]["child_template_id"], 40063)
        self.assertEqual(bad["collisions"][0]["overlap_count"], 4)
        ok = guards.audit_nested_template_duplicate_element_ids(
            47563,
            {"fdd76fc", "511c907", "dcae8b6", "b4a71b4"},
            {40063: {"tiwrap9a", "64dbc37"}, 47583: {"cb97681", "c8eae91"}},
        )
        self.assertTrue(ok["ok"])
        self.assertEqual(ok["collision_count"], 0)

    def test_wpml_translation_freshness_drift(self):
        src = {"post_id": 14962, "data_len": 12607, "post_modified": "2026-03-06 00:48:43"}
        translations = {
            "fr": {"post_id": 39900, "data_len": 13201, "post_modified": "2025-12-17 16:35:05"},
            "es": {"post_id": 39884, "data_len": 12608, "post_modified": "2026-03-06 01:00:00"},
        }
        res = guards.audit_wpml_translation_freshness_drift(src, translations)
        self.assertFalse(res["ok"])
        self.assertEqual(res["drift_count"], 1)
        self.assertEqual(res["drifts"][0]["lang"], "fr")
        self.assertIn("elementor_data_len_drift:13201!=12607", res["drifts"][0]["reasons"])


class TestControlPlaneAwarenessGuards(unittest.TestCase):
    def test_wpml_string_review_and_mo_drift(self):
        from reconciliation_post_apply_guards import audit_wpml_string_review_and_mo_drift

        rows = [
            {"string_id": 1, "context": "elementor-10", "name": "title-heading-a", "language": "fr", "status": 3, "source_value": "New Title", "value": "Nouveau Titre"},
            {"string_id": 2, "context": "elementor-10", "name": "shortcode-shortcode-b", "language": "fr", "status": 3, "source_value": "[elementor-template id=\"10\"]", "value": "[elementor-template id=\"9\"]"},
        ]
        res = audit_wpml_string_review_and_mo_drift(rows, compiled_mo_keys={"elementor-10:fr": {"Old Title"}})
        self.assertFalse(res["ok"])
        self.assertEqual(len(res["safe_to_promote"]), 1)
        self.assertEqual(len(res["blocked_unsafe"]), 1)
        self.assertEqual(len(res["stale_mo"]), 1)
        actions = {j["action"] for j in res["jobs"]}
        self.assertIn("promote_safe_wpml_review_strings", actions)
        self.assertIn("rebuild_wpml_mo_files", actions)

    def test_homepage_section_template_trid_drift(self):
        from reconciliation_post_apply_guards import audit_homepage_section_template_trid_drift

        src = {
            "blog": {"template_id": 100, "trid": "t1"},
            "nile": {"template_id": 200, "trid": "t2"},
            "attr": {"template_id": 300, "trid": "t3"},
        }
        tgt = {
            "fr": {
                "blog": {"template_id": 101, "trid": "legacy"},
                "attr_renamed": {"template_id": 301, "trid": "t3"},
            }
        }
        res = audit_homepage_section_template_trid_drift(src, tgt)
        self.assertFalse(res["ok"])
        self.assertEqual(len(res["mismatches"]), 1)
        self.assertEqual(res["mismatches"][0]["widget_id"], "blog")
        self.assertEqual(len(res["missing"]), 1)
        self.assertEqual(res["missing"][0]["widget_id"], "nile")

    def test_query_taxonomy_translation_coverage(self):
        from reconciliation_post_apply_guards import audit_query_taxonomy_translation_coverage

        res = audit_query_taxonomy_translation_coverage(
            {"destinations": 162, "zone_area": 38},
            {"fr": {"destinations": 65, "zone_area": 7}},
        )
        self.assertFalse(res["ok"])
        self.assertEqual(len(res["gaps"]), 2)
        self.assertEqual(res["jobs"][0]["kind"], "content_job")

    def test_elementor_theme_builder_wpml_parity(self):
        from reconciliation_post_apply_guards import audit_elementor_theme_builder_wpml_parity

        tpls = [
            {"template_id": 46179, "template_type": "footer", "trid": "638518", "translated_langs": ["es"], "conditions": ["include/general"]},
            {"template_id": 44249, "template_type": "single-page", "trid": "637865", "translated_langs": ["es", "de", "fr", "it"], "conditions": ["include/singular/tours-and-activities"]},
            {"template_id": 100, "template_type": "header", "trid": "999", "translated_langs": ["es", "de", "fr", "ar", "it"], "conditions": ["include/general"]},
        ]
        res = audit_elementor_theme_builder_wpml_parity(tpls, ["es", "de", "fr", "ar", "it"])
        self.assertFalse(res["ok"])
        self.assertEqual(len(res["missing_translations"]), 2)
        self.assertEqual(res["alerts"][0]["code"], "elementor_theme_builder_wpml_missing")
        self.assertEqual(res["alerts"][0]["severity"], "high")
        self.assertEqual(res["jobs"][0]["kind"], "content_job")


class TestSmartTargetTemplateMatcher(unittest.TestCase):
    def test_priority_explicit_then_trid_then_id_slug_title_similarity(self):
        from reconciliation_post_apply_guards import (
            build_smart_central_to_target_map,
            resolve_target_template_match,
        )
        c_rows = [
            {"ID": 100, "trid": 10, "post_type": "elementor_library", "language_code": "en", "post_name": "hero-en", "post_title": "Hero EN", "el_type": "section", "el_data": "[]"},
            {"ID": 101, "trid": 10, "post_type": "elementor_library", "language_code": "ar", "post_name": "hero-ar", "post_title": "Hero AR", "el_type": "section", "el_data": "[]"},
            {"ID": 200, "trid": 20, "post_type": "elementor_library", "language_code": "en", "post_name": "faq-box", "post_title": "FAQ Box", "el_type": "section", "el_data": "[]"},
            {"ID": 300, "trid": 30, "post_type": "elementor_library", "language_code": "en", "post_name": "diff-slug", "post_title": "Rate Accordion", "el_type": "section", "el_data": "[]"},
            {"ID": 400, "trid": 40, "post_type": "elementor_library", "language_code": "en", "post_name": "new-slug", "post_title": "New Title", "el_type": "section", "el_data": '[{"id":"a1","elType":"section","elements":[{"id":"w1","elType":"widget","widgetType":"heading"}]}]'},
            {"ID": 500, "trid": 50, "post_type": "elementor_library", "language_code": "en", "post_name": "brand-new", "post_title": "Brand New", "el_type": "section", "el_data": '[{"id":"z9","elType":"widget","widgetType":"button"}]'},
        ]
        t_rows = [
            {"ID": 900, "trid": 99, "post_type": "elementor_library", "language_code": "en", "post_name": "old-hero", "post_title": "Old Hero", "el_type": "section", "el_data": "[]"},
            {"ID": 901, "trid": 99, "post_type": "elementor_library", "language_code": "ar", "post_name": "old-hero-ar", "post_title": "Old Hero AR", "el_type": "section", "el_data": "[]"},
            {"ID": 200, "trid": 22, "post_type": "elementor_library", "language_code": "en", "post_name": "faq-box-renamed", "post_title": "FAQ Old", "el_type": "section", "el_data": "[]"},
            {"ID": 305, "trid": 33, "post_type": "elementor_library", "language_code": "en", "post_name": "other-slug", "post_title": "Rate Accordion", "el_type": "section", "el_data": "[]"},
            {"ID": 405, "trid": 44, "post_type": "elementor_library", "language_code": "en", "post_name": "legacy-slug", "post_title": "Legacy Title", "el_type": "section", "el_data": '[{"id":"a1","elType":"section","elements":[{"id":"w1","elType":"widget","widgetType":"heading"}]}]'},
        ]
        plan = build_smart_central_to_target_map(c_rows, t_rows, explicit_id_map={100: 900})
        by_cid = {d["central_id"]: d for d in plan["decisions"]}
        self.assertEqual(by_cid[100]["matched_target_id"], 900)
        self.assertEqual(by_cid[100]["match_reason"], "explicit_map")
        self.assertEqual(by_cid[101]["matched_target_id"], 901)
        self.assertEqual(by_cid[101]["match_reason"], "trid_sibling")
        self.assertEqual(by_cid[200]["matched_target_id"], 200)
        self.assertEqual(by_cid[200]["match_reason"], "exact_id_verified")
        self.assertEqual(by_cid[300]["matched_target_id"], 305)
        self.assertEqual(by_cid[300]["match_reason"], "title_and_type")
        self.assertEqual(by_cid[400]["matched_target_id"], 405)
        self.assertEqual(by_cid[400]["match_reason"], "structural_content_similarity")
        self.assertEqual(by_cid[500]["action"], "create_new")
        self.assertEqual(plan["c_to_t_id"][101], 901)

    def test_ambiguous_slug_and_similarity_fail_closed(self):
        from reconciliation_post_apply_guards import resolve_target_template_match
        c_slug = {"ID": 10, "trid": 1, "post_type": "elementor_library", "language_code": "en", "post_name": "dup-tpl", "post_title": "Dup", "el_type": "section", "el_data": "[]"}
        t_dups = [
            {"ID": 11, "trid": 2, "post_type": "elementor_library", "language_code": "en", "post_name": "dup-tpl", "post_title": "Dup 1"},
            {"ID": 12, "trid": 3, "post_type": "elementor_library", "language_code": "en", "post_name": "dup-tpl", "post_title": "Dup 2"},
        ]
        res = resolve_target_template_match(c_slug, t_dups)
        self.assertEqual(res["action"], "hold_ambiguous")
        self.assertEqual(res["candidate_ids"], [11, 12])

        same_el = '[{"id":"x1","elType":"section","elements":[{"id":"w1","elType":"widget","widgetType":"heading"}]}]'
        c_sim = {"ID": 20, "trid": 4, "post_type": "elementor_library", "language_code": "en", "post_name": "unique-c", "post_title": "Unique C", "el_type": "section", "el_data": same_el}
        t_sim = [
            {"ID": 21, "trid": 5, "post_type": "elementor_library", "language_code": "en", "post_name": "t-one", "post_title": "T One", "el_type": "section", "el_data": same_el},
            {"ID": 22, "trid": 6, "post_type": "elementor_library", "language_code": "en", "post_name": "t-two", "post_title": "T Two", "el_type": "section", "el_data": same_el},
        ]
        res2 = resolve_target_template_match(c_sim, t_sim)
        self.assertEqual(res2["action"], "hold_ambiguous")
        self.assertEqual(res2["match_reason"], "structural_content_similarity_ambiguous")

    def test_slug_lang_variant_and_trid_alignment_drift(self):
        from reconciliation_post_apply_guards import build_smart_central_to_target_map
        c_rows = [
            {"ID": 700, "trid": 70, "post_type": "elementor_library", "language_code": "en", "source_language_code": None, "post_name": "share-box", "post_title": "Share Box", "el_type": "section", "el_data": "[]"},
            {"ID": 701, "trid": 70, "post_type": "elementor_library", "language_code": "ar", "source_language_code": "en", "post_name": "share-box-ar", "post_title": "Share Box AR", "el_type": "section", "el_data": "[]"},
        ]
        t_rows = [
            {"ID": 800, "trid": 80, "post_type": "elementor_library", "language_code": "en", "source_language_code": None, "post_name": "share-box", "post_title": "Share Box", "el_type": "section", "el_data": "[]"},
            {"ID": 801, "trid": 999, "post_type": "elementor_library", "language_code": "ar", "source_language_code": None, "post_name": "share-box", "post_title": "Different AR Title", "el_type": "section", "el_data": "[]"},
        ]
        plan = build_smart_central_to_target_map(c_rows, t_rows, explicit_id_map={})
        by_cid = {d["central_id"]: d for d in plan["decisions"]}
        self.assertEqual(by_cid[700]["matched_target_id"], 800)
        self.assertEqual(by_cid[701]["matched_target_id"], 801)
        self.assertEqual(by_cid[701]["match_reason"], "slug_lang_variant")
        align = plan["trid_alignment_actions"]
        self.assertEqual(len(align), 1)
        self.assertEqual(align[0]["target_id"], 801)
        self.assertEqual(align[0]["current_trid"], 999)
        self.assertEqual(align[0]["expected_trid"], 800 // 10)  # 80
        self.assertEqual(align[0]["expected_source_language_code"], "en")
        self.assertEqual(align[0]["action"], "relink_trid")

    def test_active_refs_count_tie_breaker(self):
        from reconciliation_post_apply_guards import resolve_target_template_match
        c_row = {"ID": 45850, "trid": 418929, "post_type": "elementor_library", "language_code": "en", "post_name": "dest-rel", "post_title": "Destination Term Related Transport Listing", "el_type": "section", "el_data": "[]"}
        t_one_active = [
            {"ID": 46411, "trid": 639418, "post_type": "elementor_library", "language_code": "en", "post_name": "dest-rel-3", "post_title": "Destination Term Related Transport Listing", "active_refs_count": 0},
            {"ID": 46594, "trid": 639089, "post_type": "elementor_library", "language_code": "en", "post_name": "dest-rel-2", "post_title": "Destination Term Related Transport Listing", "active_refs_count": 6},
        ]
        res = resolve_target_template_match(c_row, t_one_active)
        self.assertEqual(res["action"], "update_in_place")
        self.assertEqual(res["matched_target_id"], 46594)
        self.assertEqual(res["match_reason"], "title_and_type_active_ref_winner")

        t_two_active = [
            {"ID": 46411, "trid": 639418, "post_type": "elementor_library", "language_code": "en", "post_name": "dest-rel-3", "post_title": "Destination Term Related Transport Listing", "active_refs_count": 2},
            {"ID": 46594, "trid": 639089, "post_type": "elementor_library", "language_code": "en", "post_name": "dest-rel-2", "post_title": "Destination Term Related Transport Listing", "active_refs_count": 6},
        ]
        res2 = resolve_target_template_match(c_row, t_two_active)
        self.assertEqual(res2["action"], "hold_ambiguous")


    def test_homepage_template_parity_detects_syncs_and_plans_css_regen(self):
        from reconciliation_post_apply_guards import (
            apply_homepage_template_parity_sync,
            audit_and_plan_homepage_template_parity,
        )

        en_home = [
            {
                "id": "dbb645e",
                "elType": "container",
                "elements": [
                    {"id": "e058b9c", "elType": "widget", "widgetType": "shortcode", "settings": {}},
                    {"id": "e4eac5b", "elType": "widget", "widgetType": "template", "settings": {"template_id": "68953"}},
                    {"id": "7c33b79", "elType": "widget", "widgetType": "shortcode", "settings": {}},
                    {
                        "id": "22e88af",
                        "elType": "container",
                        "elements": [
                            {"id": "fa1b485", "elType": "widget", "widgetType": "template", "settings": {"template_id": "25928"}},
                            {"id": "089e17a", "elType": "widget", "widgetType": "template", "settings": {"template_id": "25935"}},
                            {"id": "2df64aa", "elType": "widget", "widgetType": "template", "settings": {"template_id": "43704"}},
                        ],
                    },
                ],
            }
        ]
        it_home = [
            {
                "id": "dbb645e",
                "elType": "container",
                "elements": [
                    {"id": "e058b9c", "elType": "widget", "widgetType": "shortcode", "settings": {}},
                    {"id": "7c33b79", "elType": "widget", "widgetType": "shortcode", "settings": {}},
                    {
                        "id": "22e88af",
                        "elType": "container",
                        "elements": [
                            {"id": "fa1b485", "elType": "widget", "widgetType": "template", "settings": {"template_id": "40090"}},
                            {"id": "2df64aa", "elType": "widget", "widgetType": "template", "settings": {"template_id": "57097"}},
                        ],
                    },
                ],
            }
        ]

        plan = audit_and_plan_homepage_template_parity(
            en_home,
            {"it": it_home},
            {("68953", "it"): 39557, ("25935", "it"): 40080},
            target_page_ids={"it": 43771},
            css_status_by_id={39557: False, 40080: False, 43771: True},
        )
        self.assertFalse(plan["ok"])
        self.assertEqual(len(plan["missing_by_lang"]["it"]), 2)
        self.assertEqual(plan["unresolved_missing"], [])
        self.assertEqual(plan["missing_css_ids"], [39557, 40080])
        self.assertEqual(plan["css_regen_ids"], [39557, 40080, 43771])

        applied = apply_homepage_template_parity_sync(it_home, plan["sync_actions"]["it"])
        self.assertEqual(applied["inserted_count"], 2)
        top_ids = [el["id"] for el in applied["elements"][0]["elements"]]
        self.assertEqual(top_ids, ["e058b9c", "e4eac5b", "7c33b79", "22e88af"])
        inner_ids = [el["id"] for el in applied["elements"][0]["elements"][3]["elements"]]
        self.assertEqual(inner_ids, ["fa1b485", "089e17a", "2df64aa"])
        # Confirm idempotency
        applied_again = apply_homepage_template_parity_sync(applied["elements"], plan["sync_actions"]["it"])
        self.assertEqual(applied_again["inserted_count"], 0)
        # Re-audit passes when CSS exists
        post_plan = audit_and_plan_homepage_template_parity(
            en_home,
            {"it": applied["elements"]},
            {("68953", "it"): 39557, ("25935", "it"): 40080},
            target_page_ids={"it": 43771},
            css_status_by_id={39557: True, 40080: True, 43771: True},
        )
        self.assertTrue(post_plan["ok"])

    def test_jet_listing_custom_query_flag_parity(self):
        from reconciliation_post_apply_guards import audit_jet_listing_custom_query_flag_parity

        src = [{"id": "c1", "elType": "container", "elements": [{"id": "f7aad8", "elType": "widget", "widgetType": "jet-listing-grid", "settings": {"custom_query": "", "custom_query_id": "158"}}]}]
        tgt = [{"id": "c1", "elType": "container", "elements": [{"id": "f7aad8", "elType": "widget", "widgetType": "jet-listing-grid", "settings": {"custom_query_id": "158"}}]}]
        res = audit_jet_listing_custom_query_flag_parity(src, tgt, template_id=56058, language="it")
        self.assertFalse(res["ok"])
        self.assertEqual(res["drifted"][0]["missing_key"], "custom_query")
        self.assertEqual(res["drifted"][0]["expected_value"], "")


    def test_taxonomy_hierarchy_wpml_parity_and_targeted_translation_expansion(self):
        from reconciliation_post_apply_guards import audit_and_plan_taxonomy_hierarchy_wpml_parity

        terms = [
            # Africa (trid=211498): missing de/es/fr
            {"term_id": 498, "trid": 211498, "language_code": "en", "parent": 0, "slug": "africa-containent"},
            {"term_id": 903, "trid": 211498, "language_code": "ar", "parent": 0, "slug": "africa-ar"},
            {"term_id": 907, "trid": 211498, "language_code": "it", "parent": 0, "slug": "africa-it"},
            # Egypt (trid=211499): it:658 parent=0 instead of 907
            {"term_id": 499, "trid": 211499, "language_code": "en", "parent": 498, "slug": "egypt"},
            {"term_id": 659, "trid": 211499, "language_code": "ar", "parent": 903, "slug": "egypt-ar"},
            {"term_id": 656, "trid": 211499, "language_code": "de", "parent": 0, "slug": "agypten"},
            {"term_id": 657, "trid": 211499, "language_code": "es", "parent": 0, "slug": "egipto"},
            {"term_id": 655, "trid": 211499, "language_code": "fr", "parent": 0, "slug": "egypte"},
            {"term_id": 658, "trid": 211499, "language_code": "it", "parent": 0, "slug": "egitto"},
            # Hurghada (trid=58532): it:905 parent=0 instead of 658
            {"term_id": 500, "trid": 58532, "language_code": "en", "parent": 499, "slug": "hurghada"},
            {"term_id": 905, "trid": 58532, "language_code": "it", "parent": 0, "slug": "hurghada-it"},
        ]

        # Targeting ONLY EN Egypt (499) MUST expand to all siblings + parent trid 211498
        scoped = audit_and_plan_taxonomy_hierarchy_wpml_parity(
            terms,
            target_langs=["en", "ar", "de", "es", "fr", "it"],
            target_term_ids=[499],
        )
        self.assertFalse(scoped["ok"])
        self.assertEqual(scoped["expanded_scope_trids"], [211498, 211499])
        self.assertIn(658, scoped["expanded_scope_term_ids"])
        self.assertIn(907, scoped["expanded_scope_term_ids"])
        self.assertEqual(
            [(a["term_id"], a["expected_parent"]) for a in scoped["parent_repair_actions"]],
            [(658, 907)],
        )
        self.assertEqual(
            sorted(a["language"] for a in scoped["missing_translation_actions"]),
            ["de", "es", "fr"],
        )

        # Full audit also catches Hurghada it:905 -> 658
        full = audit_and_plan_taxonomy_hierarchy_wpml_parity(
            terms,
            target_langs=["en", "ar", "de", "es", "fr", "it"],
        )
        repairs = {(a["term_id"], a["expected_parent"]) for a in full["parent_repair_actions"]}
        self.assertIn((658, 907), repairs)
        self.assertIn((905, 658), repairs)


class TestWpmlLsAndNestedLoaderDomGuards(unittest.TestCase):
    def test_wpml_ls_detects_prefix_leak_and_hreflang_mismatch(self):
        from reconciliation_post_apply_guards import audit_live_wpml_language_switcher_integrity
        bad_html = """
        <link rel="alternate" hreflang="en" href="https://dreamdeserttours.com/tours-and-activities/" />
        <link rel="alternate" hreflang="fr" href="https://dreamdeserttours.com/fr/tours-and-activities/" />
        <li class="wpml-ls-item-en wpml-ls-first-item"><a href="https://dreamdeserttours.com/fr/tours-and-activities/?wcmlc=USD">English</a></li>
        <li class="wpml-ls-item-fr wpml-ls-current-language"><a href="#">Français</a></li>
        """
        res = audit_live_wpml_language_switcher_integrity(bad_html, current_lang="fr", default_lang="en")
        self.assertFalse(res["ok"])
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("wpml_ls_default_lang_prefix_leak", codes)
        self.assertIn("wpml_ls_switcher_hreflang_mismatch", codes)

    def test_wpml_ls_clean_passes(self):
        from reconciliation_post_apply_guards import audit_live_wpml_language_switcher_integrity
        good_html = """
        <link rel="alternate" hreflang="en" href="https://dreamdeserttours.com/tours-and-activities/" />
        <li class="wpml-ls-item-en wpml-ls-first-item"><a href="https://dreamdeserttours.com/tours-and-activities/?wcmlc=USD">English</a></li>
        """
        res = audit_live_wpml_language_switcher_integrity(good_html, current_lang="fr", default_lang="en")
        self.assertTrue(res["ok"])
        self.assertEqual(res["issues"], [])

    def test_nested_dom_guard_detects_loader_collapse(self):
        from reconciliation_post_apply_guards import audit_live_nested_listing_dom_closure
        html = """
        <div id="single_tour_government"><div class="jet-listing-grid__items jet-listing-grid--48562">Luxor</div></div>
        <div id="single_tour_government"><div class="jet-listing-grid__loader"></div></div>
        """
        res = audit_live_nested_listing_dom_closure(html, expected_lang_listing_ids={48562}, widget_element_id="single_tour_government")
        self.assertFalse(res["ok"])
        self.assertEqual(res["widget_block_count"], 2)
        self.assertEqual(res["eager_ok_block_count"], 1)
        self.assertEqual(res["loader_block_count"], 1)
        self.assertEqual(res["issues"][0]["code"], "nested_listing_collapsed_to_loader")


class TestPricingInteractiveAndOriginAddressGuards(unittest.TestCase):
    def test_interactive_pricing_asset_parity_detects_drift_and_missing(self):
        from reconciliation_post_apply_guards import (
            INTERACTIVE_PRICING_PARITY_FILES,
            audit_interactive_pricing_asset_parity,
        )
        central = {f: "aaa111" for f in INTERACTIVE_PRICING_PARITY_FILES}
        target = dict(central)
        target[INTERACTIVE_PRICING_PARITY_FILES[0]] = "bbb222"
        del target[INTERACTIVE_PRICING_PARITY_FILES[1]]
        res = audit_interactive_pricing_asset_parity(central, target)
        self.assertFalse(res["ok"])
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("interactive_pricing_asset_drift", codes)
        self.assertIn("interactive_pricing_asset_missing", codes)
        self.assertTrue(audit_interactive_pricing_asset_parity(central, central)["ok"])

    def test_tour_origin_address_guard_flags_english_leak_placeholder_and_wpml_mode(self):
        from reconciliation_post_apply_guards import audit_localized_tour_origin_address_parity
        rows = [
            {"post_id": 81516, "language_code": "fr", "meta_value": "Luxor, Egypt"},
            {"post_id": 48428, "language_code": "en", "meta_value": "EGYPT, EGYPT"},
            {"post_id": 81520, "language_code": "fr", "meta_value": "Assouan, Égypte"},
        ]
        res = audit_localized_tour_origin_address_parity(rows, {"tour_origin_address": "1"})
        self.assertFalse(res["ok"])
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("tour_origin_address_unlocalized", codes)
        self.assertIn("tour_origin_address_placeholder", codes)
        self.assertIn("wpml_tour_origin_address_mode_drift", codes)
        clean = [{"post_id": 81520, "language_code": "fr", "meta_value": "Assouan, Égypte"}]
        self.assertTrue(audit_localized_tour_origin_address_parity(clean, {"tour_origin_address": "2"})["ok"])

    def test_extra_tour_listing_interactivity_flags_missing_action_and_price(self):
        from reconciliation_post_apply_guards import audit_extra_tour_listing_interactivity
        bad = audit_extra_tour_listing_interactivity('{"widget":"tour_origin_address"}', listing_id=53516)
        self.assertFalse(bad["ok"])
        self.assertEqual({i["code"] for i in bad["issues"]}, {"extra_listing_missing_interactive_action", "extra_listing_missing_price_tag"})
        good = audit_extra_tour_listing_interactivity('{"sc":"[extra_select_actions]","p":"start_price"}', listing_id=53516)
        self.assertTrue(good["ok"])

    def test_live_tour_single_interactive_assets(self):
        from reconciliation_post_apply_guards import audit_live_tour_single_interactive_assets
        bad = audit_live_tour_single_interactive_assets("<script src='presentation-fluent-quote-v1.js'></script>", has_optional_extras=True)
        self.assertFalse(bad["ok"])
        self.assertIn("tour_single_missing_selection_state_js", {i["code"] for i in bad["issues"]})
        ok_html = "presentation-selection-state-v1.js presentation-fluent-quote-v1.js mad4b-source-rate-actions-20261106.js"
        self.assertTrue(audit_live_tour_single_interactive_assets(ok_html, has_optional_extras=True)["ok"])

    def test_live_tour_single_interactive_assets_checks_css_carousel_and_empty_price(self):
        from reconciliation_post_apply_guards import audit_live_tour_single_interactive_assets
        bad_html = (
            "presentation-selection-state-v1.js presentation-fluent-quote-v1.js mad4b-source-rate-actions.js "
            '<div class="elementor-element elementor-element-482f13f etg-price-migrated" data-id="482f13f">'
            '<div class="elementor-shortcode"></div></div> '
            '<div class="shared-extra-actions"></div>'
        )
        res = audit_live_tour_single_interactive_assets(bad_html, has_optional_extras=True, language_code="fr")
        self.assertFalse(res["ok"])
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("tour_single_missing_extra_form6_style_css", codes)
        self.assertIn("extra_actions_outside_styled_carousel", codes)
        self.assertIn("tour_single_empty_price_widget_output", codes)
        self.assertEqual(res["empty_price_widget_ids"], ["482f13f"])

        ok_html = (
            "presentation-selection-state-v1.js presentation-fluent-quote-v1.js mad4b-source-rate-actions.js "
            "mad4b-extra-form6/style.css shared-extra-feature-carousel "
            '<div class="elementor-element elementor-element-482f13f etg-price-migrated" data-id="482f13f">'
            '<div class="elementor-shortcode"><p class="tour-price-inquiry">Price on request</p></div></div> '
            '<div class="shared-extra-actions"></div>'
        )
        self.assertTrue(audit_live_tour_single_interactive_assets(ok_html, has_optional_extras=True, language_code="en")["ok"])

    def test_trid_price_and_interactivity_parity_flags_missing_and_drift(self):
        from reconciliation_post_apply_guards import audit_trid_price_and_interactivity_parity
        rows = [
            {"trid": 137541, "post_type": "jet-engine", "post_id": 14962, "title": "Featured Tours Listing", "language_code": "en", "etg_sc": 0, "start_price": 0, "price_hits": 2, "extra_select_actions": 0},
            {"trid": 137541, "post_type": "jet-engine", "post_id": 39900, "title": "Liste des visites guidées en vedette", "language_code": "fr", "etg_sc": 0, "start_price": 0, "price_hits": 1, "extra_select_actions": 0},
        ]
        res = audit_trid_price_and_interactivity_parity(rows, expected_languages=("en", "fr", "de"))
        self.assertFalse(res["ok"])
        codes = {i["code"] for i in res["issues"]}
        self.assertIn("trid_missing_languages", codes)
        self.assertIn("trid_price_widget_drift", codes)

    def test_extra_actions_style_contract_and_plugin_asset_path_resolution(self):
        from reconciliation_post_apply_guards import (
            audit_extra_actions_style_contract,
            audit_plugin_asset_path_resolution,
        )
        bad_style = audit_extra_actions_style_contract(
            '{"widgetType":"shortcode","settings":{"shortcode":"[extra_select_actions]"}}',
            listing_id=53516,
            listing_title="Activities and Tour Extras List View Listing",
        )
        self.assertFalse(bad_style["ok"])
        self.assertEqual({i["code"] for i in bad_style["issues"]}, {"extra_actions_missing_style_scope"})

        good_style = audit_extra_actions_style_contract(
            '{"widgetType":"shortcode","settings":{"shortcode":"[extra_select_actions]"}}',
            listing_id=33747,
            listing_title="Tours & activities Listing 2",
            rendered_in_carousel=True,
        )
        self.assertTrue(good_style["ok"])

        bad_path = audit_plugin_asset_path_resolution([{
            "owner_file": "mad4b-extra-form6-preferences-v1.php",
            "expected_path": "/wp-content/plugins/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-extra-form6/style.css",
            "expected_readable": False,
            "actual_existing_path": "/wp-content/mu-plugins/mad4b-extra-form6/style.css",
        }])
        self.assertFalse(bad_path["ok"])
        self.assertEqual({i["code"] for i in bad_path["issues"]}, {"plugin_asset_loader_broken_path"})
