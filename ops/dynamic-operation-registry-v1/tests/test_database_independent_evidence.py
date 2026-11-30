import base64,copy,gzip,hashlib,sys,tempfile,unittest
from pathlib import Path
import test_database_admission as fixture
import database_admission as a
import database_independent_evidence as e
import registry as r
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'company-reconcile/resource-inventory-v1/tests'))
import test_database_restore_scope_review as restore_fixture
from database_transactional_backup_plan import plan
from database_transactional_readiness import review
from compare import digest

class IndependentEvidence(unittest.TestCase):
    def setUp(self):
        self.f=fixture.NativeDatabaseAdmission();self.f.setUp();self.addCleanup(self.f.doCleanups)
        self.f.pin()
        self.s=restore_fixture.RestoreScopeTests();self.s.setUp()
        x=self.s.f
        x.i=self.f.i;x.t=self.f.t
        for snapshot in (x.b,x.a):snapshot.update(x.i)
        x.p=plan(x.i,x.t,review(x.i,x.b),['a','b'],10)
        self.f.review=x.p;self.wp=self.f.endpoint()
        self.f.plan=a.execution_plan(x.p,x.t,wordpress=self.wp)
        self.f.job.update(plan_sha256=self.f.plan['plan_sha256'],
                          command_sha256=self.f.idx.command_sha256(r.BACKUP_OPERATION,self.f.plan['plan_sha256']),
                          target_sha256=x.p['target_sha256'],instance_key=x.p['instance_key'])
        # Use the exact existing admission API with the endpoint-bound plan.
        claim=a.claimed(self.f.idx,self.f.plan,self.f.job,self.f.pending,x.t,wordpress=self.wp,now=1000)
        body={k:v for k,v in claim.items() if k not in ('contract','state','original_312_verified','execution_authorized')}
        body.update(contract=a.PROOF,issuer='mad4b-original312-native-database',issued_epoch=990,expires_epoch=1200)
        self.p312={**body,'signature':base64.b64encode(self.f.signer.sign((a.PROOF+'\n').encode()+r.canonical(body))).decode()}
        tmp=tempfile.TemporaryDirectory();self.addCleanup(tmp.cleanup)
        self.path=Path(tmp.name)/'backup.gz';raw=gzip.compress(b'synthetic test fixture');self.path.write_bytes(raw);self.path.chmod(0o600)
        art=hashlib.sha256(raw).hexdigest()
        x.r.update(target=x.i,before_sha256=digest(x.b),after_sha256=digest(x.a),plan_sha256=digest(x.p),
                   instance_key=x.p['instance_key'],artifact_sha256=art,artifact_bytes=len(raw))
        for event in x.e:event.update(plan_sha256=digest(x.p),instance_key=x.p['instance_key'])
        x.rebind()
        self.s.record.update(plan_sha256=digest(x.p),capture_receipt_sha256=digest(x.r),artifact_sha256=art,
                             source_instance_id=x.t['database_container_id'])
        self.obs=dict(capture_started=1000,capture_finished=1005,restore_observed=1030,before=x.b,after=x.a,
                      receipt=x.r,artifact_path=self.path,events=x.e,source=self.s.s,restored=self.s.r,record=self.s.record)
    def args(self):
        f=self.f;return (f.idx,f.plan,f.job,f.pending,f.t,self.wp,self.p312)
    def sign(self,changes=None,signer=None):
        body=e.binding(*self.args(),**self.obs);body.update(issued_epoch=1031,expires_epoch=1150)
        body.update(changes or {})
        key=signer or self.f.fx.fx.verifier_key
        return {**body,'signature':base64.b64encode(key.sign((e.CONTRACT+'\n').encode()+r.canonical(body))).decode()}
    def go(self,proof=None):
        return e.verify(*self.args(),self.sign() if proof is None else proof,now=1040,**self.obs)
    def test_signed_exact_bundle_not_central_receipt(self):
        out=self.go()
        self.assertTrue(out['original313_signature_verified'])
        for k in ('live_restore_verified','original_313_certified','central_receipt_created','execution_authorized','migration_eligible'):
            self.assertFalse(out[k])
    def test_wrong_signer(self):
        with self.assertRaisesRegex(r.RegistryDenied,'SIGNATURE_INVALID'):self.go(self.sign(signer=self.f.signer))
    def test_replayed_claim(self):
        with self.assertRaisesRegex(r.RegistryDenied,'BINDING_OR_FRESHNESS'):self.go(self.sign({'claim_nonce':'f'*32}))
    def test_replaced_artifact(self):
        proof=self.sign();self.path.write_bytes(gzip.compress(b'changed'))
        with self.assertRaisesRegex(ValueError,'ARTIFACT_MISMATCH'):self.go(proof)
    def test_restore_rows_changed(self):
        proof=self.sign();self.obs['restored']['a']['rows_sha256']='f'*64
        with self.assertRaisesRegex(ValueError,'CONTENT_MISMATCH'):self.go(proof)
    def test_capture_outside_312_window(self):
        self.obs.update(capture_finished=1200,restore_observed=1201)
        with self.assertRaisesRegex(r.RegistryDenied,'OUTSIDE_WINDOW'):self.go()
    def test_expired_313(self):
        with self.assertRaisesRegex(r.RegistryDenied,'BINDING_OR_FRESHNESS'):self.go(self.sign({'expires_epoch':1039}))
    def test_extra_authority_field(self):
        with self.assertRaisesRegex(r.RegistryDenied,'BINDING_OR_FRESHNESS'):self.go(self.sign({'execution_authorized':True}))
    def test_changed_312(self):
        proof=self.sign();self.p312['signature']=base64.b64encode(b'x'*64).decode()
        with self.assertRaisesRegex(r.RegistryDenied,'SIGNATURE_INVALID'):self.go(proof)

    def test_fence_duration_outside_capture_window(self):
        self.obs['capture_finished']=1001
        with self.assertRaisesRegex(r.RegistryDenied,'FENCE_DURATION_OUTSIDE'):self.go()
    def test_restore_after_job_expiry(self):
        self.obs['restore_observed']=1400
        with self.assertRaisesRegex(r.RegistryDenied,'OUTSIDE_WINDOW'):self.go()
    def test_signed_endpoint_mismatch(self):
        proof=self.sign();self.wp['endpoint_sha256']='f'*64
        with self.assertRaisesRegex(r.RegistryDenied,'PLAN_OR_TARGET_CHANGED'):self.go(proof)
