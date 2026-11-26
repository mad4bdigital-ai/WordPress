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

class DirectWorker(unittest.TestCase):
 def setUp(self):
  self.path='/opt/mad4b-company-provisioning/fixture/run.sh'
  self.unit='mad4b-fixture.service'
  self.props={'LoadState':'loaded','NeedDaemonReload':'no','ExecStart':'{ path='+self.path+' ; argv[]='+self.path+' ; ignore_errors=no }'}
  self.raw=b"exec 8>/run/lock/mad4b-native-lazy-browser-global.lock\nif ! flock -n 8;then echo 'SKIP: another governed browser audit owns the shared lock';exit 0;fi\n"
 def test_direct_path_and_literal_declaration(self):
  from scheduling_observation import direct_worker_path,direct_lock_declaration
  self.assertEqual(direct_worker_path(self.props),self.path)
  self.assertTrue(direct_lock_declaration(self.raw))
  self.assertFalse(direct_lock_declaration(b'# '+self.raw))
  self.assertFalse(direct_lock_declaration(self.raw.replace(b'flock -n 8',b'flock -n 9')))
 def test_unbound_command(self):
  from scheduling_observation import direct_worker_path
  self.assertIsNone(direct_worker_path(dict(self.props,NeedDaemonReload='yes')))
  self.assertIsNone(direct_worker_path(dict(self.props,ExecStart=self.props['ExecStart'].replace('argv[]='+self.path,'argv[]='+self.path+' extra'))))
 def test_skip_not_success(self):
  from scheduling_observation import direct_observation,DIRECT_SKIP
  events=[{'_SYSTEMD_UNIT':self.unit,'MESSAGE':DIRECT_SKIP,'__REALTIME_TIMESTAMP':'90000000'},
          {'_SYSTEMD_UNIT':'other.service','MESSAGE':DIRECT_SKIP,'__REALTIME_TIMESTAMP':'91000000'}]
  rows=direct_observation([{'activates':self.unit,'unit':'mad4b-fixture.timer'}],{self.unit:self.props},{self.unit:events},{self.path:self.raw},100)
  self.assertEqual(len(rows),1)
  self.assertEqual(rows[0]['observed_lock_skips'],1)
  self.assertIsNone(rows[0]['last_verified_at'])
  self.assertFalse(rows[0]['execution_authorized'])
