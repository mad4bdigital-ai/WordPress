import datetime as dt,importlib.util,json,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
P=Path(__file__).resolve().parents[1];s=importlib.util.spec_from_file_location('scope_bridge',P/'scripts/check_company_native_write_bridge.py');m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class ScopeLineageTests(unittest.TestCase):
 def test_missing_and_mismatch_do_not_establish_lineage(self):
  now=dt.datetime.now(dt.timezone.utc)
  with tempfile.TemporaryDirectory() as d,patch.object(m,'site_report_path',return_value=Path(d)/'readiness.json'):
   self.assertEqual(m.scope_readiness('company-a','staging','a',now),({},None,'SCOPE_ENROLLMENT_EVIDENCE_MISSING'))
   (Path(d)/'readiness.json').write_text(json.dumps({'company':'company-a','environment':'production','target_uuid':'a'}));self.assertEqual(m.scope_readiness('company-a','staging','a',now),({},None,'SCOPE_ENROLLMENT_EVIDENCE_IDENTITY_MISMATCH'))
 def test_exact_stale_lineage_not_live_access(self):
  now=dt.datetime.now(dt.timezone.utc)
  with tempfile.TemporaryDirectory() as d,patch.object(m,'site_report_path',return_value=Path(d)/'readiness.json'):
   p=Path(d)/'readiness.json';p.write_text(json.dumps({'company':'company-a','environment':'staging','target_uuid':'a','access_active':True,'observed_utc':(now-dt.timedelta(seconds=1600)).isoformat()}));x,age,state=m.scope_readiness('company-a','staging','a',now);self.assertFalse(x['access_active']);self.assertEqual(state,'SCOPE_ENROLLMENT_EVIDENCE_PRESENT');self.assertEqual(age,1600)
 def test_missing_report_cannot_authorize_scope(self):
  from reconcile.company_native_write_bridge import evaluate
  x=evaluate(company='company-a',environment='staging',site_uuid='22222222-2222-4222-8222-222222222222',canonical_origin='https://staging.example.com',exact_preflights={},original_transport={},original_worker={},original_313={},manager_entitlements={});self.assertTrue(all(not s['original_305_ready'] and not s['original_313_write_verified'] for s in x['scopes'].values()))
 def test_bad_shared_registry_still_fail_closed(self):
  with patch.object(m,'read_json',side_effect=RuntimeError('NATIVE_SOURCE_READBACK_MISSING')):
   with self.assertRaisesRegex(RuntimeError,'NATIVE_SOURCE_READBACK_MISSING'):m.run()
