import sys,unittest,tempfile,base64,os
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from cryptography.exceptions import InvalidSignature
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ops/native-v3-registrar'))
from registrar import *
class Registrar(unittest.TestCase):
 def setUp(self):
    self.keys={r:Ed25519PrivateKey.generate() for r in (*ROLES,'owner_stepup')}
    self.pins={r:self.keys[r].public_key().public_bytes(Encoding.Raw,PublicFormat.Raw) for r in ROLES}
    self.scope='mad4b-central:staging'
    self.dir=tempfile.TemporaryDirectory();self.addCleanup(self.dir.cleanup);self.root=Path(self.dir.name)
 def doc(self,previous=None,state='ACTIVE'):
    d={'contract':CONTRACT,'scope':self.scope,'revision':1 if previous is None else previous['revision']+1,
       'prior_sha256':'0'*64 if previous is None else digest(previous),'state':state,'expires_epoch':None,
       'role_public_b64':{r:base64.b64encode(k).decode() for r,k in self.pins.items()},
       'owner_stepup_public_b64':base64.b64encode(self.keys['owner_stepup'].public_key().public_bytes(Encoding.Raw,PublicFormat.Raw)).decode()}
    roles=self.keys if state=='ACTIVE' else {r:self.keys[r] for r in ('original305','original313')}
    d['signatures']={r:base64.b64encode(k.sign(body(d))).decode() for r,k in roles.items()}
    return d
 def test_valid_permanent(self):
    d=self.doc();self.assertEqual(validate(d,self.pins,self.scope),d);self.assertIsNone(d['expires_epoch'])
 def test_unsigned_denied(self):
    d=self.doc();d['signatures']={}
    with self.assertRaisesRegex(ValueError,'SIGNATURE_SET'):validate(d,self.pins,self.scope)
 def test_wrong_scope(self):
    d=self.doc()
    with self.assertRaisesRegex(ValueError,'SHAPE'):validate(d,self.pins,'other:production')
 def test_tamper(self):
    d=self.doc();d['signatures']['original305']=base64.b64encode(b'x'*64).decode()
    with self.assertRaises(InvalidSignature):validate(d,self.pins,self.scope)
 def test_revoke_and_replay(self):
    if os.geteuid()!=0:self.skipTest('root-owned store')
    d=self.doc();self.assertEqual(register(self.root,d,self.pins,self.scope),d)
    self.assertEqual(register(self.root,d,self.pins,self.scope),d)
    revoke=self.doc(d,'REVOKED');self.assertEqual(register(self.root,revoke,self.pins,self.scope),revoke)
    with self.assertRaisesRegex(ValueError,'REVISION'):register(self.root,d,self.pins,self.scope)
