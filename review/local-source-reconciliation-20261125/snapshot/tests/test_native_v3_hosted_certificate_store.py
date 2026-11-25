import tempfile,unittest,os,copy
from pathlib import Path
import test_native_v3_hosted_signer as fixtures
from hosted_certificate_store import *
class CertificateStore(unittest.TestCase):
 def setUp(self):
    self.f=fixtures.HostedSigner();self.f.setUp()
    self.t=tempfile.TemporaryDirectory();self.addCleanup(self.t.cleanup)
    self.root=Path(self.t.name).resolve();self.root.chmod(0o700)
 def put(self,c):
    f=self.f
    return register_certificate(self.root,c,[f.f.reg],f.pins,f.f.site,f.proof,101)
 def read(self):
    f=self.f
    return load_chain(self.root,[f.f.reg],f.pins,f.f.site,f.proof,101)
 @unittest.skipUnless(os.geteuid()==0,'root-owned store fixture')
 def test_append_idempotent_and_revoke(self):
    f=self.f;c=f.cert
    self.assertEqual(self.put(c),c);self.assertEqual(self.put(c),c)
    revoked=f.sign(dict(c,state='REVOKED',revision=2,prior_sha256=digest(c)))
    self.assertEqual(self.put(revoked),revoked)
    self.assertEqual(self.read()['state'],'REVOKED')
    with self.assertRaises(ValueError):self.put(c)
 @unittest.skipUnless(os.geteuid()==0,'root-owned store fixture')
 def test_invalid_signature_not_persisted(self):
    c=copy.deepcopy(self.f.cert);c['signatures']={}
    with self.assertRaises(ValueError):self.put(c)
    self.assertEqual(list(self.root.glob('revision-*.json')),[])
 @unittest.skipUnless(os.geteuid()==0,'root-owned store fixture')
 def test_tamper_held(self):
    self.put(self.f.cert)
    p=next(self.root.glob('revision-*.json'));p.chmod(0o644)
    with self.assertRaises(ValueError):self.read()
 def test_no_certificate_or_broker(self):
    f=self.f
    r=readiness({'state':'OWNER_NOT_REGISTERED'},None,f.f.site,'site.code.atomic.install',False)
    self.assertIn('GLOBAL_OWNER_NOT_REGISTERED_OR_INACTIVE',r['blockers'])
    self.assertIn('BROKER_OPERATION_NOT_REGISTERED',r['blockers'])
    self.assertFalse(r['authorization_conferred'])
 def test_even_active_certificate_not_grant(self):
    f=self.f
    r=readiness(f.f.owner,f.cert,f.f.site,'site.identity.qualify',True,{'state':'ACTIVE'})
    self.assertIn('INDEPENDENT_HIGHWATER_NOT_VERIFIED',r['blockers'])
    self.assertIn('STANDING_GRANT_NOT_VERIFIED',r['blockers'])
    self.assertFalse(r['execution_dispatched'])
