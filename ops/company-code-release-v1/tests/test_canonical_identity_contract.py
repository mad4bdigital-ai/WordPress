"""Isolated source identity qualification; no enrolled provider or live grants."""
import unittest
from unittest.mock import patch
from types import SimpleNamespace
from test_release import CodeReleaseTests,release,shell
class IdentityContract(unittest.TestCase):
 def setUp(self):
  self.f=CodeReleaseTests('test_original_receipt_guard_never_trusts_unprivileged_ci_uid');self.f.setUp();self.addCleanup(self.f.tearDown)
  self.addCleanup(self.f.doCleanups)
  f=self.f
  self.policy=dict(f.policy,source_identity_mode='canonical_host_v1',canonical_repository_id='fixture/repo',canonical_source_site_uuid='fixture-site')
  self.identity={'repository_id':'fixture/repo','source_site_uuid':'fixture-site','integration_ref':'refs/heads/selected','resolved_commit':f.commit,'git_tree_oid':shell('git','-C',str(f.repo),'rev-parse',f.commit+'^{tree}'),'source_manifest_sha256':'a'*64,'source_generation':'b'*64,'authorizing':False,'repository_path':str(f.repo)}
  self.reader=SimpleNamespace(repository=lambda:f.repo,git=lambda repo,*args:release.run(['git','-C',str(repo),*args]),pinned_blob=release.git_bytes)
  self.selector=SimpleNamespace(observe=lambda:self.identity)
  self.patch=patch.object(release,'canonical_source_module',side_effect=lambda n:self.selector if n=='central_source_identity' else self.reader);self.patch.start();self.addCleanup(self.patch.stop)
 def test_selected_plan_is_pinned_and_keeps_native_grant_requirement(self):
  f=self.f;plan=release.make_plan(f.request,self.policy)
  self.assertEqual(plan['source_identity']['resolved_commit'],f.commit)
  release.confirm_plan(plan,self.policy,expect_preimage=True)
  # A later source selection must not change an immutable prior plan.
  self.identity['resolved_commit']='f'*40
  release.confirm_plan(plan,self.policy,expect_preimage=True)
  with self.assertRaises(release.Denied):release.verify_grant(plan,self.policy,{},'apply')
 def test_new_plan_cannot_choose_another_commit(self):
  self.identity['resolved_commit']='f'*40
  with self.assertRaisesRegex(release.Denied,'CENTRAL_SOURCE_SELECTION_MISMATCH'):release.make_plan(self.f.request,self.policy)
 def test_old_plan_cannot_gain_new_execution_authority(self):
  with self.assertRaisesRegex(release.Denied,'HISTORICAL_PLAN_REQUIRES_ORIGINAL_MIGRATION'):release.confirm_plan(self.f.plan,self.policy,expect_preimage=True)
 def test_tamper_and_wrong_repo_rejected(self):
  plan=release.make_plan(self.f.request,self.policy)
  plan['source_identity']['git_tree_oid']='f'*40
  with self.assertRaisesRegex(release.Denied,'PLAN_TAMPERED'):release.confirm_plan(plan,self.policy,expect_preimage=True)
  unsigned={k:v for k,v in plan.items() if k not in ('plan_sha256','changed_count')}
  plan['plan_sha256']=release.digest(release.canonical(unsigned))
  with self.assertRaisesRegex(release.Denied,'CANONICAL_SOURCE_TREE_MISMATCH'):release.confirm_plan(plan,self.policy,expect_preimage=True)
 def test_scope_and_legacy_policy_still_enforced(self):
  plan=release.make_plan(self.f.request,self.policy)
  with self.assertRaisesRegex(release.Denied,'CANONICAL_SOURCE_POLICY_REQUIRED'):release.confirm_plan(plan,self.f.policy,expect_preimage=True)
  with self.assertRaisesRegex(release.Denied,'CANONICAL_SOURCE_IDENTITY_MISMATCH'):release.confirm_plan(plan,dict(self.policy,canonical_repository_id='other'),expect_preimage=True)
if __name__=='__main__':unittest.main()
