import importlib.util
import pathlib
import unittest
spec=importlib.util.spec_from_file_location('graph',pathlib.Path(__file__).resolve().parents[1]/'architecture_graph.py')
m=importlib.util.module_from_spec(spec); spec.loader.exec_module(m)
class GraphTest(unittest.TestCase):
    def test_placement_not_ownership(self):
        path='wp-content/plugins/example/main.php'
        obs=lambda op,edge,literal: {'operation':op,'edge':edge,'literal':literal,'line':1}
        inventory={'source_commit':'a'*40,'gaps':[],'files':[{'path':path,'placement':'wp-content/plugins/example','blob':'b'*40,'observations':[obs('add_action','SUBSCRIBES','init'),obs('get_option','READS',None)]}]}
        result=m.build_graph(inventory,{'components':[{'id':'one','files':[path]},{'id':'two','files':[path]}]})
        self.assertEqual({e['relation'] for e in result['edges']},{'CONTAINS','DECLARES_RELEASE_MEMBERSHIP','SUBSCRIBES'})
        self.assertEqual({f['classification'] for f in result['findings']},{'UNRESOLVED_OWNERSHIP','OVERLAPPING_RELEASE_MEMBERSHIP'})
        self.assertFalse(result['transfer_authorized']); self.assertFalse(result['ownership_certified'])
