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
