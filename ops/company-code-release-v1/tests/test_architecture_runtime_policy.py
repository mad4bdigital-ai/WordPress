import copy
import pathlib
import sys
import unittest
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))
from architecture_runtime_review import reconcile_runtime_policies

class RuntimePolicyTest(unittest.TestCase):
    def setUp(self):
        self.site={'path':'wp-content/plugins/example/owner.php','blob':'b'*40,'line':7,'placement':'wp-content/plugins/example','api_binding':'LEXICAL_GLOBAL_CANDIDATE'}
        self.hook='mad4b/native_future_policy/selection'
        self.graph={'source_commit':'a'*40,'native_policy_candidates':[{'hook':self.hook,'policy_id':'future_selection.v7','emitters':[self.site]}]}
        self.event={'ordinal':1,'hook':self.hook,'policy_id':'future_selection.v7','object_ordinal':1,'object_class':'wp_query',
                    'source':{k:self.site[k] for k in ('path','blob','line')}|{'sha256':'c'*64},'private':'fixture secret'}
        self.packet={'contract':'mad4b.native-policy-runtime-observation.v1','events':[self.event],'unresolved':0,'truncated':False,'coverage_complete':False,'ownership_certified':False,'authorizing':False}
    def report(self):
        return reconcile_runtime_policies(self.graph,[self.packet])
    def state(self):
        return self.report()['observations'][0]['events'][0]['state']
    def test_match_and_drift(self):
        self.assertEqual(self.state(),'EMITTER_SITE_MATCH')
        self.assertNotIn('fixture secret',str(self.report()))
        self.assertFalse(self.report()['ownership_certified'])
        self.event['source']['blob']='d'*40
        self.assertEqual(self.state(),'SOURCE_DRIFT_OR_UNRESOLVED_BINDING')
        self.event['source']['line']=8
        self.assertEqual(self.state(),'NO_STATIC_EMISSION_SITE')
    def test_ambiguous_and_unresolved(self):
        self.graph['native_policy_candidates'][0]['emitters'].append(copy.deepcopy(self.site))
        self.assertEqual(self.state(),'AMBIGUOUS_EMISSION_SITE')
        self.graph['native_policy_candidates'][0]['emitters']=[self.site]
        self.site['api_binding']='UNRESOLVED'
        self.assertEqual(self.state(),'SOURCE_DRIFT_OR_UNRESOLVED_BINDING')
    def test_reject_invalid_identity_and_authority(self):
        duplicate=copy.deepcopy(self.event);duplicate['ordinal']=2;duplicate['object_class']='wp_term_query'
        self.packet['events'].append(duplicate)
        with self.assertRaises(ValueError):self.report()
        self.packet['events'].pop()
        self.packet['authorizing']=True
        with self.assertRaises(ValueError):self.report()
