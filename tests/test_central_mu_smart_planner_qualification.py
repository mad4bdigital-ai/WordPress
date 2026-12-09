"""Qualification planning must not grant deployment authority."""
import importlib.util
import tempfile
import unittest
from pathlib import Path

spec=importlib.util.spec_from_file_location('planner',Path(__file__).resolve().parents[1]/'tools/central_mu_smart_planner.py')
planner=importlib.util.module_from_spec(spec)
spec.loader.exec_module(planner)

class QualificationQueueTests(unittest.TestCase):
    def test_contract_qualification_batches_without_apply(self):
        with tempfile.TemporaryDirectory() as temp:
            root=Path(temp);(root/'mu-plugins').mkdir();(root/'plugins').mkdir()
            for i in range(5):
                (root/'mu-plugins'/f'component-{i}.php').write_text('<?php\n'+('/* filler */\n'*250)+f"add_filter('example_{i}', 'strtoupper');\n")
            result=planner.plan(root,max_batch=3)
            self.assertEqual(result['track_counts']['contract_test'],5)
            self.assertEqual([len(x['files']) for x in result['qualification_batches']],[3,2])
            self.assertEqual(result['candidate_count'],0)
            self.assertFalse(result['execution_authorized'])
            self.assertTrue(all(not x['apply_authorized'] for x in result['qualification_batches']))
    def test_protected_file_never_qualifies(self):
        with tempfile.TemporaryDirectory() as temp:
            root=Path(temp);(root/'mu-plugins').mkdir();(root/'plugins').mkdir()
            (root/'mu-plugins'/'003-mad4b-lifecycle-access.php').write_text("<?php add_filter('test','strtoupper');")
            result=planner.plan(root)
            self.assertEqual(result['track_counts']['blocked'],1)
            self.assertEqual(result['qualification_batches'],[])

if __name__=='__main__':unittest.main()
