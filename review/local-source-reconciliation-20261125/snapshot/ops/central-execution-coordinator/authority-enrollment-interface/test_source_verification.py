import base64,hashlib,unittest
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding,PublicFormat
import authority_enrollment_interface as m
reader,Binding=m.original_reader()
from live_current_source import canonical,CONTRACT
class Verify(unittest.TestCase):
 def setUp(self):
  self.now=1800000000;self.key=Ed25519PrivateKey.generate();pub=self.key.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw);self.scope='mad4b-central:staging';self.row={'site_uuid':'11111111-1111-4111-8111-111111111111'};self.bind=dict(company='mad4b-central',environment='staging',site_uuid=self.row['site_uuid'],target_host_id='fixture',host_key_sha256='a'*64,policy_sha256='b'*64,origin='https://fixture.invalid');self.profile=dict(allowed_operations=['site.code.current.read'],live_current_binding=self.bind,host_environment_receipt_signing_public_key_b64=base64.b64encode(pub).decode());self.signed=dict(self.bind,contract=CONTRACT,observed_epoch=self.now,snapshot_nonce='c'*32,read_only=True,state='VERIFIED_LIVE_INSTALLED_CODE',files=[dict(relative_path='wp-content/mu-plugins/410-mad4b-original318-v3-readback.php',state='PRESENT',sha256='d'*64,size_bytes=10)]);self.sign();self.summary=dict(contract='mad4b.host-v129.current-readonly-refresh.v1',snapshot_sha256=hashlib.sha256(canonical(self.signed)).hexdigest(),site_uuid=self.row['site_uuid'],observed_epoch=self.now,signer_public_key_sha256=hashlib.sha256(pub).hexdigest(),write_authorized=False)
 def sign(self):self.signed['signature']=base64.b64encode(self.key.sign(canonical(self.signed))).decode()
 def verify(self):return m.verify_source(self.scope,self.row,self.profile,self.signed,self.summary,self.now,reader,Binding)
 def test_valid(self):r=self.verify();self.assertTrue(r['source_signature_verified']);self.assertFalse(r['v3_registration_verified'])
 def test_tamper(self):self.signed['files'][0]['sha256']='e'*64;self.assertRaises(ValueError,self.verify)
 def test_stale(self):self.now+=121;self.assertRaises(ValueError,self.verify)
 def test_cross_site(self):self.row['site_uuid']='wrong';self.assertRaises(ValueError,self.verify)
 def test_summary_mismatch(self):self.summary['snapshot_sha256']='f'*64;self.assertRaises(ValueError,self.verify)
 def test_write_profile(self):self.profile['allowed_operations'].append('write');self.assertRaises(ValueError,self.verify)
 def test_no_other_scope(self):self.scope='other:production';self.assertFalse(self.verify()['source_signature_verified'])
if __name__=='__main__':unittest.main(verbosity=2)
