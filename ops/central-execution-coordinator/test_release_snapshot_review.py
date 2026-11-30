import unittest
from unittest.mock import Mock
from pathlib import Path
from release_snapshot_review import check

class SnapshotReviewTests(unittest.TestCase):
 def fixture(self):
  sha='a'*40
  source={'type':'local_integration','repository':'mad4bdigital-ai/WordPress','origin_verified':'host_git_ref',
    'reference':'fix/test-branch','immutable_git_sha':sha,'package_manifest':{'present':True,'self_digest_valid':True,
    'source_commit_matches_pin':True,'declared_files':8,'matching_files':8,'missing_or_mismatched':0,
    'source_only_candidate':True,'certified_release':False,'release_authorized':False}}
  evidence={'contract':'mad4b.release-source-selection-status.v1','receipt_integrity_verified':True,
    'production_deployment_allowed':False,'selected_source':source}
  return Mock(return_value=(Path('/fixture/repo'),evidence)),Mock(return_value=sha)
 def test_source_manifest_never_snapshot(self):
  r,c=self.fixture();x=check(r,c,lambda _: {})
  self.assertEqual(x['state'],'EXACT_RELEASE_ARTIFACT_REQUIRED')
  self.assertEqual(x['source_files_verified'],8);self.assertFalse(x['detached_snapshot_verified'])
  self.assertFalse(x['release_authorized']);self.assertIsNone(x['artifact_sha256'])
 def test_missing_manifest(self):
  r,c=self.fixture();r.return_value[1]['selected_source'].pop('package_manifest')
  self.assertEqual(check(r,c,lambda _: {})['state'],'SOURCE_MANIFEST_REQUIRED')
 def test_mismatched_files(self):
  r,c=self.fixture();r.return_value[1]['selected_source']['package_manifest']['matching_files']=7
  self.assertFalse(check(r,c,lambda _: {})['source_manifest_verified'])
 def test_authorizing_manifest_not_source_evidence(self):
  r,c=self.fixture();r.return_value[1]['selected_source']['package_manifest']['release_authorized']=True
  self.assertFalse(check(r,c,lambda _: {})['source_manifest_verified'])
 def test_stale_source_rejected(self):
  r,c=self.fixture();c.return_value='b'*40
  with self.assertRaises(ValueError):check(r,c,lambda _: {})
 def test_moving_source_rejected(self):
  r,c=self.fixture();c.side_effect=['a'*40,'b'*40]
  with self.assertRaises(ValueError):check(r,c,lambda _: {})

 def test_matching_registered_build_observed_without_authority(self):
  r,c=self.fixture();row={'contract':'mad4b.selected-release-artifact-review.v1',
      'selected_commit':'a'*40,'observation_only':True,'release_certified':False,
      'write_authorized':False,'authorizing':False,'eligible_to_install_on_site':False,
      'state':'VERIFIED_UNSIGNED_BUILD','artifact_sha256':'b'*64}
  x=check(r,c,lambda _:row);self.assertEqual(x['state'],'VERIFIED_UNSIGNED_BUILD')
  self.assertEqual(x['artifact_sha256'],'b'*64);self.assertFalse(x['release_authorized'])
  x=check(r,c,lambda _:dict(row,selected_commit='c'*40))
  self.assertIsNone(x['artifact_sha256'])
  x=check(r,c,lambda _:dict(row,write_authorized=True))
  self.assertIsNone(x['artifact_sha256'])
