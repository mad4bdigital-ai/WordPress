import sys,unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from slot_observation import classify,observe
class Slot(unittest.TestCase):
 def test_exact_identity(self):
  r=classify('1: FLOCK ADVISORY WRITE 7 00:1b:152 0 EOF\n2: FLOCK ADVISORY WRITE 8 00:2b:152 0 EOF\n',(0,27,152))
  self.assertEqual(r['holder_count'],1);self.assertTrue(r['slot_busy'])
 def test_waiter_not_holder(self):
  r=classify('1: -> FLOCK ADVISORY WRITE 7 00:1b:152 0 EOF\n',(0,27,152))
  self.assertFalse(r['slot_busy']);self.assertEqual(r['waiting_count'],1)
 def test_posix_not_flock(self):
  self.assertFalse(classify('1: POSIX ADVISORY WRITE 7 00:1b:152 0 EOF\n',(0,27,152))['slot_busy'])
 def test_malformed_fail(self):
  with self.assertRaises(ValueError):classify('broken',(0,27,152))
 def test_unobserved(self):
  with patch('slot_observation.identity',side_effect=OSError):
   r=observe();self.assertIsNone(r['slot_busy']);self.assertFalse(r['lock_acquired'])
