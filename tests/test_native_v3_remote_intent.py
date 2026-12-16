import copy,unittest,base64
import test_native_v3_global_owner as fixtures
from global_owner import OAUTH_CONTRACT,signed_body
from remote_intent import plan,verify_readback,EXISTING,OPERATIONS,operation_catalog,persistent_registration_observation,PERSISTENT_OPERATIONS
class RemoteIntent(unittest.TestCase):
 def setUp(self):
    self.f=fixtures.Owner();self.f.setUp()
    self.actor={k:ch*64 for k,ch in [('subject_fingerprint','a'),('issuer_fingerprint','b'),('client_fingerprint','c')]}
    self.b=self.f.doc(7);self.b.update(contract=OAUTH_CONTRACT,remote_actor=self.actor)
    self.b['signatures']={k:base64.b64encode(v.sign(signed_body(self.b))).decode() for k,v in self.f.keys.items()}
    self.f.verify(self.b)
    self.a={'state':'OWNER_ACCOUNT_BINDING_VERIFIED','site_uuid':self.b['site_uuid'],'local_user_id':7,'global_owner_uuid':self.f.owner['global_owner_uuid']}
    self.t=plan(EXISTING,self.f.site,self.f.owner,'d'*64)
    self.r={'contract':'mad4b.original-owner-intent-readback.v1','state':'ORIGINAL_INTENT_VERIFIED_UNCLAIMED','receipt_sha256':'e'*64,'local_user_id':7,'issued':100,'expires':200,'remote_actor':self.actor,'remote_target':{k:self.t[k] for k in ('operation','site_uuid','environment','review_digest')}}
 def test_exact_match_not_grant(self):
    self.assertFalse(verify_readback(self.t,self.r,self.b,self.a,self.f.owner,150)['authorization_conferred'])
 def test_scope_and_actor(self):
    for field,value in [('operation','site.code.atomic.install'),('site_uuid','wrong'),('environment','production'),('review_digest','f'*64)]:
        r=copy.deepcopy(self.r);r['remote_target'][field]=value
        with self.assertRaisesRegex(ValueError,'TARGET_MISMATCH'):verify_readback(self.t,r,self.b,self.a,self.f.owner,150)
    r=copy.deepcopy(self.r);r['remote_actor']['subject_fingerprint']='f'*64
    with self.assertRaisesRegex(ValueError,'ACTOR_MISMATCH'):verify_readback(self.t,r,self.b,self.a,self.f.owner,150)
 def test_replay_expiry_and_legacy(self):
    r=dict(self.r,state='ORIGINAL_INTENT_CLAIMED')
    with self.assertRaisesRegex(ValueError,'NOT_CLAIMABLE'):verify_readback(self.t,r,self.b,self.a,self.f.owner,150)
    with self.assertRaisesRegex(ValueError,'EXPIRED'):verify_readback(self.t,self.r,self.b,self.a,self.f.owner,200)
    with self.assertRaisesRegex(ValueError,'SIGNED_OAUTH'):verify_readback(self.t,self.r,self.f.doc(7),self.a,self.f.owner,150)
 def test_catalog_bootstrap_and_production(self):
    self.assertEqual(len(OPERATIONS),8)
    with self.assertRaisesRegex(ValueError,'BOOTSTRAP_SCOPE'):plan('owner.identity.enroll',self.f.site,self.f.owner)
    with self.assertRaisesRegex(ValueError,'ENVIRONMENT_DENIED'):plan(EXISTING,dict(self.f.site,environment='production'),self.f.owner)
    self.assertFalse(plan('site.code.atomic.install',dict(self.f.site,environment='production'),self.f.owner)['authorization_conferred'])

 def test_persistent_registration_is_never_inferred(self):
    for state in ('OWNER_IDENTITY_VERIFIED','OWNER_NOT_REGISTERED','OWNER_REVOKED'):
        owner=dict(self.f.owner,state=state)
        catalog=operation_catalog(owner)
        self.assertEqual(len(catalog['operations']),8)
        self.assertFalse(catalog['authorization_conferred'])
        self.assertEqual({r['operation'] for r in catalog['persistent_registration']},set(PERSISTENT_OPERATIONS))
        for row in catalog['persistent_registration']:
            self.assertEqual(row['state'],'RECEIPT_PROVIDER_UNAVAILABLE')
            self.assertEqual(row['owner_identity_state'],state)
            self.assertEqual(row['scope'],'exact_site')
            self.assertTrue(row['remote_intent_plan_available'])
            self.assertTrue(row['read_only'])
            for flag in ('persistent_receipt_readback_implemented','registration_executor_verified',
                         'revocation_executor_verified','standing_grant_verified','registration_written',
                         'authorization_conferred','execution_dispatched'):
                self.assertIs(row[flag],False)
 def test_persistent_target_stays_exact_and_nonauthorizing(self):
    for op in PERSISTENT_OPERATIONS:
        for environment in ('staging','production'):
            target=plan(op,dict(self.f.site,environment=environment),self.f.owner,'d'*64)
            self.assertEqual(target['operation'],op)
            self.assertEqual(target['environment'],environment)
            self.assertEqual(target['site_uuid'],self.f.site['site_uuid'])
            self.assertEqual(target['review_digest'],'d'*64)
            self.assertFalse(target['authorization_conferred'])
        self.assertEqual(persistent_registration_observation(op,self.f.owner)['blockers'],
                         ['CENTRAL_DELEGATION_RECEIPT_PROVIDER_UNAVAILABLE'])
    with self.assertRaisesRegex(ValueError,'PERSISTENT_OPERATION_NOT_CATALOGUED'):
        persistent_registration_observation(EXISTING,self.f.owner)
