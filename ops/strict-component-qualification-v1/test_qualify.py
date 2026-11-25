import unittest
from qualify import parse_map,classify

def wrap(*rows):return ('<?php\n'+"defined('ABSPATH')||exit;\nreturn [\n"+'\n'.join(rows)+'\n];\n').encode()
A=" ['a.php','mad4b-platform/modules/early/a.php'],"
B=" ['b.php','mad4b-commerce/modules/compat/b.php'],"
class Tests(unittest.TestCase):
 def test_order(self):self.assertEqual([a for a,b in parse_map(wrap(B,A))],['b.php','a.php'])
 def test_duplicate(self):self.assertRaises(ValueError,parse_map,wrap(A,A))
 def test_invalid_path(self):self.assertRaises(ValueError,parse_map,wrap(" ['a.php','mad4b-platform/modules/../a.php'],"))
 def test_name_mismatch(self):self.assertRaises(ValueError,parse_map,wrap(" ['a.php','mad4b-platform/modules/early/b.php'],"))
 def test_unknown_root(self):self.assertRaises(ValueError,parse_map,wrap(" ['a.php','other/modules/early/a.php'],"))
 def test_no_eval(self):self.assertRaises(ValueError,parse_map,wrap(A,'do_something();'))
 def test_canonical(self):self.assertEqual(classify('a','b','a'),'canonical_match')
 def test_legacy(self):self.assertEqual(classify('a','a',None),'legacy_match')
 def test_diff(self):self.assertEqual(classify('a','b','c'),'present_different')
 def test_absent(self):self.assertEqual(classify('a',None,None),'absent')
if __name__=='__main__':unittest.main(verbosity=2)
