import importlib.util, json, os, tempfile, unittest, hashlib
from unittest.mock import patch
from pathlib import Path
P=Path(__file__).parents[1]/'ops/host-service-runtime/bin/company-release-html-epoch-reconcile-v1.py'
s=importlib.util.spec_from_file_location('epoch_reconcile',P);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class EpochReleaseTests(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory();self.root=Path(self.tmp.name);os.chmod(self.root,0o700)
  self.receipts=self.root/'receipts';self.plans=self.root/'plans';self.state=self.root/'state'
  for p in (self.receipts,self.plans,self.state):p.mkdir(mode=0o700)
  self.config=self.root/'nginx.conf';self.config.write_text('http {\n'+m.BEGIN+'\nmap $host $mad4b_public_html_global_epoch {\n default "|gcoldtoken0000";\n}\n'+m.END+'\n}\n');os.chmod(self.config,0o640)
 def tearDown(self):self.tmp.cleanup()
 def receipt(self,nonce,targets,**kw):
  plan={'contract':'mad4b.company-code-release.plan.v1','company':m.SITE,'environment':m.ENV,'site_uuid':m.SITE_UUID,'files':[{'target':x} for x in targets]}
  plan['plan_sha256']=m.sha(json.dumps(plan,ensure_ascii=False,sort_keys=True,separators=(',',':')).encode())
  pp=self.plans/(plan['plan_sha256']+'.json');pp.write_text(json.dumps(plan));os.chmod(pp,0o600)
  d={'contract':m.CONTRACT,'state':'APPLIED_VERIFIED','company':m.SITE,'environment':m.ENV,'site_uuid':m.SITE_UUID,'nonce':nonce,'plan_sha256':plan['plan_sha256']};d.update(kw)
  p=self.receipts/(nonce+'.json');p.write_text(json.dumps(d));os.chmod(p,0o600);return p
 def run_process(self,apply=False):return m.process(self.receipts,self.plans,self.state,self.config,apply=apply)
 def test_php_release_requests_global_epoch(self):self.assertTrue(m.needs_html_epoch({'files':[{'target':'wp-content/plugins/a/module.php'}]}))
 def test_js_release_requests_global_epoch(self):self.assertTrue(m.needs_html_epoch({'files':[{'target':'wp-content/mu-plugins/a.js'}]}))
 def test_css_only_does_not_request_html_epoch(self):self.assertFalse(m.needs_html_epoch({'files':[{'target':'wp-content/uploads/elementor/css/post-1.css'}]}))
 def test_wrong_identity_rejected(self):
  p=self.receipt('a'*32,['wp-content/plugins/a/a.php'],company='wayfatours')
  with self.assertRaises(m.Denied):m.load_receipt(p)
 def test_preview_does_not_mutate_config_or_state(self):
  self.receipt('b'*32,['wp-content/plugins/a/a.php']);before=self.config.read_bytes()
  r=self.run_process(False)
  self.assertEqual(r['processed'],1);self.assertEqual(r['results'][0]['action']['status'],'WOULD_ROTATE');self.assertEqual(self.config.read_bytes(),before);self.assertEqual(list((self.state/'processed').glob('*')),[])
 def test_css_only_receipt_is_ignored(self):
  self.receipt('c'*32,['wp-content/plugins/a/a.css']);self.assertEqual(self.run_process()['processed'],0)
 def test_invalid_global_epoch_block_rejected(self):
  self.config.write_text('http {}')
  with self.assertRaises(m.Denied):m.rotate_config(self.config,'gc123456789abc',apply=False)
 def test_apply_records_marker_after_verified_reload(self):
  self.receipt('d'*32,['wp-content/plugins/a/a.php']);inode=self.config.stat().st_ino
  def fake_run(cmd,**kwargs):
   out=''
   if 'grep' in cmd:out=__import__('re').search(r'\|gc[a-f0-9]{12}',self.config.read_text()).group(0)
   return type('R',(),{'returncode':0,'stdout':out,'stderr':''})()
  with patch.object(m.subprocess,'run',side_effect=fake_run):
   r=self.run_process(True);self.assertEqual(r['results'][0]['action']['status'],'ROTATED_VERIFIED');self.assertTrue(r['results'][0]['action']['inode_preserved']);self.assertEqual(self.config.stat().st_ino,inode)
   marker=next((self.state/'processed').glob('*.json'));d=json.loads(marker.read_text());self.assertEqual(d['receipt_sha256'],hashlib.sha256(next(self.receipts.glob('*.json')).read_bytes()).hexdigest())
   self.assertEqual(self.run_process(True)['processed'],0)
 def test_nginx_test_failure_rolls_back_in_place(self):
  self.receipt('1'*32,['wp-content/plugins/a/a.php']);before=self.config.read_bytes();inode=self.config.stat().st_ino
  def fail_test(cmd,**kwargs):
   if cmd[-1]=='-t':return type('R',(),{'returncode':1,'stdout':'','stderr':'invalid config'})()
   return type('R',(),{'returncode':0,'stdout':'','stderr':''})()
  with patch.object(m.subprocess,'run',side_effect=fail_test):
   with self.assertRaisesRegex(m.Denied,'NGINX_CONFIG_TEST_FAILED'):self.run_process(True)
  self.assertEqual(self.config.read_bytes(),before);self.assertEqual(self.config.stat().st_ino,inode)
  self.assertEqual(list((self.state/'processed').glob('*.json')),[])
 def test_nginx_readback_failure_rolls_back_in_place(self):
  self.receipt('2'*32,['wp-content/plugins/a/a.php']);before=self.config.read_bytes();inode=self.config.stat().st_ino
  def fail_readback(cmd,**kwargs):
   if any('grep' in str(x) for x in cmd):return type('R',(),{'returncode':1,'stdout':'','stderr':''})()
   return type('R',(),{'returncode':0,'stdout':'','stderr':''})()
  with patch.object(m.subprocess,'run',side_effect=fail_readback):
   with self.assertRaisesRegex(m.Denied,'NGINX_EPOCH_READBACK_FAILED'):self.run_process(True)
  self.assertEqual(self.config.read_bytes(),before);self.assertEqual(self.config.stat().st_ino,inode)
  self.assertEqual(list((self.state/'processed').glob('*.json')),[])
 def test_missing_or_tampered_plan_is_ignored(self):
  p=self.receipt('e'*32,['wp-content/plugins/a/a.php']);d=json.loads(p.read_text());(self.plans/(d['plan_sha256']+'.json')).write_text('{}')
  self.assertEqual(self.run_process()['processed'],0)
 def test_receipt_scope_must_match_plan(self):
  p=self.receipt('f'*32,['wp-content/plugins/a/a.php']);d=json.loads(p.read_text());d['site_uuid']='0'*36;p.write_text(json.dumps(d))
  self.assertEqual(self.run_process()['processed'],0)
if __name__=='__main__':unittest.main(verbosity=2)
