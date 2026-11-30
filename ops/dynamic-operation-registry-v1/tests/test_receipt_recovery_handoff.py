"""Pure contract tests: no live broker, files, signature, or dispatch."""
import copy,re,unittest
from pathlib import Path
import registry as r
import receipt_recovery_handoff as h

class Handoff(unittest.TestCase):
    def setUp(self):
        self.now=1800000000
        op=h.OP
        self.plan={'contract':'fixture.receipt.plan.v1','operation_id':op,'action':'receipt_only_readback',
            'company':'fixture','environment':'staging','site_uuid':'fixture-site','origin':'https://fixture.invalid',
            'original_job_id':'d'*32,'original_plan_sha256':'e'*64,
            'original_signed_artifact_hashes':{'original_grant_sha256':'f'*64,'original_host_receipt_sha256':'1'*64},
            'production_mutation_allowed':False,'old_grant_reauthorized':False,'original_313_certified':False}
        self.plan['plan_sha256']=r.sha(r.canonical(self.plan))
        p=self.plan
        scope={k:p[k] for k in ('company','environment','site_uuid','origin')}
        self.job={**scope,'job_id':'a'*32,'command_sha256':'c'*64,'operation':'company.remote.wpcli.full',
            'target_scope':'wordpress','job_type':'signed_vps_wpcli','command_format':'wpcli.argv.json.v1',
            'state':'BROKER_CLAIMED_PENDING_INDEPENDENT_HOST_AUTHORITY','broker_host_id':h.admission.HOST,
            'target_host_id':h.admission.HOST,'executed':False,'claimed_epoch':self.now-1,'expires_epoch':self.now+600,
            'grant_id':'grant-fixture','transport_id':'transport-fixture'}
        self.claim={'contract':'mad4b.central-vps-broker.v1','job_id':self.job['job_id'],'state':self.job['state'],
            'host_id':h.admission.HOST,'production_mutation_performed':False,'claimed_epoch':self.job['claimed_epoch'],'nonce':'b'*32}
        self.authority={**scope,'contract':'mad4b.broker-exact-ssh-authority.v1','verified':True,'eligible':True,
            'owner_enrolled_wpcli':True,'central_scope_only':True,'shell_executed':False,'job_id':self.job['job_id'],
            'target_id':h.admission.HOST,'operation':self.job['operation'],'target_scope':'wordpress',
            'command_sha256':self.job['command_sha256'],'expires_epoch':self.now+500,
            'grant_id':self.job['grant_id'],'transport_id':self.job['transport_id']}
        self.grant={**scope,'contract':'mad4b.company-code-release.receipt-recovery-authority.v1','operation_id':op,
            'action':'receipt_only_readback','job_id':self.job['job_id'],'command_sha256':self.job['command_sha256'],
            'plan_sha256':p['plan_sha256'],'original_job_id':p['original_job_id'],'original_plan_sha256':p['original_plan_sha256'],
            'historical_grant_sha256':'f'*64,'historical_host_receipt_sha256':'1'*64,
            'original_305_grant_id':self.job['grant_id'],'original_305_transport_id':self.job['transport_id'],
            'production_mutation_allowed':False,'schema_ddl_allowed':False,'old_grant_reauthorized':False,'original_313_certified':False}
        self.obs={'contract':'mad4b.original306.receipt-only-evidence.v1',
            'state':'RECEIPT_ONLY_POSTIMAGE_VERIFIED_PENDING_ORIGINAL_313','job_id':self.job['job_id'],
            'plan_sha256':p['plan_sha256'],'original_job_id':p['original_job_id'],'readback_sha256':r.sha(r.canonical(p)),
            'original_313_certified':False,'production_mutation':False,'job_replayed':False,'authorizing':False,'reservation_created':False}
        self.index=type('Fixture',(),{'root':Path('/fixture/registry'),'resolve':lambda _,op:{'operation_id':op,'plan_contract':'fixture.receipt.plan.v1','handler':{'path':'handler.py'},'verifier':{'path':'verifier.py'}},
                      'command_sha256':lambda *_:'c'*64})()
    def review(self):
        return h.review(self.index,self.plan,self.job,self.claim,self.authority,self.grant,self.obs,now=self.now)
    def test_matches_central_fields_without_making_proof(self):
        result=self.review()
        self.assertEqual(result['bindings_sha256'],r.sha(r.canonical(result['bindings'])))
        for k in ('grant_signature_verified','live_authority_verified','authorizing','original_313_certified','mutation_performed'):
            self.assertFalse(result[k])
        self.assertTrue(result['independent_reobservation_required'])
        self.assertNotIn('signature',result['bindings'])
        php=Path(__file__).resolve().parents[3]/'wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-receipt-only-finalizer.php'
        fields=set(re.findall("'([a-z0-9_]+)'",php.read_text().split('const FIELDS=[',1)[1].split('];',1)[0]))
        self.assertEqual(fields-set(result['bindings']),{'contract','original_312_verified','independent_readback_verified',
            'production_mutation','schema_ddl_performed','job_replayed','issued_epoch','expires_epoch','nonce','signature'})
    def test_transport_and_grant_mismatch(self):
        for obj,key in ((self.authority,'grant_id'),(self.grant,'original_305_transport_id')):
            original=obj[key];obj[key]='other'
            with self.assertRaisesRegex(r.RegistryDenied,'TRANSPORT_MISMATCH'):self.review()
            obj[key]=original
    def test_historical_and_readback_mismatch(self):
        self.grant['historical_host_receipt_sha256']='2'*64
        with self.assertRaisesRegex(r.RegistryDenied,'HISTORICAL_ARTIFACT_MISMATCH'):self.review()
        self.grant['historical_host_receipt_sha256']='1'*64
        self.obs['readback_sha256']='2'*64
        with self.assertRaisesRegex(r.RegistryDenied,'READBACK_MISMATCH'):self.review()
    def test_expired_or_replayed_observation(self):
        self.authority['expires_epoch']=self.now
        with self.assertRaisesRegex(r.RegistryDenied,'312_ADMISSION_DENIED'):self.review()
        self.authority['expires_epoch']=self.now+500
        self.obs['job_replayed']=True
        with self.assertRaisesRegex(r.RegistryDenied,'READBACK_MISMATCH'):self.review()
    def test_cross_site_grant(self):
        self.grant['site_uuid']='other-site'
        with self.assertRaisesRegex(r.RegistryDenied,'GRANT_SCOPE_INVALID'):self.review()
