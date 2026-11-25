import unittest
from original_execution_observations import guards,lifecycle,continuity
class OriginalTests(unittest.TestCase):
 def test_guard_denial(self):
  r=guards({'observed_utc':'1970-01-01T00:00:00+00:00','read_only':True,'source_release_apply_executed_by_observer':False,'guards':[{'guard':'guard_original_306.py','state':'DEFER','safe_observe_only':True,'reason':'UNKNOWN_RELEASE_SOURCE_DO_NOT_OVERWRITE'}]},100)[0];self.assertEqual(r['blockers'],['UNKNOWN_RELEASE_SOURCE_DO_NOT_OVERWRITE']);self.assertFalse(r['write_authorization_conferred'])
 def test_history_not_authority(self):
  r=lifecycle({'observed_utc':'1970-01-01T00:00:00+00:00','historic_313_never_grants_new_write':True,'scopes':[{'company_code':'wayfa','environment':'production','cycle':{},'operations':{'content.write':{'current_312_ready':False,'historic_original_313_verified':True,'preflight_state':'BLOCKED'}}}]},400)[0];self.assertIn('OBSERVATION_STALE',r['blockers']);self.assertTrue(r['checks']['historic_original313_verified']);self.assertFalse(r['write_authorization_conferred'])
 def test_continuity_not_certification(self):
  r=continuity({'scope':'wayfa:production','observed_utc':'1970-01-01T00:00:00+00:00','status':'PASS','independent_313_certified':False},10);self.assertTrue(r['checks']['continuity_match_observed']);self.assertFalse(r['checks']['independent313_certified_at_observation']);self.assertFalse(r['independent_receipt_issued'])
if __name__=='__main__':unittest.main()
