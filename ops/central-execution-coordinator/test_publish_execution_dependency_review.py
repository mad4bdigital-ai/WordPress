import os
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
import publish_execution_dependency_review as p

class Tests(unittest.TestCase):
    def test_cadence_and_changed(self):
        original_lstat=Path.lstat
        original_fstat=os.fstat
        def owned(st):
            return SimpleNamespace(st_mode=st.st_mode,st_size=st.st_size,st_uid=0)
        with tempfile.TemporaryDirectory() as d, patch.object(p,'OUT',Path(d)/'review.json'):
            with patch.object(Path,'lstat',lambda path:owned(original_lstat(path))), patch.object(p.os,'fstat',side_effect=lambda fd:owned(original_fstat(fd))):
                r=lambda:{'dependency_fingerprint':'a','nodes':[],'dispatch_attempted':False}
                self.assertTrue(p.publish(1000,r)['dependency_changed'])
                self.assertEqual(p.publish(1001,r)['state'],'CADENCE_NOT_DUE')
                self.assertFalse(p.publish(1200,r)['dependency_changed'])
                self.assertTrue(p.publish(1400,lambda:{'dependency_fingerprint':'b','nodes':[]})['dependency_changed'])
                p.OUT.chmod(0o644)
                with self.assertRaisesRegex(ValueError,'UNTRUSTED_STATE_FILE'):p.publish(1600,r)
            with patch.object(Path,'lstat',lambda path:SimpleNamespace(st_mode=original_lstat(path).st_mode,st_uid=1000)):
                with self.assertRaisesRegex(ValueError,'UNTRUSTED_STATE_DIRECTORY'):p.publish(1600,r)

if __name__=='__main__':unittest.main()
