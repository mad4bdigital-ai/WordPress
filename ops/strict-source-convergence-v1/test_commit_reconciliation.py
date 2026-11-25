import subprocess
import tempfile
import unittest
from pathlib import Path
from commit_reconciliation import inspect, attach_review_records, tree, identity

class LedgerTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.r=Path(self.tmp.name)
        self.g('init','-q')
        self.g('config','user.name','Fixture')
        self.g('config','user.email','fixture@example.invalid')
    def g(self,*args):
        return subprocess.check_output(['git','-C',str(self.r),*args]).decode().strip()
    def commit(self,msg,files):
        for name,value in files.items():
            p=self.r/name
            if value is None:p.unlink()
            else:p.parent.mkdir(parents=True,exist_ok=True);p.write_text(value)
        self.g('add','-A');self.g('commit','-qm',msg)
        return self.g('rev-parse','HEAD')
    def test_observed_history_not_semantic_approval(self):
        base=self.commit('base',{'same':'old','conflict':'base','deleted':'gone'})
        a=self.commit('first',{'same':'intermediate','missing':'recover'})
        b=self.commit('second',{'same':'final','conflict':'legacy','deleted':None,'moved':'identical'})
        self.g('checkout','-q','--detach',base)
        t=self.commit('candidate',{'same':'final','conflict':'new','deleted':None,'elsewhere':'identical','review/archive/missing':'recover'})
        x=inspect(self.r,base,b,t)
        self.assertEqual(x['commit_count'],2)
        self.assertEqual(x['net_path_count'],5)
        self.assertEqual(x['net_paths']['same']['state'],'EXACT_ACTIVE_PATH')
        self.assertEqual(x['net_paths']['deleted']['state'],'EXACT_DELETION')
        self.assertEqual(x['net_paths']['missing']['state'],'RECOVER_REQUIRED')
        self.assertEqual(x['net_paths']['conflict']['state'],'CONFLICT_REVIEW_REQUIRED')
        self.assertEqual(x['net_paths']['moved']['state'],'MOVED_EXACT_REVIEW_REQUIRED')
        self.assertEqual(x['net_paths']['same']['last_legacy_commit'],b)
        self.assertEqual(x['commits'][0]['commit'],a)
        self.assertTrue(x['commits'][0]['paths'][1]['changed_again_in_legacy'])
        self.assertFalse(x['semantic_review_complete'])
        self.assertFalse(x['retirement_authorized'])
    def test_exact_evidence_not_active(self):
        base=self.commit('base',{'one':'x'})
        a=self.commit('review',{'review/fixture':'evidence'})
        x=inspect(self.r,base,a,a)
        self.assertEqual(x['net_paths']['review/fixture']['state'],'EXACT_EVIDENCE_PATH')
        self.assertEqual(x['commits'][0]['state'],'EXACT_ENDPOINT')
        self.assertIsNone(x['commits'][0]['semantic_disposition'])
    def test_intermediate_replacement_not_exact(self):
        base=self.commit('base',{'one':'x'})
        a=self.commit('intermediate',{'one':'y'})
        b=self.commit('replacement',{'one':'z'})
        x=inspect(self.r,base,b,b)
        self.assertEqual(x['commits'][0]['state'],'LEGACY_SUCCESSOR_REVIEW_REQUIRED')
        self.assertEqual(x['commits'][1]['state'],'EXACT_ENDPOINT')

    def test_review_binding_invalidated_when_target_changes(self):
        base=self.commit('base',{'one':'x'})
        a=self.commit('legacy',{'one':'y'})
        b=self.commit('review',{'tests/evidence':'reviewed','one':'z'})
        t=tree(self.r,b)
        record={'contract':'mad4b.commit-reconciliation-review.v1','archive_head':a,'decisions':{a:{
            'disposition':'FUNCTIONALLY_EQUIVALENT','rationale':'Recorded fixture assertion',
            'target_paths':{'one':identity(t['one'])},'evidence_paths':{'tests/evidence':identity(t['tests/evidence'])}}}}
        x=attach_review_records(self.r,inspect(self.r,base,a,b),record)
        self.assertEqual(x['commits'][0]['review_record_state'],'RECORDED_BOUND_REVIEW')
        self.assertFalse(x['retirement_authorized'])
        self.assertFalse(x['semantic_review_complete'])
        c=self.commit('drift',{'one':'changed'})
        x=attach_review_records(self.r,inspect(self.r,base,a,c),record)
        self.assertEqual(x['commits'][0]['review_record_state'],'STALE_TARGET_BINDING')
        self.assertIsNone(x['commits'][0]['semantic_disposition'])
        record['decisions'][a]['target_paths']={}
        with self.assertRaisesRegex(ValueError,'incomplete_review_path_coverage'):
            attach_review_records(self.r,inspect(self.r,base,a,b),record)

    def test_evidence_preservation_separate_from_semantic_review(self):
        base=self.commit('base',{'one':'x'})
        a=self.commit('review',{'review/fixture':'artifact'})
        b=self.commit('mixed',{'review/other':'artifact','one':'changed'})
        x=attach_review_records(self.r,inspect(self.r,base,b,b),
             {'contract':'mad4b.commit-reconciliation-review.v1','archive_head':b,'decisions':{}})
        self.assertEqual(x['evidence_preservation_states']['EXACT_REVIEW_ARTIFACTS_PRESERVED'],1)
        self.assertEqual(x['review_record_states']['UNREVIEWED'],2)
        self.assertEqual(x['commits'][0]['evidence_preservation_state'],'EXACT_REVIEW_ARTIFACTS_PRESERVED')
        self.assertIsNone(x['commits'][0]['semantic_disposition'])
        self.assertFalse(x['retirement_authorized'])

    def test_batch_queue_shared_paths_and_pending_disposition(self):
        base=self.commit('base',{'one':'x','two':'x'})
        a=self.commit('first',{'one':'y'})
        b=self.commit('second',{'one':'z','two':'y'})
        c=self.commit('evidence',{'review/fixture':'evidence'})
        d=self.commit('separate',{'three':'value'})
        self.g('checkout','-q','--detach',base)
        t=self.commit('target',{'one':'new','two':'y','three':'value','review/fixture':'evidence','tests/proof':'fixture'})
        x=attach_review_records(self.r,inspect(self.r,base,d,t),
            {'contract':'mad4b.commit-reconciliation-review.v1','archive_head':d,'decisions':{}})
        q=x['semantic_queue']
        self.assertEqual(q['pending_commit_count'],3)
        self.assertEqual(set(q['groups'][0]['commits']),{a,b})
        self.assertEqual(q['unresolved_divergences'],['one'])
        identities=tree(self.r,t)
        record={'disposition':'CONFLICT','rationale':'Open review',
            'target_paths':{'one':identity(identities['one'])},
            'evidence_paths':{'tests/proof':identity(identities['tests/proof'])}}
        x=attach_review_records(self.r,inspect(self.r,base,d,t),
            {'contract':'mad4b.commit-reconciliation-review.v1','archive_head':d,'decisions':{a:record}})
        self.assertEqual(x['semantic_queue']['pending_commit_count'],3)
        self.assertEqual(x['semantic_queue']['record_covered_divergences'],[])
        self.assertFalse(x['semantic_queue']['retirement_authorized'])

if __name__=='__main__':unittest.main()
