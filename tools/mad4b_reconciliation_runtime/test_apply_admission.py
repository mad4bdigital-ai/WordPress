import subprocess,sys,tempfile,unittest
from pathlib import Path
class ApplyAdmission(unittest.TestCase):
 def run_cli(self,folder,*args):
  exe=Path(folder)/'noop.py';exe.write_text('import json; print(json.dumps(dict(eligible=0,verified=0,remaining=0,errors=[])))')
  return subprocess.run([sys.executable,str(Path(__file__).with_name('run_batches.py')),'--executor',str(exe),'--run-id','admission-'+Path(folder).name,*args],capture_output=True,text=True)
 def test_apply_requires_backup(self):
  with tempfile.TemporaryDirectory() as d:
   r=self.run_cli(d,'--apply');self.assertNotEqual(r.returncode,0);self.assertIn('requires --backup',r.stderr)
 def test_preview_without_backup_allowed(self):
  with tempfile.TemporaryDirectory() as d:
   r=self.run_cli(d);self.assertEqual(r.returncode,0)
if __name__=='__main__':unittest.main()
