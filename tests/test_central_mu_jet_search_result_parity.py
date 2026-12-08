import importlib.util
import pathlib
import unittest

p = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_jet_search_result_parity.py'
s = importlib.util.spec_from_file_location('jet_parity', p)
m = importlib.util.module_from_spec(s)
s.loader.exec_module(m)


class TestJetParity(unittest.TestCase):
    def sample(self, host):
        return {'success': True, 'data': {'error': False, 'post_count': 1, 'listing_items': [f'<a href="http://{host}/tours-and-activities/cairo/">Cairo</a>']}}

    def test_host_independent(self):
        self.assertEqual(m.signature(self.sample('localhost:18081')), m.signature(self.sample('localhost:18082')))

    def test_result_mismatch(self):
        b = self.sample('localhost:18082')
        b['data']['listing_items'] = ['<a href="/tours-and-activities/luxor/">Luxor</a>']
        self.assertNotEqual(m.signature(self.sample('localhost:18081')), m.signature(b))

    def test_empty_rejected(self):
        b = self.sample('localhost:18081')
        b['data']['listing_items'] = []
        b['data']['post_count'] = 0
        with self.assertRaises(ValueError):
            m.signature(b)

    def test_bad_count_rejected(self):
        b = self.sample('localhost:18081')
        b['data']['post_count'] = 2
        with self.assertRaises(ValueError):
            m.signature(b)


if __name__ == '__main__':
    unittest.main()
