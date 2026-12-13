import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import staging_fair_dispatch as m
from renderer_queue_observation import SCRIPT
from scheduling_observation import COORDINATOR

class Dispatch(unittest.TestCase):
    def setUp(self):
        base={'LoadState':'loaded','NeedDaemonReload':'no','ActiveState':'inactive','Result':'success','Type':'oneshot'}
        self.p={m.ASSET:dict(base,ExecStart='{ path='+COORDINATOR+' ; argv[]='+COORDINATOR+' asset-staging ; ignore_errors=no }'),
                m.RENDERER:dict(base,ExecStart='{ path=/usr/bin/python3 ; argv[]=/usr/bin/python3 '+SCRIPT+' ; ignore_errors=no }')}
        self.state=m.initial();self.saved=[];self.calls=[]
    def tick(self,now=100,apply=True,timers_retired=True,slot_busy=False,resource_ok=True,pending=True,ok=True):
        return m.tick(self.state,self.p,pending,now,slot_busy,resource_ok,
                      lambda s:self.saved.append(copy.deepcopy(s)),
                      lambda u:(self.calls.append(u) or ok),apply=apply,timers_retired=timers_retired)
    def test_preview_is_inert(self):
        self.assertEqual(self.tick(apply=False)['state'],'ready')
        self.assertEqual((self.calls,self.saved),([],[]))
    def test_retirement_required(self):
        self.assertEqual(self.tick(timers_retired=False)['state'],'hold_original_timers_active')
        self.assertEqual(self.calls,[])
    def test_fair_rotation(self):
        first=self.tick()
        second=self.tick(now=101)
        self.assertEqual(set(self.calls),{m.ASSET,m.RENDERER})
        self.assertNotEqual(first['unit'],second['unit'])
        self.assertEqual(self.tick(now=102)['state'],'idle')
        self.assertFalse(second['certificate_verified'])
    def test_no_pending_renderer(self):
        self.assertEqual(self.tick(pending=False)['unit'],m.ASSET)
    def test_pre_dispatch_persisted(self):
        self.tick()
        self.assertEqual(self.saved[0]['inflight']['unit'],self.calls[0])
        self.assertIsNone(self.saved[-1]['inflight'])
    def test_uncertain_not_replayed(self):
        self.assertEqual(self.tick(ok=False)['state'],'hold_uncertain_dispatch')
        self.assertEqual(self.tick(now=500)['state'],'hold_uncertain_dispatch')
        self.assertEqual(len(self.calls),1)
    def test_resource_gate(self):
        self.assertEqual(self.tick(resource_ok=False)['state'],'deferred_resource_budget')
        self.assertEqual(self.calls,[])
    def test_shared_slot_busy_or_unknown(self):
        for busy in (True,None):
            self.assertEqual(self.tick(slot_busy=busy)['state'],'deferred_shared_slot')
        self.assertEqual(self.calls,[])
    def test_worker_identity_drift(self):
        self.p[m.ASSET]['NeedDaemonReload']='yes'
        self.assertEqual(self.tick()['state'],'hold_worker_identity')
    def test_active_worker_not_dispatched(self):
        self.p[m.RENDERER]['ActiveState']='activating'
        self.assertEqual(self.tick()['state'],'hold_worker_state')
    def test_failed_worker_not_replayed(self):
        self.p[m.RENDERER]['Result']='exit-code'
        self.assertEqual(self.tick()['state'],'hold_worker_state')
    def test_oldest_attempt_wins(self):
        self.state['jobs']={m.ASSET:{'last_attempt':30,'due':70},m.RENDERER:{'last_attempt':20,'due':80}}
        self.assertEqual(self.tick()['unit'],m.RENDERER)

    def test_completion_based_cadence(self):
        result=m.tick(self.state,self.p,True,100,False,True,lambda s:None,
                      lambda u:True,apply=True,timers_retired=True,clock=lambda:300)
        self.assertEqual(self.state['jobs'][result['unit']]['due'],300+m.INTERVALS[result['unit']])
    def test_uncertain_execution_not_claimed(self):
        result=self.tick(ok=False)
        self.assertTrue(result['dispatch_attempted'])
        self.assertIsNone(result['execution_performed'])

if __name__=='__main__':unittest.main()
