import tempfile
import unittest
from pathlib import Path
from central_mu_unmapped_dependency_audit import inspect

class DependencyClosureTests(unittest.TestCase):
    def test_symlinked_native_dependency_is_not_missing(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp); mu=root/'mu-plugins'; mu.mkdir()
            target=root/'plugins'/'owner'/'contracts';target.mkdir(parents=True)
            (target/'module.php').write_text('<?php')
            (mu/'contracts').symlink_to(target, target_is_directory=True)
            (mu/'loader.php').write_text("<?php require_once __DIR__.'/contracts/module.php';")
            result=inspect(root)
            self.assertEqual(result['local_dependency_edges'],1)
            self.assertEqual(result['missing_local_dependencies'],[])
            self.assertTrue(result['files'][0]['local_dependencies'][0]['exists'])
            self.assertFalse(result['files'][0]['approved_for_removal'])

    def test_missing_dependency_detected(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'mu-plugins').mkdir()
            (root/'mu-plugins'/'loader.php').write_text("<?php require __DIR__.'/absent.php';")
            self.assertEqual(len(inspect(root)['missing_local_dependencies']),1)

if __name__=='__main__':unittest.main()
