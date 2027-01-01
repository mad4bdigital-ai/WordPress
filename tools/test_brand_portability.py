import unittest
from check_brand_portability import scan, regression, runtime_path

class Tests(unittest.TestCase):
    def rules(self,s):return {x[0] for x in scan(s)}
    def test_actual_kit_regression(self):
        self.assertEqual(self.rules('/* Elementor Brand Kit 60050 */\na{color:var(--e-global-color-80789f7)}'),{'LOCAL_BRAND_OR_TEMPLATE_ID','ELEMENTOR_CUSTOM_GLOBAL_TOKEN'})
    def test_semantic_globals(self):
        self.assertFalse(scan('var(--e-global-color-primary); var(--e-global-typography-text-font-family);'))
    def test_css_selectors(self):
        self.assertEqual(self.rules('.elementor-kit-60050 .elementor-12345 .elementor-element-0ce0fb4{}'),{'ELEMENTOR_LOCAL_KIT_SELECTOR','ELEMENTOR_LOCAL_DOCUMENT_SELECTOR','ELEMENTOR_LOCAL_WIDGET_SELECTOR'})
    def test_semantic_elementor_and_jetengine_roles_allowed(self):
        self.assertFalse(scan('.mad4b-unit-host .mad4b-unit-grid .jet-listing-grid__item[data-mad4b-role="unit-card"][data-post-id] {}'))
    def test_elementor_data_id_selector(self):
        self.assertEqual(self.rules('[data-id="a6f421b"] .title {}'),{'ELEMENTOR_LOCAL_DATA_ID_SELECTOR'})
    def test_jetengine_local_listing_id(self):
        self.assertIn('JETENGINE_LOCAL_LISTING_ID', self.rules('<div data-listing-id="4120"></div>'))
        self.assertIn('JETENGINE_LOCAL_LISTING_ID', self.rules('jet_engine_render_listing(4120);'))
        self.assertFalse(scan('<div data-mad4b-role="unit-grid" data-post-id="<?php echo (int) $id; ?>"></div>'))
    def test_hardcoded_form_shortcode_and_semantic_attr(self):
        self.assertIn('HARDCODED_FORM_SHORTCODE_ID', self.rules("[fluentform id='6']"))
        self.assertIn('HARDCODED_FORM_SHORTCODE_ID', self.rules('<div data-form-id="6"></div>'))
        self.assertFalse(scan('<div data-mad4b-form-id="<?php echo esc_attr($role_form_id); ?>"></div>'))
    def test_environment_domain_comparison_and_semantic_flag(self):
        self.assertIn('ENVIRONMENT_DOMAIN_COMPARISON', self.rules("if (home_url() === 'https://example.org') {}"))
        self.assertIn('ENVIRONMENT_DOMAIN_COMPARISON', self.rules("if ($_SERVER['HTTP_HOST'] === 'staging.example.org') {}"))
        self.assertIn('ENVIRONMENT_DOMAIN_COMPARISON', self.rules("if (str_contains(home_url(), 'staging.example.org')) {}"))
        self.assertFalse(scan("if (wp_get_environment_type() === 'staging' && get_option('mad4b_unit_qv_bridge_enabled')) {}"))
    def test_remediation_hint_present(self):
        out = regression('', "[fluentform id='6']")
        self.assertTrue(out and out[0]['remediation'])
        self.assertIn('data-mad4b-form-id', out[0]['remediation'])
    def test_template(self):
        self.assertTrue(scan('get_builder_content_for_display(45149);'))
        self.assertTrue(scan('{"elementor_template_id": 45149}'))
        self.assertFalse(scan('get_builder_content_for_display($resolved_id);'))
    def test_brand(self):
        self.assertTrue(scan('https://staging.allroyalegypt.com/'))
        self.assertTrue(scan('WayfaTours'))
        self.assertFalse(scan('etg_dfsb_settings; home_url();'))
    def test_unknown_tenant_origin(self):
        self.assertTrue(scan('{"tenant_origin": "https://new-company.example"}'))
        self.assertFalse(scan('{"tenant_origin": resolved_origin}'))
    def test_existing_debt_and_repeat(self):
        x='/* Brand Kit 60050 */'
        self.assertFalse(regression(x,'\n'+x))
        self.assertEqual(len(regression(x,x+'\n'+x)),1)
        self.assertFalse(regression(x,''))
    def test_changed_value(self):
        self.assertEqual(len(regression('Brand Kit 60050','Brand Kit 60051')),1)
    def test_local_object_id(self):
        self.assertTrue(scan("get_post(12);"))
        self.assertTrue(scan("wp_get_attachment_url(45149);"))
        self.assertFalse(scan("get_post($resolved_id);"))
    def test_local_entity_setting(self):
        for key in ("query_id", "listing_id", "menu_id", "term_id", "attachment_id"):
            self.assertTrue(scan('{"'+key+'": 42}'))
        self.assertFalse(scan('{"query_id": "tours_query_archive"}'))
        self.assertFalse(scan('{"post_id": 0}'))
    def test_comment_to_runtime(self):
        self.assertEqual(len(regression("/* Brand Kit 60050 */","var brand_kit_id = 60050;")),1)
    def test_scope(self):
        for p in ('wp-content/plugins/new-addon/main.php','wp-content/mu-plugins/foo.css','wp-content/themes/theme/config.json'):
            self.assertTrue(runtime_path(p))
        for p in ('wp-content/plugins/a/tests/sample.php','wp-content/plugins/a/vendor/sample.php','docs/example.php'):
            self.assertFalse(runtime_path(p))
if __name__=='__main__':unittest.main()
