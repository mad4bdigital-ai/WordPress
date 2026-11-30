import sys,unittest,base64,copy
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from cryptography.exceptions import InvalidSignature
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ops/native-v3-registrar'))
from global_owner import *
def raw(k):return k.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)
class Owner(unittest.TestCase):
 def setUp(self):
    self.keys={k:Ed25519PrivateKey.generate() for k in ('owner','original313')}
    self.pins={'original313':raw(self.keys['original313'])}
    self.reg={'revision':1,'state':'ACTIVE','owner_stepup_public_b64':base64.b64encode(raw(self.keys['owner'])).decode()}
    self.owner=identity(self.reg,self.reg)
    self.site={'company_id':'are','environment':'staging','site_uuid':'49c562d1-8f2f-456f-b454-26816c6ba4cb','binding_fingerprint':'a'*64}
 def doc(self,uid=1,previous=None,site=None,state='ACTIVE'):
    site=site or self.site
    d={'contract':CONTRACT,'global_owner_uuid':self.owner['global_owner_uuid'],'registration_sha256':self.owner['registration_sha256'],
       'company':site['company_id'],'environment':site['environment'],'site_uuid':site['site_uuid'],
       'binding_fingerprint':site['binding_fingerprint'],'account_subject_uuid':'30e12345-1234-4234-8234-123456789abc',
       'observed_local_user_id':uid,'revision':1 if previous is None else previous['revision']+1,
       'prior_sha256':'0'*64 if previous is None else digest(previous),'state':state}
    d['signatures']={r:base64.b64encode(k.sign(signed_body(d))).decode() for r,k in self.keys.items()}
    return d
 def verify(self,d,previous=None,site=None):return validate_binding(d,self.owner,self.reg,self.pins,site or self.site,previous)
 def obs(self,d,uid):return {'site_uuid':d['site_uuid'],'account_subject_uuid':d['account_subject_uuid'],'local_user_id':uid}
 def test_no_owner_from_role(self):self.assertEqual(identity(None,None)['state'],'OWNER_NOT_REGISTERED')
 def test_one_owner_two_site_ids(self):
    other=dict(self.site,company_id='wayfatours',site_uuid='a3a7cc36-db7e-4a14-8456-b41857def05c',binding_fingerprint='b'*64)
    a=self.verify(self.doc(1));b=self.verify(self.doc(83,site=other),site=other)
    self.assertEqual(a['global_owner_uuid'],b['global_owner_uuid'])
    self.assertEqual(resolve_account(a,[self.obs(a,1)])['local_user_id'],1)
    self.assertEqual(resolve_account(b,[self.obs(b,83)])['local_user_id'],83)
 def test_rebind_after_migration(self):
    a=self.verify(self.doc(1))
    self.assertEqual(resolve_account(a,[self.obs(a,99)])['state'],'OWNER_ACCOUNT_REBIND_REQUIRED')
    b=self.verify(self.doc(99,a),a)
    self.assertEqual(resolve_account(b,[self.obs(b,99)])['state'],'OWNER_ACCOUNT_BINDING_VERIFIED')
 def test_wrong_site_and_duplicate(self):
    a=self.verify(self.doc())
    with self.assertRaisesRegex(ValueError,'SCOPE'):self.verify(a,site=dict(self.site,environment='production'))
    with self.assertRaisesRegex(ValueError,'AMBIGUOUS'):resolve_account(a,[self.obs(a,1),self.obs(a,2)])
 def test_unsigned_or_changed_binding(self):
    a=self.doc();a['signatures']={}
    with self.assertRaisesRegex(ValueError,'SIGNATURE_SET'):self.verify(a)
    a=self.doc();a['observed_local_user_id']=99
    with self.assertRaises(InvalidSignature):self.verify(a)
 def test_revocation_and_rotation(self):
    a=self.verify(self.doc()); b=self.verify(self.doc(previous=a,state='REVOKED'),a)
    with self.assertRaisesRegex(ValueError,'REVOKED'):resolve_account(b,[self.obs(b,1)])
    self.assertEqual(identity(self.reg,dict(self.reg,state='REVOKED'))['state'],'OWNER_REVOKED')
    with self.assertRaisesRegex(ValueError,'ROTATION'):identity(self.reg,dict(self.reg,owner_stepup_public_b64='changed'))
