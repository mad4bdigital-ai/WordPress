import tempfile,unittest,subprocess,sys,os
from pathlib import Path
from unittest.mock import patch
import native_host_source_ownership as original
import host_source_lifecycle_review as lifecycle
import host_component_catalog_review as components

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
    def test_faore_exact_detached_review_regenerates_without_enrollment(self):
        source=self.repo/components.FAORE_SOURCE
        source.mkdir(parents=True)
        for name in components.FAORE_MEMBERS:
            (source/name).write_text('# fixture '+name+'\n')
        def commit(message):
            subprocess.run(['git','-C',str(self.repo),'add','.'],check=True)
            subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture',
                '-c','user.email=fixture@example.invalid','commit','-qm',message],check=True)
            return subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        first=commit('first release')
        request={'contract':components.REQUEST,'git_commit':first,
                 'component_id':components.FAORE_COMPONENT}
        report=components.plan_request(request,self.catalog)
        row=report['components'][0]
        self.assertEqual(len(row['files']),5)
        self.assertFalse(row['exact_owner_claims_present'])
        self.assertFalse(row['publication_authorized'])
        self.assertFalse(Path(row['release_root']).exists())
        (source/'stdio_scope.py').write_text('# changed\n')
        second=commit('second release')
        next_report=components.plan_request(dict(request,git_commit=second),self.catalog)
        self.assertNotEqual(next_report['components'][0]['release_root'],row['release_root'])
        self.assertEqual(components.verify_component_review(report,self.catalog)['state'],
                         'EXACT_COMPONENT_REVIEW_REVERIFIED')
        self.assertNotIn('faore-runtime',self.catalog['owners'])

    def test_standing_owner_is_independent_of_release_head(self):
        # Existing owner claims are stable across Git commits; each new plan
        # still binds the exact source bytes and live preimage.
        import copy
        original_catalog=copy.deepcopy(self.catalog)
        request={'contract':original.REQUEST,'owner_id':'native-test',
                 'git_commit':self.commit,'files':[{'source':'old.py','target':'old.py',
                 'expected_before_sha256':original.digest((self.target/'old.py').read_bytes())}]}
        first=original.create_host_plan(request,self.catalog)
        (self.repo/'old.py').write_text('print("next release")\n')
        subprocess.run(['git','-C',str(self.repo),'add','old.py'],check=True)
        subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture',
            '-c','user.email=fixture@example.invalid','commit','-qm','next release'],check=True)
        head=subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        second=original.create_host_plan(dict(request,git_commit=head),self.catalog)
        self.assertEqual(self.catalog,original_catalog)
        self.assertEqual(first['owner_catalog_sha256'],second['owner_catalog_sha256'])
        self.assertNotEqual(first['git_commit'],second['git_commit'])
        self.assertNotEqual(first['files'][0]['source_sha256'],second['files'][0]['source_sha256'])
        self.assertNotEqual(first['plan_sha256'],second['plan_sha256'])
        for plan in (first,second):
            original.verify_host_plan(plan,self.catalog)
            self.assertFalse(plan['publication_authorized'])
        revoked=copy.deepcopy(self.catalog)
        revoked['owners']['native-test']['file_claims']=[{'source':'new.py','target':'new.py'}]
        with self.assertRaisesRegex(original.HostSourceDenied,'HOST_SOURCE_FILE_UNCLAIMED'):
            original.create_host_plan(dict(request,git_commit=head),revoked)
        with self.assertRaisesRegex(original.HostSourceDenied,'HOST_SOURCE_PREIMAGE_CHANGED'):
            (self.target/'old.py').write_text('print("unexpected live change")\n')
            original.verify_host_plan(second,self.catalog)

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

    def component_fixture(self, manifest_extra='', omit=()):
        target=self.base/'worker';target.mkdir()
        src=self.repo/'ops/release-source-host-v1';src.mkdir(parents=True)
        names={'host_worker.py':'import source_preflight\n',
               'source_preflight.py':'# fixture\n','policy.json':'{}\n'}
        for name,body in names.items():(src/name).write_text(body)
        (target/'host_worker.py').write_text('# old\n')
        lines=[original.digest((src/name).read_bytes())+'  '+name
               for name in sorted(names) if name not in omit]
        (src/'SHA256SUMS').write_text('\n'.join(lines)+'\n'+manifest_extra)
        subprocess.run(['git','-C',str(self.repo),'add','.'],check=True)
        subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','component'],check=True)
        commit=subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        return target,commit,set(names)|{'SHA256SUMS'}
    def test_manifest_discovers_complete_component_and_existing_claims(self):
        target,sha,names=self.component_fixture()
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            r=components.component_catalog(self.catalog,sha)
            self.assertEqual(r,components.component_catalog(self.catalog,sha))
        a,b=r['components']
        self.assertEqual(a['component_id'],'native-test')
        self.assertTrue(b['manifest_scope_complete'])
        self.assertEqual(b['local_python_imports']['host_worker.py'],['source_preflight.py'])
        self.assertEqual({x['action'] for x in b['reviews'][0]['files']},{'CREATE','REPLACE'})
        self.assertFalse(r['publication_authorized'])
        self.assertFalse((target/'source_preflight.py').exists())
    def test_unknown_member_not_admitted_and_omission_not_delete(self):
        target,sha,names=self.component_fixture('a'*64+'  unknown.py\n',omit=('source_preflight.py',))
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            b=components.component_catalog(self.catalog,sha)['components'][-1]
        self.assertFalse(b['manifest_scope_complete'])
        self.assertEqual(b['unreviewed_members'],['unknown.py'])
        self.assertEqual(b['omitted_members_preserve_live'],['source_preflight.py'])
        self.assertEqual(b['missing_local_dependencies'],['source_preflight.py'])
        self.assertFalse(b['publication_authorized'])
    def test_duplicate_manifest_entry_rejected(self):
        target,sha,names=self.component_fixture('a'*64+'  host_worker.py\n')
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            with self.assertRaisesRegex(ValueError,'COMPONENT_MANIFEST_DUPLICATE'):
                components.component_catalog(self.catalog,sha)

    def test_missing_owner_source_does_not_hide_other_component(self):
        target,sha,names=self.component_fixture()
        self.catalog['owners']['native-test']['file_claims'].append({'source':'absent.py','target':'absent.py'})
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            a,b=components.component_catalog(self.catalog,sha)['components']
        self.assertFalse(a['review_complete'])
        self.assertEqual(a['unresolved_members'],[{'source':'absent.py','target':'absent.py','state':'SOURCE_NOT_VERIFIED'}])
        self.assertEqual(a['reviews'],[])
        self.assertTrue(b['manifest_scope_complete'])
        self.assertFalse(b['publication_authorized'])

    def test_worker_create_directory_contract_is_visible_without_mutation(self):
        target,sha,names=self.component_fixture()
        target.chmod(0o750)
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            b=components.component_catalog(self.catalog,sha)['components'][-1]
            c=b['execution_preconditions']
            self.assertEqual(c['target_directory_mode'],0o750)
            self.assertIn('CREATE_DIRECTORY_NOT_ROOT_PRIVATE',c['blockers'])
            self.assertIn('CREATE_FORMAT_NOT_QUALIFIED',c['blockers'])
            self.assertFalse(c['execution_authorized'])
            self.assertEqual(target.stat().st_mode&0o777,0o750)
            target.chmod(0o700)
            c=components.component_catalog(self.catalog,sha)['components'][-1]['execution_preconditions']
            self.assertNotIn('CREATE_DIRECTORY_NOT_ROOT_PRIVATE',c['blockers'])
            self.assertIn('OWNER_ROOT_NOT_ADMITTED_V1',c['blockers'])
            self.assertFalse(c['execution_authorized'])

    def test_component_selection_and_exact_review_verification(self):
        target,sha,names=self.component_fixture()
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            r=components.component_catalog(self.catalog,sha,'release-source-preflight-worker')
            self.assertEqual(len(r['components']),1)
            self.assertEqual(components.verify_component_review(r,self.catalog)['state'],'EXACT_COMPONENT_REVIEW_REVERIFIED')
            self.assertFalse(components.verify_component_review(r,self.catalog)['execution_authorized'])
            (target/'host_worker.py').write_text('# changed')
            with self.assertRaisesRegex(ValueError,'SOURCE_OR_LIVE_DRIFT'):
                components.verify_component_review(r,self.catalog)
    def test_existing_owner_selection_does_not_require_worker_manifest(self):
        r=components.component_catalog(self.catalog,self.commit,'native-test')
        self.assertEqual([x['component_id'] for x in r['components']],['native-test'])
        self.assertEqual(components.verify_component_review(r,self.catalog)['state'],'EXACT_COMPONENT_REVIEW_REVERIFIED')
        with self.assertRaisesRegex(ValueError,'COMPONENT_NOT_DISCOVERED'):
            components.component_catalog(self.catalog,self.commit,'unregistered')
    def test_tampered_review_cannot_be_verified(self):
        r=components.component_catalog(self.catalog,self.commit,'native-test')
        r['components'][0]['reviews'][0]['files'][0]['source_sha256']='a'*64
        with self.assertRaisesRegex(ValueError,'DIGEST_MISMATCH'):
            components.verify_component_review(r,self.catalog)
        r['publication_authorized']=True
        with self.assertRaisesRegex(ValueError,'CONTRACT_INVALID'):
            components.verify_component_review(r,self.catalog)

    def test_policy_format_review_preserves_authority_and_detects_scope_change(self):
        import json
        raw={'contract':'mad4b.release-source-preflight-policy.v1','repository':'mad4bdigital-ai/WordPress',
             'release_admission_default':False,'source_identity_required':True,'immutable_git_commit_required_for_package':True,
             'allowed_sources':['local_integration'],'site_specific_paths':['plugin/site.php'],
             'protected_components':['plugin/authority.php'],'protected_path_fragments':['authority'],
             'max_files':6000,'max_bytes':268435456,'max_differences_returned':45}
        encode=lambda row:json.dumps(row).encode()
        added=dict(raw,protected_components=raw['protected_components']+['plugin/new.php'])
        result=components.worker_policy_format_review(encode(raw),encode(added))
        self.assertTrue(result['format_validated'])
        self.assertEqual(result['list_changes']['protected_components']['added'],['plugin/new.php'])
        self.assertFalse(result['additional_semantic_review_required'])
        self.assertFalse(result['publication_authorized'])
        widened=dict(raw,allowed_sources=['local_integration','github_master'])
        self.assertTrue(components.worker_policy_format_review(encode(raw),encode(widened))['additional_semantic_review_required'])
        with self.assertRaisesRegex(ValueError,'FIXED_INVARIANT_CHANGED'):
            components.worker_policy_format_review(encode(raw),encode(dict(raw,release_admission_default=True)))
        with self.assertRaisesRegex(ValueError,'DUPLICATE_POLICY_KEY'):
            components.worker_policy_format_review(encode(raw),b'{"contract":1,"contract":2}')

    def test_live_manifest_baseline_and_drift(self):
        target,sha,names=self.component_fixture()
        digest=original.digest((target/'host_worker.py').read_bytes())
        (target/'SHA256SUMS').write_text(digest+'  host_worker.py\n')
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            result=components.component_catalog(self.catalog,sha,'release-source-preflight-worker')
            baseline=result['components'][0]['live_manifest_review']
            self.assertEqual(baseline['state'],'LIVE_MANIFEST_VERIFIED')
            self.assertEqual(baseline['verified_members'],1)
            self.assertFalse(baseline['publication_authorized'])
            (target/'host_worker.py').write_text('# changed\n')
            result=components.component_catalog(self.catalog,sha,'release-source-preflight-worker')
            self.assertEqual(result['components'][0]['live_manifest_review']['state'],'LIVE_MANIFEST_NOT_QUALIFIED')

    def test_live_manifest_unknown_member_denied(self):
        target,sha,names=self.component_fixture()
        (target/'SHA256SUMS').write_text('a'*64+'  unknown.py\n')
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            result=components.component_catalog(self.catalog,sha,'release-source-preflight-worker')
            self.assertEqual(result['components'][0]['live_manifest_review']['state'],'LIVE_MANIFEST_NOT_QUALIFIED')
            self.assertFalse(result['publication_authorized'])

    def test_manifest_format_rejects_unsafe_or_duplicate_members(self):
        for name in ('.','..','SHA256SUMS','../file.py','/file.py'):
            with self.subTest(name=name),self.assertRaises(ValueError):
                components.worker_manifest_members(('a'*64+'  '+name+'\n').encode())
        line=('a'*64+'  file.py\n').encode()
        with self.assertRaises(ValueError):
            components.worker_manifest_members(line+line)
        self.assertEqual(components.worker_manifest_members(line),{'file.py':'a'*64})

    def test_live_manifest_must_cover_existing_component_files(self):
        target,sha,names=self.component_fixture()
        digest=original.digest((target/'host_worker.py').read_bytes())
        (target/'SHA256SUMS').write_text(digest+'  host_worker.py\n')
        (target/'source_preflight.py').write_text('# previously untracked\n')
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            result=components.component_catalog(self.catalog,sha,'release-source-preflight-worker')
            self.assertEqual(result['components'][0]['live_manifest_review']['state'],'LIVE_MANIFEST_NOT_QUALIFIED')
            self.assertFalse(result['publication_authorized'])

    def test_old_manifest_omitted_candidate_member_still_checked(self):
        target,sha,names=self.component_fixture(omit=('source_preflight.py',))
        extra=target/'source_preflight.py'
        extra.write_text('# original\n')
        manifest=''.join(original.digest((target/name).read_bytes())+'  '+name+'\n'
                         for name in ('host_worker.py','source_preflight.py'))
        (target/'SHA256SUMS').write_text(manifest)
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            result=components.component_catalog(self.catalog,sha,'release-source-preflight-worker')
            self.assertEqual(result['components'][0]['live_manifest_review']['verified_members'],2)
            self.assertFalse(result['components'][0]['manifest_scope_complete'])
            self.assertFalse(result['publication_authorized'])
            extra.write_text('# drift\n')
            result=components.component_catalog(self.catalog,sha,'release-source-preflight-worker')
            self.assertEqual(result['components'][0]['live_manifest_review']['state'],'LIVE_MANIFEST_NOT_QUALIFIED')

    def test_manifest_matching_but_noncompilable_python_rejected(self):
        target,sha,names=self.component_fixture()
        src=self.repo/'ops/release-source-host-v1'
        (src/'host_worker.py').write_text('return 1\n')
        (src/'SHA256SUMS').write_text(''.join(
            original.digest((src/name).read_bytes())+'  '+name+'\n'
            for name in sorted(names-{'SHA256SUMS'})))
        subprocess.run(['git','-C',str(self.repo),'add','.'],check=True)
        subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','bad syntax'],check=True)
        sha=subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        with patch.object(lifecycle,'PREFLIGHT_WORKER_ROOT',target),patch.object(lifecycle,'PREFLIGHT_WORKER_FILES',frozenset(names)):
            with self.assertRaises(SyntaxError):
                components.component_catalog(self.catalog,sha,'release-source-preflight-worker')

    def router_fixture(self, *, wrong_digest=False, effect='read_only'):
        import json
        root=self.base/'unified-execution-router-v1';root.mkdir()
        (root/'router.py').write_bytes(b'# old router\n')
        source=self.repo/components.DATABASE_ROUTER_SOURCE
        source.mkdir(parents=True)
        data=b'# new router\n'
        (source/'router.single.py').write_bytes(data)
        manifest={'contract':'mad4b.pinned-resource-read.source-candidate.v1',
                  'single_file_release':{'source':components.DATABASE_ROUTER_SOURCE+'/router.single.py',
                    'target':'router.py','sha256':'a'*64 if wrong_digest else original.digest(data),
                    'expected_before_sha256':original.digest(b'# old router\n'),
                    'requires_existing_owner_claim':True,'policy_admission_required':True},
                  'database_operation':{'operation_id':components.DATABASE_ROUTER_OPERATION,
                    'effect':effect,'policy_admission_required':True}}
        (source/'manifest.json').write_text(json.dumps(manifest))
        subprocess.run(['git','-C',str(self.repo),'add','.'],check=True)
        subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture','-c',
                        'user.email=fixture@example.invalid','commit','-qm','router fixture'],check=True)
        sha=subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        return root,sha

    def test_router_exact_preimage_and_missing_claim(self):
        root,sha=self.router_fixture()
        r=components.component_catalog(self.catalog,sha,components.DATABASE_ROUTER_COMPONENT)
        row=r['components'][0]
        self.assertEqual(row['state'],'LIVE_PREIMAGE_MATCHED')
        self.assertFalse(row['exact_owner_claims_present'])
        self.assertIn('OWNER_CLAIM_MISSING',row['reviews'][0]['files'][0]['blockers'])
        self.assertFalse(row['publication_authorized'])
        self.assertEqual(components.verify_component_review(r,self.catalog)['state'],'EXACT_COMPONENT_REVIEW_REVERIFIED')
        self.assertEqual((root/'router.py').read_bytes(),b'# old router\n')
        (root/'router.py').write_bytes(b'# drift\n')
        with self.assertRaisesRegex(ValueError,'SOURCE_OR_LIVE_DRIFT'):
            components.verify_component_review(r,self.catalog)

    def test_router_existing_claim_not_authorization(self):
        root,sha=self.router_fixture()
        self.catalog['owners']['router-owner']={'scope':'host:test-host','target_root':str(root),
            'locks':['/run/lock/mad4b-router-fixture.lock'],
            'file_claims':[{'source':components.DATABASE_ROUTER_SOURCE+'/router.single.py','target':'router.py'}]}
        row=components.component_catalog(self.catalog,sha,components.DATABASE_ROUTER_COMPONENT)['components'][0]
        self.assertTrue(row['exact_owner_claims_present'])
        self.assertFalse(row['execution_authorized'])
        self.assertFalse(row['publication_authorized'])

    def test_router_manifest_digest_drift_denied(self):
        root,sha=self.router_fixture(wrong_digest=True)
        with self.assertRaisesRegex(ValueError,'DATABASE_ROUTER_SOURCE_DRIFT'):
            components.component_catalog(self.catalog,sha,components.DATABASE_ROUTER_COMPONENT)

    def test_router_non_read_operation_denied(self):
        root,sha=self.router_fixture(effect='write')
        with self.assertRaisesRegex(ValueError,'DATABASE_ROUTER_MANIFEST_CONTRACT_INVALID'):
            components.component_catalog(self.catalog,sha,components.DATABASE_ROUTER_COMPONENT)

    def standing_provisioning_fixture(self):
        target=self.base/'provisioning-bin';target.mkdir()
        patcher=patch.object(original,'PROVISIONING_BIN',target);patcher.start();self.addCleanup(patcher.stop)
        source='ops/provisioning/fixture.py'
        file=self.repo/source;file.parent.mkdir(parents=True)
        file.write_text('# before\n');(target/'fixture.py').write_bytes(file.read_bytes())
        def commit(message):
            subprocess.run(['git','-C',str(self.repo),'add','.'],check=True)
            subprocess.run(['git','-C',str(self.repo),'-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm',message],check=True)
            return subprocess.check_output(['git','-C',str(self.repo),'rev-parse','HEAD'],text=True).strip()
        base=commit('provisioning baseline')
        file.write_text('# candidate\n');candidate=commit('provisioning candidate')
        evidence={'contract':original.COORDINATED_REVIEW,'source_commit':candidate,
            'owner_catalog_sha256':original.digest(original.canon(self.catalog)),
            'read_only':True,'publication_authorized':False,'execution_authorized':False,'mutation_performed':False,
            'scheduler_observation':{'existing_lock':'/run/lock/mad4b-central-wpcli-site.lock','original_gate_retained':True},
            'host_components':[{'source':source,'live_path':str(target/'fixture.py'),'live_baseline_commit':base,
                'live_sha256':original.digest((target/'fixture.py').read_bytes()),'candidate_sha256':original.digest(file.read_bytes())}]}
        evidence['review_sha256']=original.digest(original.canon(evidence))
        return target,file,commit,evidence
    def test_standing_provisioning_proposal_reusable_across_heads(self):
        target,file,commit,e=self.standing_provisioning_fixture()
        p=original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:test-host')
        a=original.standing_provisioning_release_review(self.catalog,p,e,e['source_commit'])
        file.write_text('# next version\n');head=commit('next release')
        b=original.standing_provisioning_release_review(self.catalog,p,e,head)
        self.assertEqual(a['owner_review_sha256'],b['owner_review_sha256'])
        self.assertNotEqual(a['review_sha256'],b['review_sha256'])
        self.assertNotEqual(a['files'][0]['source_sha256'],b['files'][0]['source_sha256'])
        self.assertFalse(b['owner_enrolled']);self.assertFalse(b['execution_authorized'])
        self.assertNotIn('provisioning-fixture',self.catalog['owners'])
        with self.assertRaises(original.HostSourceDenied):original.verify_host_plan_identity(b)
        self.assertEqual((target/'fixture.py').read_text(),'# before\n')
    def test_standing_provisioning_drift_and_unclaimed_path(self):
        target,file,commit,e=self.standing_provisioning_fixture()
        e['host_components'][0]['live_path']=str(self.target/'old.py')
        e['review_sha256']=original.digest(original.canon({k:v for k,v in e.items() if k!='review_sha256'}))
        with self.assertRaisesRegex(original.HostSourceDenied,'PATH_OR_CLAIM'):
            original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:test-host')
        e['host_components'][0]['live_path']=str(target/'fixture.py')
        e['review_sha256']=original.digest(original.canon({k:v for k,v in e.items() if k!='review_sha256'}))
        (target/'fixture.py').write_text('# unexpected\n')
        with self.assertRaisesRegex(original.HostSourceDenied,'PREIMAGE_OR_SOURCE_DRIFT'):
            original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:test-host')
    def test_standing_recovered_baseline_is_exact_and_non_authorizing(self):
        target,file,commit,e=self.standing_provisioning_fixture()
        row=e['host_components'][0]
        source='ops/host-service-runtime/bin/fixture.py'
        path=self.repo/source;path.parent.mkdir(parents=True)
        path.write_bytes(file.read_bytes())
        archive='ops/host-service-runtime/history/fixture.'+row['live_sha256'][:16]+'.py'
        old=self.repo/archive;old.parent.mkdir(parents=True)
        old.write_bytes((target/'fixture.py').read_bytes())
        head=commit('recover live preimage and canonical candidate')
        row.update(source=source,live_baseline_commit=head,live_baseline_archive=archive,
                   live_baseline_kind='recovered_exact_live_bytes')
        e['source_commit']=head
        def seal():
            e['review_sha256']=original.digest(original.canon({k:v for k,v in e.items() if k!='review_sha256'}))
        seal()
        p=original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:test-host')
        self.assertEqual(p['file_claims'],[{'source':source,'target':'fixture.py'}])
        self.assertFalse(p['owner_enrolled']);self.assertFalse(p['publication_authorized'])
        self.assertTrue(p['independent_enrollment_required'])
        self.assertFalse(original.standing_provisioning_release_review(self.catalog,p,e,head)['execution_authorized'])
        for bad in ('ops/provisioning/fixture.py',source,archive.replace(row['live_sha256'][:16],'0'*16)):
            row['live_baseline_archive']=bad;seal()
            with self.assertRaisesRegex(original.HostSourceDenied,'RECOVERED_BASELINE_INVALID'):
                original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:test-host')
        row['live_baseline_archive']=archive
        old.write_text('# unrelated bytes\n')
        row['live_baseline_commit']=commit('incorrect archive bytes');seal()
        with self.assertRaisesRegex(original.HostSourceDenied,'PREIMAGE_OR_SOURCE_DRIFT'):
            original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:test-host')
        self.assertEqual((target/'fixture.py').read_text(),'# before\n')
    def test_standing_provisioning_proposal_is_not_v1_catalog(self):
        target,file,commit,e=self.standing_provisioning_fixture()
        p=original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:test-host')
        with self.assertRaises(original.HostSourceDenied):original.catalog_data_validate(p)
        with self.assertRaisesRegex(original.HostSourceDenied,'OWNER_SCOPE'):
            original.proposed_provisioning_owner(self.catalog,e,owner_id='provisioning-fixture',scope='host:other-host')
