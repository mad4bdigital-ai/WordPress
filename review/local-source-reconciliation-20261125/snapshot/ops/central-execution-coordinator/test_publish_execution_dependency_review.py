import unittest,tempfile
from pathlib import Path
from unittest.mock import patch
import publish_execution_dependency_review as p
class Tests(unittest.TestCase):
 def test_cadence_and_changed(self):
  with tempfile.TemporaryDirectory() as d,patch.object(p,'OUT',Path(d)/'review.json'):
   r=lambda:{'dependency_fingerprint':'a','nodes':[],'dispatch_attempted':False};a=p.publish(1000,r);self.assertTrue(a['dependency_changed']);self.assertEqual(p.publish(1001,r)['state'],'CADENCE_NOT_DUE');self.assertFalse(p.publish(1200,r)['dependency_changed']);self.assertTrue(p.publish(1400,lambda:{'dependency_fingerprint':'b','nodes':[]})['dependency_changed'])
if __name__=='__main__':unittest.main()
