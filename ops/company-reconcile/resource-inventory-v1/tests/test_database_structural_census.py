import copy,sys,unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_schema_census as c
class CensusTests(unittest.TestCase):
    def setUp(self):
        self.identity={'company':'example','site_uuid':'target','origin':'https://example.test','environment':'production'}
        self.row={'table':{'ENGINE':'InnoDB'},'columns':[{'COLUMN_NAME':'id'}],'indexes':[],'constraints':[],'keys':[]}
        self.a={'contract':c.CONTRACT,'site_uuid':'source','origin':'https://source.test','environment':'staging','enrolled':True,'read_only':True,'authorizing':False,'complete_schema_verified':False,'tables':{'items':self.row}}
        self.b=copy.deepcopy(self.a);self.b.update({k:self.identity[k] for k in ('site_uuid','origin','environment')})
    def test_matches_never_authorize(self):
        c.validate(self.b,self.identity)
        r=c.compare(self.a,self.b)
        self.assertEqual(r['tables'][0]['state'],'OBSERVED_METADATA_MATCH')
        self.assertFalse(r['complete_schema_verified'])
        self.assertFalse(r['authorizing'])
    def test_metadata_change_and_preserve_target(self):
        self.b['tables']['items']['indexes']=[{'INDEX_NAME':'new'}]
        self.b['tables']['local']=self.row
        r=c.compare(self.a,self.b)
        self.assertEqual(r['tables'][0]['different_families'],['indexes'])
        self.assertEqual(r['tables'][1]['state'],'PRESERVE_TARGET_ONLY')
    def test_identity_and_incomplete_columns_denied(self):
        with self.assertRaises(ValueError):c.validate(dict(self.b,site_uuid='wrong'),self.identity)
        self.b['tables']['items']['columns']=[]
        with self.assertRaises(ValueError):c.validate(self.b,self.identity)
    def test_no_remote_fallback(self):
        with patch.object(c.live,'reader_selection',return_value='PINNED_STAGING_READ'),patch.object(c.live,'local_operator') as operator:
            with self.assertRaisesRegex(ValueError,'NOT_QUALIFIED'):c.local_snapshot(self.identity,{'scopes':{}},None)
            operator.assert_not_called()

    def test_scope_conflict_rejected_before_reader(self):
        key='example:production'
        scope={'allow_operator':True,'site_uuid':'foreign'}
        binding={'site_uuid':'target','canonical_origin':self.identity['origin'],'target_container':'php-fixture'}
        with patch.object(c.live,'reader_selection',return_value='ORIGINAL_LOCAL_WPCLI_READ'),patch.object(c.live,'local_operator') as op:
            with self.assertRaisesRegex(ValueError,'IDENTITY_CONFLICT'):
                c.local_snapshot(self.identity,{'scopes':{key:scope}},binding)
            op.assert_not_called()
    def test_busy_final_read_discards_snapshot(self):
        from unittest.mock import Mock
        class Deferred(Exception): pass
        class Blocked(Exception): pass
        m=Mock();m.Deferred=Deferred;m.Blocked=Blocked
        m.exact_container.return_value=('resolved',{'proof':'before'})
        m.wp.return_value=self.b
        m.origin_proof.side_effect=Deferred('wpcli_slot_busy')
        key='example:production'
        binding={'site_uuid':'target','canonical_origin':self.identity['origin'],'target_container':'php-fixture'}
        with patch.object(c.live,'reader_selection',return_value='ORIGINAL_LOCAL_WPCLI_READ'),patch.object(c.live,'local_operator',return_value=m):
            with self.assertRaises(c.CensusDeferred):
                c.local_snapshot(self.identity,{'scopes':{key:{'allow_operator':True}}},binding)
        self.assertEqual(m.wp.call_count,1)
