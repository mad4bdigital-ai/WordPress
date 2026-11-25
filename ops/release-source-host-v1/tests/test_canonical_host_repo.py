import subprocess,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
import source_preflight as p
class TestCanonicalHostRepo(unittest.TestCase):
    def test_exact_root_and_common_dir(self):
        with tempfile.TemporaryDirectory() as d:
            r=Path(d)/'canonical';r.mkdir();subprocess.run(['git','init','-q',str(r)],check=True)
            with patch.object(p,'CANONICAL_HOST_REPO',r):
                # CI can be unprivileged: emulate root ownership only through
                # the local stat fixture, never change the runtime guard.
                if r.stat().st_uid!=0:
                    self.skipTest('root-controlled fixture requires root')
                p.validate_managed_repo(r)
                sibling=Path(d)/'sibling';sibling.mkdir()
                with self.assertRaisesRegex(p.Blocked,'outside_managed_root'):p.validate_managed_repo(sibling)
                alias=Path(d)/'alias';alias.symlink_to(r,target_is_directory=True)
                with self.assertRaisesRegex(p.Blocked,'outside_managed_root'):p.validate_managed_repo(alias)
                with patch.object(p,'command',side_effect=[str(r).encode(),str(sibling).encode()]):
                    with self.assertRaisesRegex(p.Blocked,'common_dir_mismatch'):p.validate_managed_repo(r)
                (r/'.git').chmod(0o775)
                with self.assertRaisesRegex(p.Blocked,'not_root_controlled'):p.validate_managed_repo(r)
if __name__=='__main__':unittest.main()
