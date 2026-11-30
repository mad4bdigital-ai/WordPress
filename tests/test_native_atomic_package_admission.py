import copy,sys,unittest
from pathlib import Path
from types import SimpleNamespace
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ops/native-atomic-package-v1'))
from package_admission import admit_package,canonical_digest
class Admission(unittest.TestCase):
    def setUp(self):
        self.p={'contract':'mad4b.site-code-atomic-install.plan.v1','operation_id':'site.code.atomic.install',
                'company':'are','environment':'staging','site_uuid':'site','target_host_id':'host',
                'source_commit_sha':'a'*40}
        for i,k in enumerate(('artifact_sha256','preimage_archive_sha256','preimage_manifest_sha256',
                             'preimage_receipt_sha256','binding_fingerprint','request_id')):
            self.p[k]=str(i+1)*64
        self.p['plan_sha256']=canonical_digest(self.p)
        self.s={'operation_id':'a'*32,'plan':{'package_plan':copy.deepcopy(self.p),
            'source_commit_sha':self.p['source_commit_sha'],'desired_sha256':self.p['artifact_sha256'],
            'current_sha256':self.p['preimage_manifest_sha256'],'initial_current_sha256':self.p['preimage_manifest_sha256'],
            'previous':{'backup_bundle_sha256':self.p['preimage_archive_sha256'],'snapshot_sha256':self.p['preimage_manifest_sha256']},
            'group_id':'mad4b-site-control-plane-package','paths':['wp-content/plugins/mad4b-site-control-plane']}}
        self.e={'binding':SimpleNamespace(company='are',environment='staging',site_uuid='site',host_id='host')}
    def admit(self,**kw):
        return admit_package(self.p,self.s,self.e,now=100,original_admit=lambda **_:dict(
            state='EXACT_STANDING_WRITE_ADMITTED',specific_write_authorized=True,
            broad_host_write_authorized=False,mutation_performed=False,operation_id='a'*32),**kw)
    def test_bound(self):self.assertEqual(self.admit()['state'],'EXACT_PACKAGE_ADMITTED')
    def test_artifact_substitution(self):
        self.p['artifact_sha256']='e'*64
        with self.assertRaisesRegex(ValueError,'PACKAGE_PLAN_HASH'):self.admit()
    def test_rehashed_other_artifact(self):
        self.p['artifact_sha256']='e'*64
        self.p['plan_sha256']=canonical_digest({k:v for k,v in self.p.items() if k!='plan_sha256'})
        with self.assertRaisesRegex(ValueError,'SIGNED_PACKAGE_PLAN_NOT_EXACT'):self.admit()
    def test_other_target(self):
        self.e['binding'].site_uuid='other'
        with self.assertRaisesRegex(ValueError,'PACKAGE_BINDING_MISMATCH'):self.admit()
    def test_other_backup(self):
        self.s['plan']['previous']['backup_bundle_sha256']='e'*64
        with self.assertRaisesRegex(ValueError,'SIGNED_PACKAGE_PLAN_NOT_EXACT'):self.admit()
    def test_dfsb_package_scope_not_admitted(self):
        self.s['plan']['group_id']='dynamic-filter-seo-bridge-package'
        self.s['plan']['paths']=['wp-content/plugins/dynamic-filter-seo-bridge']
        with self.assertRaisesRegex(ValueError,'SIGNED_PACKAGE_PLAN_NOT_EXACT'):self.admit()
    def test_production_scope_not_admitted(self):
        self.p['environment']='production'
        self.p['plan_sha256']=canonical_digest({k:v for k,v in self.p.items() if k!='plan_sha256'})
        with self.assertRaisesRegex(ValueError,'PACKAGE_PLAN_SCOPE_INVALID'):self.admit()
    def test_bad_original_admission(self):
        with self.assertRaisesRegex(ValueError,'ORIGINAL_V3_EXACT_ADMISSION_REQUIRED'):
            admit_package(self.p,self.s,self.e,now=100,original_admit=lambda **_: {})

    def bind_v2(self,plugin='mad4b-company-portfolio-manager'):
        self.p.update(contract='mad4b.site-code-atomic-install.plan.v2',plugin=plugin)
        self.p['plan_sha256']=canonical_digest({k:v for k,v in self.p.items() if k!='plan_sha256'})
        self.s['plan'].update(package_plan=copy.deepcopy(self.p),group_id=plugin+'-package',paths=['wp-content/plugins/'+plugin])
    def test_v2_exact_component(self):
        self.bind_v2();r=self.admit()
        self.assertEqual(r['plugin'],'mad4b-company-portfolio-manager')
        self.assertEqual(r['package_contract'],'mad4b.site-code-atomic-install.plan.v2')
    def test_v2_requires_original_admission(self):
        self.bind_v2()
        with self.assertRaisesRegex(ValueError,'ORIGINAL_V3_EXACT_ADMISSION_REQUIRED'):
            admit_package(self.p,self.s,self.e,now=100,original_admit=lambda **_: {})
    def test_v2_other_path_denied(self):
        self.bind_v2();self.s['plan']['paths']=['wp-content/plugins/mad4b-site-control-plane']
        with self.assertRaisesRegex(ValueError,'SIGNED_PACKAGE_PLAN_NOT_EXACT'):self.admit()
    def test_v2_invalid_component(self):
        self.bind_v2('../outside')
        with self.assertRaisesRegex(ValueError,'PACKAGE_COMPONENT_INVALID'):self.admit()
    def test_v1_cannot_reuse_grant_for_other_component(self):
        self.bind_v2();self.p['contract']='mad4b.site-code-atomic-install.plan.v1'
        self.p['plan_sha256']=canonical_digest({k:v for k,v in self.p.items() if k!='plan_sha256'})
        self.s['plan']['package_plan']=copy.deepcopy(self.p)
        with self.assertRaisesRegex(ValueError,'PACKAGE_LEGACY_COMPONENT_MISMATCH'):self.admit()
