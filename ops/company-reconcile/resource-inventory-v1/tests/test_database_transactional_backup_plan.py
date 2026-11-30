import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_transactional_backup_plan import plan,candidate
class BackupPlanTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture','environment':'staging','site_uuid':'site','canonical_origin':'https://fixture.test','coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,'read_only':True,'authorization_created':False,'native_execution_performed':False}
        row={'engine':'InnoDB','state':'INNODB_SNAPSHOT_CANDIDATE','declared_references':[],'metadata_sha256':'d'*64,'row_capture_authorized':False}
        self.r={'contract':'mad4b.database.transactional-readiness-review.v1','target':self.i,'authorizing':False,'mutation_performed':False,'live_rows_captured':False,'snapshot_sha256':'e'*64,'observed_tables':2,'tables':[dict(row,table='a'),dict(row,table='b')]}
    def run_plan(self,names=None,budget=30):return plan(self.i,self.t,self.r,['a','b'] if names is None else names,budget)
    def test_exact_plan_and_descriptor_are_non_authorizing(self):
        p=self.run_plan();self.assertEqual(p['table_count'],2);self.assertFalse(p['execution_authorized']);self.assertTrue(p['instance_wide_fence_required'])
        self.assertFalse(candidate(p,'f'*64)['execution_enabled'])
    def test_scope(self):
        for names in ([],['a','a'],['unknown'],['a;drop']):
            with self.assertRaises(ValueError):self.run_plan(names)
    def test_dependency(self):
        self.r['tables'][0]['declared_references']=['b']
        with self.assertRaises(ValueError):self.run_plan(['a'])
    def test_mixed_engine(self):
        self.r['tables'][0]['engine']='MyISAM'
        with self.assertRaises(ValueError):self.run_plan()
    def test_changed_binding(self):
        self.t['site_uuid']='wrong'
        with self.assertRaises(ValueError):self.run_plan()
    def test_budget(self):
        for b in (0,-1,float('inf'),True):
            with self.assertRaises(ValueError):self.run_plan(budget=b)
    def test_duplicate_inventory(self):
        self.r['tables'].append(copy.deepcopy(self.r['tables'][0]))
        with self.assertRaises(ValueError):self.run_plan()
    def test_large_scope_no_fixed_total_count(self):
        row=self.r['tables'][0]
        self.r['tables']=[dict(row,table='t%d'%i) for i in range(1200)];self.r['observed_tables']=1200
        self.assertEqual(self.run_plan([r['table'] for r in self.r['tables']])['table_count'],1200)
    def test_plan_digest_changes_with_scope(self):
        self.assertNotEqual(candidate(self.run_plan(['a']),'f'*64)['payload_sha256'],candidate(self.run_plan(['b']),'f'*64)['payload_sha256'])


    def test_review_event_from_original_planner(self):
        import os,tempfile
        sys.path.insert(0,str(Path(__file__).resolve().parents[3]/'dynamic-operation-registry-v1'))
        import catalog_observation as catalog
        from registry import Registry
        from database_backup_review_bundle import plan_review
        parent=Path(__file__).resolve().parent
        if os.geteuid()!=0:
            self.skipTest('protected root-owned review fixture required')
        try:
            catalog._review_directory(parent)
        except (OSError,ValueError):
            self.skipTest('protected test directory required')
        # Descriptor validation only; no enrollment or runtime authority.
        reg=Registry.__new__(Registry);reg.manifests={}
        with tempfile.TemporaryDirectory(dir=parent) as dest:
            directory=Path(dest)
            first=plan_review(self.i,self.t,self.r,['a','b'],30,reg,directory)
            self.assertEqual(first['reviewed_plan'],self.run_plan())
            self.assertEqual(first['catalog_handoff']['state'],'REVIEW_BUNDLE_PREPARED')
            repeat=plan_review(self.i,self.t,self.r,['a','b'],30,reg,directory)
            self.assertEqual(repeat['catalog_handoff']['state'],'EXACT_REVIEW_ALREADY_PRESENT')
            self.assertEqual(first['catalog_handoff']['candidate_sha256'],repeat['catalog_handoff']['candidate_sha256'])
            with self.assertRaisesRegex(ValueError,'BACKUP_REVIEW_EVENT_CONFLICT'):
                plan_review(self.i,self.t,self.r,['a'],30,reg,directory)
            self.assertEqual(catalog.reviewed_candidate_source(reg,directory)['rows'][0]['candidate_sha256'],
                first['catalog_handoff']['candidate_sha256'])
            self.assertFalse(repeat['catalog_handoff']['execution_performed'])
            self.assertEqual(reg.manifests,{})
