import sys,unittest,tempfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database_ddl_source_review import candidates,scan,review
class DDLReviewTests(unittest.TestCase):
    def test_direct(self):
        self.assertEqual(candidates('CREATE TABLE IF NOT EXISTS \x60{$wpdb->prefix}items\x60 ('),[('items','DIRECT_PREFIX_DDL_LITERAL',1)])
    def test_unique_assignment(self):
        self.assertEqual(candidates("$table=$wpdb->prefix.'items';\nCREATE TABLE $table ("),[('items','UNIQUE_LITERAL_ASSIGNMENT_DDL_CANDIDATE',2)])
    def test_ambiguous_and_dynamic(self):
        self.assertEqual(candidates("$table=$wpdb->prefix.'items';$table=$other;CREATE TABLE $table ("),[])
        self.assertEqual(candidates("$table=$wpdb->prefix.'items'.$suffix;CREATE TABLE $table ("),[])
    def test_no_assignment_after_ddl(self):
        self.assertEqual(candidates("CREATE TABLE $table (;$table=$wpdb->prefix.'items';"),[])
    def test_scan_excludes_symlinks_tests_and_unobserved_tables(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'plugin/tests').mkdir(parents=True)
            (root/'plugin/a.php').write_text('CREATE TABLE {$wpdb->prefix}items (')
            (root/'plugin/tests/a.php').write_text('CREATE TABLE {$wpdb->prefix}items (')
            (root/'plugin/b.php').symlink_to(root/'plugin/a.php')
            r,c=scan(root,{'items'});self.assertEqual(len(r['items']),1)
            self.assertEqual(c['unsafe_or_oversize_skipped'],1)
    def test_candidate_not_authority(self):
        c={'contract':'mad4b.database.structural-census-comparison.v1','authorizing':False,'mutation_performed':False,
           'source_site_uuid':'s','target_site_uuid':'t','target_environment':'production',
           'tables':[{'table':'items','state':'SOURCE_ONLY_PROVIDER_REVIEW'}]}
        r=review(c,{'items':[{'component':'one'}]},{'items':[{'component':'one'}]})
        self.assertEqual(r['tables'][0]['state'],'SHARED_COMPONENT_DDL_CANDIDATE')
        self.assertFalse(r['tables'][0]['migration_eligible'])
        self.assertFalse(r['runtime_identity_verified_by_scan'])

    def test_token_boundaries_and_component_deduplication(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'plugin').mkdir()
            (root/'plugin/a.php').write_text("<?php 'items'; 'items'; 'items_long';")
            (root/'plugin/b.php').write_text("<?php 'items';")
            r,_=scan(root,{'items','item'},mode='table_token')
            self.assertEqual(set(r),{'items'})
            self.assertEqual(len(r['items']),1)
            self.assertEqual(r['items'][0]['kind'],'EXACT_TABLE_NAME_TOKEN')
