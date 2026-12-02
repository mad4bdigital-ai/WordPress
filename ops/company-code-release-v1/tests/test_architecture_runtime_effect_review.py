import pathlib,sys,unittest,copy
ROOT=pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
from architecture_runtime_review import normalize_runtime_effects,reconcile_runtime_effect_candidates

class EffectsReviewTest(unittest.TestCase):
    def packet(self):
        return {'contract':'mad4b.native-runtime-effect-observation.v1','hook':'wp_ajax_nopriv_fixture',
          'body_sha256':'a'*64,'observed_epoch':100,'coverage_complete':False,'authorizing':False,'read_only_certified':False,
          'sql':{'total':3,'truncated':False,'lane':'wpdb_post_driver_log','certifies_commit':False,'groups':[
          {'kind':'READ_VERB','driver_result':'RESULT','count':2,'source':None},
          {'kind':'MUTATION_VERB','driver_result':'SUCCESS_FLAG','count':1,'source':{'path':'wp-content/plugins/fixture/main.php','blob':'a'*40,'symbol':'provider::render','private':'not-exported'}}]},
          'hooks':{'before':10,'after':11,'added':2,'removed':1,'changed':1,'complete':True,'certifies_full_history':False}}
    def test_conservation_and_separate_lexical_evidence(self):
        p=self.packet();roots,r=normalize_runtime_effects([p],[p['hook']])
        self.assertEqual(len(roots),1)
        row=r['operations'][0]
        self.assertEqual(row['sql_counts'],{'READ_VERB':2,'MUTATION_VERB':1})
        self.assertFalse(row['certifies_commit'])
        self.assertNotIn('not-exported',str(r))
        static={'callable_review':[{'hook':p['hook'],'effects':[{'path':roots[0]['path'],'caller':'provider::render','effect':'SQL_WRITE_CANDIDATE'}]}]}
        merged=reconcile_runtime_effect_candidates(static,r)
        self.assertEqual(merged['operations'][0]['sql_groups'][1]['lexical_effect_candidates'],['SQL_WRITE_CANDIDATE'])
        self.assertFalse(merged['operations'][0]['sql_groups'][1]['certifies_exact_callsite'])
    def test_impossible_counts_and_claims_rejected(self):
        for patch in [{'total':2},{'total':4},{'certifies_commit':True}]:
            p=self.packet();p['sql'].update(patch)
            with self.assertRaises(ValueError):normalize_runtime_effects([p],[p['hook']])
        p=self.packet();p['hooks']['after']=10
        with self.assertRaises(ValueError):normalize_runtime_effects([p],[p['hook']])
        p=self.packet();p['sql']['groups'].append(p['sql']['groups'][0])
        with self.assertRaises(ValueError):normalize_runtime_effects([p],[p['hook']])
    def test_truncated_counts_are_not_coverage(self):
        p=self.packet();p['sql']['total']=4;p['sql']['truncated']=True
        _,r=normalize_runtime_effects([p],[p['hook']])
        self.assertTrue(r['operations'][0]['sql_truncated'])
        self.assertFalse(r['coverage_complete'])

    def test_unified_effect_summary_never_authorizes(self):
        p=self.packet();_,r=normalize_runtime_effects([p],[p['hook']])
        summary=r['operations'][0]['effect_summary']
        self.assertEqual(summary['review_state'],'REVIEW_EFFECTS')
        self.assertEqual(summary['channels']['database']['state'],'EFFECT_CANDIDATE_OBSERVED')
        self.assertEqual(summary['channels']['filesystem']['state'],'UNRESOLVED')
        self.assertFalse(summary['automatic_execution_eligible'])
        p['sql']['groups']=p['sql']['groups'][:1];p['sql']['total']=2
        p['hooks'].update(before=10,after=10,added=0,removed=0,changed=0)
        _,r=normalize_runtime_effects([p],[p['hook']])
        summary=r['operations'][0]['effect_summary']
        self.assertEqual(summary['review_state'],'INSUFFICIENT_EFFECT_COVERAGE')
        self.assertFalse(summary['read_only_certified'])
