import base64,unittest,copy
import test_native_v3_global_owner as fixtures
from hosted_signer import *
from cryptography.exceptions import InvalidSignature

class HostedSigner(unittest.TestCase):
 def setUp(self):
    f=fixtures.Owner();f.setUp();self.f=f
    self.keys=dict(f.keys,original305=Ed25519PrivateKey.generate(),original312=Ed25519PrivateKey.generate())
    self.pins={r:raw(self.keys[r]) for r in ('original305','original312','original313')}
    self.delegate=Ed25519PrivateKey.generate();self.proof=proof(self.delegate,100)
    self.cert={'contract':CERT,'global_owner_uuid':f.owner['global_owner_uuid'],
               'registration_sha256':f.owner['registration_sha256'],'signer_public_b64':self.proof['public_b64'],
               'signer_proof_sha256':digest(self.proof),'company':f.site['company_id'],
               'environment':f.site['environment'],'site_uuid':f.site['site_uuid'],
               'binding_fingerprint':f.site['binding_fingerprint'],'operations':['site.identity.qualify'],
               'revision':1,'prior_sha256':'0'*64,'state':'ACTIVE','expires_epoch':None}
    self.sign(self.cert)
 def sign(self,c):
    c['signatures']={r:signature(self.keys[r],body(c,CERT_DOMAIN,'signatures')) for r in ('owner','original305','original313')}
    return c
 def verify(self,c=None,owner=None,site=None,previous=None):
    return verify_certificate(c or self.cert,owner or self.f.owner,self.f.reg,self.pins,site or self.f.site,self.proof,101,previous)
 def test_candidate_possession(self):
    self.assertEqual(verify_proof(self.proof,101),raw(self.delegate))
 def test_certificate_only_not_grant(self):
    self.assertFalse(self.verify()['authorization_conferred'])
 def test_self_approval_denied(self):
    c=copy.deepcopy(self.cert);c['signatures']={'owner':signature(self.delegate,body(c,CERT_DOMAIN,'signatures'))}
    with self.assertRaisesRegex(ValueError,'SIGNATURE_SET'):self.verify(c)
 def test_bad_owner_signature(self):
    c=copy.deepcopy(self.cert);c['signatures']['owner']=signature(self.delegate,body(c,CERT_DOMAIN,'signatures'))
    with self.assertRaises(InvalidSignature):self.verify(c)
 def test_forbidden_scope(self):
    c=self.sign(dict(self.cert,operations=['authority.persistent.activate']))
    with self.assertRaisesRegex(ValueError,'OPERATIONS_DENIED'):self.verify(c)
 def test_wrong_target(self):
    with self.assertRaisesRegex(ValueError,'TARGET_MISMATCH'):self.verify(site=dict(self.f.site,environment='production'))
 def test_no_owner(self):
    with self.assertRaisesRegex(ValueError,'GLOBAL_OWNER'):self.verify(owner={'state':'OWNER_NOT_REGISTERED'})
 def test_revoke(self):
    c=self.sign(dict(self.cert,state='REVOKED',revision=2,prior_sha256=digest(self.cert)))
    self.assertEqual(self.verify(c,previous=self.cert)['state'],'HOSTED_DELEGATE_REVOKED')
