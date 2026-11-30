import sys, tempfile, unittest, subprocess, json
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import source_preflight as pre
from incremental_source_review import ReviewSession

class IncrementalReviewTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory();self.addCleanup(self.temp.cleanup)
        self.repo=Path(self.temp.name)
        self.git('init','-q');self.git('config','user.name','Fixture');self.git('config','user.email','fixture@example.invalid')
        self.policy=json.loads((pre.HERE/'policy.json').read_text())
        self.write('wp-content/plugins/mad4b-site-control-plane/a.php','a')
        self.write('wp-content/plugins/mad4b-site-control-plane/b.php','b')
        self.base=self.commit()
    def git(self,*args):
        return subprocess.check_output(['git','-C',str(self.repo),*args]).decode().strip()
    def write(self,path,data):
        p=self.repo/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_text(data)
    def commit(self):
        self.git('add','-A');self.git('commit','-qm','fixture');return self.git('rev-parse','HEAD')
    def test_incremental_matches_original(self):
        s=ReviewSession(self.repo,self.policy);_,first=s.observe(self.base)
        self.write('wp-content/plugins/mad4b-site-control-plane/a.php','changed')
        head=self.commit();files,r=s.observe(head)
        self.assertEqual(files,pre.archive_git(self.repo,head,self.policy)[0])
        self.assertEqual((first['blobs_hashed'],r['blobs_hashed'],r['blobs_reused']),(2,1,1))
        self.assertFalse(r['authorizing']);self.assertTrue(r['full_preflight_required'])
    def test_deleted_and_added(self):
        s=ReviewSession(self.repo,self.policy);s.observe(self.base)
        (self.repo/'wp-content/plugins/mad4b-site-control-plane/a.php').unlink()
        self.write('wp-content/plugins/mad4b-site-control-plane/c.php','b')
        head=self.commit();f,r=s.observe(head)
        self.assertEqual(f,pre.archive_git(self.repo,head,self.policy)[0])
        self.assertEqual(r['affected_logical_paths'],2);self.assertEqual(r['blobs_hashed'],0)
    def test_unchanged(self):
        s=ReviewSession(self.repo,self.policy);s.observe(self.base);_,r=s.observe(self.base)
        self.assertEqual(r['blobs_hashed'],0);self.assertEqual(r['affected_components'],{})
    def test_alias_conflict(self):
        self.write('wp-content/mu-plugins/assets/a.js','one')
        self.write('wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/a.js','two')
        with self.assertRaises(pre.Blocked):ReviewSession(self.repo,self.policy).observe(self.commit())
    def test_identical_aliases(self):
        self.write('wp-content/mu-plugins/assets/a.js','same')
        self.write('wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/a.js','same')
        head=self.commit();f,r=ReviewSession(self.repo,self.policy).observe(head)
        self.assertEqual(f,pre.archive_git(self.repo,head,self.policy)[0]);self.assertEqual(r['physical_files'],4);self.assertEqual(r['logical_files'],3)
    def test_archive_attribute_difference_is_not_admission(self):
        self.write('.gitattributes','wp-content/plugins/mad4b-site-control-plane/a.php export-ignore\n')
        head=self.commit();f,r=ReviewSession(self.repo,self.policy).observe(head)
        self.assertNotEqual(f,pre.archive_git(self.repo,head,self.policy)[0]);self.assertTrue(r['full_preflight_required'])
    def test_nonregular_rejected(self):
        (self.repo/'wp-content/plugins/mad4b-site-control-plane/link.php').symlink_to('a.php')
        with self.assertRaises(pre.Blocked):ReviewSession(self.repo,self.policy).observe(self.commit())
    def test_bounds(self):
        policy=dict(self.policy,max_files=1)
        with self.assertRaises(pre.Blocked):ReviewSession(self.repo,policy).observe(self.base)

    def test_host_bridge_and_release_trust_material_preserved(self):
        paths=['plugin/includes/class-mad4b-scp-host-agent-bridge.php',
               'plugin/includes/class-mad4b-scp-native-host-source-release-review.php',
               'plugin/includes/class-mad4b-scp-native-source-release-review.php',
               'plugin/config/central-release-issuer-public.pem',
               'plugin/config/central-release-issuer-public.pub']
        target={p:'a'*64 for p in paths}
        result=pre.reconcile({},target,self.policy)
        self.assertEqual(result['protected_conflicts'],len(paths))
        self.assertFalse(result['preflight_conflict_free'])
        self.assertFalse(result['target_in_place_overwrite_allowed'])
        for row in result['reconciliation_actions']:
            self.assertEqual(row['category'],'security_or_governance')
            self.assertEqual(row['default_action'],'PRESERVE_TARGET_AND_REVIEW')
            self.assertFalse(row['automatically_reconciled'])
        result=pre.reconcile({p:'b'*64 for p in paths},target,self.policy)
        self.assertEqual(result['protected_conflicts'],len(paths))
        same=pre.reconcile(target,target,self.policy)
        self.assertEqual(same['protected_conflicts'],0)
        self.assertTrue(same['preflight_conflict_free'])
