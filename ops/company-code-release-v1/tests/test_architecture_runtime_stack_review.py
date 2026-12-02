import pathlib,sys,unittest,copy
ROOT=pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
from architecture_runtime_review import normalize_runtime_stacks

class StackReviewTest(unittest.TestCase):
    def packet(self):
        obj={'class':'provider','object_ordinal':1,'object_properties':[{'property':'query','class':'query','object_ordinal':2}],'properties_truncated':False}
        base={'path':'wp-content/plugins/fixture/main.php','blob':'a'*40,'sha256':'b'*64,'declaration_line':1,'receiver':obj}
        return {'contract':'mad4b.native-runtime-stack-observation.v1','hook':'wp_ajax_nopriv_fixture','body_sha256':'c'*64,
          'observed_epoch':100,'truncated':False,'coverage_complete':False,'authorizing':False,'read_only_certified':False,
          'samples':[{'event':'query_execution','coverage_complete':False,'authorizing':False,'native_objects':{'query':{'class':'query','object_ordinal':2,'object_properties':[],'properties_truncated':False}},
          'frames':[{**base,'symbol':'provider::leaf','adjacent_callee':None},{**base,'symbol':'provider::render','adjacent_callee':0}]}]}
    def test_runtime_edges_types_and_privacy(self):
        p=self.packet();p['samples'][0]['frames'][0]['raw_arguments']='secret'
        roots,r=normalize_runtime_stacks([p],[p['hook']]);row=r['operations'][0]
        self.assertEqual(len(roots),2)
        self.assertEqual(row['adjacent_edges'][0]['callee']['symbol'],'provider::leaf')
        self.assertEqual(row['observed_receiver_classes'],2)
        self.assertEqual(row['property_types'][0]['value_class'],'query')
        self.assertNotIn('secret',str(r))
        self.assertFalse(r['authorizing'])
    def test_invalid_adjacency_and_identity(self):
        p=self.packet();p['samples'][0]['frames'][1]['adjacent_callee']=1
        with self.assertRaises(ValueError):normalize_runtime_stacks([p],[p['hook']])
        p=self.packet();p['samples'][0]['native_objects']['query']['class']='wrong'
        with self.assertRaises(ValueError):normalize_runtime_stacks([p],[p['hook']])
        p=self.packet();p['samples'][0]['frames'][0]['path']='wp-content/plugins/../secret.php'
        with self.assertRaises(ValueError):normalize_runtime_stacks([p],[p['hook']])

    def test_focused_review_requires_matching_source(self):
        import tempfile,subprocess
        from architecture_review import focused_review
        from plugin_portability_review import CATALOG
        with tempfile.TemporaryDirectory() as d:
            root=pathlib.Path(d)
            def git(*args):return subprocess.check_output(['git','-C',d,*args],text=True).strip()
            git('init','-q');git('config','user.name','Fixture');git('config','user.email','fixture@example.invalid')
            path='wp-content/plugins/fixture/main.php'
            f=root/path;f.parent.mkdir(parents=True);f.write_text('<?php class Provider { function render(){ $this->leaf(); } function leaf(){ wp_insert_post([]); } }')
            f=root/CATALOG;f.parent.mkdir(parents=True);f.write_text('{"components":[]}')
            git('add','.');git('commit','-qm','fixture');sha=git('rev-parse','HEAD')
            p=self.packet()
            for frame in p['samples'][0]['frames']:frame['blob']=git('rev-parse',sha+':'+path)
            r=focused_review(root,sha,[p['hook']],runtime_stacks=[p])
            self.assertEqual(r['runtime_stack_review']['operations'][0]['observed_callables'],2)
            self.assertEqual(r['ajax_effect_review']['callable_review'][0]['effects'][0]['effect'],'WRITE')
            self.assertFalse(r['transfer_authorized'])
            p['samples'][0]['frames'][0]['blob']='f'*40
            with self.assertRaises(ValueError):focused_review(root,sha,[p['hook']],runtime_stacks=[p])
