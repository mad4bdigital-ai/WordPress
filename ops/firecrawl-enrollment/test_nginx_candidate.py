import unittest
from nginx_candidate import render_candidate

class CandidateTests(unittest.TestCase):
    def test_preserves_basic_and_bearer_alternative(self):
        config=render_candidate()
        self.assertIn('satisfy any;',config)
        self.assertIn('auth_basic_user_file /etc/nginx/auth/.htpasswd;',config)
        self.assertIn('auth_request /_mad4b_bearer_auth;',config)
        self.assertIn('internal;',config)
        self.assertIn('proxy_set_header X-Original-URI /v1/scrape;',config)
        self.assertIn('proxy_set_header X-Original-Method POST;',config)
        self.assertIn('if ($request_method != POST) { return 405; }',config)
        self.assertIn('proxy_pass_request_body off;',config)
        self.assertIn('location = /v1/scrape',config)
        self.assertIn('proxy_set_header Authorization "";',config)
        self.assertIn('proxy_set_header X-Original-Method "";',config)

    def test_rejects_socket_injection(self):
        for path in ('/tmp/a.sock; return 200','/tmp/../a.sock','http://bad/a.sock'):
            with self.assertRaises(ValueError):render_candidate(path)

if __name__=='__main__':unittest.main()
