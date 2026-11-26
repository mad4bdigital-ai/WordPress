import base64,copy,json,sys,unittest
from pathlib import Path
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
import test_database_reference_contract
import registry as r
import database_admission as d
import admission
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'company-reconcile/resource-inventory-v1'))
from database_transactional_backup_plan import plan as review_plan

class NativeDatabaseAdmission(unittest.TestCase):
    def setUp(self):
        self.fx=test_database_reference_contract.DatabaseReferenceContract()
        self.fx.setUp()
        self.addCleanup(self.fx.doCleanups)
        self.idx=self.fx.index()
        self.signer=Ed25519PrivateKey.generate()
        self.pub=base64.b64encode(self.signer.public_key().public_bytes(
            serialization.Encoding.Raw,serialization.PublicFormat.Raw)).decode()
        self.i={'company':'fixture-company','environment':'staging',
                'site_uuid':'a3a7cc36-db7e-4a14-8456-b41857def05c','origin':'https://fixture.test'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1',
                'company_id':self.i['company'],'environment':self.i['environment'],
                'site_uuid':self.i['site_uuid'],'canonical_origin':self.i['origin'],
                'coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,
                'read_only':True,'authorization_created':False,'native_execution_performed':False}
        row={'engine':'InnoDB','state':'INNODB_SNAPSHOT_CANDIDATE','declared_references':[],
             'metadata_sha256':'d'*64,'row_capture_authorized':False}
        ready={'contract':'mad4b.database.transactional-readiness-review.v1','target':self.i,
               'authorizing':False,'mutation_performed':False,'live_rows_captured':False,
               'snapshot_sha256':'e'*64,'observed_tables':2,
               'tables':[dict(row,table='alpha'),dict(row,table='beta')]}
        self.review=review_plan(self.i,self.t,ready,['alpha','beta'],10)
        self.plan=d.execution_plan(self.review,self.t)
        self.now=1000
        self.job={**self.i,'operation':r.BACKUP_OPERATION,'command_format':r.DATABASE_FORMAT,
                  'target_scope':'database','job_type':d.JOBTYPE,'plan_sha256':self.plan['plan_sha256'],
                  'command_sha256':self.idx.command_sha256(r.BACKUP_OPERATION,self.plan['plan_sha256']),
                  'target_sha256':self.review['target_sha256'],'instance_key':self.review['instance_key'],
                  'job_id':'a'*32,'broker_host_id':admission.HOST,'target_host_id':admission.HOST,
                  'state':d.CLAIMED,'executed':False,'claimed_epoch':990,'expires_epoch':1400}
        self.pending={'contract':'mad4b.central-vps-broker.v1','state':d.CLAIMED,'job_id':'a'*32,
                      'host_id':admission.HOST,'production_mutation_performed':False,
                      'nonce':'b'*32,'claimed_epoch':990}
    def claim(self):
        return d.claimed(self.idx,self.plan,self.job,self.pending,self.t,now=self.now)
    def pin(self,key=None):
        path=self.fx.fx.root/'index.json'
        index=json.loads(path.read_text())
        index['database_312_public_key_b64']=self.pub if key is None else key
        path.write_text(json.dumps(index))
        self.idx=r.Registry(self.fx.fx.root)
    def sign(self,changes=None,signer=None):
        candidate=self.claim()
        body={k:v for k,v in candidate.items() if k not in
              ('contract','state','original_312_verified','execution_authorized')}
        body.update(contract=d.PROOF,issuer='mad4b-original312-native-database',
                    issued_epoch=990,expires_epoch=1200)
        body.update(changes or {})
        sig=(signer or self.signer).sign((d.PROOF+'\n').encode()+r.canonical(body))
        return {**body,'signature':base64.b64encode(sig).decode()}
    def verify(self,proof):
        return d.verify_original312(self.idx,self.plan,self.job,self.pending,self.t,proof,now=self.now)
    def test_original_review_plan_roundtrip(self):
        self.assertEqual(self.plan['reviewed_plan'],self.review)
        store=self.fx.fx.root/'plans';store.mkdir()
        (store/(self.plan['plan_sha256']+'.json')).write_text(json.dumps(self.plan))
        self.assertEqual(admission.checked_plan(store,self.plan['plan_sha256'],
                         self.idx.resolve(r.BACKUP_OPERATION)),self.plan)
        self.assertFalse(self.claim()['execution_authorized'])
    def test_actual_plan_scope_cannot_change(self):
        self.plan=copy.deepcopy(self.plan)
        self.plan['reviewed_plan']['tables'].pop('alpha')
        with self.assertRaises(r.RegistryDenied):self.claim()
    def test_live_container_replacement_invalidates_plan(self):
        self.t['database_container_id']='f'*64
        with self.assertRaisesRegex(r.RegistryDenied,'TARGET_PREIMAGE'):self.claim()
    def test_job_scope_binding(self):
        for k,v in [('company','wrong'),('site_uuid','wrong'),('origin','https://wrong.test'),
                    ('environment','production'),('instance_key','f'*64),('target_sha256','f'*64),
                    ('target_scope','wordpress'),('operation','maintenance.shell'),('command_sha256','f'*64)]:
            with self.subTest(k=k):
                old=self.job[k];self.job[k]=v
                with self.assertRaisesRegex(r.RegistryDenied,'CLAIM_NOT_BOUND'):self.claim()
                self.job[k]=old
    def test_job_not_claimed(self):
        self.job['state']='QUEUED'
        with self.assertRaisesRegex(r.RegistryDenied,'CLAIM_NOT_BOUND'):self.claim()
    def test_wrong_host(self):
        self.job['broker_host_id']=self.job['target_host_id']=self.pending['host_id']='other'
        with self.assertRaisesRegex(r.RegistryDenied,'CLAIM_NOT_BOUND'):self.claim()
    def test_claim_expired(self):
        self.job['expires_epoch']=1010
        with self.assertRaisesRegex(r.RegistryDenied,'CLAIM_NOT_BOUND'):self.claim()
    def test_signature_requires_pinned_key(self):
        with self.assertRaisesRegex(r.RegistryDenied,'SIGNER_NOT_ENROLLED'):self.verify(self.sign())
    def test_signed_proof_is_not_execution_permission(self):
        self.pin();result=self.verify(self.sign())
        self.assertTrue(result['original_312_verified'])
        for k in ('execution_authorized','grant_issued','original_313_certified'):self.assertFalse(result[k])
    def test_signature_cannot_be_reused_from_other_signer(self):
        self.pin()
        with self.assertRaisesRegex(r.RegistryDenied,'SIGNATURE_INVALID'):
            self.verify(self.sign(signer=Ed25519PrivateKey.generate()))
    def test_signed_claim_scope_and_replay(self):
        self.pin()
        for fields in [{'claim_nonce':'f'*32},{'job_id':'f'*32},{'plan_sha256':'f'*64},
                       {'instance_key':'f'*64},{'expires_epoch':1001},{'issued_epoch':900}]:
            with self.subTest(fields=fields):
                with self.assertRaisesRegex(r.RegistryDenied,'PROOF_SCOPE_OR_FRESHNESS'):
                    self.verify(self.sign(fields))
    def test_312_cannot_be_313_signer(self):
        with self.assertRaisesRegex(r.RegistryDenied,'SIGNER_MUST_BE_INDEPENDENT'):
            self.pin(self.fx.fx.verifier_pub)
    def test_production_not_implicitly_admitted(self):
        self.review['target']['environment']='production'
        with self.assertRaisesRegex(r.RegistryDenied,'IDENTITY_INVALID'):
            d.execution_plan(self.review,self.t)

    def test_exact_plan_envelope_rejects_unbound_fields(self):
        self.plan['changed_count']=1
        with self.assertRaisesRegex(r.RegistryDenied,'PLAN_OR_TARGET_CHANGED'):
            self.claim()
    def test_other_target_service_is_not_equivalent(self):
        self.t['coolify_service_uuid']='f'*24
        with self.assertRaisesRegex(r.RegistryDenied,'TARGET_PREIMAGE'):self.claim()
    def test_signed_proof_does_not_accept_caller_authority_flags(self):
        self.pin()
        with self.assertRaisesRegex(r.RegistryDenied,'PROOF_SCOPE_OR_FRESHNESS'):
            self.verify(self.sign({'execution_authorized':True}))

    def endpoint(self):
        return {'contract':'mad4b.database.wordpress-endpoint-observation.v1',
                **{k:self.i[k] for k in ('site_uuid','origin','environment')},
                'endpoint_sha256':'e'*64,'table_prefix':'wp_','enrolled':True,
                'read_only':True,'authorizing':False,'mutation_performed':False}

    def test_resolver_bound_plan_revalidated(self):
        from unittest.mock import Mock
        wp=self.endpoint()
        plan=d.execution_plan(self.review,self.t,wordpress=wp)
        context={'reviewed_plan':self.review,'target':self.t,'wordpress':wp,
                 'physical_tables':['wp_alpha','wp_beta']}
        resolver=Mock(return_value=context)
        self.assertEqual(d.resolve_plan_context(plan,resolver,12345),context)
        resolver.assert_called_once_with('fixture-company','staging',['alpha','beta'],10,12345)
        self.assertNotEqual(plan['plan_sha256'],self.plan['plan_sha256'])
        wp['endpoint_sha256']='f'*64
        with self.assertRaisesRegex(r.RegistryDenied,'LIVE_PREIMAGE_CHANGED'):
            d.resolve_plan_context(plan,resolver,12345)

    def test_unbound_historical_plan_not_executable(self):
        from unittest.mock import Mock
        resolver=Mock()
        with self.assertRaisesRegex(r.RegistryDenied,'ENDPOINT_BOUND_PLAN_REQUIRED'):
            d.resolve_plan_context(self.plan,resolver,12345)
        resolver.assert_not_called()

    def test_physical_table_scope_not_caller_selected(self):
        from unittest.mock import Mock
        wp=self.endpoint()
        plan=d.execution_plan(self.review,self.t,wordpress=wp)
        resolver=Mock(return_value={'reviewed_plan':self.review,'target':self.t,'wordpress':wp,
                                    'physical_tables':['other_alpha','wp_beta']})
        with self.assertRaisesRegex(r.RegistryDenied,'LIVE_PREIMAGE_CHANGED'):
            d.resolve_plan_context(plan,resolver,12345)

    def test_endpoint_bound_claim_requires_fresh_endpoint(self):
        wp=self.endpoint()
        self.plan=d.execution_plan(self.review,self.t,wordpress=wp)
        self.job['plan_sha256']=self.plan['plan_sha256']
        self.job['command_sha256']=self.idx.command_sha256(r.BACKUP_OPERATION,self.plan['plan_sha256'])
        with self.assertRaisesRegex(r.RegistryDenied,'PLAN_OR_TARGET_CHANGED'):
            self.claim()
        self.assertFalse(d.claimed(self.idx,self.plan,self.job,self.pending,self.t,
                                   wordpress=wp,now=self.now)['execution_authorized'])
