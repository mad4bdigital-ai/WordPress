#!/usr/bin/env python3
"""Host release routing: unsigned source never gains installation authority."""
import importlib.util
import io
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest import mock

BASE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BASE / 'tools'))
import mad4b_local_release_router as router


class LocalReleaseRouterContract(unittest.TestCase):
    def test_source_mode_is_pinned_and_no_fallback(self):
        self.assertEqual(router.SOURCE_MODE, 'host_pinned_local_git')
        self.assertEqual(set(router.SITES), {'are', 'etg'})
        self.assertNotIn('production', router.SITES)
        self.assertLessEqual(18_850_613, router.MAX_BYTES)
        self.assertEqual(router.MAX_BYTES, 24*1024*1024)

    def test_owner_or_issuer_required_even_if_source_integrity_is_true(self):
        source = {'commit': 'a'*40, 'index': {'immutable_local_tag': 'test'},
                  'report': {'archive_sha256': 'b'*64, 'archive_bytes': 18_850_613,
                             'build_fingerprint': 'c'*64, 'package_manifest_digest': 'd'*64}}
        for site in router.SITES:
            p = router.plan(site, source)
            self.assertFalse(p['eligible_to_install_on_site'])
            self.assertFalse(p['owner_approval_verified'])
            self.assertFalse(p['host_authority_proof_verified'])
            self.assertFalse(p['auto_install'])
            self.assertFalse(p['fallback_to_github'])
            self.assertIn('independent_original313_release_certificate_required', p['blockers'])

    def test_production_or_unlisted_target_fails_closed(self):
        for site in ('production', 'wayfatours', 'Tours.dev', '../etg', ''):
            with self.assertRaises(router.RouteBlocked):
                router.plan(site, {'commit': 'a'*40, 'report': {}, 'index': {}})

    def test_index_cannot_be_caller_selected(self):
        with self.assertRaises(router.RouteBlocked):
            router.verified_source(Path('/tmp/untrusted-source.json'))

    def test_private_stage_is_idempotent_and_refuses_mutated_archive(self):
        with tempfile.TemporaryDirectory() as d:
            tmp = Path(d)
            real = tmp / 'source.zip'
            real.write_bytes(b'canonical zip placeholder')
            files = {}
            for name in ('CANONICAL-PACKAGE-RECEIPT.json','BUILD-FINGERPRINT.txt',
                         'PACKAGE-MANIFEST-DIGEST.txt','MAD4B-BUILD-PROVENANCE.json',
                         'STANDALONE-BUILD-REPORT.json'):
                (tmp/name).write_text('{}')
            sha = router.sha256(real)
            source = {'bundle': tmp, 'archive': real}
            route = {'target_site':'are','selected_source_sha':'a'*40,'artifact_sha256':sha}
            with mock.patch.object(router,'PRIVATE_STAGE_ROOT',tmp/'private'):
                first = router.private_stage('are', route, source)
                self.assertEqual(first['state'],'PRIVATE_STAGING_PREPARED_UNSIGNED')
                again = router.private_stage('are', route, source)
                self.assertEqual(again['state'],'PRIVATE_STAGING_EXISTING_VERIFIED')
                dest = Path(first['private_handoff_dir'])
                (dest/'source.zip').write_bytes(b'changed')
                with self.assertRaises(router.RouteBlocked):
                    router.private_stage('are', route, source)


class RegisteredPackageSourceContract(unittest.TestCase):
    def test_recompute_exact_source_not_report_claim(self):
        source='a'*40; archive=Path('/fixture.zip'); repo=Path('/repo')
        receipt={'git_package_byte_review':{'release_authorized':True}}
        expected={'source_blob_matches':4,'observation_only':True,'release_authorized':False}
        with mock.patch.object(router.canonical,'verify_zip') as manifest, mock.patch.object(router.canonical,'verify_git_package_bytes',return_value=expected) as git:
            self.assertEqual(router.verify_registered_package_source(repo,archive,receipt,source),expected)
            manifest.assert_called_once_with(archive,receipt,source)
            git.assert_called_once_with(repo,archive,source)

    def test_source_mismatch_refuses_registered_artifact(self):
        with mock.patch.object(router.canonical,'verify_zip'), mock.patch.object(router.canonical,'verify_git_package_bytes',side_effect=router.canonical.BuildBlocked('git_package_blob_mismatch:example.php')):
            with self.assertRaisesRegex(router.RouteBlocked,'registered_package_source_verification_failed:git_package_blob_mismatch'):
                router.verify_registered_package_source(Path('/repo'),Path('/fixture.zip'),{},'a'*40)

    def test_manifest_failure_never_reaches_git_observation(self):
        with mock.patch.object(router.canonical,'verify_zip',side_effect=router.canonical.BuildBlocked('archive_hash_or_size_mismatch')),mock.patch.object(router.canonical,'verify_git_package_bytes') as git:
            with self.assertRaises(router.RouteBlocked):
                router.verify_registered_package_source(Path('/repo'),Path('/fixture.zip'),{},'a'*40)
            git.assert_not_called()


class SnapshotReviewContract(unittest.TestCase):
    def test_snapshot_cannot_accept_caller_index(self):
        with self.assertRaisesRegex(router.RouteBlocked, 'untrusted_source_index'):
            router.verified_snapshot_review(Path('/tmp/caller-selected-index.json'))

    def test_snapshot_cannot_dispatch_site(self):
        with mock.patch.object(sys, 'argv', ['router', 'snapshot-review', '--site', 'are']), mock.patch.object(router, 'private_stage') as stage:
            with self.assertRaisesRegex(router.RouteBlocked, 'snapshot_review_has_no_target_dispatch'):
                router.main()
            stage.assert_not_called()

    def test_snapshot_read_has_no_native_staging(self):
        with mock.patch.object(sys, 'argv', ['router', 'snapshot-review']), mock.patch.object(router, 'verified_snapshot_review', return_value={'state':'VERIFIED_UNSIGNED_SNAPSHOT', 'write_authorized':False}) as observe, mock.patch.object(router, 'verified_source') as source, mock.patch.object(router, 'private_stage') as stage, mock.patch('sys.stdout', new_callable=io.StringIO):
            self.assertEqual(router.main(), 0)
            observe.assert_called_once_with(router.DEFAULT_INDEX)
            source.assert_not_called()
            stage.assert_not_called()

    def test_stage_still_requires_original_source_verifier(self):
        with mock.patch.object(sys, 'argv', ['router', 'stage', '--site', 'are']), mock.patch.object(router, 'verified_source', side_effect=router.RouteBlocked('local_git_head_drift')), mock.patch.object(router, 'verified_snapshot_review') as snapshot, mock.patch.object(router, 'private_stage') as stage:
            with self.assertRaisesRegex(router.RouteBlocked, 'local_git_head_drift'):
                router.main()
            snapshot.assert_not_called()
            stage.assert_not_called()


class ExistingHandoffTests(unittest.TestCase):
    def test_read_only_handoff_cannot_stage(self):
        with mock.patch.object(sys,'argv',['router','verify-existing-handoff','--site','are']), mock.patch.object(router,'_verified_snapshot_source',return_value=({'commit':'a'*40},Path('/fixture'))), mock.patch.object(router,'verify_existing_handoff',return_value={'execution_authorized':False}), mock.patch.object(router,'private_stage') as stage, mock.patch('sys.stdout',new_callable=io.StringIO):
            self.assertEqual(router.main(),0)
            stage.assert_not_called()

    def test_missing_handoff_does_not_create_directory(self):
        with tempfile.TemporaryDirectory() as d, mock.patch.object(router,'PRIVATE_STAGE_ROOT',Path(d)), mock.patch.object(router,'plan',return_value={}):
            with self.assertRaisesRegex(router.RouteBlocked,'existing_handoff_unavailable'):
                router.verify_existing_handoff('are',{'commit':'a'*40})
            self.assertFalse((Path(d)/'are').exists())

    def test_exact_handoff_and_metadata_tamper(self):
        import os
        if os.geteuid()!=0: self.skipTest('host-owned fixture requires root')
        with tempfile.TemporaryDirectory() as d:
            root=Path(d); bundle=root/'bundle'; bundle.mkdir(); dest=root/'private'/'are'/('a'*40);dest.mkdir(parents=True,mode=0o700)
            archive=bundle/'source.zip';archive.write_bytes(b'fixture');route={'target_origin':'https://staging.allroyalegypt.com','archive_bytes':7,'artifact_sha256':router.sha256(archive)}
            for name in router.HANDOFF_METADATA:
                (bundle/name).write_bytes(b'original');(dest/name).write_bytes(b'original');(dest/name).chmod(0o600)
            (dest/'source.zip').write_bytes(archive.read_bytes());(dest/'source.zip').chmod(0o600)
            (dest/'ROUTE-PLAN.json').write_text(json.dumps(route));(dest/'ROUTE-PLAN.json').chmod(0o600)
            source={'commit':'a'*40,'archive':archive,'bundle':bundle,'receipt':{}}
            with mock.patch.object(router,'PRIVATE_STAGE_ROOT',root/'private'),mock.patch.object(router,'plan',return_value=route),mock.patch.object(router.canonical,'verify_zip'):
                r=router.verify_existing_handoff('are',source);self.assertFalse(r['execution_authorized']);self.assertEqual(r['files_verified'],7)
                (dest/'CANONICAL-PACKAGE-RECEIPT.json').write_bytes(b'changed')
                with self.assertRaisesRegex(router.RouteBlocked,'existing_handoff_metadata_mismatch'):
                    router.verify_existing_handoff('are',source)
                (dest/'CANONICAL-PACKAGE-RECEIPT.json').write_bytes(b'original');(dest/'source.zip').write_bytes(b'changed')
                with self.assertRaisesRegex(router.RouteBlocked,'staged_archive_mutated'):
                    router.verify_existing_handoff('are',source)


class SourcePolicyTests(unittest.TestCase):
    def test_unknown_policy_rejected(self):
        with mock.patch.object(router,'read_json',return_value={'contract':'mad4b.local-control-plane-release-index.v1','release_checkout_policy':'caller_choice'}):
            with self.assertRaisesRegex(router.RouteBlocked,'unknown_release_checkout_policy'):
                router.verified_source(router.DEFAULT_INDEX)

    def test_explicit_policy_uses_exact_locked_checkout(self):
        d={'contract':'mad4b.local-control-plane-release-index.v1','release_checkout_policy':router.SNAPSHOT_POLICY}
        source={'index':d,'commit':'a'*40}
        with mock.patch.object(router,'read_json',return_value=d),mock.patch.object(router,'_verified_snapshot_source',return_value=(source,None)) as verify:
            self.assertEqual(router.verified_source(router.DEFAULT_INDEX),source)
            verify.assert_called_once_with(router.DEFAULT_INDEX,require_locked=True)

    def test_policy_index_drift_rejected(self):
        d={'contract':'mad4b.local-control-plane-release-index.v1','release_checkout_policy':router.SNAPSHOT_POLICY}
        with mock.patch.object(router,'read_json',return_value=d),mock.patch.object(router,'_verified_snapshot_source',return_value=({'index':{}},None)):
            with self.assertRaisesRegex(router.RouteBlocked,'source_index_changed_during_verification'):
                router.verified_source(router.DEFAULT_INDEX)

    def test_snapshot_registration_and_lock_required(self):
        import os
        if os.geteuid()!=0:self.skipTest('root-owned fixture')
        with tempfile.TemporaryDirectory() as d:
            base=Path(d);repo=base/'repo';repo.mkdir(mode=0o700);root=base/'release-snapshots'/('a'*40);root.mkdir(parents=True,mode=0o700);index=base/'index.json';index.write_text('{}');index.chmod(0o600)
            good='worktree '+str(root)+'\0HEAD '+('a'*40)+'\0detached\0locked review\0\0'
            with mock.patch.object(router,'GIT_ROOT',base),mock.patch.object(router,'git',return_value=good):
                router.require_locked_snapshot(repo,root,'a'*40,index)
                for bad in (good.replace('locked review\0',''),good.replace('detached','branch refs/heads/main'),good.replace('a'*40+'\0detached','b'*40+'\0detached')):
                    with mock.patch.object(router,'git',return_value=bad):
                        with self.assertRaisesRegex(router.RouteBlocked,'snapshot_not_registered_and_locked'):
                            router.require_locked_snapshot(repo,root,'a'*40,index)
                index.chmod(0o644)
                with self.assertRaisesRegex(router.RouteBlocked,'snapshot_index_not_private'):
                    router.require_locked_snapshot(repo,root,'a'*40,index)

class ExactInstallTests(unittest.TestCase):
    target = 'all-royal-egypt:staging'
    uuid = '49c562d1-8f2f-456f-b454-26816c6ba4cb'
    commit = 'a'*40
    def test_exact_artifact_scope(self):
        with mock.patch.object(router,'exact_candidate',return_value={'allowed_target':self.target,'allowed_site_uuid':self.uuid}), mock.patch.object(router,'resolve_install_target') as lookup:
            with self.assertRaisesRegex(router.RouteBlocked,'artifact_target_scope_mismatch'):
                router.exact_install_plan('other:staging',self.uuid,self.commit,'b'*64)
            lookup.assert_not_called()

    def test_unregistered_artifact_never_uses_pinned_package(self):
        with tempfile.TemporaryDirectory() as d, mock.patch.object(router,'EXACT_INDEX',Path(d)), mock.patch.object(router,'read_json',return_value={'exact_local_commit_sha':self.commit,'archive_sha256':'c'*64}), mock.patch.object(router,'verified_source') as verify:
            with self.assertRaisesRegex(router.RouteBlocked,'untrusted_host_registration'):
                router.exact_candidate(self.commit,'b'*64)
            verify.assert_not_called()

    def test_destination_and_authority_are_in_same_plan(self):
        with tempfile.TemporaryDirectory() as d:
            a=Path(d)/'a.zip'; a.write_bytes(b'fixture')
            src={'archive':a,'receipt':{}}
            with mock.patch.object(router,'native_install_provider_status',return_value={'state':'NATIVE_INSTALL_PROVIDER_NOT_ENROLLED','operation_enrolled':False,'dispatch_binding_verified':False}), mock.patch.object(router,'exact_candidate',return_value=src), mock.patch.object(router,'authority_readiness',return_value={'state':'V3_PROVIDER_STANDBY','exact_grant_verified':False,'tenant_grants_checked':False}), mock.patch.object(router,'resolve_install_target',return_value={'destination':{'site_uuid':self.uuid}}):
                p,_=router.exact_install_plan(self.target,self.uuid,self.commit,router.sha256(a))
                self.assertTrue(p['eligible_to_stage_in_private_host_directory'])
                self.assertFalse(p['eligible_to_install_on_site'])
                self.assertIn('V3_PROVIDER_STANDBY',p['blockers'])
                self.assertIn('NATIVE_INSTALL_DISPATCH_BINDING_UNAVAILABLE',p['blockers'])
                for env in ('production', 'preview_eu'):
                    target = 'all-royal-egypt:' + env
                    result, _ = router.exact_install_plan(target, self.uuid, self.commit, router.sha256(a))
                    self.assertTrue(result['eligible_to_stage_in_private_host_directory'])
                    self.assertFalse(result['eligible_to_install_on_site'])
                    self.assertEqual(result['target_certification_state'], 'NOT_EVALUATED')
                    self.assertIn('target_execution_policy_not_verified', result['blockers'])
            with mock.patch.object(router,'native_install_provider_status',return_value={'state':'NATIVE_INSTALL_PROVIDER_NOT_ENROLLED','operation_enrolled':False,'dispatch_binding_verified':False}), mock.patch.object(router,'exact_candidate',return_value=src), mock.patch.object(router,'resolve_install_target',return_value={'state':'NO_UNIQUE_VERIFIED_INSTALL_DESTINATION'}), mock.patch.object(router,'authority_readiness',return_value={'state':'V3_PROVIDER_STANDBY','exact_grant_verified':False}):
                p,_=router.exact_install_plan(self.target,self.uuid,self.commit,router.sha256(a))
                self.assertFalse(p['eligible_to_stage_in_private_host_directory'])

    def test_request_is_idempotent_and_rejects_tamper(self):
        import os
        if os.geteuid()!=0:self.skipTest('root-owned fixture')
        with tempfile.TemporaryDirectory() as d:
            root=Path(d); a=root/'a.zip'; a.write_bytes(b'fixture')
            src={'archive':a,'receipt':{'fixture':True}}
            p={'contract':'mad4b.exact-install-request.v1','target':self.target,'site_uuid':self.uuid,
               'operation':router.INSTALL_OPERATION,'source_commit_sha':self.commit,'artifact_sha256':router.sha256(a),
               'archive_bytes':a.stat().st_size,'destination':{'site_uuid':self.uuid},
               'eligible_to_stage_in_private_host_directory':True,'eligible_to_install_on_site':False,
               'dispatch_performed':False}
            with mock.patch.object(router,'REQUEST_ROOT',root/'requests'):
                one=router.stage_exact_request(p,src)
                two=router.stage_exact_request(dict(p,eligible_to_install_on_site=True),src)
                self.assertEqual(one['request_id'],two['request_id'])
                self.assertFalse(two['dispatch_performed'])
                (Path(one['private_handoff_dir'])/'candidate.zip').write_bytes(b'tampered')
                with self.assertRaisesRegex(router.RouteBlocked,'staged_request_drift'):
                    router.stage_exact_request(p,src)



class BrokerPlanCandidateTests(unittest.TestCase):
    def test_exact_preimage_binding_and_private_plan(self):
        import os
        if os.geteuid()!=0:self.skipTest('root-owned fixture')
        with tempfile.TemporaryDirectory() as d:
            root=Path(d); base=root/'backups'; base.mkdir(mode=0o700)
            rid='1795541128-'+'a'*16; pre=base/rid; pre.mkdir(mode=0o700)
            artifact=root/'candidate.zip';artifact.write_bytes(b'candidate')
            archive=pre/'preimage.tar.gz';archive.write_bytes(b'preimage');archive.chmod(0o600)
            dest={'company_id':'all-royal-egypt','environment':'staging','site_uuid':'x',
                  'canonical_origin':'https://staging.allroyalegypt.com','host_id':'hostinger-are-ssh-2',
                  'binding_fingerprint':'c'*64}
            plan={'contract':'mad4b.exact-install-request.v1','target':'all-royal-egypt:staging',
                  'site_uuid':'x','operation':router.INSTALL_OPERATION,'source_commit_sha':'a'*40,
                  'artifact_sha256':router.sha256(artifact),'archive_bytes':artifact.stat().st_size,
                  'destination':dest,'eligible_to_stage_in_private_host_directory':True,
                  'eligible_to_install_on_site':False}
            receipt={'contract':'mad4b.live-plugin-preimage-isolated-rehearsal.v1',
                     'target':plan['target'],'site_uuid':'x','artifact_sha256':plan['artifact_sha256'],
                     'live_preimage_stable':True,'isolated_install_verified':True,
                     'remote_write_performed':False,'live_install_performed':False,
                     'signed_operation_grant_issued':False,'captured_live_files':1,
                     'candidate_files':1,'isolated_restore_verified_files':1,
                     'backup_sha256':router.sha256(archive),'backup_bytes':archive.stat().st_size}
            for name,obj in [('manifest.json',{'f.php':{}}),('receipt.json',receipt)]:
                f=pre/name;f.write_text(json.dumps(obj));f.chmod(0o600)
            src={'archive':artifact,'receipt':{}}
            with mock.patch.object(router,'PREIMAGE_ROOT',base),mock.patch.object(router,'REQUEST_ROOT',root/'requests'):
                a=router.broker_plan_candidate(plan,src,rid)
                b=router.broker_plan_candidate(plan,src,rid)
                self.assertEqual(a,b)
                self.assertFalse(a['job_created'])
                self.assertFalse(a['broker_plan_registered'])
                self.assertFalse(a['dispatch_performed'])
                self.assertEqual(a['plan']['preimage_archive_sha256'],receipt['backup_sha256'])
                self.assertEqual(a['plan']['target_host_id'],dest['host_id'])
                self.assertEqual(a['plan']['operation_id'],router.INSTALL_OPERATION)
                with self.assertRaisesRegex(router.RouteBlocked,'broker_plan_target_not_eligible'):
                    router.broker_plan_candidate(dict(plan,site_uuid='foreign'),src,rid)
                production = dict(plan, target='all-royal-egypt:production',
                                  destination=dict(dest, environment='production',
                                                   canonical_origin='https://allroyalegypt.com'))
                with self.assertRaisesRegex(router.RouteBlocked,'preimage_receipt_scope_or_integrity_mismatch'):
                    router.broker_plan_candidate(production,src,rid)
                (pre/'receipt.json').write_text(json.dumps(dict(receipt,target=production['target'])))
                candidate = router.broker_plan_candidate(production,src,rid)
                self.assertEqual(candidate['plan']['environment'],'production')
                self.assertFalse(candidate['job_created'])
                self.assertFalse(candidate['dispatch_performed'])
                (pre/'receipt.json').write_text(json.dumps(receipt))
                archive.write_bytes(b'tampered')
                with self.assertRaisesRegex(router.RouteBlocked,'preimage_receipt_scope_or_integrity_mismatch'):
                    router.broker_plan_candidate(plan,src,rid)

class CanonicalRepositoryMigrationTests(unittest.TestCase):
    def test_legacy_development_checkout_rejected(self):
        data={'contract':'mad4b.local-control-plane-release-index.v1','release_checkout_policy':router.LEGACY_POLICY}
        with mock.patch.object(router,'read_json',return_value=data):
            with self.assertRaisesRegex(router.RouteBlocked,'legacy_development_checkout_requires_locked_snapshot_migration'):
                router.verified_source(router.DEFAULT_INDEX)

    def test_unpinned_repository_rejected(self):
        with self.assertRaisesRegex(router.RouteBlocked,'unpinned_local_git_path'):
            router.canonical_repo(Path('/tmp/other-repository'))

    def test_archived_tag_is_exact_and_not_caller_ref(self):
        with mock.patch.object(router,'git',return_value='a'*40) as g:
            self.assertEqual(router.archived_tag(router.CANONICAL_REPO,{'immutable_local_tag':'local-staging-candidate/example'}),'a'*40)
            self.assertEqual(g.call_args.args[-1],router.ARCHIVED_TAG_PREFIX+'local-staging-candidate/example^{commit}')
            with self.assertRaisesRegex(router.RouteBlocked,'local_git_tag_invalid'):
                router.archived_tag(router.CANONICAL_REPO,{'immutable_local_tag':'../../master'})

class DevelopmentObservationTests(unittest.TestCase):
 def test_selected_ref_not_incidental_head(self):
  evidence={'contract':'mad4b.release-source-selection-status.v1','receipt_integrity_verified':True,'production_deployment_allowed':False,'selected_source':{'type':'local_integration','repository':'mad4bdigital-ai/WordPress','origin_verified':'host_git_ref','reference':'fix/test','immutable_git_sha':'a'*40}}
  with mock.patch('selected_plugin_source_review.host_selection',return_value=(Path('/fixture'),evidence)),mock.patch.object(router,'git',side_effect=['/common','/common','b'*40,'b'*40]) as g:
   result=router.development_observation(Path('/canonical'))
  self.assertEqual(result['development_head'],'b'*40);self.assertEqual(result['development_branch'],'fix/test')
  self.assertEqual(result['development_observation_state'],'SOURCE_PREFLIGHT_REFRESH_REQUIRED')
  self.assertTrue(all('HEAD' not in call.args for call in g.call_args_list))
 def test_unavailable_never_falls_back(self):
  with mock.patch('selected_plugin_source_review.host_selection',side_effect=OSError):
   result=router.development_observation(Path('/canonical'))
  self.assertIsNone(result['development_head'])

class DynamicReadProjectionTests(unittest.TestCase):
    def test_exact_dynamic_destination_mismatch_rejected(self):
        target="sample-company:preview_eu"
        uuid="49c562d1-8f2f-456f-b454-26816c6ba4cb"
        destination={"destination":{"company_id":"sample-company","environment":"preview_eu","site_uuid":uuid}}
        with mock.patch.object(router.subprocess,"run") as run:
            run.return_value.stdout=json.dumps(destination)
            self.assertEqual(router.resolve_install_target(target,uuid),destination)
            self.assertIn("--site-uuid",run.call_args.args[0])
            destination["destination"]["environment"]="production"
            run.return_value.stdout=json.dumps(destination)
            with self.assertRaisesRegex(router.RouteBlocked,"destination_scope_mismatch"):
                router.resolve_install_target(target,uuid)
        with mock.patch.object(router.subprocess,"run") as run:
            with self.assertRaises(router.RouteBlocked):
                router.resolve_install_target("../invalid",uuid)
            run.assert_not_called()

    def test_standing_policy_is_not_verified_entitlement(self):
        manifest={"contract":"mad4b.host-v133.verified-original-v3-source-standby.v1",
                  "activation_state":"VERIFIED_ROOT_PRIVATE_SOURCE_STANDBY_NOT_EXECUTABLE",
                  "files":{"standing_write_policy.json":"a"*64}}
        policy={"contract":"mad4b.host-v130.standing-write-defaults.v1",
                "default_connection_mode":"persistent","default_write_mode":"persistent",
                "write_entitlement_expires_epoch":None,"default_write_enabled_after_signed_enrollment":True,
                "independent_highwater_required":True,"exact_operation_grant_required":True,
                "auto_activate_unsigned_grants":False,"production_requires_independent_authorization":True}
        with mock.patch.object(router,"private_root_file"),mock.patch.object(router,"read_json",side_effect=[manifest,policy]),mock.patch.object(router,"sha256",return_value="a"*64),mock.patch.object(router,"original_registrar_observation",return_value={"state":"OWNER_NOT_REGISTERED","observed":True,"authorizing":False}):
            r=router.authority_readiness()
            self.assertEqual(r["standing_policy_state"],"PERSISTENT_UNTIL_REVOKED")
            self.assertFalse(r["exact_grant_verified"])
            self.assertFalse(r["standing_capability_verified"])
            self.assertIsNone(r["owner_renewal_required"])
            self.assertFalse(r["automatic_highwater_refresh_available"])
            self.assertEqual(r["next_action"],"REVIEW_ORIGINAL_OWNER_REGISTRATION")
            self.assertFalse(r["original_registrar"]["authorizing"])
        with mock.patch.object(router,"private_root_file"),mock.patch.object(router,"read_json",return_value=manifest),mock.patch.object(router,"sha256",return_value="b"*64),mock.patch.object(router,"original_registrar_observation",return_value={"state":"ORIGINAL_REGISTRAR_STATUS_UNAVAILABLE","observed":False,"authorizing":False}):
            self.assertEqual(router.authority_readiness()["standing_policy_state"],"UNVERIFIED")

class OriginalRegistrarObservation(unittest.TestCase):
    def test_status_is_advisory_and_uses_fixed_read_action(self):
        row = {'contract': 'mad4b.original-v3.provider-registrar-status.v1',
               'scope': 'mad4b-central:staging',
               'global_owner': {'state': 'OWNER_NOT_REGISTERED', 'authorization_conferred': False},
               'signed_registration_state': 'NOT_REGISTERED',
               'signed_registration_received': False, 'role_provenance_verified': True,
               'signer_handles_activated': False, 'job_dispatched': False,
               'tenant_grants_created': False, 'wordpress_changed': False}
        with mock.patch.object(router.Path, 'lstat', return_value=mock.Mock(st_mode=0o100600,st_uid=0)), mock.patch.object(router.Path,'resolve',lambda p:p), mock.patch.object(router.subprocess,'run') as run:
            run.return_value.stdout=json.dumps(row)
            result=router.original_registrar_observation()
            self.assertTrue(result['observed'])
            self.assertEqual(result['state'],'OWNER_NOT_REGISTERED')
            self.assertFalse(result['authorizing'])
            self.assertEqual(run.call_args.args[0][-1],'status')
            row['tenant_grants_created']=True
            run.return_value.stdout=json.dumps(row)
            self.assertFalse(router.original_registrar_observation()['observed'])
            row['tenant_grants_created']=False
            row['scope']='other:staging'
            run.return_value.stdout=json.dumps(row)
            self.assertFalse(router.original_registrar_observation()['observed'])

    def test_missing_reader_never_confers_authority(self):
        with mock.patch.object(router.Path,'lstat',side_effect=FileNotFoundError), mock.patch.object(router.subprocess,'run') as run:
            result=router.original_registrar_observation()
            self.assertFalse(result['observed'])
            self.assertFalse(result['authorizing'])
            run.assert_not_called()

class SelectedSourceRouterTests(unittest.TestCase):
    def test_version_is_read_from_exact_commit(self):
        for version in ('0.4.0-rc.128','0.4.130','0.5.12'):
            with mock.patch.object(router,'git',return_value='/**\n * Version: '+version+'\n */') as g:
                self.assertEqual(router.committed_version(Path('/fixture'),'a'*40),version)
                self.assertEqual(g.call_args.args[-1],'a'*40+':'+router.CONTROL_PLANE_ENTRY)
        with self.assertRaises(router.RouteBlocked):
            router.header_version(' * Version: 1.0\n * Version: 2.0')
        with self.assertRaises(router.RouteBlocked):
            router.committed_version(Path('/fixture'),'HEAD')

    def test_selected_source_status_uses_dashboard_identity_not_historical_index(self):
        row={'contract':'mad4b.canonical-source-identity.v1','source_kind':'local_integration','repository_id':'mad4bdigital-ai/WordPress',
             'request_option':'mad4b_release_source_request_v1','repository_path':'/fixture','integration_ref':'refs/heads/fix/current',
             'resolved_commit':'a'*40,'source_generation':'b'*64,'authorizing':False,'release_authorized':False,'production_deployment_allowed':False}
        with mock.patch.object(router.Path,'lstat',return_value=mock.Mock(st_uid=0,st_mode=0o100640)),mock.patch.object(router.Path,'resolve',lambda p:p),mock.patch.object(router.subprocess,'run') as run,mock.patch.object(router,'canonical_repo',return_value=Path('/fixture')),mock.patch.object(router,'git',return_value='a'*40),mock.patch.object(router,'committed_version',return_value='0.4.130'),mock.patch.object(router,'verified_source') as pinned:
            run.return_value.returncode=0
            run.return_value.stdout=json.dumps(row)
            result=router.selected_source_status()
            self.assertEqual(result['selected_ref'],row['integration_ref'])
            self.assertEqual(result['selected_source_version'],'0.4.130')
            self.assertFalse(result['write_authorized'])
            pinned.assert_not_called()
            row['authorizing']=True;run.return_value.stdout=json.dumps(row)
            with self.assertRaises(router.RouteBlocked):router.selected_source_status()
            row['authorizing']=False;run.return_value.stdout=json.dumps(row)
            with mock.patch.object(router,'git',side_effect=['a'*40,'c'*40]):
                with self.assertRaisesRegex(router.RouteBlocked,'selected_source_head_changed'):router.selected_source_status()

    def test_selected_status_rejects_caller_scope(self):
        with mock.patch.object(sys,'argv',['router','selected-source-status','--commit','a'*40]),mock.patch.object(router,'selected_source_status') as observe:
            with self.assertRaises(router.RouteBlocked):router.main()
            observe.assert_not_called()


def package_identity_fixture(commit='a'*40,digest='c'*64):
    return {'receipt':{'contract':'mad4b.deterministic-control-plane-package.v1',
                        'source_commit_sha':commit,'archive_sha256':digest,
                        'control_plane_version':'0.4.130','archive_bytes':100,
                        'manifest_file_count':2,'build_fingerprint':'d'*64,
                        'package_manifest_digest':'e'*64},
            'source_qualification':{'contract':'mad4b.release-source-qualification.v1','state':'PASS',
                                   'execution_authorized':False,'behavior_verified':False,
                                   'file_count':1,'total_bytes':9,'files':[{'path':'src.py','sha256':'f'*64,'bytes':9,'syntax':'PASS'}]},
            'git_package_byte_review':{'contract':'mad4b.local-git-archive-byte-review.v1',
                         'source_commit_sha':commit,'archive_sha256':digest,
                         'source_blob_matches':2,'observation_only':True,
                         'release_authorized':False,'deployment_performed':False}}


class PackageIdentityObservationTests(unittest.TestCase):
    def test_exact_identity_is_observation_only(self):
        result=router.package_identity_observation(package_identity_fixture(),'a'*40,'0.4.130','c'*64)
        self.assertEqual(result['source_blob_matches'],2)
        self.assertEqual(result['size_bytes'],100)
        self.assertEqual(result['package_manifest_digest'],'e'*64)
        self.assertEqual(result['source_qualification']['state'],'PASS')
        self.assertEqual(len(result['source_qualification_sha256']),64)
        self.assertFalse(result['authorizing'])
        self.assertFalse(result['release_certified'])

    def test_reject_mismatched_or_unverified_identity(self):
        for section,key,value in (
            ('receipt','source_commit_sha','b'*40),
            ('receipt','archive_sha256','b'*64),
            ('receipt','control_plane_version','0.4.131'),
            ('receipt','archive_bytes',0),
            ('receipt','archive_bytes',router.MAX_BYTES+1),
            ('receipt','build_fingerprint','invalid'),
            ('receipt','manifest_file_count',3),
            ('git_package_byte_review','source_blob_matches',0),
            ('git_package_byte_review','release_authorized',True),
            ('git_package_byte_review','observation_only',False),
            ('git_package_byte_review','deployment_performed',True),
            ('source_qualification','state','FAIL'),
            ('source_qualification','execution_authorized',True),
        ):
            with self.subTest(section=section,key=key):
                fixture=package_identity_fixture()
                fixture[section][key]=value
                with self.assertRaises(router.RouteBlocked):
                    router.package_identity_observation(fixture,'a'*40,'0.4.130','c'*64)
        with self.assertRaises(router.RouteBlocked):
            router.package_identity_observation({},'a'*40,'0.4.130','c'*64)


class UnifiedArtifactObservationTests(unittest.TestCase):
    def test_current_head_does_not_require_historical_snapshot(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);index=root/'index.json';index.write_text(json.dumps({'exact_local_commit_sha':'b'*40}));index.chmod(0o600)
            registry=root/'registered';registry.mkdir(mode=0o700)
            with mock.patch.object(router,'DEFAULT_INDEX',index),mock.patch.object(router,'EXACT_INDEX',registry),mock.patch.object(router,'canonical_repo',return_value=root),mock.patch.object(router,'committed_version',return_value='0.4.130'),mock.patch.object(router,'verified_snapshot_review') as old:
                result=router.artifact_review('a'*40)
            old.assert_not_called()
            self.assertEqual(result['state'],'EXACT_RELEASE_ARTIFACT_REQUIRED')
            self.assertEqual(result['historical_snapshot_state'],'HISTORICAL_REFERENCE_ONLY')
            self.assertFalse(result['eligible_to_install_on_site'])
    def test_current_record_uses_original_exact_verifier_and_never_dispatches(self):
        import zipfile
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);index=root/'index.json';index.write_text(json.dumps({'exact_local_commit_sha':'b'*40}));index.chmod(0o600)
            registry=root/'registered';registry.mkdir(mode=0o700)
            sha='c'*64
            f=registry/(sha+'.json');f.write_text(json.dumps({'source_commit_sha':'a'*40,'archive_sha256':sha}));f.chmod(0o600)
            z=root/'fixture.zip'
            with zipfile.ZipFile(z,'w') as out:out.writestr('mad4b-site-control-plane/mad4b-site-control-plane.php','/*\n * Version: 0.4.130\n */')
            with mock.patch.object(router,'DEFAULT_INDEX',index),mock.patch.object(router,'EXACT_INDEX',registry),mock.patch.object(router,'canonical_repo',return_value=root),mock.patch.object(router,'committed_version',return_value='0.4.130'),mock.patch.object(router,'exact_candidate',return_value={'archive':z,'allowed_target':'fixture:staging',**package_identity_fixture()}) as verify,mock.patch.object(router,'private_stage') as stage:
                result=router.artifact_review('a'*40)
            verify.assert_called_once_with('a'*40,sha);stage.assert_not_called()
            self.assertEqual(result['state'],'VERIFIED_UNSIGNED_BUILD')
            self.assertEqual(result['artifact_sha256'],sha)
            self.assertEqual(result['package_identity']['archive_sha256'],sha)
            self.assertFalse(result['package_identity']['authorizing'])
            self.assertFalse(result['release_certified'])
    def test_historical_missing_snapshot_is_descriptive_not_authority(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);index=root/'index.json';index.write_text(json.dumps({'exact_local_commit_sha':'a'*40}));index.chmod(0o600)
            registry=root/'registered';registry.mkdir(mode=0o700)
            with mock.patch.object(router,'DEFAULT_INDEX',index),mock.patch.object(router,'EXACT_INDEX',registry),mock.patch.object(router,'canonical_repo',return_value=root),mock.patch.object(router,'committed_version',return_value='0.4.130'),mock.patch.object(router,'verified_snapshot_review',side_effect=router.RouteBlocked('exact_snapshot_missing')):
                result=router.artifact_review('a'*40)
            self.assertEqual(result['historical_snapshot_state'],'HISTORICAL_SNAPSHOT_UNAVAILABLE')
            self.assertIsNone(result['artifact_sha256'])
            self.assertFalse(result['write_authorized'])

class HistoricalReferenceComparisonTests(unittest.TestCase):
    def test_prior_references_are_not_current_artifacts(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);index=root/'index.json'
            index.write_text(json.dumps({'contract':'mad4b.local-control-plane-release-index.v1','exact_local_commit_sha':'b'*40}));index.chmod(0o600)
            registry=root/'registered';registry.mkdir(mode=0o700)
            digest='c'*64
            p=registry/(digest+'.json')
            p.write_text(json.dumps({'contract':'mad4b.registered-exact-release-candidate.v1','source_commit_sha':'d'*40,'archive_sha256':digest}));p.chmod(0o600)
            def fixture(repo,*args):
                if args[0]=='cat-file':return 'commit'
                if args[0]=='merge-base':return ''
                return 'same tree' if args[-1]!=router.COMPANY_MANAGER_SCOPE or args[2]!='a'*40 else 'changed tree'
            with mock.patch.object(router,'DEFAULT_INDEX',index),mock.patch.object(router,'EXACT_INDEX',registry),mock.patch.object(router,'canonical_repo',return_value=root),mock.patch.object(router,'committed_version',return_value='0.4.130'),mock.patch.object(router,'git',side_effect=fixture),mock.patch.object(router,'exact_candidate') as verify:
                r=router.artifact_review('a'*40)
            verify.assert_not_called()
            self.assertEqual(r['state'],'EXACT_RELEASE_ARTIFACT_REQUIRED')
            c=r['source_reference_comparison']
            self.assertEqual(c['reference_count'],2)
            self.assertTrue(all(x['local_build_scope_unchanged'] for x in c['references']))
            self.assertTrue(all(not x['scopes'][-1]['unchanged'] for x in c['references']))
            self.assertFalse(c['mandatory_gate_reuse_authorized'])
            self.assertFalse(c['prior_test_results_verified'])

class SelectedReaderTimeoutTests(unittest.TestCase):
    def test_timeout_is_explicit_without_historical_fallback(self):
        with mock.patch.object(router.Path,'lstat',return_value=mock.Mock(st_uid=0,st_mode=0o100640)),mock.patch.object(router.Path,'resolve',lambda p:p),mock.patch.object(router.subprocess,'run',side_effect=router.subprocess.TimeoutExpired('reader',150)) as run,mock.patch.object(router,'verified_source') as pinned:
            with self.assertRaisesRegex(router.RouteBlocked,'central_source_observation_timeout'):
                router.selected_source_status()
            self.assertEqual(run.call_args.kwargs['timeout'],150)
            pinned.assert_not_called()

    def test_original_temporary_refusal_is_distinct_from_invalid_source(self):
        row={'contract':'mad4b.canonical-source-identity.v1','state':'BLOCKED',
             'reason':'command_failed:docker:75','authorizing':False,'release_authorized':False}
        with mock.patch.object(router.Path,'lstat',return_value=mock.Mock(st_uid=0,st_mode=0o100640)),mock.patch.object(router.Path,'resolve',lambda p:p),mock.patch.object(router.subprocess,'run') as run,mock.patch.object(router,'verified_source') as pinned:
            run.return_value.returncode=2
            run.return_value.stdout=json.dumps(row)
            with self.assertRaisesRegex(router.RouteBlocked,'central_source_observation_deferred'):
                router.selected_source_status()
            run.assert_called_once()
            pinned.assert_not_called()
            row['reason']='central_source_head_changed';run.return_value.stdout=json.dumps(row)
            with self.assertRaisesRegex(router.RouteBlocked,'central_source_observation_blocked:central_source_head_changed'):
                router.selected_source_status()
            row['authorizing']=True;run.return_value.stdout=json.dumps(row)
            with self.assertRaisesRegex(router.RouteBlocked,'central_source_observation_unavailable'):
                router.selected_source_status()
            run.return_value.stdout='invalid'
            with self.assertRaisesRegex(router.RouteBlocked,'central_source_observation_response_invalid'):
                router.selected_source_status()

if __name__ == '__main__':
    unittest.main(verbosity=2)
