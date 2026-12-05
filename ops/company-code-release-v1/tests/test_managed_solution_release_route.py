"""The original release resolver admits only the first-party hook source."""
import json,sys,unittest,shutil
from pathlib import Path
from unittest.mock import patch
BASE=Path(__file__).resolve().parents[3]
sys.path.insert(0,str(BASE/'ops/company-code-release-v1'))
import company_code_release as release

class ManagedSolutionReleaseRoute(unittest.TestCase):
    def test_native_component_uses_original_catalog(self):
        catalog=json.loads((BASE/'wp-content/plugins/mad4b-site-control-plane/config/managed-compatibility-solutions.json').read_text())
        spec=catalog['solutions']['jetsearch.ajax-search-context']
        components=json.loads((BASE/'ops/company-code-release-v1/catalog/mad4b-release-components.json').read_text())['components']
        matches=[c for c in components if c['id']==spec['native_release_component']]
        self.assertEqual(len(matches),1)
        self.assertEqual(matches[0]['files'],[spec['native_release_source']])
        self.assertEqual(matches[0]['capabilities'],[spec['native_release_capability']])
        policy={'source_git_root':str(BASE)}
        entry={'allowed_targets':[],'release_catalog':'ops/company-code-release-v1/catalog/mad4b-release-components.json'}
        def git_bytes(repo,commit,path):
            return (BASE/path).read_bytes()
        with patch.object(release,'git_bytes',side_effect=git_bytes):
            allowed=release.registered_release_targets(policy,entry,'fixture')
        self.assertIn(spec['native_release_source'],allowed)
        self.assertEqual(entry['allowed_targets'],[])
        for recipe in catalog['patches']:
            path='wp-content/plugins/'+recipe['plugin']+'/'+recipe['entry'].removeprefix(recipe['plugin']+'/')
            self.assertNotIn(path,allowed)
            self.assertFalse(release.permitted_target(path))

class NativeSolutionTransaction(unittest.TestCase):
    """Exercise the actual original transaction with fixture-only authority."""
    def setUp(self):
        import test_release as fixtures
        self.f=fixtures.CodeReleaseTests()
        self.f.setUp()
        self.addCleanup(self.f.tearDown)
        self.engine=fixtures.release
        catalog=json.loads((BASE/'wp-content/plugins/mad4b-site-control-plane/config/managed-compatibility-solutions.json').read_text())
        self.source=catalog['solutions']['jetsearch.ajax-search-context']['native_release_source']
        self.rel='ops/company-code-release-v1/catalog/mad4b-release-components.json'
        self.profile='wp-content/plugins/mad4b-platform/mad4b-portability.json'
        catalog_source=BASE/self.rel
        catalog_data=json.loads(catalog_source.read_text())
        source_paths={self.rel,self.profile,
                      'wp-content/plugins/mad4b-commerce/mad4b-portability.json',self.source}
        # The committed catalog validates every portable plugin profile, not
        # only the component selected for this fixture transaction.
        for component in catalog_data.get('components',[]):
            for item in component.get('files',[]):
                parts=item.split('/')
                if len(parts)>3 and parts[:2]==['wp-content','plugins']:
                    profile=f'wp-content/plugins/{parts[2]}/mad4b-portability.json'
                    if (BASE/profile).is_file(): source_paths.add(profile)
        for path in sorted(source_paths):
            dest=self.f.repo/path
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copyfile(BASE/path,dest)
        # The immutable release catalog is global to the source tree. Copy every
        # referenced plugin portability manifest into the hermetic Git fixture;
        # a partial hand-picked subset creates false missing-dependency failures.
        catalog_data=json.loads((self.f.repo/self.rel).read_text())
        plugin_ids={Path(source).parts[2] for component in catalog_data.get('components',[])
                    for source in component.get('files',[])
                    if isinstance(source,str) and len(Path(source).parts)>2
                    and Path(source).parts[1]=='plugins'}
        for plugin in sorted(plugin_ids):
            profile_rel=f'wp-content/plugins/{plugin}/mad4b-portability.json'
            source_profile=BASE/profile_rel
            if not source_profile.is_file():
                raise AssertionError(f'catalog plugin portability manifest missing: {profile_rel}')
            dest=self.f.repo/profile_rel
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copyfile(source_profile,dest)
        self.target=self.f.site/self.source
        self.target.parent.mkdir(parents=True,exist_ok=True)
        self.before=b"<?php /* Previous native compatibility module fixture. */\n"
        self.target.write_bytes(self.before)
        self.target.chmod(0o640)
        profile=self.f.site/self.profile
        shutil.copyfile(BASE/self.profile,profile)
        self.profile_before=profile.read_bytes()
        # Vendor and other site-specific bytes must survive the native release.
        self.vendor=self.f.site/'wp-content/plugins/jet-search/includes/compatibility/jet-engine/manager.php'
        self.vendor.parent.mkdir(parents=True,exist_ok=True)
        self.vendor.write_bytes(b'<?php /* unmodified vendor fixture */')
        self.vendor_before=self.vendor.read_bytes()
        fixtures.shell('git','-C',str(self.f.repo),'add','.')
        fixtures.shell('git','-C',str(self.f.repo),'-c','user.name=Test','-c','user.email=test@example.invalid','commit','-qm','native solution fixture')
        request=self.f.request
        request['git_commit']=fixtures.shell('git','-C',str(self.f.repo),'rev-parse','HEAD')
        request['files']=[{'source':self.source,'target':self.source,'expected_before_sha256':self.engine.digest(self.before)}]
        self.f.policy['targets']['demo:staging']['release_catalog']=self.rel
        self.f.plan=self.engine.make_plan(request,self.f.policy)

    def test_native_release_and_signed_fixture_rollback(self):
        self.assertEqual(self.f.plan['changed_count'],1)
        self.assertEqual(self.f.plan['files'][0]['source_sha256'],self.engine.digest((BASE/self.source).read_bytes()))
        result=self.f.authorized_apply()
        self.assertEqual(result['state'],'APPLIED_VERIFIED',result)
        self.assertEqual(self.target.read_bytes(),(BASE/self.source).read_bytes())
        self.assertEqual(self.target.stat().st_mode&0o777,0o640)
        self.assertEqual(self.vendor.read_bytes(),self.vendor_before)
        self.assertEqual((self.f.site/self.profile).read_bytes(),self.profile_before)
        self.assertFalse(result['original_313_receipt'])
        rollback=self.f.signed_grant_with_nonce('rollback','native_solution_rollback_fixture')
        result=self.engine.rollback_release(self.f.plan,self.f.policy,rollback,self.f.receipts,runtime_check=lambda p,c:None)
        self.assertEqual(result['state'],'ROLLBACK_VERIFIED',result)
        self.assertEqual(self.target.read_bytes(),self.before)
        self.assertEqual(self.vendor.read_bytes(),self.vendor_before)

    def test_native_failure_restores_exact_preimage(self):
        def fail(_):
            raise self.engine.Denied('FIXTURE_BEHAVIOR_ACCEPTANCE_FAILED')
        result=self.f.authorized_apply(validator=fail)
        self.assertEqual(result['state'],'ROLLED_BACK',result)
        self.assertEqual(self.target.read_bytes(),self.before)
        self.assertEqual(self.vendor.read_bytes(),self.vendor_before)

    def test_vendor_target_not_admitted_even_in_static_fixture_allowlist(self):
        rel=str(self.vendor.relative_to(self.f.site))
        self.f.policy['targets']['demo:staging']['allowed_targets'].append(rel)
        req=dict(self.f.request,files=[{'source':self.source,'target':rel,'expected_before_sha256':self.engine.digest(self.vendor_before)}])
        with self.assertRaisesRegex(self.engine.Denied,'TARGET_FILE_NOT_ALLOWED'):
            self.engine.make_plan(req,self.f.policy)
        self.assertEqual(self.vendor.read_bytes(),self.vendor_before)

if __name__=='__main__':unittest.main()
