import unittest
from storage_contract import contracts,StorageIndex,attach
from lineage import sha
class Storage(unittest.TestCase):
    def test_scope_and_modes(self):
        raw=b"get_option('rate_policy'); update_option('rate_policy',1); get_post_meta($id,'rate_policy',true); get_term_meta($id,'rate_policy',true);"
        r=contracts(raw);self.assertEqual(len(r),3);self.assertIn({'get','update'},r.values())
    def test_dynamic_sensitive_and_personal_excluded(self):
        self.assertEqual(contracts(b"get_option('secret_token'); get_option('prefix_'.$id); get_user_meta($id,'profile',true);"),{})
    def test_table_reference_only(self):
        r=contracts(b"$t=$wpdb->prefix.'jet_cct_fixture';")
        self.assertEqual([(k[0],v) for k,v in r.items()],[('cct_table',{'reference'})])
    def test_read_write_distinct(self):
        a=b"get_option('rate_policy');";i=StorageIndex();i.add('new.php',b"update_option('rate_policy',1);")
        row={'path':'mu/old.php','difference':'live_only_preserve','target_sha256':sha(a)}
        r=i.review(row,a);self.assertEqual(r['candidates'][0]['counts']['different_access_modes'],1)
        self.assertFalse(r['ownership_verified'])
        with self.assertRaises(ValueError):i.review(row,b'changed')
    def test_attach_preserves_open(self):
        raw=b"get_option('rate_policy');";d={'path':'mu/old.php','difference':'live_only_preserve','target_sha256':sha(raw)}
        w={'contract':'mad4b.source-reconciliation-fleet-worklist.v1','source_sha':'a','rows':[{'delta':d,'targets':['a','b'],'disposition':'OPEN'}],'open_conflicts':2}
        r={'contract':'mad4b.static-storage-contract-review.v1','source_commit':'a','receipt_sha256':'b','values_read':False,'authorizing':False,'mutation_performed':False,'rows':[StorageIndex().review(d,raw)]}
        self.assertEqual(attach(w,r,'b')['open_conflicts'],2)
        with self.assertRaises(ValueError):attach(w,r,'c')
