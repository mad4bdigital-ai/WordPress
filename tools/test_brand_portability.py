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
