import copy,sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from coverage_observation import review_pair,observe
from unittest.mock import patch
class Coverage(unittest.TestCase):
 def setUp(self):
  self.now=1000
  row=dict(locale='en',query_id=1,listing_id=2,widget_id='abc1234',market='de-usd',document_id=3)
  self.d=dict(contract='mad4b.native-lazy.auto-discovery.v1',site_host='fixture.test',observed_wcml_market={'country':'DE','currency':'USD'},discovered_count=1,candidates=[dict(row,query_generation='a',runtime_admitted=True)])
  self.c=dict(contract='mad4b.native-lazy.auto-coverage-queue.v1',site_host='fixture.test',observed_market={'country':'DE','currency':'USD'},has_written_certificates=False,discovered_count=1,statuses={'certified_active':1},prepared_at_utc='1970-01-01T00:10:00+00:00',matrix=[dict(row,source_revision='a',status='certified_active')])
 def test_legacy_is_historical_only(self):
  r=review_pair(self.d,self.c,self.now)
  self.assertEqual(r['timing_row_count'],0);self.assertFalse(r['current_source_generation_verified'])
 def test_cross_site_rejected(self):
  self.c['site_host']='other.test'
  with self.assertRaises(ValueError):review_pair(self.d,self.c,self.now)
 def test_generation_mismatch(self):
  self.c['matrix'][0]['source_revision']='b'
  with self.assertRaises(ValueError):review_pair(self.d,self.c,self.now)
 def test_timing_binding(self):
  f=dict(state='runtime_validated_timing_observed',oldest_audited_at=100,earliest_expiry_at=604900,observed_at=500,authorizing=False)
  self.d['candidates'][0]['certificate_freshness']=f
  self.c['matrix'][0]['certificate_timing']=dict(f,state='historical_validator_timing_observed')
  self.assertEqual(review_pair(self.d,self.c,self.now)['timing_row_count'],1)
  self.c['matrix'][0]['certificate_timing']['observed_at']=501
  with self.assertRaises(ValueError):review_pair(self.d,self.c,self.now)
 def test_pointer_unobserved(self):
  with patch('coverage_observation.safe_read',return_value=b'../other'):
   self.assertEqual(observe(self.now)['state'],'HISTORICAL_PAIR_UNOBSERVED')
