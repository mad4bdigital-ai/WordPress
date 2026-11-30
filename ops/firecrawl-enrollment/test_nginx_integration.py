import unittest
from nginx_integration import inspect_gateway_config, integration_checklist

CONFIG='''server { location = /.well-known/mad4b-provider-capabilities {
 return 200 '{"enrollment_available":false}'; }
 location / { auth_basic "Firecrawl private production API";
 auth_basic_user_file /etc/nginx/auth/.htpasswd;
 proxy_pass http://api:3002; } }'''
class IntegrationTests(unittest.TestCase):
    def test_existing_gateway_layout(self):
        self.assertTrue(inspect_gateway_config(CONFIG))
    def test_missing_basic_auth_denied(self):
        self.assertFalse(inspect_gateway_config(CONFIG.replace('auth_basic_user_file','disabled')))
    def test_no_premature_enrollment_advertisement(self):
        self.assertFalse(inspect_gateway_config(CONFIG.replace('"enrollment_available":false','"enrollment_available":true')))
    def test_checklist_includes_outage(self):
        self.assertTrue(any('outage' in item for item in integration_checklist()))
if __name__=='__main__': unittest.main()
