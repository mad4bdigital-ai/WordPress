import copy,sys,unittest
from unittest.mock import patch
import subprocess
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
    def tick(self,now=100,apply=True,timers_retired=True,slot_busy=False,resource_ok=True,pending=True,ok=True,asset_budget_ok=True):
        return m.tick(self.state,self.p,pending,now,slot_busy,resource_ok,
                      lambda s:self.saved.append(copy.deepcopy(s)),
                      lambda u:(self.calls.append(u) or ok),apply=apply,timers_retired=timers_retired,asset_budget_ok=asset_budget_ok)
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
    def test_new_environment_queue_entries_get_opportunities(self):
        for env in ('staging','production','development','local'):
            queue={'contract':'mad4b.renderer.remote-qa-queue.v1',
                   'jobs':[{'scope':'fixture:'+env,'path':'/public/'}]}
            state={'contract':m.STATE_CONTRACT,'jobs':{}}
            with patch.object(m,'read_private',side_effect=[queue,state]):
                self.assertTrue(m.renderer_pending(100))
    def test_empty_registered_queue_is_not_dispatched(self):
        queue={'contract':'mad4b.renderer.remote-qa-queue.v1','jobs':[]}
        state={'contract':m.STATE_CONTRACT,'jobs':{}}
        with patch.object(m,'read_private',side_effect=[queue,state]):
            self.assertFalse(m.renderer_pending(100))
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
    def test_asset_ceiling_defers_without_aging_or_saving(self):
        r=self.tick(pending=False,asset_budget_ok=False)
        self.assertEqual(r['state'],'deferred_asset_resource_budget')
        self.assertEqual((self.calls,self.saved),([],[]))
        self.assertEqual(self.state,m.initial())
        self.assertEqual(self.tick(pending=False,asset_budget_ok=True)['unit'],m.ASSET)
    def test_renderer_keeps_its_own_budget(self):
        self.assertEqual(self.tick(asset_budget_ok=False)['unit'],m.RENDERER)
        self.assertEqual(self.tick(now=101,asset_budget_ok=True)['unit'],m.ASSET)
    def test_asset_ceiling_boundary(self):
        for load,expected in [(0,True),(5.59,True),(5.6,False),(7,False),(float('nan'),False),(-1,False)]:
            with patch.object(m.os,'getloadavg',return_value=(load,0,0)):
                self.assertEqual(m.asset_resource_ok(),expected)
    def test_asset_preflight_race_never_starts_service(self):
        with patch.object(m,'retired',return_value=True),patch.object(m,'resource_ok',return_value=True),patch.object(m,'observe_slot',return_value={'slot_busy':False}),patch.object(m,'asset_resource_ok',side_effect=[True,False]),patch.object(m,'workers',return_value=self.p),patch.object(m,'props',return_value={'ExecMainStartTimestampMonotonic':'1'}),patch.object(m.subprocess,'run') as run:
            self.assertEqual(m.execute(m.ASSET),m.PREFLIGHT_DEFERRED)
            run.assert_not_called()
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
        self.p[m.RENDERER].update(ActiveState='failed',Result='exit-code')
        self.assertEqual(self.tick()['unit'],m.ASSET)
        self.assertEqual(self.tick(now=101)['state'],'hold_worker_state')
        self.assertEqual(self.calls,[m.ASSET])
    def test_preflight_race_releases_intent_without_aging(self):
        result=self.tick(ok=m.PREFLIGHT_DEFERRED)
        unit=result['unit']
        self.assertEqual(result['state'],m.PREFLIGHT_DEFERRED)
        self.assertFalse(result['dispatch_attempted'])
        self.assertFalse(result['execution_performed'])
        self.assertIsNone(self.state['inflight'])
        self.assertEqual(self.state['jobs'][unit]['last_attempt'],0)
        self.assertEqual(self.state['jobs'][unit]['due'],100+m.RECHECK_SECONDS)
        self.assertNotEqual(self.tick(now=101)['unit'],unit)
    def test_exact_replacement_binding_and_legacy_compatibility(self):
        self.assertTrue(m.bound_asset_service(self.p[m.ASSET]))
        command='{ path=/usr/bin/python3 ; argv[]=/usr/bin/python3 -B '+m.ASSET_CANDIDATE+' --dispatch ; ignore_errors=no }'
        self.p[m.ASSET]['ExecStart']=command
        self.assertTrue(m.bound_asset_service(self.p[m.ASSET]))
        self.assertEqual(self.tick(pending=False)['unit'],m.ASSET)
        self.assertFalse(m.bound_asset_service(dict(self.p[m.ASSET],ExecStart=command.replace(' --dispatch',' --dispatch --extra'))))
        self.assertFalse(m.bound_asset_service(dict(self.p[m.ASSET],NeedDaemonReload='yes')))

    def test_verified_worker_deferral_retains_fairness_and_cooldown(self):
        r=self.tick(ok=m.WORKER_DEFERRED,pending=False)
        self.assertEqual(r['state'],m.WORKER_DEFERRED)
        self.assertTrue(r['dispatch_attempted'])
        self.assertFalse(r['execution_performed'])
        self.assertEqual(self.state['jobs'][m.ASSET]['last_attempt'],0)
        self.assertEqual(self.state['jobs'][m.ASSET]['due'],130)
        self.assertIsNone(self.state['inflight'])
        self.assertEqual(self.tick(now=101)['unit'],m.RENDERER)

    def test_asset_deferral_requires_bound_exact_worker_marker(self):
        rows=[dict(r,UNIT=m.ASSET) for r in self.journal_pair()]
        marker={'_PID':'42','_UID':'0','_SYSTEMD_UNIT':m.ASSET,
                '_SYSTEMD_INVOCATION_ID':'a'*32,'_BOOT_ID':'b'*32,
                '__MONOTONIC_TIMESTAMP':'150','MESSAGE':'MAD4B_BROWSER_QA_DEFERRED_CPU job=asset-staging'}
        self.assertTrue(m.asset_journal_deferred(rows+[marker],90,210))
        self.assertFalse(m.asset_journal_deferred(rows,90,210))
        self.assertFalse(m.asset_journal_deferred(rows+[marker,marker],90,210))
        self.assertFalse(m.asset_journal_deferred(rows+[marker,dict(marker,MESSAGE='MAD4B_BROWSER_QA_ADMITTED job=asset-staging')],90,210))
        for key,value in [('_UID','1'),('_BOOT_ID','c'*32),('_SYSTEMD_INVOCATION_ID','d'*32),('__MONOTONIC_TIMESTAMP','201'),('MESSAGE','raw output')]:
            self.assertFalse(m.asset_journal_deferred(rows+[dict(marker,**{key:value})],90,210))

    def test_confirmed_failure_isolated_and_persisted(self):
        failed=self.tick(ok=m.WORKER_FAILED)
        unit=failed['unit']
        self.assertEqual(failed['state'],m.WORKER_FAILED)
        self.assertTrue(failed['execution_performed'])
        self.assertTrue(self.state['jobs'][unit]['quarantined'])
        self.assertIsNone(self.state['inflight'])
        self.assertNotEqual(self.tick(now=101)['unit'],unit)
        self.assertNotEqual(self.tick(now=500)['unit'],unit)
    def test_execute_resource_race_never_starts(self):
        with patch.object(m,'retired',return_value=True),patch.object(m,'resource_ok',return_value=False),patch.object(m.subprocess,'run') as run:
            self.assertEqual(m.execute(m.ASSET),m.PREFLIGHT_DEFERRED)
            run.assert_not_called()
    def test_execute_terminal_failure_requires_changed_start(self):
        before={'ExecMainStartTimestampMonotonic':'1'}
        after={'ExecMainStartTimestampMonotonic':'2','ActiveState':'failed','Result':'exit-code'}
        with patch.object(m,'retired',return_value=True),patch.object(m,'resource_ok',return_value=True),patch.object(m,'asset_resource_ok',return_value=True),patch.object(m,'observe_slot',return_value={'slot_busy':False}),patch.object(m,'workers',return_value=self.p),patch.object(m,'props',side_effect=[before,after]),patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],1)):
            self.assertEqual(m.execute(m.ASSET),m.WORKER_FAILED)
        after['ExecMainStartTimestampMonotonic']='1'
        with patch.object(m,'retired',return_value=True),patch.object(m,'resource_ok',return_value=True),patch.object(m,'asset_resource_ok',return_value=True),patch.object(m,'observe_slot',return_value={'slot_busy':False}),patch.object(m,'workers',return_value=self.p),patch.object(m,'props',side_effect=[before,after]),patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],1)):
            self.assertIs(m.execute(m.ASSET),False)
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

    def journal_pair(self):
        common={'_PID':'1','_UID':'0','UNIT':m.RENDERER,'JOB_TYPE':'start',
                'INVOCATION_ID':'a'*32,'_BOOT_ID':'b'*32}
        return [dict(common,__MONOTONIC_TIMESTAMP='100',
                     MESSAGE_ID='7d4958e842da4a758f6c1cdc7b36dcc5'),
                dict(common,__MONOTONIC_TIMESTAMP='200',JOB_RESULT='done',
                     MESSAGE_ID='39f53479d3a045ac8e11786248231fbf')]
    def test_exact_manager_receipt(self):
        self.assertTrue(m.journal_completed(m.RENDERER,self.journal_pair(),90,210))
    def test_journal_rejects_stale_duplicate_and_unbound_records(self):
        rows=self.journal_pair()
        self.assertFalse(m.journal_completed(m.RENDERER,rows,101,210))
        self.assertFalse(m.journal_completed(m.RENDERER,rows+[rows[0]],90,210))
        self.assertFalse(m.journal_completed(m.ASSET,rows,90,210))
        for key,value in [('INVOCATION_ID','c'*32),('_BOOT_ID','d'*32),
                          ('_PID','42'),('JOB_RESULT','failed')]:
            bad=copy.deepcopy(rows);bad[1][key]=value
            self.assertFalse(m.journal_completed(m.RENDERER,bad,90,210))
    def test_late_manager_record_is_reobserved_without_worker_start(self):
        state={'ActiveState':'inactive','Result':'success','ExecMainStartTimestampMonotonic':'0'}
        with patch.object(m,'props',return_value=state),patch.object(m,'retired',return_value=True),patch.object(m.time,'monotonic_ns',side_effect=[205000,455000]),patch.object(m.time,'sleep') as sleep,patch.object(m,'manager_journal_completed',side_effect=[False,True]) as read,patch.object(m.subprocess,'run') as start:
            self.assertTrue(m.settled_manager_completion(m.RENDERER,90,200))
            self.assertEqual(read.call_count,2)
            sleep.assert_called_once_with(0.25)
            start.assert_not_called()

    def test_settlement_is_bounded_and_requires_quiescence(self):
        state={'ActiveState':'inactive','Result':'success','ExecMainStartTimestampMonotonic':'0'}
        with patch.object(m,'props',return_value=state),patch.object(m,'retired',return_value=True),patch.object(m.time,'monotonic_ns',return_value=201000),patch.object(m.time,'sleep'),patch.object(m,'manager_journal_completed',return_value=False) as read:
            self.assertFalse(m.settled_manager_completion(m.RENDERER,90,200))
            self.assertEqual(read.call_count,5)
        with patch.object(m.time,'monotonic_ns',return_value=2_000_201_000),patch.object(m,'manager_journal_completed') as read:
            self.assertFalse(m.settled_manager_completion(m.RENDERER,90,200))
            read.assert_not_called()
        with patch.object(m,'props',return_value=dict(state,ActiveState='activating')),patch.object(m.time,'monotonic_ns',return_value=201000),patch.object(m,'manager_journal_completed') as read:
            self.assertFalse(m.settled_manager_completion(m.RENDERER,90,200))
            read.assert_not_called()

    def test_execute_gc_receipt_and_unknown_outcome(self):
        before={'ExecMainStartTimestampMonotonic':'0'}
        after={'ExecMainStartTimestampMonotonic':'0','ActiveState':'inactive','Result':'success'}
        for valid in (True,False):
            with patch.object(m,'retired',return_value=True),patch.object(m,'resource_ok',return_value=True),patch.object(m,'asset_resource_ok',return_value=True),patch.object(m,'observe_slot',return_value={'slot_busy':False}),patch.object(m,'workers',return_value=self.p),patch.object(m,'props',side_effect=[before,after]),patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],0)),patch.object(m,'settled_manager_completion',return_value=valid) as evidence:
                self.assertIs(m.execute(m.RENDERER),valid)
                evidence.assert_called_once()
    def test_failed_manager_call_not_promoted_by_journal(self):
        before={'ExecMainStartTimestampMonotonic':'0'}
        after={'ExecMainStartTimestampMonotonic':'0','ActiveState':'inactive','Result':'success'}
        with patch.object(m,'retired',return_value=True),patch.object(m,'resource_ok',return_value=True),patch.object(m,'asset_resource_ok',return_value=True),patch.object(m,'observe_slot',return_value={'slot_busy':False}),patch.object(m,'workers',return_value=self.p),patch.object(m,'props',side_effect=[before,after]),patch.object(m.subprocess,'run',return_value=subprocess.CompletedProcess([],1)),patch.object(m,'settled_manager_completion') as evidence:
            self.assertFalse(m.execute(m.RENDERER))
            evidence.assert_not_called()

if __name__=='__main__':unittest.main()
