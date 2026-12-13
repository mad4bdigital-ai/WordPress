import sys,unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import Mock
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import native_asset_public_browser as m

class Network(unittest.TestCase):
    def test_all_environments_same_policy(self):
        for env in ('staging','production','development','local'):
            site='https://'+env+'.fixture.test';path='/public/'
            self.assertTrue(m.allowed_request(site+path,'GET','document',True,site,path))
            self.assertTrue(m.allowed_request(site+'/wp-content/a.css?ver=1','GET','stylesheet',False,site,path))
            self.assertTrue(m.allowed_request('https://cdn.fixture.test/a.woff2','HEAD','font',False,site,path))
            for method in ('POST','PATCH','PUT','DELETE','OPTIONS'):
                self.assertFalse(m.allowed_request(site+path,method,'document',True,site,path))
            for suffix in ('/checkout/','/%63art/','/%2563art/','/wp-json/orders','/wp-admin/x','/wp-login.php','/xmlrpc.php','/?add-to-cart=5','/?wc-ajax=checkout','/?ACTION=delete','/?_wpnonce=1','/cart;'):
                self.assertFalse(m.allowed_request(site+suffix,'GET','image',False,site,path),suffix)
            self.assertFalse(m.allowed_request(site+'/api/','GET','fetch',False,site,path))
            self.assertFalse(m.allowed_request(site+'/other/','GET','document',True,site,path))
            self.assertFalse(m.allowed_request('https://foreign.test'+path,'GET','document',True,site,path))
            self.assertFalse(m.allowed_request('http://cdn.fixture.test/x.css','GET','stylesheet',False,site,path))

    def test_context_guard_and_cleanup(self):
        browser=Mock();ctx=browser.new_context.return_value
        with m.public_browser(browser,'https://fixture.test','/') as guard:
            guard.new_page(viewport={'width':390,'height':900})
            self.assertEqual(browser.new_context.call_args.kwargs['service_workers'],'block')
            handle=ctx.route.call_args.args[1]
            denied=Mock()
            denied.request=SimpleNamespace(url='https://fixture.test/',method='POST',resource_type='document',is_navigation_request=lambda:True)
            handle(denied);denied.abort.assert_called_once_with('blockedbyclient')
            denied.continue_.assert_not_called()
            self.assertEqual(guard.evidence()['blocked_requests'],1)
            allowed=Mock()
            allowed.request=SimpleNamespace(url='https://fixture.test/',method='GET',resource_type='document',is_navigation_request=lambda:True)
            handle(allowed);allowed.continue_.assert_called_once()
            websocket=Mock();ctx.route_web_socket.call_args.args[1](websocket)
            websocket.close.assert_called_once()
        ctx.close.assert_called_once()

    def test_missing_websocket_guard_fails_closed(self):
        browser=Mock();ctx=browser.new_context.return_value
        ctx.route_web_socket=None
        with self.assertRaisesRegex(ValueError,'WEBSOCKET_GUARD'):
            with m.public_browser(browser,'https://fixture.test','/') as guard:guard.new_page()
        ctx.new_page.assert_not_called();ctx.close.assert_called_once()

    def test_credentials_not_accepted(self):
        browser=Mock()
        with m.public_browser(browser,'https://fixture.test','/') as guard:
            with self.assertRaises(ValueError):guard.new_page(storage_state='private.json')
        browser.new_context.assert_not_called()
if __name__=='__main__':unittest.main()
