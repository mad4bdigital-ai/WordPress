import tempfile,unittest,subprocess,sys,os
from pathlib import Path
from unittest.mock import patch
import native_host_source_ownership as original
import host_source_lifecycle_review as lifecycle

class LifecycleReview(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.base=Path(self.tmp.name);self.repo=self.base/'git';self.repo.mkdir()
        self.target=self.base/'native';self.target.mkdir()
        (self.repo/'old.py').write_text('print("new")\n')
        (self.repo/'new.py').write_text('print("new")\n')
        (self.repo/'probe.php').write_text('<?php echo "fixture";')
        (self.target/'old.py').write_text('print("old")\n')
        subprocess.run(['git','-C',str(self.repo),'init','-q'],check=True)
        subprocess.run(['git','-C',str(self.repo),'add','.'],check=True)
        subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','fixture'],check=True)
        self.commit=subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        self.catalog={'contract':original.CONTRACT,'enabled':True,'git_root':str(self.repo),'owners':{'native-test':{'scope':'host:test-host','target_root':str(self.target),'file_claims':[{'source':'old.py','target':'old.py'},{'source':'new.py','target':'new.py'}],'locks':['/run/lock/mad4b-native-fixture.lock']}}}
        self.patch=patch.object(original,'HOST_OWNER_BASE',self.base);self.patch.start();self.addCleanup(self.patch.stop)
        if os.geteuid()!=0:
            def fixture_owned(path,*,file):
                if path.is_symlink() or not (path.is_file() if file else path.is_dir()):raise ValueError('INVALID_FIXTURE_PATH')
            p=patch.object(original,'root_owned',side_effect=fixture_owned);p.start();self.addCleanup(p.stop)
    def row(self,name,target=None):
        return {'source':name,'target':target or name,'sha256':original.digest((self.repo/name).read_bytes())}
    def inspect(self,*files):
        return lifecycle.review(self.catalog,self.commit,self.target,list(files))
    def test_existing_claim_replace(self):
        r=self.inspect(self.row('old.py'));self.assertEqual(r['files'][0]['action'],'REPLACE');self.assertEqual(r['files'][0]['blockers'],[]);self.assertFalse(r['publication_authorized'])
    def test_absence_not_fake_sha(self):
        r=self.inspect(self.row('new.py'))['files'][0];self.assertEqual(r['observed_before'],{'state':'ABSENT','sha256':None,'mode':None});self.assertEqual(r['blockers'],['CREATE_NOT_ADMITTED_V1']);self.assertFalse((self.target/'new.py').exists())
    def test_new_php_observed_but_not_admitted(self):
        r=self.inspect(self.row('probe.php'))['files'][0];self.assertEqual(r['blockers'],['OWNER_CLAIM_MISSING','FORMAT_NOT_ADMITTED_V1','CREATE_NOT_ADMITTED_V1'])
    def test_wrong_source_claim(self):
        r=self.inspect(self.row('new.py','old.py'))['files'][0];self.assertIn('OWNER_SOURCE_MISMATCH',r['blockers'])
    def test_digest_mismatch(self):
        with self.assertRaisesRegex(ValueError,'SOURCE_DIGEST_MISMATCH'):self.inspect(dict(self.row('new.py'),sha256='0'*64))
    def test_dangling_symlink_is_not_absence(self):
        (self.target/'new.py').symlink_to(self.target/'absent')
        with self.assertRaisesRegex(ValueError,'NON_REGULAR_TARGET'):self.inspect(self.row('new.py'))
    def test_duplicate_target(self):
        with self.assertRaisesRegex(ValueError,'DUPLICATE_TARGET'):self.inspect(self.row('old.py'),self.row('old.py'))
    def test_parent_traversal(self):
        with self.assertRaisesRegex(ValueError,'INVALID_PATH'):self.inspect(self.row('old.py','../escape.py'))
    def test_noop_is_observed(self):
        (self.target/'old.py').write_bytes((self.repo/'old.py').read_bytes());self.assertEqual(self.inspect(self.row('old.py'))['files'][0]['action'],'UNCHANGED')

    def test_exact_provisioning_worker_review_never_enrolls(self):
        target=self.base.parent/(self.base.name+'-worker')
        target.mkdir();self.addCleanup(__import__('shutil').rmtree,target)
        # The original executable catalog does not cover this location.
        src=self.repo/'ops/release-source-host-v1';src.mkdir(parents=True)
        (src/'host_worker.py').write_text('print("fixture")')
        (target/'host_worker.py').write_text('print("old")')
        subprocess.run(['git','-C',str(self.repo),'add','.'],check=True)
        subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','worker'],check=True)
        sha=subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        row={'source':'ops/release-source-host-v1/host_worker.py','target':'host_worker.py','sha256':original.digest((src/'host_worker.py').read_bytes())}
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target):
            result=lifecycle.review(self.catalog,sha,target,[row])
            self.assertEqual(result['files'][0]['blockers'],['OWNER_ROOT_NOT_ADMITTED_V1','OWNER_CLAIM_MISSING'])
            self.assertTrue(result['requires_lifecycle_contract_revision'])
            self.assertFalse(result['publication_authorized'])
            self.assertFalse(result['mutation_performed'])
            with self.assertRaisesRegex(ValueError,'PREFLIGHT_WORKER_REVIEW_PATH_NOT_QUALIFIED'):
                lifecycle.review(self.catalog,sha,target,[dict(row,target='other.py')])
            with self.assertRaisesRegex(ValueError,'PREFLIGHT_WORKER_REVIEW_PATH_NOT_QUALIFIED'):
                lifecycle.review(self.catalog,sha,target,[dict(row,source='old.py')])
        proposed=dict(self.catalog,owners=dict(self.catalog['owners']))
        proposed['owners']['worker-test']={'scope':'host:test-host','target_root':str(target),'locks':['/run/lock/mad4b-worker.lock'],'file_claims':[{'source':row['source'],'target':row['target']}]}
        with self.assertRaisesRegex(original.HostSourceDenied,'HOST_SOURCE_ROOT_OUTSIDE_HOST_OWNER'):
            original.catalog_data_validate(proposed)
        self.assertEqual((target/'host_worker.py').read_text(),'print("old")')
