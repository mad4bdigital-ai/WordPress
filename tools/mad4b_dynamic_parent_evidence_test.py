import pathlib,unittest
class EvidenceContract(unittest.TestCase):
 def test_read_only_contract(self):
  s=pathlib.Path(__file__).with_name('mad4b_dynamic_parent_evidence.php').read_text()
  self.assertIn("'mutation_performed'=>false",s)
  for forbidden in ('wp_update_post(', 'wp_delete_post(', 'update_post_meta(', 'DELETE FROM ', 'UPDATE {$wpdb->posts}'):
   self.assertNotIn(forbidden,s)
 def test_evidence_not_repair(self):
  s=pathlib.Path(__file__).with_name('mad4b_dynamic_parent_evidence.php').read_text()
  self.assertIn('CHANGED_SINCE_SNAPSHOT',s)
  self.assertIn('MEDIA_ORPHAN_PARENT',s)
  self.assertIn('MENU_ITEM_ORPHAN_PARENT',s)
if __name__=='__main__':unittest.main()
