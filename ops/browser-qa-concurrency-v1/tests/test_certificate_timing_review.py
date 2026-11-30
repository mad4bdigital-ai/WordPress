import json,subprocess,sys,tempfile,time,unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT))
from scheduling_review import certificate_timing_review
class Timing(unittest.TestCase):
 def row(self,a=100,observed=200,**kw):
  return dict(query_id=1,listing_id=2,document_id=3,locale='en',market='de-usd',
   certificate_timing=dict(state='historical_validator_timing_observed',oldest_audited_at=a,earliest_expiry_at=a+604800,observed_at=observed,authorizing=False),**kw)
 def doc(self,rows):
  return dict(contract='mad4b.native-lazy.auto-coverage-queue.v1',has_written_certificates=False,matrix=rows)
 def test_due_and_expiry(self):
  for now,state in [(200,'HISTORICAL_REFRESH_WINDOW_FUTURE'),(345700,'HISTORICAL_REFRESH_REVIEW_DUE'),(604901,'HISTORICAL_EXPIRY_PASSED')]:
   r=certificate_timing_review(self.doc([self.row()]),now)
   self.assertEqual(r['rows'][0]['state'],state)
   self.assertFalse(r['current_certificate_validity_verified'])
 def test_duplicates_and_conflict(self):
  self.assertEqual(len(certificate_timing_review(self.doc([self.row(),self.row(observed=201)]),300)['rows']),1)
  r=certificate_timing_review(self.doc([self.row(),self.row(a=101)]),300)
  self.assertEqual(r['rows'][0]['state'],'CONFLICTING_HISTORICAL_TIMING')
 def test_invalid_or_legacy_unobserved(self):
  row=self.row();row['certificate_timing']['earliest_expiry_at']+=1
  self.assertEqual(certificate_timing_review(self.doc([row,{}]),300)['rows'],[])
 def test_future_observation(self):
  self.assertEqual(certificate_timing_review(self.doc([self.row(observed=301)]),300)['rows'],[])
 def test_original_classifier_pipeline(self):
  src=ROOT.parent/'native-lazy-auto-coverage-20261116'
  fixture=json.loads((src/'evidence/observed-source-manifest.json').read_text())
  now=int(time.time());candidate=next(x for x in fixture['candidates'] if x.get('runtime_admitted') is True)
  candidate['certificate_freshness']=dict(state='runtime_validated_timing_observed',oldest_audited_at=now-4*86400,earliest_expiry_at=now+3*86400,observed_at=now,authorizing=False)
  with tempfile.TemporaryDirectory() as t:
   p=Path(t);(p/'source.json').write_text(json.dumps(fixture))
   subprocess.run([sys.executable,str(src/'classify-coverage.py'),str(p/'source.json'),str(src/'evidence/observed-ssr-390-1920.jsonl'),str(p/'coverage.json')],check=True,capture_output=True)
   result=json.loads((p/'coverage.json').read_text());r=certificate_timing_review(result,int(time.time()))
   self.assertEqual(len(r['rows']),1)
   self.assertEqual(r['rows'][0]['state'],'HISTORICAL_REFRESH_REVIEW_DUE')
   self.assertFalse(r['execution_performed'])
   self.assertEqual(len(result['queue']),1)
