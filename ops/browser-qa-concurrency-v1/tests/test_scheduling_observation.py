import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from scheduling_observation import COORDINATOR,coordinator_job,journal_summary,observation
from scheduling_review import review

class Observation(unittest.TestCase):
 def setUp(self):
  self.unit='mad4b-fixture.service';self.job='fixture'
  self.p={'LoadState':'loaded','NeedDaemonReload':'no','ExecStart':'{ path='+COORDINATOR+' ; argv[]='+COORDINATOR+' fixture ; ignore_errors=no }','Result':'success','ActiveState':'inactive'}
 def event(self,t,state,unit=None,job=None):
  return {'_SYSTEMD_UNIT':unit or self.unit,'__REALTIME_TIMESTAMP':str(t*1000000),'MESSAGE':'MAD4B_BROWSER_QA_'+state+' job='+(job or self.job)}
 def test_exact_argv(self):
  self.assertEqual(coordinator_job(self.p),'fixture')
  self.assertIsNone(coordinator_job(dict(self.p,ExecStart=self.p['ExecStart'].replace(' fixture ;',' fixture extra ;'))))
 def test_pending_reload(self):
  self.assertIsNone(coordinator_job(dict(self.p,NeedDaemonReload='yes')))
 def test_journal_exact_binding(self):
  e=[self.event(90,'DEFERRED_LOCK'),self.event(80,'ADMITTED'),self.event(70,'DEFERRED_LOCK'),self.event(95,'ADMITTED',unit='other.service'),self.event(96,'ADMITTED',job='other'),self.event(110,'ADMITTED')]
  r=journal_summary(e,self.unit,self.job,100,0)
  self.assertEqual((r['admitted_count'],r['deferred_count'],r['deferred_since_last_admission'],r['first_observed_pending_deferral_at']),(1,2,1,90))
  self.assertIsNone(r['verified_at'])
 def test_projection_preserves_unknown(self):
  r=observation([{'activates':self.unit,'unit':'mad4b-fixture.timer','next':110000000}],{self.unit:self.p},{self.unit:[self.event(80,'DEFERRED_LOCK')]},100,1)
  self.assertEqual(r['observed_job_count'],1)
  self.assertEqual(r['jobs'][0]['backlog_review_at'],80)
  self.assertEqual(r['review']['jobs'][0]['state'],'SOURCE_REVIEW_REQUIRED')
  self.assertEqual(r['review']['recommended_review_order'],[])
  self.assertFalse(r['slot_observed'])
 def test_slot_unknown_never_ready(self):
  j=dict(id='fixture',due_at=90,last_verified_at=None,evidence_valid_until=None,deferred_count=0,source_state='observed_match')
  self.assertEqual(review([j],100,slot_busy=None,load=1)['jobs'][0]['state'],'SHARED_SLOT_UNOBSERVED')
 def test_no_timer_no_assumption(self):
  self.assertEqual(observation([],{}, {},100,1)['observed_job_count'],0)
