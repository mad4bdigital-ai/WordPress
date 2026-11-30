import unittest
from release_impact_review import impact,inventory
class ReviewTests(unittest.TestCase):
    def test_identical(self): self.assertEqual(impact({'a':('h',1)},{'a':('h',1)})['classification'],'same_packaged_content')
    def test_modified(self): self.assertEqual(impact({'a':('h',1)},{'a':('j',1)})['modified'],['a'])
    def test_removed(self): self.assertEqual(impact({'a':('h',1)},{})['removed'],['a'])
    def test_added(self): self.assertEqual(impact({}, {'a':('h',1)})['added'],['a'])
    def test_invalid_path(self):
        with self.assertRaises(ValueError): inventory([{'path':'../a','sha256':'a'*64,'bytes':1}])
    def test_duplicate(self):
        r={'path':'a','sha256':'a'*64,'bytes':1}
        with self.assertRaises(ValueError): inventory([r,r])
    def test_invalid_hash(self):
        with self.assertRaises(ValueError): inventory([{'path':'a','sha256':'invalid','bytes':1}])
if __name__=='__main__': unittest.main()
