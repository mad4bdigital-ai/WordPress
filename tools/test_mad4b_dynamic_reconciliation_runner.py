import importlib.util, pathlib, tempfile, unittest
p=pathlib.Path(__file__).with_name('mad4b_dynamic_reconciliation_runner.py')
spec=importlib.util.spec_from_file_location('runner',p)
runner=importlib.util.module_from_spec(spec);spec.loader.exec_module(runner)
class RunnerTests(unittest.TestCase):
 def test_sha256_is_stable(self):
  with tempfile.NamedTemporaryFile() as f:
   f.write(b'abc');f.flush()
   self.assertEqual(runner.hash_file(f.name),'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad')
 def test_root_uses_configurable_storage(self):
  self.assertTrue(runner.ROOT.is_absolute())
if __name__=='__main__':unittest.main()
