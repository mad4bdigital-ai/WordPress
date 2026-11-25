import sys,unittest,tempfile,zipfile
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ops/native-atomic-package-v1'))
from package_transaction import *
class Tx(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory();self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name);self.live=self.root/PLUGIN;self.live.mkdir()
        (self.live/'a.php').write_bytes(b'old')
        self.private=self.root/'private';self.private.mkdir(mode=0o700)
        self.archive=self.root/'source.zip'
        with zipfile.ZipFile(self.archive,'w') as z:z.writestr(PLUGIN+'/a.php',b'new');z.writestr(PLUGIN+'/b.php',b'new b')
        self.before=inventory(self.live)
        self.plan={'plan_sha256':'a'*64,'artifact_sha256':digest(self.archive),'preimage_files':1,'candidate_files':2}
    def run_tx(self,health=lambda:True,admit=None):
        return transact(live=self.live,private=self.private,archive=self.archive,plan=self.plan,preimage=self.before,
                 admit=admit or (lambda:{'state':'EXACT_PACKAGE_ADMITTED','plan_sha256':'a'*64,'operation_id':'b'*32}),health=health)
    def test_atomic_exchange(self):
        self.assertEqual(self.run_tx()['files_verified'],2)
        self.assertEqual((self.live/'a.php').read_bytes(),b'new')
        self.assertEqual(inventory(self.private/'exchange'),self.before)
        with self.assertRaisesRegex(ValueError,'PRIOR_INTENT'):self.run_tx()
    def test_rollback_on_health_failure(self):
        with self.assertRaisesRegex(ValueError,'HEALTH_FAILED'):self.run_tx(lambda:False)
        self.assertEqual(inventory(self.live),self.before)
        self.assertTrue((self.private/'rollback.receipt.json').is_file())
    def test_denied_authority(self):
        with self.assertRaisesRegex(ValueError,'ORIGINAL_ADMISSION'):self.run_tx(admit=lambda:{})
        self.assertEqual(inventory(self.live),self.before)
        self.assertFalse((self.private/'install.intent.json').exists())
    def test_live_drift(self):
        (self.live/'a.php').write_bytes(b'changed')
        with self.assertRaisesRegex(ValueError,'LIVE_PREIMAGE_DRIFT'):self.run_tx()
    def test_bad_archive(self):
        with zipfile.ZipFile(self.archive,'a') as z:z.writestr(PLUGIN+'/../outside.php',b'bad')
        self.plan['artifact_sha256']=digest(self.archive)
        with self.assertRaisesRegex(ValueError,'ZIP_PATH_INVALID'):self.run_tx()
        self.assertEqual(inventory(self.live),self.before)
