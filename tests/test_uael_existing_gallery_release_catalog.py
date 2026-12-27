"""Hermetic core CAS plan preview for an existing dynamic MU-plugin component.

No actual company policy, signed grant, WordPress request or production file is
modified. The source Git commit—not working tree content—is authoritative.
"""
from __future__ import annotations
import hashlib,importlib.util,json,subprocess,sys,tempfile,unittest
from pathlib import Path
from unittest.mock import patch

ROOT=Path(__file__).resolve().parents[1]
SPEC=importlib.util.spec_from_file_location('mad4b_gallery_release_source_only',
    ROOT/'ops/company-code-release-v1/company_code_release.py')
core=importlib.util.module_from_spec(SPEC);SPEC.loader.exec_module(core)
CATALOG=ROOT/'ops/company-code-release-v1/catalog/mad4b-release-components.json'
COMPONENT='mad4b-uael-tour-gallery-tabs'


class ExactGalleryReleaseCAS(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        # The production planner requires a root-owned, non-writable Git
        # source. CI checkout belongs to the runner even under sudo, so
        # create an isolated root-owned source fixture without altering it.
        cls.source_fixture=tempfile.TemporaryDirectory(prefix='mad4b-gallery-source-')
        try:
            cls.source_root=Path(cls.source_fixture.name)/'source'
            subprocess.run(['git','-c',f'safe.directory={ROOT}', 'clone',
                            '--quiet','--no-checkout','--shared',str(ROOT),
                            str(cls.source_root)],check=True)
            cls.source_root.chmod(0o755)
        except BaseException:
            cls.source_fixture.cleanup()
            raise

    @classmethod
    def tearDownClass(cls):
        cls.source_fixture.cleanup()

    def setUp(self):
        self.files=['wp-content/mu-plugins/mad4b-uael-tour-gallery-addon.php',
                    'wp-content/mu-plugins/mad4b-uael-server-defer-v1.php']
        self.sha=subprocess.check_output(['git','-C',str(ROOT),'rev-parse','HEAD'],
                                         text=True).strip()
        tmp=tempfile.TemporaryDirectory(prefix='mad4b-gallery-release-cas-')
        self.addCleanup(tmp.cleanup)
        self.site=Path(tmp.name)
        self.preimages={}
        for f in self.files:
            dest=self.site/f
            dest.parent.mkdir(parents=True,exist_ok=True)
            # No live customer file is modified. Exact bytes only matter for
            # SHA comparison and deterministic, non-mutating plan admission.
            dest.write_bytes(b'<?php /* previously deployed UAEL gallery */\n')
            self.preimages[f]=hashlib.sha256(dest.read_bytes()).hexdigest()
        self.policy={'contract':core.POLICY_CONTRACT,'source_git_root':str(self.source_root),
            'targets':{'example-company:staging':{
                'site_uuid':'e5e64bca-ed62-48d2-b2b3-dff693cd702a',
                'origin':'https://example.invalid',
                'root':str(self.site),'container':'example-wp',
                'allowed_targets':['wp-content/mu-plugins/mad4b-existing-sentinel.php'],
                'release_catalog':'ops/company-code-release-v1/catalog/mad4b-release-components.json'}}}
        self.spec={'contract':core.SPEC_CONTRACT,'company':'example-company',
            'environment':'staging',
            'site_uuid':self.policy['targets']['example-company:staging']['site_uuid'],
            'git_commit':self.sha,'acceptance_checks':['wp_boot'],
            'files':[{'source':f,'target':f,'expected_before_sha256':self.preimages[f]}
                     for f in self.files]}

    def test_component_stays_inside_existing_catalog(self):
        catalog=json.loads(CATALOG.read_text())
        self.assertEqual(catalog['contract'],'mad4b.company-release-components.v1')
        found=[c for c in catalog['components'] if c['id']==COMPONENT]
        self.assertEqual(len(found),1)
        self.assertEqual(found[0]['files'],self.files)
        self.assertTrue(all(core.permitted_target(f) for f in self.files))

    def test_shared_native_visibility_uses_one_independent_catalog_component(self):
        files=[
            'wp-content/plugins/mad4b-platform/modules/infra/mad4b-home-reviews-native-visibility.php',
            'wp-content/mu-plugins/mad4b-need-help-native-visibility.php',
            'wp-content/mu-plugins/mad4b-single-reviews-native-visibility.php',
        ]
        catalog=json.loads(CATALOG.read_text())
        component=[c for c in catalog['components']
                   if c['id']=='mad4b-native-reviews-help-preview-visibility']
        self.assertEqual(len(component),1)
        self.assertEqual(core.registered_component_files(component[0]),files)
        self.assertTrue(all((ROOT / name).is_file() for name in files))
        # No implicit content mutation or shared-scope approval arises from
        # merely registering the sources in the Git-pinned release catalog.

    def test_git_bound_release_plan_and_executor_preimage(self):
        plan=core.make_plan(self.spec,self.policy)
        self.assertEqual(len(plan['files']),2)
        self.assertEqual(plan['changed_count'],2)
        self.assertEqual(plan['git_commit'],self.sha)
        self.assertEqual([r['target'] for r in plan['files']],self.files)
        self.assertEqual([r['expected_before_sha256'] for r in plan['files']],
                         [self.preimages[f] for f in self.files])
        core.confirm_plan(plan,self.policy,expect_preimage=True)
        self.assertTrue(all(r['source_sha256']!=r['expected_before_sha256']
                            for r in plan['files']))
        with self.assertRaises(core.Denied):
            core.confirm_plan(plan,self.policy,expect_preimage=False)

    def test_component_owns_nested_js_and_css_under_matching_mu_php_loader(self):
        files=['wp-content/plugins/mad4b-platform/modules/infra/mad4b-extra-quick-preview-v1.php',
               'wp-content/mu-plugins/mad4b-extra-quick-preview/quick-preview.js',
               'wp-content/mu-plugins/mad4b-extra-quick-preview/quick-preview-frame.js',
               'wp-content/mu-plugins/mad4b-extra-quick-preview/quick-preview.css']
        registry=json.loads(CATALOG.read_text())
        component=next(x for x in registry['components']
                       if x['id']=='mad4b-extra-quick-preview-native-gallery-interop')
        self.assertEqual(core.registered_component_files(component),files)
        self.assertTrue(all(core.permitted_target(f) for f in files))
        request=json.loads(json.dumps(self.spec))
        request['files']=[]
        for f in files:
            dest=self.site/f
            dest.parent.mkdir(parents=True,exist_ok=True)
            dest.write_bytes(b'/* old Quick Preview source */')
            request['files'].append({'source':f,'target':f,
                'expected_before_sha256':hashlib.sha256(dest.read_bytes()).hexdigest()})
        plan=core.make_plan(request,self.policy)
        self.assertEqual([x['target'] for x in plan['files']],files)
        self.assertEqual(plan['changed_count'],len(files))
        core.confirm_plan(plan,self.policy,expect_preimage=True)

    def test_nested_asset_denied_if_no_owned_root_php_loader(self):
        component={'id':'mad4b-gallery-test','files':[
            'wp-content/mu-plugins/mad4b-extra-quick-preview/quick-preview.js']}
        with self.assertRaises(core.Denied):
            core.registered_component_files(component)

    def test_nested_asset_denied_if_different_component_loader(self):
        component={'id':'mad4b-gallery-test','files':[
            'wp-content/plugins/mad4b-platform/modules/infra/mad4b-extra-quick-preview-v1.php',
            'wp-content/mu-plugins/mad4b-other-addon/javascript.js']}
        with self.assertRaises(core.Denied):
            core.registered_component_files(component)

    def test_nested_unapproved_extension_and_deep_subfolder_denied(self):
        loader='wp-content/plugins/mad4b-platform/modules/infra/mad4b-extra-quick-preview-v1.php'
        for bad in (
            'wp-content/mu-plugins/mad4b-extra-quick-preview/evil.php',
            'wp-content/mu-plugins/mad4b-extra-quick-preview/rules.json',
            'wp-content/mu-plugins/mad4b-extra-quick-preview/test.md',
            'wp-content/mu-plugins/mad4b-extra-quick-preview/assets/nested.js',
            'wp-content/mu-plugins/mad4b-extra-quick-preview/../other.js',
            'wp-content/mu-plugins/mad4b-extra-quick-preview\\bad.js',
        ):
            with self.subTest(path=bad):
                with self.assertRaises(core.Denied):
                    core.registered_component_files({
                        'id':'mad4b-gallery-test','files':[loader,bad]})

    def test_nested_asset_owner_must_match_exact_loader_or_version(self):
        file='wp-content/mu-plugins/mad4b-extra-quick-preview/quick-preview.js'
        for loader in (
            'wp-content/mu-plugins/mad4b-extra-quick-preview-other.php',
            'wp-content/mu-plugins/mad4b-extra-quick-preview-v1-evil.php',
        ):
            with self.subTest(loader=loader):
                with self.assertRaises(core.Denied):
                    core.registered_component_files({
                        'id':'mad4b-gallery-test','files':[loader,file]})

    def test_duplicate_component_resource_denied(self):
        f='wp-content/mu-plugins/mad4b-example.php'
        with self.assertRaises(core.Denied):
            core.registered_component_files({
                'id':'mad4b-gallery-test','files':[f,f]})

    def test_only_requested_git_blobs_are_read_not_unrelated_catalog_components(self):
        # Ownership collision detection must inspect every immutable source
        # portability manifest, including a potential unselected claimant.
        # Enumerate these independently from the pinned Git tree. This does
        # not authorize reading unrelated plugin PHP, JS, CSS or other blobs.
        import re
        names=subprocess.check_output(
            ['git','-C',str(ROOT),'ls-tree','-r','--name-only',self.sha,
             '--','wp-content/plugins'],text=True).splitlines()
        profiles={name for name in names if re.fullmatch(
            r'wp-content/plugins/[a-z][a-z0-9-]{2,95}/mad4b-portability\.json',name)}
        self.assertTrue(profiles,'ownership manifest scan must be exercised')
        with patch.object(core,'git_bytes',wraps=core.git_bytes) as read:
            p=core.make_plan(self.spec,self.policy)
        self.assertEqual(p['changed_count'],2)
        self.assertEqual([row['target'] for row in p['files']],self.files)
        self.assertTrue(all(call.args[1]==self.sha for call in read.call_args_list))
        fetched=[call.args[2] for call in read.call_args_list]
        # Repeated reads of selected blobs for CAS are legitimate. Exact set
        # equality catches both an omitted ownership claimant and any unrelated
        # runtime artifact fetched beyond the requested release component.
        self.assertEqual(set(fetched), {
            'ops/company-code-release-v1/catalog/mad4b-release-components.json',
            *self.files, *profiles,
        })
        self.assertTrue(all(fetched.count(target) >= 1 for target in self.files))

    def test_requested_missing_git_file_is_still_denied(self):
        missing='wp-content/mu-plugins/mad4b-nonexistent-ci-gate-file.php'
        p=json.loads(json.dumps(self.policy))
        p['targets']['example-company:staging']['allowed_targets'].append(missing)
        request=json.loads(json.dumps(self.spec))
        request['files']=[{'source':missing,'target':missing,
                          'expected_before_sha256':None}]
        with self.assertRaises(core.Denied):
            core.make_plan(request,p)

    def test_denied_without_registered_release_catalog(self):
        denied=json.loads(json.dumps(self.policy))
        denied['targets']['example-company:staging'].pop('release_catalog')
        with self.assertRaises(core.Denied):core.make_plan(self.spec,denied)

    def test_denied_with_unexpected_preimage(self):
        s=json.loads(json.dumps(self.spec))
        s['files'][0]['expected_before_sha256']='0'*64
        with self.assertRaises(core.Denied):core.make_plan(s,self.policy)

    def test_denied_with_unregistered_different_target(self):
        s=json.loads(json.dumps(self.spec))
        s['files'][0]['target']='wp-content/mu-plugins/random-plugin.php'
        with self.assertRaises(core.Denied):core.make_plan(s,self.policy)

    def test_denied_with_different_source_for_catalog_target(self):
        s=json.loads(json.dumps(self.spec))
        s['files'][0]['source']=self.files[1]
        with self.assertRaises(core.Denied):core.make_plan(s,self.policy)

    def test_denied_if_company_environment_binding_changes(self):
        s=json.loads(json.dumps(self.spec))
        s['environment']='production'
        with self.assertRaises(core.Denied):core.make_plan(s,self.policy)

    def test_denied_if_live_target_changes_after_plan(self):
        plan=core.make_plan(self.spec,self.policy)
        (self.site/self.files[0]).write_bytes(b'<?php /* changed meanwhile */\n')
        with self.assertRaises(core.Denied):
            core.confirm_plan(plan,self.policy,expect_preimage=True)

    def test_no_approval_in_plan(self):
        p=core.make_plan(self.spec,self.policy)
        self.assertNotIn('signature',p)
        self.assertNotIn('grant',p)
        self.assertNotIn('original_313',p)
        self.assertEqual(p['acceptance_checks'],['wp_boot'])


if __name__=='__main__':unittest.main()
