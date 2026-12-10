import importlib.util
import pathlib
import unittest

P = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_behavioral_admission.py'
spec = importlib.util.spec_from_file_location('behavioral_admission', P)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class BehavioralAdmissionTest(unittest.TestCase):
    def test_empty_evidence_fails_closed(self):
        result = module.evaluate({}, {}, {})
        self.assertEqual(result['status'], 'HOLD')
        self.assertFalse(result['release_authorized'])
        self.assertFalse(result['retirement_authorized'])

    def test_positive_render_cannot_waive_ajax_or_market(self):
        paths = module.REQUIRED_ROUTES
        keys = ('status_equal', 'filter_markers_equal', 'filter_widgets_equal', 'tour_links_equal', 'script_handles_equal')
        archive = {'comparisons': {p: {k: True for k in keys} for p in paths},
                   'modes': {m: {p: {'status': '200'} for p in paths} for m in ('reference', 'variant')}}
        browser = {m: {'page_errors': [], 'market_panel': {'pass': True},
                       'menu_click': {'open_close_pass': True}, 'stats': {'failed': 0},
                       'market_script_state': {'roots': [{'init': '1'}]}}
                   for m in ('reference', 'variant')}
        result = module.evaluate(archive, browser, {'reference_and_native': {'state_route_http': 200, 'country_apply_without_origin_http': 403}})
        self.assertIn('filters:ajax_result_parity', result['blockers'])
        self.assertIn('commercial:approved_market_save', result['blockers'])
        self.assertFalse(result['release_authorized'])

    def test_missing_resource_blocks_release(self):
        result = module.evaluate({}, {'reference': {'stats': {'failed': 12}}}, {})
        self.assertIn('browser:reference:zero_local_resource_failures', result['blockers'])


if __name__ == '__main__':
    unittest.main()

class IndependentEvidenceTest(unittest.TestCase):
    def test_missing_runtime_and_media_evidence_blocks(self):
        result = module.evaluate({}, {}, {})
        self.assertIn('assets:runtime_registry_parity', result['blockers'])
        self.assertIn('media:archive_availability_and_hash_parity', result['blockers'])

    def test_independent_runtime_pass_does_not_override_media_failure(self):
        result = module.evaluate({}, {}, {}, runtime_assets={
            'runtime_parity_verified': True, 'critical_checks': {'header': True}},
            media={'qualified': False})
        self.assertTrue(result['checks']['assets:runtime_registry_parity'])
        self.assertFalse(result['checks']['media:archive_availability_and_hash_parity'])
        self.assertFalse(result['release_authorized'])

class JetSearchIndependentGateTest(unittest.TestCase):
    def test_jet_search_pass_does_not_waive_filter_ajax(self):
        signature = {'items': 22, 'post_count': 22, 'normalized_link_digest': 'abc'}
        result = module.evaluate({}, {}, {}, jet_search={
            'status': 'PASS', 'result_identity_parity': True,
            'reference': signature, 'variant': dict(signature)})
        self.assertTrue(result['checks']['search:jet_search_result_identity'])
        self.assertIn('filters:ajax_result_parity', result['blockers'])

    def test_missing_jet_search_is_hold(self):
        self.assertIn('search:jet_search_result_identity', module.evaluate({}, {}, {})['blockers'])

class FacetEvidenceTest(unittest.TestCase):
    def test_navigation_parity_does_not_waive_ajax(self):
        result = module.evaluate({}, {}, {}, facet_navigation={
            'status': 'PASS', 'reference_count': 30, 'variant_count': 30,
            'reference_digest': 'abc', 'variant_digest': 'abc'})
        self.assertTrue(result['checks']['facets:permalink_navigation_parity'])
        self.assertIn('filters:ajax_result_parity', result['blockers'])

    def test_destination_parity_requires_http_and_links(self):
        route = {'reference': {'http': '200', 'tour_links': 2, 'link_digest': 'a'},
                 'variant': {'http': '500', 'tour_links': 2, 'link_digest': 'a'}}
        result = module.evaluate({}, {}, {}, facet_destinations={'routes': {'/day-tours/': route}})
        self.assertFalse(result['checks']['facets:filtered_destination_parity'])

class ScopedFacetContractTest(unittest.TestCase):
    def test_scoped_contract_cannot_waive_global_ajax(self):
        contract={'status':'PASS','scope':'mad4b-tour-query-mega-menu-only',
                  'mechanism':'permalink-navigation','global_ajax_waived':False,
                  'checks':{'php:anchor_navigation':True}}
        result=module.evaluate({}, {}, {}, facet_contract=contract)
        self.assertTrue(result['checks']['facets:interaction_contract'])
        self.assertIn('filters:ajax_result_parity',result['blockers'])
    def test_forged_global_waiver_is_rejected(self):
        contract={'status':'PASS','scope':'mad4b-tour-query-mega-menu-only',
                  'mechanism':'permalink-navigation','global_ajax_waived':True,
                  'checks':{'php:anchor_navigation':True}}
        self.assertFalse(module.evaluate({}, {}, {}, facet_contract=contract)['checks']['facets:interaction_contract'])
