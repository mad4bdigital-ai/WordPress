import json
import pathlib
import subprocess
import sys
import unittest
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))
from architecture_graph import build_graph

class NativePolicyDiscoveryTest(unittest.TestCase):
    def test_dynamic_policy_inventory(self):
        tokenizer=pathlib.Path(__file__).resolve().parents[1]/'architecture_source_tokens.php'
        def evidence(source):
            return json.loads(subprocess.check_output(['php',str(tokenizer)],input=source.encode()))['evidence']
        def file(path,source):
            return {'path':path,'placement':'/'.join(path.split('/')[:3]),'blob':'b'*40,'observations':evidence(source)}
        owner='wp-content/plugins/example/owner.php'
        hook='mad4b/native_future_policy/selection'
        files=[
            file(owner,"<?php function pick($q,$secret){get_option('fixture_option');do_action('"+hook+"',$q,'future_selection.v7',$secret, 'private_payload');do_action('"+hook+"',$q,$secret); }"),
            file('wp-content/plugins/observer/main.php',"<?php add_action('"+hook+"','observe',10,5);"),
            file('wp-content/plugins/example/tests/fixture.php',"<?php do_action('"+hook+"',$q,'fixture_only.v1');"),
            file('wp-content/mu-plugins/duplicate.php',"<?php do_action('"+hook+"',$q,'future_selection.v7');"),
        ]
        r=build_graph({'source_commit':'a'*40,'gaps':[],'files':files},{'components':[{'id':'example','files':[owner]}]})
        groups={x['policy_id']:x for x in r['native_policy_candidates']}
        self.assertEqual(set(groups),{None,'future_selection.v7'})
        v=groups['future_selection.v7']
        self.assertEqual(v['identity_state'],'MULTIPLE_EMISSION_SITES')
        self.assertEqual(len(v['emitters']),2)
        self.assertEqual(len(v['subscribers']),1)
        self.assertIn('release_component:example',v['declared_release_components'])
        self.assertIn('option:fixture_option',[x['target'] for x in v['source_dependency_candidates']])
        self.assertEqual(v['dependency_scope'],'EMITTER_FILE_NOT_CAUSAL')
        self.assertFalse(v['ownership_certified']);self.assertFalse(v['qualification_supported']);self.assertFalse(v['authorizing'])
        self.assertNotIn('private_payload',json.dumps(v))
        self.assertEqual(groups[None]['identity_state'],'UNRESOLVED_DYNAMIC')
        self.assertTrue(any(e['relation']=='EMITS_POLICY_CANDIDATE' for e in r['edges']))
