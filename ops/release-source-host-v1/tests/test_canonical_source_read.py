import hashlib,json,subprocess,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
import canonical_source_read as s
class CanonicalRead(unittest.TestCase):
 def test_real_git_read_and_history(self):
  with tempfile.TemporaryDirectory() as d:
   p=Path(d);r=p/'repo';r.mkdir()
   subprocess.run(['git','init','-q',str(r)],check=True)
   f=r/'fixture.php';f.write_text('<?php echo 1;')
   subprocess.run(['git','-C',str(r),'add','fixture.php'],check=True)
   subprocess.run(['git','-C',str(r),'-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture'],check=True)
   h=subprocess.check_output(['git','-C',str(r),'rev-parse','HEAD'],text=True).strip()
   config=p/'config.json';config.write_text(json.dumps({'contract':'mad4b.release-source-host-config.v1','repo':str(r)}));config.chmod(0o600)
   ref='refs/mad4b/test'
   subprocess.run(['git','-C',str(r),'update-ref',ref,h],check=True)
   with patch.object(s,'ROOT',r),patch.object(s,'HOST_CONFIG',config):
    self.assertEqual(s.repository(),r)
    self.assertEqual(s.pinned_blob(r,h,'fixture.php',ref),f.read_bytes())
    plan={'contract':'mad4b.company-code-release.plan.v1','git_root':'/historical/path','git_commit':h,'files':[{'source':'fixture.php','source_sha256':hashlib.sha256(f.read_bytes()).hexdigest()}]}
    plan['plan_sha256']=hashlib.sha256(json.dumps(plan,sort_keys=True,ensure_ascii=False,separators=(',',':')).encode()).hexdigest()
    self.assertFalse(s.historical_plan_source(plan)['authorizing'])
    with self.assertRaisesRegex(s.SourceReadError,'plan_digest_mismatch'):s.historical_plan_source(dict(plan,git_root='/changed'))
    with self.assertRaises(s.SourceReadError):s.pinned_blob(r,h,'../fixture.php')
    with self.assertRaises(s.SourceReadError):s.pinned_blob(r,'f'*40,'fixture.php',ref)
    with self.assertRaises(s.SourceReadError):s.pinned_blob(r,h,'fixture.php','HEAD')
    config.chmod(0o666)
    with self.assertRaises(s.SourceReadError):s.repository()
if __name__=='__main__':unittest.main()
