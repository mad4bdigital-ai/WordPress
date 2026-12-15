import sys,unittest,json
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

    def test_error_coordinates_and_dependency_hint_are_bounded_and_redacted(self):
        error=SimpleNamespace(name='ReferenceError',message='jQuery is not defined',
            stack='ReferenceError: secret-message\n'
                  '    at privateFunction (https://fixture.test/wp-content/plugins/example/assets/main.min.js?token=secret-query:17:29)\n'
                  '    at https://fixture.test/ar/?customer=secret-query:42:2\n'
                  '    at https://private.example/personal-script.js:3:4\n'
                  '    at https://fixture.test/wp-content/uploads/private.js:6:9')
        row=m.error_detail(error,'https://fixture.test','/ar/',2)
        self.assertEqual(row['name'],'ReferenceError')
        self.assertEqual(row['category'],'UNDEFINED_REFERENCE')
        self.assertEqual(row['dependency_hint'],'jQuery')
        self.assertEqual(row['document_generation'],2)
        self.assertEqual(row['frames'],[
            {'kind':'first_party_script','script_path':'/wp-content/plugins/example/assets/main.min.js','line':17,'column':29},
            {'kind':'document_inline','script_path':None,'line':42,'column':2},
            {'kind':'external_frame','script_path':None,'line':3,'column':4},
            {'kind':'unresolved_first_party_frame','script_path':None,'line':6,'column':9}])
        for private in ('secret','privateFunction','private.example','personal-script','uploads'):
            self.assertNotIn(private,json.dumps(row))

    def test_arbitrary_names_and_unsafe_frames_are_not_retained(self):
        err=SimpleNamespace(name='private-name',message='customerToken is not defined',
            stack='at https://user:pass@fixture.test/wp-content/plugins/example/a.js:1:2\n'
                  'at https://fixture.test/wp-content/plugins/example/../private.js:1:2\n'
                  'at https://fixture.test/wp-content/plugins/example/%73ecret.js:1:2')
        row=m.error_detail(err,'https://fixture.test','/ar/',1)
        self.assertEqual(row['name'],'UnknownError')
        self.assertIsNone(row['dependency_hint'])
        self.assertTrue(all(x['script_path'] is None for x in row['frames']))
        self.assertNotIn('customerToken',json.dumps(row))
        self.assertNotIn('private-name',json.dumps(row))

    def test_listener_captures_generation_and_preserves_total_beyond_cap(self):
        browser=Mock();ctx=browser.new_context.return_value
        with m.public_browser(browser,'https://fixture.test','/ar/') as guard:
            page=guard.new_page()
            callbacks={call.args[0]:call.args[1] for call in page.on.call_args_list}
            callbacks['framenavigated'](object())
            callbacks['framenavigated'](page.main_frame)
            err=SimpleNamespace(name='TypeError',message='Failed to fetch',stack='')
            for i in range(m.MAX_ERROR_DETAILS+3):callbacks['pageerror'](err)
            evidence=guard.page_error_evidence()
            self.assertEqual(evidence['count'],m.MAX_ERROR_DETAILS+3)
            self.assertEqual(evidence['omitted_count'],3)
            self.assertEqual(evidence['detail_failures'],0)
            self.assertEqual(len(evidence['details']),m.MAX_ERROR_DETAILS)
            self.assertEqual(evidence['details'][0]['document_generation'],1)
            self.assertEqual(evidence['details'][0]['category'],'NETWORK_OR_FETCH_ERROR')
            denied=Mock()
            denied.request=SimpleNamespace(url='https://fixture.test/api/',method='GET',resource_type='fetch',is_navigation_request=lambda:False)
            ctx.route.call_args.args[1](denied)
            self.assertEqual(guard.page_error_evidence()['blocked_request_types'],{'fetch':1})
            self.assertEqual(guard.evidence()['blocked_requests'],1)
            self.assertFalse(guard.evidence()['ajax_parity_verified'])

    def test_fetch_correlation_is_prior_context_only_and_does_not_change_policy(self):
        browser=Mock();ctx=browser.new_context.return_value
        with m.public_browser(browser,'https://fixture.test','/ar/') as guard:
            page=guard.new_page()
            callbacks={call.args[0]:call.args[1] for call in page.on.call_args_list}
            handle=ctx.route.call_args.args[1]
            def block(url,kind):
                req=Mock()
                req.request=SimpleNamespace(url=url,method='GET',resource_type=kind,is_navigation_request=lambda:False)
                handle(req);req.abort.assert_called_once_with('blockedbyclient');req.continue_.assert_not_called()
            err=SimpleNamespace(name='TypeError',message='Failed to fetch',stack='')
            block('https://fixture.test/pre-navigation','fetch')
            callbacks['framenavigated'](page.main_frame)
            callbacks['pageerror'](err)
            block('https://fixture.test/wp-admin/admin-ajax.php?secret=private','fetch')
            block('https://analytics.example/collect?secret=private','xhr')
            callbacks['framenavigated'](object())
            callbacks['pageerror'](err)
            block('https://fixture.test/api','fetch')
            callbacks['framenavigated'](page.main_frame)
            callbacks['pageerror'](err)
            evidence=guard.page_error_evidence();rows=evidence['details']
            self.assertEqual(rows[0]['prior_context_async_blocks'],{})
            self.assertEqual(rows[1]['prior_context_async_blocks'],{'fetch_same_origin':1,'xhr_other_origin':1})
            self.assertEqual(rows[2]['prior_context_async_blocks'],{})
            self.assertEqual(rows[1]['async_block_correlation_scope'],'same_context_since_main_navigation_not_causality')
            self.assertEqual(evidence['blocked_request_types'],{'fetch':3,'xhr':1})
            self.assertNotIn('private',json.dumps(evidence))
            self.assertNotIn('analytics.example',json.dumps(evidence))
            self.assertFalse(guard.evidence()['ajax_parity_verified'])

    def test_malformed_detail_cannot_suppress_error_count(self):
        class BrokenError:
            @property
            def name(self):raise ValueError('private detail')
        browser=Mock()
        with m.public_browser(browser,'https://fixture.test','/') as guard:
            page=guard.new_page()
            callbacks={call.args[0]:call.args[1] for call in page.on.call_args_list}
            callbacks['pageerror'](BrokenError())
            self.assertEqual(guard.page_error_evidence()['count'],1)
            self.assertEqual(guard.page_error_evidence()['detail_failures'],1)
            self.assertEqual(guard.page_error_evidence()['details'],[])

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
