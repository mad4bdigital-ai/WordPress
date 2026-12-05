"""Source-only shared closure test. No installed registry or grants are changed."""
import base64,json,sys,tempfile,unittest,subprocess
from pathlib import Path
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
OPS=Path(__file__).resolve().parents[2]
sys.path.insert(0,str(OPS/'dynamic-operation-registry-v1'))
import registry as r
CORE='company-code-release-v1/company_code_release.py'
COMPANY='dynamic-operation-registry-v1/providers/company.code.release/manifest.json'
HOST='dynamic-operation-registry-v1/providers/host.source.release/manifest.v13.CANDIDATE.json'
JOINT_RECEIPT=json.loads((OPS/'dynamic-operation-registry-v1/joint-source-candidate-v11-v13.json').read_bytes())
def source_at_joint_head(path):
 return subprocess.check_output(['git','-C',str(OPS.parent),'show',
     JOINT_RECEIPT['source_head']+':ops/'+path])


def refs(m):
 return [m[k] for k in ('handler','verifier','finalizer','evidence') if k in m]+m.get('dependencies',[])

def pub():
 return base64.b64encode(Ed25519PrivateKey.generate().public_key().public_bytes(serialization.Encoding.Raw,serialization.PublicFormat.Raw)).decode()

class JointCanonicalSourceCandidate(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
  self.root=Path(self.tmp.name)
  self.manifests={p:json.loads(source_at_joint_head(p)) for p in (COMPANY,HOST)}
  files={}
  for m in self.manifests.values():
   for row in refs(m):
    path=row['path'];data=source_at_joint_head(path)
    self.assertEqual(r.sha(data),row['sha256'],path)
    if path in files:self.assertEqual(files[path],data)
    files[path]=data
  for path,data in files.items():
   dst=self.root/path;dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(data);dst.chmod(0o600)
  self.index={'contract':r.INDEX_CONTRACT,'installed_by_first_party':True,
    'independent_verifier_public_key_b64':pub(),'host_resource_312_public_key_b64':pub(),'providers':[]}
  for path,m in self.manifests.items():
   dst=self.root/path;dst.parent.mkdir(parents=True,exist_ok=True);raw=r.canonical(m)
   dst.write_bytes(raw);self.index['providers'].append({'manifest':path,'sha256':r.sha(raw)})
  (self.root/'index.json').write_bytes(r.canonical(self.index))
  for directory in [self.root,*[p for p in self.root.rglob('*') if p.is_dir()]]:directory.chmod(0o700)
  for file in self.root.rglob('*'):
   if file.is_file():file.chmod(0o600)

 def test_shared_core_and_original_command_contracts(self):
  registry=r.Registry(self.root)
  company=registry.resolve('company.code.release');host=registry.resolve('host.source.release')
  self.assertEqual(company['version'],11);self.assertEqual(host['version'],13)
  pins=lambda m:{d['path']:d['sha256'] for d in m['dependencies']}
  self.assertEqual(pins(company)[CORE],pins(host)[CORE])
  self.assertEqual(company['command']['format'],'wpcli.argv.json.v1')
  self.assertEqual(host['command']['format'],'host.source.ref.v1')
  self.assertIn('native-source-publisher-v1/host_source_create_contract.py',pins(host))
  self.assertIn('native-source-publisher-v1/host_source_lifecycle_review.py',pins(host))

 def test_source_candidate_provenance_and_preview_remain_non_authorizing(self):
  import hashlib
  receipt=json.loads((OPS/'dynamic-operation-registry-v1/joint-source-candidate-v11-v13.json').read_bytes())
  self.assertTrue(receipt['source_only'])
  self.assertTrue(receipt['independent_enrollment_required'])
  for key in ('authorizing','registry_changed','deployment_authorized','installed_by_first_party'):
   self.assertFalse(receipt[key])
  for transition in receipt['provider_transitions']:
   for kind in ('previous','candidate'):
    raw=source_at_joint_head(transition[kind+'_manifest'])
    self.assertEqual(hashlib.sha256(raw).hexdigest(),transition[kind+'_manifest_sha256'])
    self.assertEqual(json.loads(raw)['version'],transition[kind+'_version'])
  preview=json.loads((OPS/'dynamic-operation-registry-v1/index.preview-NOT-ENROLLED.json').read_bytes())
  self.assertFalse(preview['installed_by_first_party'])
  self.assertTrue(preview['source_preview_only'])
  self.assertFalse(preview['production_mutated'])
  self.assertEqual(receipt['provider_transitions'][0]['candidate_manifest_sha256'],hashlib.sha256(source_at_joint_head(COMPANY)).hexdigest())

 def test_shared_core_drift_rejected(self):
  (self.root/CORE).write_bytes(b'changed')
  with self.assertRaises(r.RegistryDenied):r.Registry(self.root)

 def test_historical_host_manifest_unchanged_and_not_admitted_with_new_core(self):
  p='dynamic-operation-registry-v1/providers/host.source.release/manifest.v9.CANDIDATE.json'
  old=json.loads((OPS/p).read_bytes())
  self.assertEqual(old['version'],9)
  new=self.manifests[HOST]
  self.assertEqual(old['command'],new['command'])
  self.assertEqual(old['handler'],new['handler'])
  self.assertEqual(old['verifier'],new['verifier'])
  self.assertEqual(old['finalizer']['path'],new['finalizer']['path'])
  self.assertNotEqual(old['finalizer']['sha256'],new['finalizer']['sha256'])
  with self.assertRaises(r.RegistryDenied):r.Registry(self.root).validate_manifest(old)

 def test_joint_migration_projection_keeps_original_index_and_manifests(self):
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  import canonical_migration_review as migration
  # The fixture already has the two new versions; a repeat must preserve
  # all existing manifests and only project versioned names and helper JSON.
  before=(self.root/'index.json').read_bytes()
  originals={p:(self.root/p).read_bytes() for p in (COMPANY,HOST)}
  report=migration.joint_registry_review(self.root,source_at_joint_head)
  self.assertEqual(report['operation_count'],2)
  self.assertTrue(report['historical_manifests_preserved'])
  self.assertFalse(report['registry_changed'])
  self.assertFalse(report['upgrade_authorized'])
  self.assertEqual((self.root/'index.json').read_bytes(),before)
  for p,raw in originals.items():self.assertEqual((self.root/p).read_bytes(),raw)
  self.assertEqual(sum(row['generated_index'] for row in report['changes']),1)
  self.assertTrue(any(row['path'].endswith('policy.json') for row in report['changes']))

 def test_joint_migration_rejects_candidate_helper_drift(self):
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  import canonical_migration_review as migration
  def read(path):
   return b'wrong' if path=='release-source-host-v1/policy.json' else source_at_joint_head(path)
  with self.assertRaisesRegex(ValueError,'CANONICAL_HELPER_DRIFT'):
   migration.joint_registry_review(self.root,read)

 def test_changed_finalizer_not_admitted_as_dependency_only_upgrade(self):
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  import canonical_migration_review as migration
  def read(path):
   if path==HOST:
    candidate=json.loads(source_at_joint_head(path))
    candidate['version']+=1
    candidate['finalizer']['sha256']='f'*64
    return r.canonical(candidate)
   return source_at_joint_head(path)
  with self.assertRaisesRegex(ValueError,'ORIGINAL_PROVIDER_CONTRACT_CHANGED:host.source.release'):
   migration.joint_registry_review(self.root,read)

 def test_joint_migration_rejects_versioned_manifest_conflict(self):
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  import canonical_migration_review as migration
  p=self.root/'dynamic-operation-registry-v1/providers/company.code.release/manifest.v11.json'
  p.write_text('{}');p.chmod(0o600)
  with self.assertRaisesRegex(ValueError,'VERSIONED_MANIFEST_CONFLICT'):
   migration.joint_registry_review(self.root,source_at_joint_head)

 def test_explicit_candidate_selection_and_current_index_cas(self):
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  import canonical_migration_review as migration
  read=source_at_joint_head
  current=r.sha((self.root/'index.json').read_bytes())
  first=migration.joint_registry_review(self.root,read,candidate_paths=[COMPANY,HOST],expected_index_sha256=current)
  second=migration.joint_registry_review(self.root,read,candidate_paths=[HOST,COMPANY],expected_index_sha256=current)
  self.assertEqual(first['plan_sha256'],second['plan_sha256'])
  self.assertEqual(len(first['candidate_selection']),2)
  self.assertFalse(first['upgrade_authorized'])
  with self.assertRaisesRegex(ValueError,'CURRENT_REGISTRY_INDEX_CAS_DRIFT'):
   migration.joint_registry_review(self.root,read,candidate_paths=[COMPANY,HOST],expected_index_sha256='f'*64)
 def test_explicit_single_selection_preserves_other_provider(self):
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  import canonical_migration_review as migration
  report=migration.joint_registry_review(self.root,source_at_joint_head,candidate_paths=[COMPANY])
  self.assertEqual(len(report['candidate_selection']),1)
  self.assertTrue(next(x for x in report['operations'] if x['operation']=='host.source.release')['preserved'])
 def test_unknown_and_duplicate_selection_rejected(self):
  sys.path.insert(0,str(OPS/'company-code-release-v1'))
  import canonical_migration_review as migration
  read=source_at_joint_head
  with self.assertRaisesRegex(ValueError,'CANDIDATE_PROVIDER_NOT_ENROLLED'):
   migration.joint_registry_review(self.root,read,candidate_paths=['dynamic-operation-registry-v1/providers/unknown/manifest.json'])
  with self.assertRaisesRegex(ValueError,'CANDIDATE_OPERATION_IDENTITY_CONFLICT'):
   migration.joint_registry_review(self.root,read,candidate_paths=[COMPANY,COMPANY])

if __name__=='__main__':unittest.main()
