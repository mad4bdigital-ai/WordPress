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

 def test_bootstrap_reconciliation_and_durable_readback(self):
    import contextlib, io, json
    from unittest.mock import patch
    import root_intake as intake
    if os.geteuid()!=0:self.skipTest('root-owned store')
    store=self.root/'journal'
    store.mkdir(mode=0o700)
    path=self.root/'registration.json'
    def call(action,*args):
        output=io.StringIO()
        with patch.object(sys,'argv',['registrar',action,*args]),contextlib.redirect_stdout(output):
            intake.main()
        return json.loads(output.getvalue())
    def deliver(doc):
        path.write_text(json.dumps(doc));path.chmod(0o600)
    with patch.multiple(intake,STORE=store,INTAKE=path),patch.object(intake,'firstparty_pins',return_value=self.pins):
        self.assertEqual(call('bootstrap-reconcile')['state'],'SIGNED_FOUNDATIONAL_REGISTRATION_REQUIRED')
        doc=self.doc()
        deliver(dict(doc,signatures={}))
        with self.assertRaisesRegex(ValueError,'SIGNATURE_SET'):call('bootstrap-reconcile')
        self.assertFalse(list(store.glob('revision-*')))
        deliver(doc)
        result=call('bootstrap-reconcile')
        self.assertTrue(result['registration_readback_verified'])
        self.assertEqual(result['registration_sha256'],digest(doc))
        self.assertFalse(result['authorization_conferred'])
        path.unlink()
        self.assertTrue(call('bootstrap-reconcile')['reused'])
        status=call('status')
        self.assertTrue(status['signed_registration_received'])
        self.assertTrue(status['registration_history_verified'])
        self.assertFalse(status['signed_registration_intake_present'])
        self.assertEqual(len(list(store.glob('revision-*'))),1)
        register(store,self.doc(doc,'REVOKED'),self.pins,self.scope)
        with self.assertRaisesRegex(ValueError,'ACTIVE_OWNER_REQUIRED'):call('bootstrap-reconcile')

 def test_host_enrollment_entrypoint_lifecycle(self):
    import contextlib, io, json
    from unittest.mock import patch
    import root_intake as intake
    if os.geteuid()!=0:self.skipTest('root-owned store')
    store=self.root/'journal'
    store.mkdir(mode=0o700)
    path=self.root/'registration.json'
    def call(action,*args):
        output=io.StringIO()
        with patch.object(sys,'argv',['registrar',action,*args]),contextlib.redirect_stdout(output):
            intake.main()
        return json.loads(output.getvalue())
    def deliver(doc):
        path.write_text(json.dumps(doc))
        path.chmod(0o600)
    op=('--operation','owner.identity.enroll')
    with patch.multiple(intake,STORE=store,INTAKE=path),patch.object(intake,'firstparty_pins',return_value=self.pins):
        with self.assertRaisesRegex(ValueError,'SIGNED_FOUNDATIONAL'):
            call('register',*op)
        doc=self.doc()
        deliver(dict(doc,signatures={}))
        with self.assertRaisesRegex(ValueError,'SIGNATURE_SET'):
            call('register',*op)
        self.assertFalse(list(store.glob('revision-*')))
        deliver(doc)
        registered=call('register',*op)
        self.assertFalse(registered['reused'])
        path.unlink()
        self.assertTrue(call('register',*op)['reused'])
        exact=('--receipt-sha256',digest(doc))
        verified=call('verify-intent',*op,*exact)
        self.assertEqual(registered['owner'],verified['owner'])
        with self.assertRaisesRegex(ValueError,'DIGEST_MISMATCH'):
            call('verify-intent',*op,'--receipt-sha256','0'*64)
        deliver(self.doc(doc,'REVOKED'))
        call('register')
        with self.assertRaisesRegex(ValueError,'ACTIVE_OWNER_REQUIRED'):
            call('verify-intent',*op,*exact)
        with self.assertRaisesRegex(ValueError,'ACTIVE_OWNER_REQUIRED'):
            call('register',*op)
