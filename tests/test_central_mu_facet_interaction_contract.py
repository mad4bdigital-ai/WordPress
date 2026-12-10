import importlib.util
import pathlib
import tempfile
import unittest

p = pathlib.Path(__file__).resolve().parents[1] / 'tools/central_mu_facet_interaction_contract.py'
s = importlib.util.spec_from_file_location('facet_contract', p)
m = importlib.util.module_from_spec(s)
s.loader.exec_module(m)

class ContractTests(unittest.TestCase):
    def test_missing_evidence_holds(self):
        with tempfile.TemporaryDirectory() as d:
            php = pathlib.Path(d)/'a.php'; js = pathlib.Path(d)/'a.js'
            php.write_text(''); js.write_text('')
            self.assertEqual(m.evaluate(php,js,{}, {})['status'],'HOLD')
    def test_ajax_interceptor_holds(self):
        with tempfile.TemporaryDirectory() as d:
            php = pathlib.Path(d)/'a.php'; js = pathlib.Path(d)/'a.js'
            php.write_text("get_filtered_url( 'jet-engine' mad4b-tour-tree-link href=")
            js.write_text('if(tab){ev.preventDefault();activateTab fetch("/ajax")')
            nav={'status':'PASS','reference_count':1,'variant_count':1,'reference_digest':'a','variant_digest':'a'}
            dest={'routes':{'a':{'reference':{'http':'200','tour_links':1,'link_digest':'x'},'variant':{'http':'200','tour_links':1,'link_digest':'x'}}}}
            self.assertFalse(m.evaluate(php,js,nav,dest)['checks']['js:no_network_filter_interception'])

if __name__=='__main__': unittest.main()
