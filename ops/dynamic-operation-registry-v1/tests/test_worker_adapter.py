import copy
import json
import pathlib
import sys
import tempfile
import unittest
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))
import registry as r
import worker_adapter as w
import test_admission
import admission as a

class WorkerAdapterTests(unittest.TestCase):
    def setUp(self):
        self.fx=test_admission.DynamicClaimTests()
        self.fx.setUp()
        self.idx=self.fx.reg
        self.store=pathlib.Path(self.fx.fx.root)/"plans"
        self.store.mkdir(mode=0o700)
        self.path=self.store/(self.fx.plan["plan_sha256"]+".json")
        self.path.write_text(json.dumps(self.fx.plan)+"\n")

    def tearDown(self):self.fx.tearDown()

    def test_host_anchor_plan_is_not_a_generic_306_operation(self):
        from unittest import mock
        contract='mad4b.host-authority.anchor-issue.plan.v2'
        plan=dict(self.fx.plan,contract=contract)
        self.path.write_text(json.dumps(plan)+'\n')
        anchor={'plan_contract':contract,
                'source_family':r.HOST_ANCHOR_FAMILY,
                'command':{'format':r.HOST_ANCHOR_FORMAT}}
        with mock.patch.object(self.idx,'manifests',{
            'company.host-authority.anchor.issue':anchor}):
            self.assertEqual(w.indexed_plans(self.idx,self.store),{})

    def test_mixed_anchor_contract_cannot_bypass_source_association(self):
        from unittest import mock
        contract='mad4b.host-authority.anchor-issue.plan.v2'
        plan=dict(self.fx.plan,contract=contract)
        self.path.write_text(json.dumps(plan)+'\n')
        anchor={'plan_contract':contract,
                'source_family':r.HOST_ANCHOR_FAMILY,
                'command':{'format':r.HOST_ANCHOR_FORMAT}}
        protected={'plan_contract':contract,
                   'source_family':'mad4b.other-protected-source.v1',
                   'command':{'format':'wpcli.argv.json.v1'}}
        with mock.patch.object(self.idx,'manifests',{
            'company.host-authority.anchor.issue':anchor,
            'other.protected.source':protected}):
            with self.assertRaisesRegex(r.RegistryDenied,
                                        'ORIGINAL306_SOURCE_ASSOCIATION_HOOK_REQUIRED'):
                w.indexed_plans(self.idx,self.store)

    def test_new_provider_resolves_per_plan_without_worker_digest_hardcode(self):
        mapping=w.digest_table(self.idx,self.store)
        self.assertEqual(mapping[self.fx.job["command_sha256"]],
                         "company.code.release")
        chosen=w.select(self.idx,self.store,self.fx.job,self.fx.pending)
        self.assertEqual(chosen["operation_id"],"company.code.release")
        self.assertFalse(chosen["execution_authorized"])

    def test_store_rejects_manifest_missing_enrollment(self):
        self.path.write_text("{}")
        self.assertEqual(w.digest_table(self.idx,self.store),{})
        with self.assertRaisesRegex(r.RegistryDenied,"NOT_REGISTERED"):
            w.select(self.idx,self.store,self.fx.job,self.fx.pending)

    def test_store_rejects_checksum_drift(self):
        self.fx.plan["git_commit"]="0"*40
        self.path.write_text(json.dumps(self.fx.plan))
        with self.assertRaisesRegex(r.RegistryDenied,"PLAN_CONTENT_CHANGED"):
            w.digest_table(self.idx,self.store)

    def test_unrelated_signed_command_not_routed(self):
        self.fx.job["command_sha256"]="f"*64
        with self.assertRaisesRegex(r.RegistryDenied,"NOT_REGISTERED"):
            w.select(self.idx,self.store,self.fx.job,self.fx.pending)

    def test_unknown_provider_is_not_routed(self):
        self.fx.fx.manifest["operation_id"]="renamed.provider"
        self.fx.fx.write_manifest()
        # Same immutable command SHA cannot be silently assigned to a
        # renamed operation id without a matching first-party binding.
        with self.assertRaisesRegex(r.RegistryDenied,"COMMAND_INVALID"):
            r.Registry(self.fx.fx.root)

    def test_unauthorized_direct_executor_cannot_run(self):
        # Never consult the live registry from an isolated negative test.
        from unittest import mock
        with mock.patch.object(w,'INSTALLED_REGISTRY',self.store/'absent'), mock.patch.object(w,'INSTALLED_PLANS',self.store), mock.patch.object(w.os,'geteuid',return_value=0), mock.patch.object(w.subprocess,'run') as dispatch:
            with self.assertRaisesRegex(r.RegistryDenied,'FIRST_PARTY_DYNAMIC_REGISTRY_NOT_INSTALLED'):
                w.execute_claimed(self.fx.job,self.fx.pending)
            dispatch.assert_not_called()

    def test_unregistered_fixture_never_dispatches(self):
        from unittest import mock
        empty=self.store/'empty'
        empty.mkdir(mode=0o700)
        with mock.patch.object(w,'INSTALLED_REGISTRY',self.store), mock.patch.object(w,'INSTALLED_PLANS',empty), mock.patch.object(w.os,'geteuid',return_value=0), mock.patch.object(w.registry,'Registry',return_value=self.idx), mock.patch.object(w.admission,'fresh_original_312') as authority, mock.patch.object(w.subprocess,'run') as dispatch:
            with self.assertRaisesRegex(r.RegistryDenied,'NOT_REGISTERED|NOT_ENROLLED'):
                w.execute_claimed(self.fx.job,self.fx.pending)
            authority.assert_not_called()
            dispatch.assert_not_called()

    def test_legacy_306_digest_is_never_overwritten(self):
        old_digest="0"*64
        table={old_digest:"read"}
        table.update(w.digest_table(self.idx,self.store))
        self.assertEqual(table[old_digest],"read")
        self.assertEqual(table[self.fx.job["command_sha256"]],
                         "company.code.release")

    def test_preclaim_uses_single_pinned_hook_resolution(self):
        from unittest import mock
        fixture=self.fx.fx
        path=fixture.root/'code'/'preclaim.py'
        path.write_text("def verify_claimable(index,plan,job,digest): return {}\n")
        fixture.manifest['preclaim']={'path':'code/preclaim.py',
                                      'sha256':r.sha(path.read_bytes())}
        fixture.write_manifest()
        idx=r.Registry(fixture.root)
        with mock.patch.object(idx,'resolve',wraps=idx.resolve) as resolve, \
             mock.patch.object(w,'indexed_plans',return_value={
                 self.fx.job['command_sha256']:{
                     'operation':'company.code.release','plan':self.fx.plan}}):
            self.assertFalse(w.provider_preclaim(
                idx,self.store,self.fx.job['job_id'],self.fx.job['command_sha256']))
            resolve.assert_called_once_with('company.code.release')
            path.write_text("def verify_claimable(index,plan,job,digest): raise AssertionError('drift')\n")
            with mock.patch.object(r.importlib.util,'spec_from_file_location') as loader:
                self.assertFalse(w.provider_preclaim(
                    idx,self.store,self.fx.job['job_id'],self.fx.job['command_sha256']))
                loader.assert_not_called()
