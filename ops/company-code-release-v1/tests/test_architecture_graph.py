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
    def test_declared_dependency_and_source_binding(self):
        inventory={'source_commit':'a'*40,'gaps':[],'files':[]}
        portability={'source_commit':'a'*40,'rows':[{'plugin':'consumer','declared_dependencies':[{'plugin':'provider','present_in_git':False}]}]}
        result=m.build_graph(inventory,{'components':[]},portability)
        self.assertEqual(result['edges'][0]['relation'],'DEPENDS_ON')
        self.assertEqual(result['findings'][0]['classification'],'DEPENDENCY_RUNTIME_UNVERIFIED')
        portability['source_commit']='b'*40
        with self.assertRaises(ValueError): m.build_graph(inventory,{'components':[]},portability)

    def test_rest_routes_and_test_evidence(self):
        files=[]
        for path,route in [('wp-content/plugins/a/main.php','/one'),('wp-content/plugins/b/tests/fixture.php','/two')]:
            files.append({'path':path,'placement':'wp-content/plugins/'+path.split('/')[2],'blob':'b'*40,'observations':[{'operation':'register_rest_route','edge':'REGISTERS','literal':'shared/v1','route':route,'line':1}]})
        result=m.build_graph({'source_commit':'a'*40,'gaps':[],'files':files},{'components':[]})
        edges=[e for e in result['edges'] if e['relation']=='REGISTERS']
        self.assertEqual([e['target'] for e in edges],['rest_route:shared/v1/one','rest_route:shared/v1/two'])
        self.assertEqual(edges[1]['evidence']['source_role'],'TEST_CANDIDATE')

    def test_partial_rest_endpoint_evidence(self):
        path='wp-content/plugins/a/main.php'
        observation={'operation':'register_rest_route','edge':'REGISTERS','literal':'x/v1','route':'/a','line':1,'endpoints':[{'methods':['GET'],'callback':'read','permission_callback':'allow'},{'methods':None}], 'override':True}
        result=m.build_graph({'source_commit':'a'*40,'gaps':[],'files':[{'path':path,'placement':'wp-content/plugins/a','blob':'b'*40,'observations':[observation]}]},{'components':[]})
        registration=[e for e in result['edges'] if e['relation']=='REGISTERS']
        self.assertEqual([e['target'] for e in registration],['rest_endpoint:GET x/v1/a'])
        self.assertEqual(registration[0]['evidence']['callback_resolution'],'UNVERIFIED')
        self.assertTrue(registration[0]['evidence']['override'])
        self.assertEqual(result['findings'][0]['classification'],'REST_METHOD_UNRESOLVED')
