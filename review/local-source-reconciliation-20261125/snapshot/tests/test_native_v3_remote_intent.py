import copy,unittest,base64
import test_native_v3_global_owner as fixtures
from global_owner import OAUTH_CONTRACT,signed_body
from remote_intent import plan,verify_readback,EXISTING,OPERATIONS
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
