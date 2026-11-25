"""Acceptance tests only: ephemeral keys and temporary storage; never a live issuer."""
import base64, hashlib, importlib.util, tempfile, unittest
from pathlib import Path
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
from cryptography.hazmat.primitives.serialization import Encoding, PublicFormat
ROOT=Path('/opt/mad4b-company-transport/native-313-independent')
SRC=ROOT/'host-authority-v102/original313_current_checkpoint_renewal.py'
PIN='9e60a1798b5e3d69be8650742ead31d28e5835e769c587cbbde141b41c7fbc4a'
assert hashlib.sha256(SRC.read_bytes()).hexdigest()==PIN
spec=importlib.util.spec_from_file_location('renewal_under_test',SRC); m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
v=m.pinned(m.V99,m.V99_SHA,'test_v99');g=m.pinned(m.GATE,m.GATE_SHA,'test_gate')
class Acceptance(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory(prefix='mad4b-renewal-test-');self.addCleanup(self.tmp.cleanup);p=Path(self.tmp.name);assert p.is_relative_to(Path('/tmp')) and p!=v.ROOT;self.store=v.PrivateStore(p)
  self.a=Ed25519PrivateKey.generate();self.b=Ed25519PrivateKey.generate();self.ap=self.a.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw);self.bp=self.b.public_key().public_bytes(Encoding.Raw,PublicFormat.Raw);self.now=1800000000
  self.ledger=dict(contract=g.LEDGER,company='all-royal-egypt',environment='staging',site_uuid='11111111-1111-4111-8111-111111111111',target_host_id='hosting-2',ssh_principal='synthetic-test',revision=1,grant_revision=0,anchor_nonce='a'*32,state='ACTIVE',event_id='b'*32,previous_event_sha256='0'*64,issued_epoch=self.now-100,expires_epoch=self.now-55)
  self.ledger['signature']=base64.b64encode(self.a.sign(g.body(self.ledger,g.FIELDS,'MAD4B_ORIGINAL_HOST_LEDGER_V1'))).decode();event=hashlib.sha256(g.body(self.ledger,g.FIELDS,'MAD4B_ORIGINAL_HOST_LEDGER_V1')).hexdigest()
  self.cp={k:self.ledger[k] for k in ('company','environment','site_uuid','revision','grant_revision','anchor_nonce','state')};self.cp.update(contract=g.CHECKPOINT,event_sha256=event,issued_epoch=self.now-100,expires_epoch=self.now-55);self.cp['signature']=base64.b64encode(self.b.sign(g.body(self.cp,g.C_FIELDS,'MAD4B_ORIGINAL_HOST_CHECKPOINT_V1'))).decode()
  self.receipt={k:self.ledger[k] for k in ('company','environment','site_uuid','revision','anchor_nonce','state')};self.receipt.update(contract=v.RECEIPT,job_id=self.ledger['event_id'],operation_id=m.ISSUE,event_sha256=event,checkpoint_sha256=m.checkpoint_digest(g,self.cp),wp_signed_message_sha256='c'*64,issued_epoch=self.now-100);self.receipt['signature']=base64.b64encode(self.b.sign(m.RECEIPT_DOMAIN+v.canonical({k:self.receipt[k] for k in v.RECEIPT_FIELDS}))).decode()
  self.wp={k:self.ledger[k] for k in ('company','environment','site_uuid','revision','anchor_nonce','state')};self.wp.update(contract='mad4b.original318.host-anchor-current-readback.v2',source='original318_fresh_wp_readback',readback_verified=True,current_anchor_signature_verified=True,signed_anchor_active_in_option=True,original313_certified=False,write_authorized=False,current_anchor_eligible=False,observed_epoch=self.now,signed_anchor_message_sha256='c'*64)
  self.lp=self.store.path('revisions',m.SCOPE);self.cp_path=self.store.path('checkpoints',m.SCOPE);self.rp=self.store.path('receipts',self.ledger['event_id']+'.json')
  for path,row in ((self.lp,self.ledger),(self.cp_path,self.cp),(self.rp,self.receipt)):self.store.write_new(path,row)
 def renew(self):return m.renew_current(self.ledger,self.wp,self.receipt,self.ap,self.b,store=self.store,now=self.now)
 def unchanged(self):self.assertEqual(self.store.read(self.cp_path),self.cp);self.assertEqual(self.store.read(self.lp),self.ledger);self.assertEqual(self.store.read(self.rp),self.receipt)
 def denied(self):
  with self.assertRaises(ValueError):self.renew()
  self.unchanged()
 def test_renewal_and_archive(self):
  r=self.renew();self.assertEqual(r['state'],'ORIGINAL313_CURRENT_CHECKPOINT_RENEWED');self.assertFalse(r['grant_issued']);self.assertFalse(r['anchor_issued']);c=self.store.read(self.cp_path);g.sigcheck(c,g.C_FIELDS,g.CHECKPOINT,'MAD4B_ORIGINAL_HOST_CHECKPOINT_V1',self.bp,self.now);self.assertEqual(c['expires_epoch'],self.now+45);self.assertEqual(c['revision'],1);self.assertEqual(c['grant_revision'],0);self.assertEqual(self.store.read(self.lp),self.ledger);self.assertEqual(self.store.read(self.rp),self.receipt);self.assertEqual(self.store.read(self.store.root/'checkpoint-history'/('checkpoint-'+self.receipt['checkpoint_sha256']+'.json')),self.cp)
 def test_dedup(self):
  self.renew();before=self.cp_path.read_bytes();self.assertEqual(self.renew()['state'],'ORIGINAL313_CURRENT_CHECKPOINT_ALREADY_FRESH');self.assertEqual(before,self.cp_path.read_bytes())
 def test_second_cycle(self):
  self.renew();self.now+=30;self.wp['observed_epoch']=self.now;self.assertEqual(self.renew()['state'],'ORIGINAL313_CURRENT_CHECKPOINT_RENEWED');self.assertEqual(self.store.read(self.rp),self.receipt)
 def test_stale(self):self.wp['observed_epoch']-=16;self.denied()
 def test_other_site(self):self.wp['site_uuid']='other';self.denied()
 def test_revoked(self):self.wp['state']='REVOKED';self.denied()
 def test_claimed_write(self):self.wp['write_authorized']=True;self.denied()
 def test_bad_receipt(self):
  orig=dict(self.receipt);self.receipt['signature']='invalid'
  with self.assertRaises(ValueError):self.renew()
  self.receipt=orig;self.unchanged()
 def test_expired_anchor_remains_non_authorizing(self):
  self.wp.update(state='EXPIRED',signed_anchor_active_in_option=False,prior_grants_ineligible=True);r=self.renew();self.assertFalse(r['grant_issued']);self.assertFalse(r['anchor_issued']);self.assertFalse(self.wp['write_authorized']);self.assertEqual(self.wp['state'],'EXPIRED')
 def gate_readback(self, job=None):
  job=job or {**{k:self.ledger[k] for k in ('company','environment','site_uuid','target_host_id','ssh_principal')},'anchor_revision':1,'grant_revision':0,'job_id':'d'*32}
  return g.verify_fresh_current(job,self.ledger,self.store.read(self.cp_path),self.wp,self.ap,self.bp,now=self.now)
 def test_fresh_checkpoint_never_restores_expired_anchor(self):
  self.wp.update(state='EXPIRED',signed_anchor_active_in_option=False,prior_grants_ineligible=True)
  self.renew()
  self.assertGreater(self.store.read(self.cp_path)['expires_epoch'],self.now)
  with self.assertRaisesRegex(ValueError,'ORIGINAL318_CURRENT_STATE_NOT_INDEPENDENTLY_VERIFIED'):self.gate_readback()
  self.assertEqual(self.store.read(self.lp),self.ledger);self.assertEqual(self.store.read(self.rp),self.receipt)
 def test_active_anchor_and_fresh_checkpoint_still_non_authorizing(self):
  self.renew();r=self.gate_readback();self.assertEqual(r['state'],'CURRENT_ORIGINAL_REVISION_MATCHED__NONAUTHORIZING');self.assertFalse(r['execution_authorized']);self.assertFalse(r['original313_certified'])
 def test_revocation_after_renewal_blocks_gate(self):
  self.renew();self.wp['state']='REVOKED'
  with self.assertRaisesRegex(ValueError,'ORIGINAL318_CURRENT_STATE_NOT_INDEPENDENTLY_VERIFIED'):self.gate_readback()
 def test_anchor_fresh_but_checkpoint_expired_blocks_gate(self):
  with self.assertRaisesRegex(ValueError,'FRESH_CURRENT_CHECKPOINT_EXPIRED_OR_REPLAYED'):self.gate_readback()
if __name__=='__main__':unittest.main(verbosity=2)
