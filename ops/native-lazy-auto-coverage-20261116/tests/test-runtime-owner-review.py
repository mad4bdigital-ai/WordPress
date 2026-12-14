import copy,hashlib,importlib.util,tempfile,unittest
from pathlib import Path
p=Path(__file__).resolve().parents[1]/'verify-runtime-owners.py'
s=importlib.util.spec_from_file_location('review',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)

class RuntimeOwners(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.source=Path(self.tmp.name)/'source';self.live=Path(self.tmp.name)/'live'
        self.doc={'contract':'mad4b.native-lazy.runtime-owner-observation.v1',
                  'root':'/var/www/html','origin':'https://fixture.invalid','environment':'staging',
                  'owners':{},'publication_authorized':False,'mutation_performed':False}
        self.write('lazy','wp-content/plugins/mad4b-platform/modules/presentation/secondary-listing-lazy.php')
        self.write('governor','wp-content/mu-plugins/mad4b-render-query-governor.php')
    def write(self,group,path):
        content=group.encode();digest=hashlib.sha256(content).hexdigest()
        for root in (self.source,self.live):
            p=root/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(content)
        self.doc['owners'][group]={f:{'path':path,'sha256':digest} for f in m.FUNCTIONS[group]}
    def verify(self,mount=None):
        return m.verify(self.doc,self.source,self.live,str(self.live) if mount is None else mount,
                        origin='https://fixture.invalid',environment='staging')
    def test_native_owner_no_legacy_file_required(self):
        r=self.verify();self.assertEqual(r['state'],'verified');self.assertFalse(r['publication_authorized'])
    def test_original_owner_still_supported(self):
        self.write('lazy','wp-content/mu-plugins/mad4b-secondary-listing-lazy.php')
        self.assertEqual(self.verify()['state'],'verified')
    def test_relocated_governor_is_verified_by_actual_owner(self):
        path='wp-content/plugins/mad4b-cache-lifecycle/includes/render-governor/mad4b-render-query-governor.php'
        self.write('governor',path)
        # Retired MU bytes are not evidence for the native owner.
        (self.live/'wp-content/mu-plugins/mad4b-render-query-governor.php').unlink()
        self.assertEqual(self.verify()['owners']['governor']['path'],path)
        (self.source/path).write_text('drift')
        with self.assertRaisesRegex(ValueError,'REVIEWED_SOURCE_OWNER_DIGEST_MISMATCH'):self.verify()
    def test_relocated_governor_split_owner_still_rejected(self):
        path='wp-content/plugins/mad4b-cache-lifecycle/includes/render-governor/mad4b-render-query-governor.php'
        self.write('governor',path)
        self.doc['owners']['governor'][next(iter(m.FUNCTIONS['governor']))]['path']='wp-content/mu-plugins/mad4b-render-query-governor.php'
        with self.assertRaisesRegex(ValueError,'OWNER_SPLIT'):self.verify()
    def test_reviewed_source_drift_blocks(self):
        p=self.source/'wp-content/mu-plugins/mad4b-render-query-governor.php';p.write_text('other')
        with self.assertRaisesRegex(ValueError,'REVIEWED_SOURCE_OWNER_DIGEST_MISMATCH'):self.verify()
    def test_live_drift_blocks(self):
        p=self.live/'wp-content/mu-plugins/mad4b-render-query-governor.php';p.write_text('other')
        with self.assertRaisesRegex(ValueError,'LIVE_MOUNT_OWNER_DIGEST_MISMATCH'):self.verify()
    def test_wrong_mount_identity_and_environment(self):
        with self.assertRaisesRegex(ValueError,'MOUNT_UNVERIFIED'):self.verify('/other')
        self.doc['environment']='production'
        with self.assertRaisesRegex(ValueError,'IDENTITY_UNVERIFIED'):self.verify()
    def test_split_owner_fails(self):
        names=list(m.FUNCTIONS['lazy'])
        self.doc['owners']['lazy'][names[0]]['path']='wp-content/mu-plugins/mad4b-secondary-listing-lazy.php'
        with self.assertRaisesRegex(ValueError,'OWNER_SPLIT'):self.verify()
    def test_missing_source_and_alias_fail(self):
        p=self.source/'wp-content/plugins/mad4b-platform/modules/presentation/secondary-listing-lazy.php'
        p.unlink()
        with self.assertRaisesRegex(ValueError,'REVIEWED_SOURCE_OWNER_MISSING'):self.verify()
        p.symlink_to(self.live/'wp-content/plugins/mad4b-platform/modules/presentation/secondary-listing-lazy.php')
        with self.assertRaisesRegex(ValueError,'REVIEWED_SOURCE_OWNER_MISSING'):self.verify()
    def test_missing_function_and_unapproved_owner_fail(self):
        name=next(iter(m.FUNCTIONS['lazy']));prior=self.doc['owners']['lazy'].pop(name)
        with self.assertRaisesRegex(ValueError,'FUNCTIONS_UNVERIFIED'):self.verify()
        self.doc['owners']['lazy'][name]=dict(prior,path='wp-content/mu-plugins/other.php')
        with self.assertRaisesRegex(ValueError,'PATH_UNVERIFIED'):self.verify()

if __name__=='__main__':unittest.main()
