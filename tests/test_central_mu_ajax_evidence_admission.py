import importlib.util
import pathlib
import unittest

P = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_ajax_evidence_admission.py'
spec = importlib.util.spec_from_file_location('ajax_admission', P)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class AjaxAdmissionTest(unittest.TestCase):
    def test_no_requests_hold(self):
        self.assertFalse(module.evaluate([], [])['ajax_filter_result_parity_pass'])

    def test_same_errors_not_pass(self):
        row = {'request_key': 'q', 'status': 403, 'filter_request': True, 'result_count': 0, 'response_digest': 'same'}
        self.assertFalse(module.evaluate([row], [row])['ajax_filter_result_parity_pass'])

    def test_real_parity_pass(self):
        row = {'request_key': 'q', 'status': 200, 'filter_request': True, 'result_count': 3, 'response_digest': 'sha256'}
        self.assertTrue(module.evaluate([row], [row])['ajax_filter_result_parity_pass'])

    def test_result_mismatch_hold(self):
        a = {'request_key': 'q', 'status': 200, 'filter_request': True, 'result_count': 3, 'response_digest': 'a'}
        b = dict(a, response_digest='b')
        self.assertFalse(module.evaluate([a], [b])['ajax_filter_result_parity_pass'])


if __name__ == '__main__':
    unittest.main()
