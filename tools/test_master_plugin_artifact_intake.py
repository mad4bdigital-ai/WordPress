import hashlib,io,json,subprocess,tempfile,unittest,zipfile,warnings
from pathlib import Path
from master_plugin_artifact_intake import inspect

class MasterArtifactIntake(unittest.TestCase):
    def setUp(self):
        tmp=tempfile.TemporaryDirectory();self.addCleanup(tmp.cleanup)
        self.repo=Path(tmp.name);self.slug='fixture-plugin'
        self.entry='wp-content/plugins/fixture-plugin/main.php'
        self.raw=b'<?php\n/**\n * Plugin Name: Fixture\n * Version: 1.2.3\n */\n'
        p=self.repo/self.entry;p.parent.mkdir(parents=True);p.write_bytes(self.raw)
        self.git('init','-q');self.commit()
        self.source=self.git('rev-parse','HEAD')
        self.git('update-ref','refs/remotes/origin/master',self.source)
        self.archive=self.repo/'artifact.zip'

    def git(self,*a):
        return subprocess.check_output(['git','-C',str(self.repo),*a],text=True).strip()

    def commit(self):
        self.git('add','wp-content')
        self.git('-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture')

    def build(self,change=None,raw=None,duplicate=False):
        b=io.BytesIO()
        with zipfile.ZipFile(b,'w') as z:z.writestr(self.slug+'/main.php',self.raw if raw is None else raw)
        payload=b.getvalue();name=self.slug+'-1.2.3.zip'
        m={'schema_version':1,'head':self.source,'passed':True,'failures':[],
           'plugins':[{'slug':self.slug,'version':'1.2.3','main_file':self.entry,'archive':name,
                       'sha256':hashlib.sha256(payload).hexdigest()}]}
        if change:change(m)
        with zipfile.ZipFile(self.archive,'w') as z:
            z.writestr('plugin-package-manifest.json',json.dumps(m))
            z.writestr('plugins/'+name,payload)
            if duplicate:
                with warnings.catch_warnings():
                    warnings.simplefilter('ignore');z.writestr('plugins/'+name,payload)
        return hashlib.sha256(self.archive.read_bytes()).hexdigest()

    def state(self,installed='1.2.0',**kw):
        digest=self.build(**kw)
        result=inspect(self.repo,self.archive,digest,self.source,{} if installed is None else {self.slug:installed})
        self.assertFalse(result['authorizing']);self.assertFalse(result['mutation_performed'])
        self.assertFalse(result['target_identity_verified']);self.assertFalse(result['packages'][0]['install_authorized'])
        return result['packages'][0]['state']

    def test_versions(self):
        for version,state in [('1.2.0','NEWER_EXACT_PACKAGE_OBSERVED'),('1.2.3','VERSION_MATCH_FILE_READBACK_REQUIRED'),
                              ('2.0.0','DOWNGRADE_REFUSED'),('1.2.3-rc.1','INSTALLED_VERSION_REVIEW_REQUIRED'),
                              (None,'INSTALLED_VERSION_NOT_OBSERVED')]:
            with self.subTest(version=version):self.assertEqual(self.state(version),state)

    def test_review_only(self):
        self.assertEqual(self.state(change=lambda x:x['plugins'][0].update(review_only=True)),'REVIEW_ONLY_PACKAGE')

    def test_unrelated_master_change(self):
        (self.repo/'wp-content/unrelated.txt').write_text('unrelated');self.commit()
        self.git('update-ref','refs/remotes/origin/master',self.git('rev-parse','HEAD'))
        self.assertEqual(self.state(),'NEWER_EXACT_PACKAGE_OBSERVED')

    def test_changed_master_plugin(self):
        (self.repo/self.entry).write_bytes(self.raw+b'// changed');self.commit()
        self.git('update-ref','refs/remotes/origin/master',self.git('rev-parse','HEAD'))
        self.assertEqual(self.state(),'MASTER_PLUGIN_SOURCE_CHANGED')

    def test_outer_digest(self):
        self.build()
        with self.assertRaisesRegex(ValueError,'OUTER_ARTIFACT_DIGEST_MISMATCH'):
            inspect(self.repo,self.archive,'0'*64,self.source,{})

    def test_inner_digest(self):
        with self.assertRaisesRegex(ValueError,'INNER_PACKAGE_DIGEST_MISMATCH'):
            self.state(change=lambda x:x['plugins'][0].update(sha256='0'*64))

    def test_source_byte_mismatch(self):
        with self.assertRaisesRegex(ValueError,'EXACT_PACKAGE_DRIFT'):self.state(raw=self.raw+b'// tampered')

    def test_wrong_head(self):
        with self.assertRaisesRegex(ValueError,'RELEASE_MANIFEST_NOT_EXACT_PASS'):
            self.state(change=lambda x:x.update(head='0'*40))

    def test_failed_manifest(self):
        with self.assertRaisesRegex(ValueError,'RELEASE_MANIFEST_NOT_EXACT_PASS'):
            self.state(change=lambda x:x.update(passed=False))

    def test_duplicate_member(self):
        with self.assertRaisesRegex(ValueError,'DUPLICATE_ARTIFACT_MEMBER'):self.state(duplicate=True)

    def test_duplicate_plugin(self):
        with self.assertRaisesRegex(ValueError,'INVALID_OR_DUPLICATE_SLUG'):
            self.state(change=lambda x:x['plugins'].append(x['plugins'][0].copy()))

    def test_unmerged_source(self):
        (self.repo/self.entry).write_bytes(self.raw+b'// unmerged');self.commit();self.source=self.git('rev-parse','HEAD')
        with self.assertRaisesRegex(ValueError,'SOURCE_NOT_IN_OBSERVED_MASTER'):self.state()

if __name__=='__main__':unittest.main()
