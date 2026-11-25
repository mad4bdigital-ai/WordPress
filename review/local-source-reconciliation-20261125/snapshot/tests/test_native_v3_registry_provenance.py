import base64,sys,tempfile,unittest
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
from cryptography.exceptions import InvalidSignature
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ops/native-v3-registrar'))
import registry_provenance as p
class Provenance(unittest.TestCase):
    def setUp(self):
        self.keys={k:Ed25519PrivateKey.generate() for k in p.ROLES}
        self.pins={k:v.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw) for k,v in self.keys.items()}
        self.a=b'index A';self.b=b'index B';self.c=b'index C';self.policy=b'policy'
        self.census=p.encoded({'existing_firstparty_registry_sha256':p.sha(self.a),
            'existing_firstparty_publisher_policy_sha256':p.sha(self.policy)})
    def doc(self,a,b,prior=None):
        d=dict(contract=p.CONTRACT,scope='mad4b-central:staging',revision=1 if prior is None else prior['revision']+1,
            prior_sha256='0'*64 if prior is None else p.digest(prior),census_sha256=p.sha(self.census),
            previous_index_sha256=p.sha(a),next_index_sha256=p.sha(b),publisher_policy_sha256=p.sha(self.policy))
        d['signatures']={k:base64.b64encode(v.sign(p.body(d))).decode() for k,v in self.keys.items()}
        return d
    def verify(self,index,records,policy=None):
        return p.verify_chain(self.census,index,self.policy if policy is None else policy,self.pins,records)
    def test_genesis(self):self.assertEqual(self.verify(self.a,[])['revision'],0)
    def test_signed_additive_transition(self):
        x=self.verify(self.b,[self.doc(self.a,self.b)])
        self.assertEqual(x['revision'],1);self.assertFalse(x['authorization_conferred'])
    def test_chain(self):
        x=self.doc(self.a,self.b);y=self.doc(self.b,self.c,x)
        self.assertEqual(self.verify(self.c,[x,y])['revision'],2)
    def test_unsigned(self):
        with self.assertRaises(ValueError):self.verify(self.b,[])
    def test_missing_role(self):
        x=self.doc(self.a,self.b);del x['signatures']['original312']
        with self.assertRaises(ValueError):self.verify(self.b,[x])
    def test_tampered_signature(self):
        x=self.doc(self.a,self.b);x['signatures']['original305']=base64.b64encode(b'x'*64).decode()
        with self.assertRaises(InvalidSignature):self.verify(self.b,[x])
    def test_different_index(self):
        with self.assertRaises(ValueError):self.verify(self.c,[self.doc(self.a,self.b)])
    def test_rollback_denied(self):
        with self.assertRaises(ValueError):self.verify(self.a,[self.doc(self.a,self.b)])
    def test_signed_cycle_denied(self):
        x=self.doc(self.a,self.b)
        with self.assertRaises(ValueError):self.verify(self.a,[x,self.doc(self.b,self.a,x)])
    def test_policy_change(self):
        with self.assertRaises(ValueError):self.verify(self.b,[self.doc(self.a,self.b)],b'new policy')
    def test_scope_tamper(self):
        x=self.doc(self.a,self.b);x['scope']='other:production'
        with self.assertRaises(ValueError):self.verify(self.b,[x])
    def test_missing_journal(self):
        with tempfile.TemporaryDirectory() as d:self.assertEqual(p.load_transitions(Path(d)/'missing'),[])
    def test_symlink_journal(self):
        with tempfile.TemporaryDirectory() as d:
            a=Path(d)/'alias';a.symlink_to(Path(d)/'missing')
            with self.assertRaises(ValueError):p.load_transitions(a)
if __name__=='__main__':unittest.main()
