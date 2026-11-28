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
    def test_review_other_plugin_does_not_authorize_install(self):
        archive=self.root/'other.zip'
        with zipfile.ZipFile(archive,'w') as z:z.writestr('dynamic-filter-seo-bridge/main.php',b'candidate')
        row=review_archive(archive,digest(archive),'dynamic-filter-seo-bridge')
        self.assertEqual(row['file_count'],1)
        self.assertFalse(row['execution_authorized'])
        self.assertFalse(row['mutation_performed'])
        self.assertEqual(inventory(self.live),self.before)
        self.assertFalse((self.private/'exchange').exists())
        with self.assertRaisesRegex(ValueError,'ZIP_PATH_INVALID'):
            review_archive(archive,digest(archive),PLUGIN)
    def test_review_rejects_member_parent_collision(self):
        archive=self.root/'collision.zip'
        with zipfile.ZipFile(archive,'w') as z:
            z.writestr(PLUGIN+'/a',b'file');z.writestr(PLUGIN+'/a/b',b'other')
        with self.assertRaisesRegex(ValueError,'MEMBER_PATH_COLLISION'):
            review_archive(archive,digest(archive),PLUGIN)
    def test_review_rejects_archive_digest_mismatch(self):
        with self.assertRaisesRegex(ValueError,'ARCHIVE_DRIFT'):
            review_archive(self.archive,'0'*64,PLUGIN)
    def test_bad_archive(self):
        with zipfile.ZipFile(self.archive,'a') as z:z.writestr(PLUGIN+'/../outside.php',b'bad')
        self.plan['artifact_sha256']=digest(self.archive)
        with self.assertRaisesRegex(ValueError,'ZIP_PATH_INVALID'):self.run_tx()
        self.assertEqual(inventory(self.live),self.before)

    def bind_v2(self):
        plugin='mad4b-company-portfolio-manager'
        target=self.root/plugin;self.live.rename(target);self.live=target
        with zipfile.ZipFile(self.archive,'w') as z:
            z.writestr(plugin+'/a.php',b'new');z.writestr(plugin+'/b.php',b'new b')
        self.plan.update(contract='mad4b.site-code-atomic-install.plan.v2',plugin=plugin,artifact_sha256=digest(self.archive))
        return {'state':'EXACT_PACKAGE_ADMITTED','plan_sha256':'a'*64,'operation_id':'b'*32,
            'package_contract':'mad4b.site-code-atomic-install.plan.v2','plugin':plugin,
            'group_id':plugin+'-package','plugin_path':'wp-content/plugins/'+plugin}
    def test_v2_exact_atomic_exchange(self):
        receipt=self.bind_v2()
        self.assertEqual(self.run_tx(admit=lambda:receipt)['files_verified'],2)
        self.assertEqual(inventory(self.private/'exchange'),self.before)
    def test_v2_wrong_component_receipt_no_write(self):
        receipt=self.bind_v2();receipt['plugin']='mad4b-site-control-plane'
        with self.assertRaisesRegex(ValueError,'PACKAGE_COMPONENT_ADMISSION_MISMATCH'):self.run_tx(admit=lambda:receipt)
        self.assertEqual(inventory(self.live),self.before)
        self.assertFalse((self.private/'install.intent.json').exists())
    def test_v2_rollback(self):
        receipt=self.bind_v2()
        with self.assertRaisesRegex(ValueError,'HEALTH_FAILED'):self.run_tx(health=lambda:False,admit=lambda:receipt)
        self.assertEqual(inventory(self.live),self.before)
