import importlib.util
from pathlib import Path
import unittest
spec=importlib.util.spec_from_file_location('consensus',Path(__file__).resolve().parents[1]/'tools/historical-reference-consensus.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
def obs(origin,status='query',args='a'):
    return dict(origin=origin,report=dict(contract='mad4b.historical-reference-observation.v1',authorizing=False,observations=[dict(table='jet_post_types',id='93',status=status,slug=None,args_sha256=args)]))
ref=[dict(family='query',reference='93')]
class ConsensusTests(unittest.TestCase):
    def test_agreement(self):
        r=m.review([obs('a'),obs('b')],ref)['references'][0]
        self.assertEqual(r['state'],'historical_definition_candidate')
        self.assertFalse(r['write_qualified'])
    def test_conflicting_definition(self):
        r=m.review([obs('a'),obs('b'),obs('c',args='b')],ref)['references'][0]
        self.assertEqual(r['state'],'historical_definition_conflict')
    def test_type_conflict(self):
        r=m.review([obs('a'),obs('b','glossary')],ref)['references'][0]
        self.assertEqual(r['state'],'historical_type_conflict')
    def test_wrong_type(self):
        self.assertEqual(m.review([obs('a','glossary')],ref)['references'][0]['state'],'historical_wrong_type_only')
    def test_absent(self):
        self.assertEqual(m.review([],ref)['references'][0]['state'],'historical_evidence_absent')
    def test_duplicate_scope(self):
        with self.assertRaises(ValueError):m.review([obs('a'),obs('a')],ref)
if __name__=='__main__':unittest.main()
