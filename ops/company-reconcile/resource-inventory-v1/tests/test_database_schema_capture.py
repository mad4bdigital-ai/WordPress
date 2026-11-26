import sys,unittest
from pathlib import Path
from unittest.mock import patch,Mock
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import database_schema_capture as c
class CaptureTests(unittest.TestCase):
    def setUp(self):
        self.i={'company':'example','environment':'staging','site_uuid':'site','origin':'https://example.test'}
        self.policy={'revoked':False,'allow_raw_sql':True,'scopes':{'example:staging':{'allow_operator':True,'allow_sql':True}}}
        self.snapshot={'tables':{'items':{'table':{'TABLE_TYPE':'BASE TABLE'}}}}
    def test_staging_scope(self):
        c.check_scope(self.i,self.policy)
        with self.assertRaises(ValueError):c.check_scope(dict(self.i,environment='production'),self.policy)
    def test_revocation(self):
        with self.assertRaises(ValueError):c.check_scope(self.i,dict(self.policy,revoked=True))
    def test_scope_conflict(self):
        self.policy['scopes']['example:staging']['site_uuid']='foreign'
        with self.assertRaises(ValueError):c.check_scope(self.i,self.policy)
    def test_table_scope(self):
        self.assertEqual(c.physical_name('wp_','items',self.snapshot),'wp_items')
        for table in ('unknown','--all-databases','items;'):
            with self.assertRaises(ValueError):c.physical_name('wp_',table,self.snapshot)
    def test_fixed_schema_only_command(self):
        with patch.object(c.subprocess,'run',return_value=Mock(returncode=0,stdout=b'CREATE TABLE `wp_items` (id INT);\n')) as run:
            c.dump_schema({'database_container_id':'a'*64},'wp_items')
            args=run.call_args.args[0]
            self.assertIn('--no-data',args[5]);self.assertIn('--skip-triggers',args[5])
            self.assertEqual(args[-1],'wp_items')
    def test_failed_dump_rejected(self):
        with patch.object(c.subprocess,'run',return_value=Mock(returncode=1,stdout=b'')):
            with self.assertRaises(ValueError):c.dump_schema({'database_container_id':'a'*64},'wp_items')

    def test_multi_table_scope_sorted_and_exact(self):
        payload=b'CREATE TABLE `wp_a` (id INT);\nCREATE TABLE `wp_b` (id INT);\n'
        with patch.object(c.subprocess,'run',return_value=Mock(returncode=0,stdout=payload)) as run:
            self.assertEqual(c.dump_schema({'database_container_id':'a'*64},['wp_b','wp_a']),payload)
            self.assertEqual(run.call_args.args[0][-2:],['wp_a','wp_b'])
    def test_duplicate_and_missing_scope_rejected(self):
        with self.assertRaises(ValueError):c.table_scope(['wp_a','wp_a'])
        with self.assertRaises(ValueError):c.table_scope([])
        with patch.object(c.subprocess,'run',return_value=Mock(returncode=0,stdout=b'CREATE TABLE `wp_a` (id INT);\n')):
            with self.assertRaises(ValueError):c.dump_schema({'database_container_id':'a'*64},['wp_a','wp_b'])
    def test_extra_table_rejected(self):
        with patch.object(c.subprocess,'run',return_value=Mock(returncode=0,stdout=b'CREATE TABLE `wp_a` (id INT);\nCREATE TABLE `wp_b` (id INT);\n')):
            with self.assertRaises(ValueError):c.dump_schema({'database_container_id':'a'*64},'wp_a')

    def test_combined_reader_keeps_scope_and_profile_checks(self):
        from unittest.mock import Mock
        m=Mock()
        class Deferred(Exception): pass
        class Blocked(Exception): pass
        m.Deferred=Deferred;m.Blocked=Blocked
        m.exact_container.return_value=('fixture',{'proof':'same'})
        m.origin_proof.return_value={'proof':'same'}
        m.wp.return_value={'endpoint':{'fixture':1},'schema':{'fixture':2}}
        binding={'site_uuid':'site','canonical_origin':'https://example.test'}
        with patch.object(c.live,'reader_selection',return_value='ORIGINAL_LOCAL_WPCLI_READ'), \
             patch.object(c.live,'local_operator',return_value=m), \
             patch.object(c,'validate_wp',side_effect=lambda r,i:r), \
             patch.object(c,'validate',side_effect=lambda r,i:r):
            self.assertEqual(c.combined_observation(self.i,self.policy,binding),({'fixture':1},{'fixture':2}))
            self.assertEqual(m.wp.call_count,1)
            m.origin_proof.return_value={'proof':'changed'}
            with self.assertRaisesRegex(ValueError,'PROFILE_CHANGED'):
                c.combined_observation(self.i,self.policy,binding)

    def test_busy_read_retries_until_available_not_fixed_count(self):
        t=[0.0];calls=[]
        def read():
            calls.append(1)
            if len(calls)<8:raise c.CensusDeferred('busy')
            return 'ready'
        self.assertEqual(c.available_read(read,100,clock=lambda:t[0],sleep=lambda d:t.__setitem__(0,t[0]+d)),'ready')
        self.assertEqual(len(calls),8)
    def test_busy_budget_exhausted(self):
        t=[0.0]
        def read():raise c.CensusDeferred('busy')
        with self.assertRaisesRegex(c.CensusDeferred,'BUDGET_EXHAUSTED'):
            c.available_read(read,2,clock=lambda:t[0],sleep=lambda d:t.__setitem__(0,t[0]+d))
        self.assertEqual(t[0],2)
    def test_non_contention_error_never_retried(self):
        fn=Mock(side_effect=ValueError('identity drift'))
        with self.assertRaises(ValueError):c.available_read(fn,100)
        fn.assert_called_once()

    def test_plan_drift_rejects_before_dump(self):
        op=Mock()
        op.authority.return_value=self.policy
        wp={'table_prefix':'wp_'}
        with patch.object(c,'target_key',return_value={'fixture':True}), \
             patch.object(c,'combined_observation',return_value=(wp,self.snapshot)), \
             patch.object(c,'verify_endpoint') as endpoint, \
             patch.object(c,'dump_schema') as dump:
            with self.assertRaisesRegex(ValueError,'PLANNED_BATCH_PREIMAGE_CHANGED'):
                c.capture(self.i,op,self.policy,{},'items',Path('/unused'),expected_batch_sha256='a'*64)
            endpoint.assert_not_called();dump.assert_not_called()
    def test_exact_batch_digest_shared_with_plan(self):
        from compare import digest
        expected=digest({'identity':self.i,'tables':{'items':digest(self.snapshot['tables']['items'])}})
        self.assertEqual(c.batch_digest(self.i,self.snapshot,['items']),expected)
        with self.assertRaisesRegex(ValueError,'PLANNED_TABLE_MISSING'):
            c.batch_digest(self.i,self.snapshot,['missing'])
    def test_plan_bound_capture_retains_receipt_digest(self):
        import tempfile
        op=Mock();op.authority.return_value=self.policy
        wp={'table_prefix':'wp_'}
        expected=c.batch_digest(self.i,self.snapshot,['items'])
        with tempfile.TemporaryDirectory() as d, \
             patch.object(c,'target_key',return_value={'fixture':True}), \
             patch.object(c,'combined_observation',return_value=(wp,self.snapshot)), \
             patch.object(c,'verify_endpoint'), \
             patch.object(c,'dump_schema',return_value=b'CREATE TABLE fixture (id INT);'):
            r=c.capture(self.i,op,self.policy,{},'items',Path(d),expected_batch_sha256=expected)
            self.assertTrue(r['planned_batch_preimage_matched'])
            self.assertEqual(r['observed_batch_sha256'],expected)
            self.assertFalse(r['authorizing'])
