import importlib.util
import pathlib
import subprocess
import tempfile
import unittest

spec=importlib.util.spec_from_file_location('inventory',pathlib.Path(__file__).resolve().parents[1]/'architecture_inventory.py')
module=importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)

class InventoryTest(unittest.TestCase):
    def test_exact_commit_and_blob_reuse(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=pathlib.Path(tmp)
            def git(*args): return subprocess.check_output(['git','-C',tmp,*args]).decode().strip()
            git('init','-q'); git('config','user.name','Test'); git('config','user.email','test@example.invalid')
            for name in ('one','two'):
                path=root/'wp-content/plugins'/name/'main.php'; path.parent.mkdir(parents=True); path.write_text('<?php add_action("init", "boot");')
            git('add','.'); git('commit','-qm','fixture'); sha=git('rev-parse','HEAD')
            result=module.inventory(root,sha)
            self.assertEqual(len(result['files']),2); self.assertEqual(result['unique_blobs'],1)
            self.assertEqual(result['files'][0]['observations'][0]['literal'],'init')
            self.assertFalse(result['ownership_certified']); self.assertEqual(result['gaps'],[])
            with self.assertRaises(ValueError): module.inventory(root,'HEAD')
            events=[]; cache=root/'cache'
            first=module.inventory(root,sha,cache_dir=cache,progress=events.append)
            second=module.inventory(root,sha,cache_dir=cache,progress=events.append)
            self.assertEqual(first['persistent_cache_hits'],0)
            self.assertEqual(second['persistent_cache_hits'],1)
            self.assertEqual(first['files'],second['files'])
            self.assertEqual(events[-1]['processed'],2)
            self.assertEqual(events[-1]['total'],2)

if __name__=='__main__': unittest.main()
