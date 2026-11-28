import datetime,importlib.util,json,pathlib,subprocess,tempfile,time,unittest
from types import SimpleNamespace
spec=importlib.util.spec_from_file_location('refresh',pathlib.Path(__file__).resolve().parents[1]/'company-reconcile-inventory-refresh-v1.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class FleetTests(unittest.TestCase):
    def fixture(self):
        return {'contract':'mad4b.company-release-reconciliation-fleet.v1','state':'FLEET_OBSERVATION_COMPLETE',
            'observed_epoch':int(time.time()),'read_only':True,'authorizing':False,'mutation_performed':False,
            'targets':[{'company':'example','environment':'production','site_uuid':'11111111-1111-4111-8111-111111111111',
              'canonical_origin':'https://example.test','state':'ORIGINAL_PREFLIGHT_OBSERVED','assessment':{
                'contract':'mad4b.company-release-reconciliation.v1','authorizing':False,'execution_authorized':False,
                'mutation_performed':False,'automatic_retry_after_denial':False}}]}
    def run_fixture(self,doc,scope=(),rc=0):
        calls=[]
        def runner(cmd,**kwargs):
            calls.append((cmd,kwargs));return SimpleNamespace(returncode=rc,stdout=json.dumps(doc))
        r=m.observe_release_reconciliation(*scope,runner=runner,resolve=lambda:'fixture')
        return r,calls
    def test_one_original_cli(self):
        d=self.fixture();r,c=self.run_fixture(d)
        self.assertEqual(r,d);self.assertEqual(len(c),1)
        self.assertEqual(c[0][0][-2:],['mad4b','company-reconcile-operations-fleet'])
        self.assertEqual(c[0][1]['timeout'],40)
    def test_exact_scope(self):
        r,c=self.run_fixture(self.fixture(),('example','production'))
        self.assertEqual(r['state'],'FLEET_OBSERVATION_COMPLETE');self.assertEqual(c[0][0][-2:],['example','production'])
        self.assertEqual(self.run_fixture(self.fixture(),('example','staging'))[0]['state'],'DEFERRED')
    def test_busy(self):
        r,c=self.run_fixture(self.fixture(),rc=75)
        self.assertEqual(r['state'],'DEFERRED');self.assertEqual(len(c),1);self.assertFalse(r['authorizing'])
    def test_timeout(self):
        def runner(*a,**k):raise subprocess.TimeoutExpired('fixture',40)
        self.assertEqual(m.observe_release_reconciliation(runner=runner,resolve=lambda:'fixture')['state'],'DEFERRED')
    def test_future_and_stale(self):
        for delta in (-121,30):
            d=self.fixture();d['observed_epoch']+=delta
            self.assertEqual(self.run_fixture(d)[0]['state'],'DEFERRED')
    def test_duplicate_and_authority(self):
        d=self.fixture();d['targets']*=2
        self.assertEqual(self.run_fixture(d)[0]['state'],'DEFERRED')
        for key in ('authorizing','execution_authorized','automatic_retry_after_denial','mutation_performed'):
            d=self.fixture();d['targets'][0]['assessment'][key]=True
            self.assertEqual(self.run_fixture(d)[0]['state'],'DEFERRED')
    def test_explicit_deferred(self):
        d=self.fixture();d['targets'][0].update(state='DEFERRED_BUDGET',assessment=None)
        self.assertEqual(self.run_fixture(d)[0],d)
    def test_wrong_identity(self):
        d=self.fixture();d['targets'][0]['site_uuid']='invalid'
        self.assertEqual(self.run_fixture(d)[0]['state'],'DEFERRED')
    def test_invalid_selector(self):
        r,c=self.run_fixture(self.fixture(),('example',''))
        self.assertEqual(r['state'],'DEFERRED');self.assertEqual(c,[])
    def test_original_worker_observation(self):
        with tempfile.TemporaryDirectory() as td:
            root=pathlib.Path(td);keeper=root/'keeper.py';keeper.write_text('# fixture')
            recovery=root/'recovery.json';now=datetime.datetime.now(datetime.timezone.utc)
            report={'contract':'mad4b.original-authority-auto-recovery.v1','state':'AUTOMATIC_ORIGINAL_AUTHORITY_CYCLE_COMPLETE',
              'observed_utc':now.isoformat(),'target_count':1,'native_job_dispatched':False,
              'production_content_mutated':False,'no_owner_impersonation':True,'no_new_host_scope_issued':True,
              'targets':{'example:production':{'state':'AMBIGUOUS_PREVIOUS_ISSUER_ATTEMPT_HOLD',
                'native_job_executed':False,'production_content_mutated':False}}}
            recovery.write_text(json.dumps(report));calls=[]
            def runner(cmd,**kw):
                calls.append(cmd);return SimpleNamespace(returncode=0,stdout=json.dumps({
                  'contract':'mad4b.original312.adaptive-renewal.v1','state':'REFRESH_DUE','refresh_due':True,
                  'eligible_scopes':2,'jobs_created':0,'grants_created':0,'tenant_mutated':False}))
            r=m.existing_authority_workers(now=now,runner=runner,keeper=keeper,recovery=recovery)
            self.assertEqual(calls[0][-1],'--check-only');self.assertEqual(len(calls),1)
            self.assertEqual(r['original312']['state'],'REFRESH_DUE')
            hold=r['original305']['scopes']['example:production']
            self.assertTrue(hold['pending_issuer_hold']);self.assertTrue(hold['exact_site_uuid_not_proven_by_this_report'])
            self.assertFalse(r['worker_started']);self.assertFalse(r['authorizing'])
            report['observed_utc']=(now-datetime.timedelta(hours=1)).isoformat();recovery.write_text(json.dumps(report))
            self.assertEqual(m.existing_authority_workers(now=now,runner=runner,keeper=keeper,recovery=recovery)['original305']['state'],'NOT_OBSERVED')
            keeper.chmod(0o666);calls.clear()
            self.assertEqual(m.existing_authority_workers(now=now,runner=runner,keeper=keeper,recovery=recovery)['original312']['state'],'NOT_OBSERVED')
            self.assertEqual(calls,[])
if __name__=='__main__':unittest.main()
