"""Source-only shared closure test. No installed registry or grants are changed."""
import base64,json,sys,tempfile,unittest
from pathlib import Path
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric.ed25519 import Ed25519PrivateKey
OPS=Path(__file__).resolve().parents[2]
sys.path.insert(0,str(OPS/'dynamic-operation-registry-v1'))
import registry as r
CORE='company-code-release-v1/company_code_release.py'
COMPANY='dynamic-operation-registry-v1/providers/company.code.release/manifest.json'
HOST='dynamic-operation-registry-v1/providers/host.source.release/manifest.v10.CANDIDATE.json'

def refs(m):
 return [m[k] for k in ('handler','verifier','finalizer','evidence') if k in m]+m.get('dependencies',[])

def pub():
 return base64.b64encode(Ed25519PrivateKey.generate().public_key().public_bytes(serialization.Encoding.Raw,serialization.PublicFormat.Raw)).decode()

class JointCanonicalSourceCandidate(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
  self.root=Path(self.tmp.name)
  self.manifests={p:json.loads((OPS/p).read_bytes()) for p in (COMPANY,HOST)}
  files={}
  for m in self.manifests.values():
   for row in refs(m):
    path=row['path'];data=(OPS/path).read_bytes()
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
  self.assertEqual(company['version'],8);self.assertEqual(host['version'],10)
  pins=lambda m:{d['path']:d['sha256'] for d in m['dependencies']}
  self.assertEqual(pins(company)[CORE],pins(host)[CORE])
  self.assertEqual(company['command']['format'],'wpcli.argv.json.v1')
  self.assertEqual(host['command']['format'],'host.source.ref.v1')
  self.assertIn('native-source-publisher-v1/host_source_create_contract.py',pins(host))
  self.assertIn('native-source-publisher-v1/host_source_lifecycle_review.py',pins(host))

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
  self.assertEqual(old['finalizer'],new['finalizer'])
  with self.assertRaises(r.RegistryDenied):r.Registry(self.root).validate_manifest(old)

if __name__=='__main__':unittest.main()
