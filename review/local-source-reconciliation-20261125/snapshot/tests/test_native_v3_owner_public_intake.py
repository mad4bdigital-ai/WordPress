import sys,unittest,base64,copy
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from cryptography.exceptions import InvalidSignature
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ops/native-v3-registrar'))
from owner_public_intake import *
def public(k):return k.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)
class Intake(unittest.TestCase):
 def setUp(self):
    self.owner=Ed25519PrivateKey.generate()
    self.pins={r:public(Ed25519PrivateKey.generate()) for r in ROLES}
    self.proof=dict(zip(('company','environment','site_uuid','target_host_id'),SCOPE))
    self.proof.update(contract='mad4b.owner-v143.local-device-proof-only.v1',owner_model_requested='SINGLE_OWNER',
        owner_device_public_b64=base64.b64encode(public(self.owner)).decode(),nonce='a'*32,issued_epoch=100,
        state='UNENROLLED_PENDING_FIRSTPARTY_OWNER_IDENTITY_REGISTRAR')
    self.proof['signature']=base64.b64encode(self.owner.sign(PROOF_DOMAIN+encoded(self.proof))).decode()
 def test_prepare_no_authority(self):
    r=prepare(self.proof,self.pins,None,10000000)
    self.assertFalse(r['authorization_conferred'])
    self.assertEqual(r['registration_candidate']['signatures'],{})
    self.assertIsNone(r['registration_candidate']['expires_epoch'])
 def test_reuse(self):
    r=prepare(self.proof,self.pins,None,100)
    self.assertEqual(prepare(self.proof,self.pins,r['registration_candidate'],100)['state'],'EXISTING_REGISTRATION_REUSE_REQUIRED')
 def test_bad_signature(self):
    self.proof['nonce']='b'*32
    with self.assertRaises(InvalidSignature):prepare(self.proof,self.pins,None,100)
 def test_bad_scope(self):
    self.proof['environment']='production'
    with self.assertRaisesRegex(ValueError,'SHAPE_INVALID'):prepare(self.proof,self.pins,None,100)
