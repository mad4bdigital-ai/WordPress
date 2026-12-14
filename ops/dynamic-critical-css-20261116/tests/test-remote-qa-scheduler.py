import importlib.util,subprocess,unittest
from pathlib import Path
p=Path(__file__).resolve().parents[1]/'renderer-remote-qa-scheduler.py'
s=importlib.util.spec_from_file_location('scheduler',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class Scheduler(unittest.TestCase):
    def setUp(self):
        self.queue={'contract':m.CONTRACT,'jobs':[{'scope':'fixture-a:staging','path':'/a/'},{'scope':'fixture-b:staging','path':'/b/'}]}
        self.state={'contract':'mad4b.renderer.remote-qa-scheduler.v1','jobs':{}}
        self.calls=[];self.saved=[]
    def tick(self,now=100,allowed=True,outcome='checkpoint_ready'):
        def execute(job):
            self.calls.append(job)
            return dict(job,qa_state=outcome,publication_authorized=False)
        return m.tick(self.queue,self.state,lambda s:self.saved.append(True),lambda:(allowed,'fixture_budget'),execute,now)
    def test_one_stage_and_fairness(self):
        self.assertEqual(self.tick()['state'],'ready');self.assertEqual(len(self.calls),1)
        self.assertEqual(self.tick(now=101)['state'],'ready');self.assertNotEqual(self.calls[0],self.calls[1])
        self.assertEqual(self.tick(now=102)['state'],'idle')
    def test_global_pressure_no_dispatch(self):
        self.assertEqual(self.tick(allowed=False)['state'],'deferred_resource_budget');self.assertEqual(self.calls,[]);self.assertEqual(self.saved,[])
    def test_deferred_backoff(self):
        self.tick(outcome='deferred_browser_busy')
        record=next(r for r in self.state['jobs'].values() if r['status']=='deferred')
        self.assertEqual(record['due'],160);self.assertEqual(record['deferrals'],1)
    def test_slow_resource_deferral_gets_full_cooldown_after_completion(self):
        self.queue['jobs']=self.queue['jobs'][:1]
        def execute(job):
            return dict(job,qa_state='deferred_resource_budget',publication_authorized=False)
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100,clock=lambda:195)
        row=next(iter(self.state['jobs'].values()))
        self.assertEqual((row['last_attempt'],row['last_finished_at'],row['due']),(100,195,255))
        self.assertEqual((r['finished_at'],r['retry_due_at']),(195,255))
        self.assertEqual(self.tick(now=254)['state'],'idle')

    def test_source_timeout_cooldown_after_completion(self):
        self.queue['jobs']=self.queue['jobs'][:1]
        def execute(job):
            return dict(job,qa_state='deferred_source_timeout',publication_authorized=False,
                chromium_executed=False,mutation_performed=False,preparation_phase='source',
                preparation_reason='PREPARATION_TIMEOUT')
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100,clock=lambda:165)
        row=next(iter(self.state['jobs'].values()))
        self.assertEqual((r['retry_due_at'],row['last_attempt'],row['source_timeout_streak']),(285,100,1))

    def test_checkpoint_cadence_and_backwards_clock(self):
        def execute(job):
            return dict(job,qa_state='checkpoint_ready',publication_authorized=False)
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100,clock=lambda:460)
        self.assertEqual((r['finished_at'],r['retry_due_at']),(460,520))
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,101,clock=lambda:99)
        self.assertEqual((r['finished_at'],r['retry_due_at']),(101,161))

    def test_uncertain_dispatch_does_not_claim_completion(self):
        def execute(job):raise subprocess.TimeoutExpired('fixture',1100)
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100,clock=lambda:1200)
        self.assertEqual(r['state'],'hold_uncertain_dispatch')
        self.assertNotIn('last_finished_at',next(r for r in self.state['jobs'].values() if r['status']=='hold_uncertain_dispatch'))
        self.assertNotIn('retry_due_at',r)

    def test_bound_source_busy_defers(self):
        def execute(job):
            return dict(job,qa_state='deferred_source_busy',publication_authorized=False,
                chromium_executed=False,mutation_performed=False,preparation_phase='source',
                preparation_reason='WPCLI_SOURCE_BUSY')
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100)
        self.assertEqual(r['state'],'deferred')
        self.assertEqual(r['preparation_reason'],'WPCLI_SOURCE_BUSY')

    def test_unproven_source_busy_is_not_retried(self):
        self.assertEqual(self.tick(outcome='deferred_source_busy')['state'],'hold_receipt_identity')

    def test_source_hold_preserves_diagnostic(self):
        def execute(job):
            return dict(job,qa_state='hold_source_preparation',publication_authorized=False,
                chromium_executed=False,mutation_performed=False,preparation_phase='source',
                preparation_reason='REMOTE_CATALOG_CHANGED')
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100)
        self.assertEqual(r['state'],'hold_diagnostic')
        self.assertEqual(r['preparation_reason'],'REMOTE_CATALOG_CHANGED')

    def test_timeout_telemetry_allowlist_and_no_stale_diagnostics(self):
        self.queue['jobs']=self.queue['jobs'][:1]
        def run(phase,elapsed,now):
            def execute(job):
                return dict(job,qa_state='deferred_source_timeout',publication_authorized=False,
                    chromium_executed=False,mutation_performed=False,preparation_phase='source',
                    preparation_reason='PREPARATION_TIMEOUT',source_timeout_phase=phase,
                    source_timeout_elapsed_ms=elapsed)
            return m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,now)
        r=run('css_batch_second',45000,100)
        self.assertEqual(r['source_timeout_elapsed_ms'],45000)
        row=next(iter(self.state['jobs'].values()))
        self.assertEqual(row['source_timeout_phase'],'css_batch_second')
        r=run('raw private data',-1,220)
        self.assertEqual(r['state'],'deferred')
        self.assertNotIn('source_timeout_phase',r)
        self.assertNotIn('source_timeout_phase',row)
        self.assertNotIn('source_timeout_elapsed_ms',row)
    def test_source_timeout_bounded_retries_and_capacity_does_not_reset(self):
        self.queue['jobs']=self.queue['jobs'][:1]
        def timeout(job):
            return dict(job,qa_state='deferred_source_timeout',publication_authorized=False,
                chromium_executed=False,mutation_performed=False,preparation_phase='source',
                preparation_reason='PREPARATION_TIMEOUT')
        def run(now):
            return m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),timeout,now)
        r=run(100)
        record=next(iter(self.state['jobs'].values()))
        self.assertEqual((r['state'],record['due'],r['source_timeout_streak']),('deferred',220,1))
        self.assertEqual(run(219)['state'],'idle')
        self.tick(now=220,outcome='deferred_browser_busy')
        self.assertEqual(record['source_timeout_streak'],1)
        now=record['due']
        self.assertEqual(run(now)['source_timeout_streak'],2)
        self.assertEqual(record['due'],now+240)
        now=record['due']
        self.assertEqual(run(now)['source_timeout_streak'],3)
        self.assertEqual(record['due'],now+480)
        r=run(record['due'])
        self.assertEqual(r['state'],'hold_diagnostic')
        self.assertEqual(r['reason'],'source_timeout_retry_exhausted')
        self.assertEqual(run(9999)['state'],'idle')

    def test_source_timeout_receipt_must_prove_no_browser(self):
        self.assertEqual(self.tick(outcome='deferred_source_timeout')['state'],'hold_receipt_identity')
        self.state['jobs']={}
        def invalid(job):
            return dict(job,qa_state='deferred_source_timeout',publication_authorized=False,
                chromium_executed=True,mutation_performed=False,preparation_phase='source',
                preparation_reason='PREPARATION_TIMEOUT')
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),invalid,100)
        self.assertEqual(r['state'],'hold_receipt_identity')

    def test_checkpoint_success_resets_timeout_budget(self):
        self.queue['jobs']=self.queue['jobs'][:1]
        def timeout(job):
            return dict(job,qa_state='deferred_source_timeout',publication_authorized=False,
                chromium_executed=False,mutation_performed=False,preparation_phase='source',
                preparation_reason='PREPARATION_TIMEOUT')
        m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),timeout,100)
        record=next(iter(self.state['jobs'].values()))
        self.tick(now=220)
        self.assertNotIn('source_timeout_streak',record)
        self.assertEqual(record['status'],'ready')

    def test_done_not_repeated(self):
        self.tick(outcome=m.DONE);self.tick(now=101,outcome=m.DONE);self.assertEqual(self.tick(now=999)['state'],'idle')
    def test_hold_not_repeated(self):
        self.tick(outcome='hold_browser_stage');self.tick(now=101,outcome='hold_browser_stage')
        self.assertEqual(self.tick(now=999)['state'],'idle')
    def test_uncertain_dispatch(self):
        key=next(iter(m.jobs(self.queue)));self.state['jobs'][key]={'status':'dispatching','due':0,'last_attempt':99,'deferrals':0}
        self.tick();self.assertEqual(self.state['jobs'][key]['status'],'hold_uncertain_dispatch');self.assertEqual(len(self.calls),1)
    def test_timeout(self):
        def bad(_):raise subprocess.TimeoutExpired('fixture',1)
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),bad,100)
        self.assertEqual(r['state'],'hold_uncertain_dispatch')
    def test_foreign_receipt(self):
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),lambda _:dict(scope='other:staging',path='/a/',qa_state=m.DONE,publication_authorized=False),100)
        self.assertEqual(r['state'],'hold_receipt_identity')
    def test_unknown_and_private_denied(self):
        for scope,path in [('fixture-a:unknown','/a/'),('fixture-a:staging','/checkout/')]:
            self.queue['jobs']=[dict(scope=scope,path=path)]
            with self.assertRaises(ValueError):m.jobs(self.queue)
    def test_registered_environment_parity(self):
        keys=set()
        for env in ('staging','production','development','local'):
            self.queue['jobs']=[dict(scope='fixture-a:'+env,path='/a/')]
            self.state['jobs']={}
            self.assertEqual(self.tick()['state'],'ready')
            self.assertEqual(self.calls[-1]['scope'],'fixture-a:'+env)
            keys.update(self.state['jobs'])
        self.assertEqual(len(keys),4)
    def test_duplicate_denied(self):
        self.queue['jobs'].append(self.queue['jobs'][0])
        with self.assertRaisesRegex(ValueError,'DUPLICATE'):m.jobs(self.queue)

    def test_failure_summary_is_bound_to_job(self):
        def execute(job):
            failure=dict(job,contract='mad4b.renderer.browser-failure.v1',publication_authorized=False,
                receipt_file='failure-'+'a'*64+'.json',codes=['browser_launch_error'],exit_code=4)
            return dict(job,publication_authorized=False,qa_state='hold_browser_stage',failure=failure)
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100)
        self.assertEqual(r['failure_codes'],['browser_launch_error'])
        self.assertEqual(r['failure_exit_code'],4)
        self.assertEqual(r['state'],'hold_diagnostic')
        record=next(v for v in self.state['jobs'].values() if v['status']=='hold_diagnostic')
        self.assertEqual(record['failure_receipt'],r['failure_receipt'])
    def test_foreign_failure_summary_is_not_persisted(self):
        def execute(job):
            return dict(job,publication_authorized=False,qa_state='hold_browser_stage',
                failure=dict(scope='foreign:staging',path=job['path'],contract='mad4b.renderer.browser-failure.v1',
                    publication_authorized=False,receipt_file='failure-'+'a'*64+'.json',codes=['browser_launch_error'],exit_code=4))
        r=m.tick(self.queue,self.state,lambda _:None,lambda:(True,''),execute,100)
        self.assertNotIn('failure_codes',r)
if __name__=='__main__':unittest.main()
