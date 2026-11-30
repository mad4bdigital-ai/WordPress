import copy,base64,unittest
import test_native_v3_global_owner as fixtures
from native_intent import *
from cryptography.exceptions import InvalidSignature
class NativeIntent(unittest.TestCase):
 def setUp(self):
    f=fixtures.Owner();f.setUp();self.f=f
    self.site=dict(f.site,provider='registry_ssh_wpcli',host_id='registered-host')
    self.binding=f.verify(f.doc(7))
    self.target=native_target('site.code.atomic.install',self.site,f.owner,'d'*64)
    self.doc={'contract':CONTRACT,'target':self.target,'target_sha256':digest(self.target),
              'channel':'registry_ssh_wpcli','decision':'APPROVE','request_id':'1'*32,
              'issued_epoch':100,'expires_epoch':200}
    self.doc['signature']=base64.b64encode(f.keys['owner'].sign(body(self.doc))).decode()
 def run_verify(self,doc=None,target=None,owner=None,binding=None,now=150):
    return verify(doc or self.doc,target or self.target,owner or self.f.owner,self.f.reg,
                  binding or self.binding,now)
 def test_exact_ssh_intent_no_oauth_no_grant(self):
    r=self.run_verify()
    self.assertTrue(r['owner_signature_verified'])
    self.assertFalse(r['oauth_required'])
    self.assertFalse(r['authorization_conferred'])
    self.assertFalse(r['execution_dispatched'])
 def test_channel_and_operation_changes_denied(self):
    for field,value in [('channel','docker_wpcli'),('operation','authority.persistent.activate'),
                        ('site_uuid','other'),('review_digest','f'*64)]:
        t=dict(self.target,**{field:value})
        with self.assertRaises(ValueError):self.run_verify(target=t)
 def test_unsigned_and_expired_denied(self):
    d=dict(self.doc,signature=base64.b64encode(b'x'*64).decode())
    with self.assertRaises(InvalidSignature):self.run_verify(doc=d)
    with self.assertRaisesRegex(ValueError,'NOT_CURRENT'):self.run_verify(now=200)
 def test_owner_or_site_revocation_denied(self):
    with self.assertRaisesRegex(ValueError,'GLOBAL_OWNER'):self.run_verify(owner=dict(self.f.owner,state='OWNER_REVOKED'))
    with self.assertRaisesRegex(ValueError,'SITE_BINDING'):self.run_verify(binding=dict(self.binding,state='REVOKED'))
 def test_unregistered_channel_denied(self):
    with self.assertRaisesRegex(ValueError,'CHANNEL'):native_target('site.code.atomic.install',dict(self.site,provider='unregistered'),self.f.owner,'d'*64)
