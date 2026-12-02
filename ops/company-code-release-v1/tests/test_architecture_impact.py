import importlib.util
import pathlib
import unittest
spec=importlib.util.spec_from_file_location('impact',pathlib.Path(__file__).resolve().parents[1]/'architecture_impact.py')
m=importlib.util.module_from_spec(spec); spec.loader.exec_module(m)
class ImpactTest(unittest.TestCase):
    def test_cycles_and_transitive_impact(self):
        graph={'source_commit':'a'*40,'nodes':[{'id':x} for x in 'abcde'],'edges':[{'source':a,'target':b,'relation':r} for a,b,r in [('a','b','DEPENDS_ON'),('b','a','DEPENDS_ON'),('c','b','DEPENDS_ON'),('d','c','SUBSCRIBES'),('e','e','DEPENDS_ON')]]}
        result=m.analyze(graph,['a']); self.assertEqual(result['cycles'],[['a','b'],['e']]); self.assertEqual(result['impacted'],['a','b','c']); self.assertFalse(result['coverage_complete'])
        with self.assertRaises(ValueError): m.analyze(graph,['unknown'])
