import unittest,sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_instance_impact import parse,review
class ImpactTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'fixture','environment':'staging','site_uuid':'site','origin':'https://fixture.test'}
        self.t={'contract':'mad4b.faore.native-operator-dynamic-target.v1','company_id':'fixture','environment':'staging','site_uuid':'site','canonical_origin':'https://fixture.test','coolify_service_uuid':'a'*24,'target_container_id':'b'*64,'database_container_id':'c'*64,'authorization_created':False}
        self.wp={'endpoint_sha256':'d'*64};self.s={'tables':{'one':{}}}
        self.raw=(('a'*64)+'\tTARGET\tInnoDB\tBASE TABLE\t2\t100\t40\t0\n'+('b'*64)+'\tOTHER\tInnoDB\tBASE TABLE\t1\t50\t20\t0\n'+('c'*64)+'\tSYSTEM\tNONE\tSYSTEM VIEW\t3\t0\t0\t3\n').encode()
    def test_coverage_not_authority(self):
        r=review(self.i,self.t,self.wp,self.s,self.raw)
        self.assertEqual(r['target_tables_outside_observed_prefix'],1);self.assertEqual(r['scopes']['OTHER']['schema_count'],1);self.assertFalse(r['instance_impact_verified']);self.assertFalse(r['authorizing'])
    def test_duplicate(self):
        with self.assertRaises(ValueError):parse(self.raw+self.raw)
    def test_second_target(self):
        with self.assertRaises(ValueError):parse(self.raw.replace(b'OTHER',b'TARGET'))
    def test_missing_target(self):
        with self.assertRaises(ValueError):parse(self.raw.replace(b'TARGET',b'OTHER'))
    def test_invalid_count(self):
        with self.assertRaises(ValueError):parse(self.raw.replace(b'\t3\t0\t0\t3',b'\t3\t0\t0\t4'))
    def test_malformed_hash(self):
        with self.assertRaises(ValueError):parse(self.raw.replace(b'a'*64,b'bad'))
    def test_prefix_conflict(self):
        self.s['tables'].update(two={},three={})
        with self.assertRaisesRegex(ValueError,'COVERAGE_CONFLICT'):review(self.i,self.t,self.wp,self.s,self.raw)
