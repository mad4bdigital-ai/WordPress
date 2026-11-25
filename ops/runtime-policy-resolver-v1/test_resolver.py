import unittest
from resolver import resolve_row,DEST,MCP,HOOKS
class Tests(unittest.TestCase):
 def fixture(self):return {'module':DEST,'source_sha256':'bridge','sites':{'wayfa':{'canonical_present':False,'canonical_matches':False,'canonical_sha256':None,'legacy_sha256':'engine','cli_load_state':'legacy_loaded'}}},{'destination_owner':'mu-plugins/'+DEST,'owner_sha256':'engine','destination_hook_counts':dict.fromkeys(HOOKS,1)}
 def test_single_engine(self):r,o=self.fixture();v=resolve_row(r,'wayfa',o,'bridge','engine');self.assertTrue(v['engine_owner_verified']);self.assertFalse(v['duplicate_engine_observed']);self.assertFalse(v['physical_parity'])
 def test_bridge(self):r,o=self.fixture();r['sites']['wayfa'].update(canonical_present=True,canonical_matches=True,canonical_sha256='bridge',cli_load_state='both_paths_loaded');self.assertTrue(resolve_row(r,'wayfa',o,'bridge','engine')['engine_owner_verified'])
 def test_duplicate_hook(self):r,o=self.fixture();o['destination_hook_counts']['transition_post_status']=2;self.assertFalse(resolve_row(r,'wayfa',o,'bridge','engine')['engine_owner_verified'])
 def test_wrong_owner(self):r,o=self.fixture();o['owner_sha256']='wrong';self.assertFalse(resolve_row(r,'wayfa',o,'bridge','engine')['engine_owner_verified'])
 def test_wrong_bridge(self):r,o=self.fixture();r['sites']['wayfa'].update(canonical_sha256='wrong',cli_load_state='both_paths_loaded');self.assertFalse(resolve_row(r,'wayfa',o,'bridge','engine')['engine_owner_verified'])
 def test_no_authority(self):r,o=self.fixture();v=resolve_row(r,'wayfa',o,'bridge','engine');self.assertIsNone(v['authorized']);self.assertIsNone(v['enabled']);self.assertFalse(v['activation_authorized'])
 def test_mcp_preserve(self):r,o=self.fixture();r['module']=MCP;self.assertEqual(resolve_row(r,'wayfa',o,'bridge','engine')['load_policy'],'PRESERVE_ORIGINAL_AUTHORITY_PATH')
 def test_unreviewed(self):r,o=self.fixture();r['module']='other.php';self.assertEqual(resolve_row(r,'wayfa',o,'bridge','engine')['classification'],'UNQUALIFIED_REVIEW_REQUIRED')
if __name__=='__main__':unittest.main(verbosity=2)
