import importlib.util, json, hashlib, unittest, copy
from pathlib import Path
from unittest.mock import patch
BASE=Path(__file__).resolve().parent
ROOT=Path('/opt/mad4b-company-transport/native-313-independent/dynamic-operation-registry-v1/enrolled')
def load(name,path):
    spec=importlib.util.spec_from_file_location(name,path);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
OLD=load('registry_baseline',BASE/'registry.original.py');NEW=load('registry_candidate',BASE/'registry.py')
class Equivalence(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.old=OLD.Registry(ROOT);cls.new=NEW.Registry(ROOT)
    def test_all_providers(self):
        self.assertEqual(self.old.manifests,self.new.manifests);self.assertEqual(self.old.summary(),self.new.summary())
    def test_command_identity(self):
        for op in self.old.manifests:
            self.assertEqual(self.old.command_argv(op,'a'*64),self.new.command_argv(op,'a'*64));self.assertEqual(self.old.command_sha256(op,'a'*64),self.new.command_sha256(op,'a'*64))
    def test_evidence_fields(self):
        for op in self.old.manifests:self.assertEqual(self.old.evidence_definition(op),self.new.evidence_definition(op))
    def test_anchor_shared_components_remain_disabled(self):
        a=self.new.resolve('company.host-authority.anchor.issue');b=self.new.resolve('company.host-authority.anchor.revoke')
        for k in ('handler','verifier','preclaim','finalizer','dependencies'):self.assertEqual(a[k],b[k])
        for m in (a,b):self.assertIs(m['execution_enabled'],False);self.assertIs(m['execution_requires_signed_originals'],True)
        self.assertNotEqual(a['original312_contracts'],b['original312_contracts'])
    def compare_denial(self,m):
        codes=[]
        for index in (self.old,self.new):
            with self.assertRaises(ValueError) as e:index.validate_manifest(copy.deepcopy(m))
            codes.append(str(e.exception))
        self.assertEqual(*codes);return codes[0]
    def test_handler_tamper(self):
        m=copy.deepcopy(self.old.resolve('company.code.release'));m['handler']['sha256']='0'*64;self.assertEqual(self.compare_denial(m),'PROVIDER_COMPONENT_DRIFT:handler')
    def test_verifier_tamper(self):
        m=copy.deepcopy(self.old.resolve('company.code.release'));m['verifier']['sha256']='0'*64;self.assertEqual(self.compare_denial(m),'PROVIDER_COMPONENT_DRIFT:verifier')
    def test_preclaim_tamper(self):
        m=copy.deepcopy(self.old.resolve('company.host-authority.anchor.issue'));m['preclaim']['sha256']='0'*64;self.assertEqual(self.compare_denial(m),'DYNAMIC_PROVIDER_COMPONENT_DRIFT:preclaim')
    def test_finalizer_tamper(self):
        m=copy.deepcopy(self.old.resolve('company.host-authority.anchor.revoke'));m['finalizer']['sha256']='0'*64;self.assertEqual(self.compare_denial(m),'DYNAMIC_PROVIDER_COMPONENT_DRIFT:finalizer')
    def test_dependency_tamper(self):
        m=copy.deepcopy(self.old.resolve('company.code.release'));m['dependencies'][0]['sha256']='0'*64;self.assertTrue(self.compare_denial(m).startswith('PROVIDER_DEPENDENCY_DRIFT:'))
    def test_evidence_tamper(self):
        m=copy.deepcopy(self.old.resolve('company.code.release'));m['evidence']['sha256']='0'*64;self.assertEqual(self.compare_denial(m),'EVIDENCE_SCHEMA_DIGEST_DRIFT')
    def test_unsigned_activation_rejected(self):
        m=copy.deepcopy(self.old.resolve('company.host-authority.anchor.issue'));m['execution_enabled']=True;self.assertEqual(self.compare_denial(m),'HOST_ANCHOR_ORIGINAL_TYPED_PROVIDER_REQUIRED')
    def test_hook_fixture_and_tamper(self):
        raw=b'def observe(): return None\n'
        relative='fixture/isolated_observation.py'
        for mod,index in ((OLD,self.old),(NEW,self.new)):
            m=copy.deepcopy(index.resolve('company.code.release'))
            m['hooks']={'observe_fixture':{'path':relative,'sha256':hashlib.sha256(raw).hexdigest(),'entrypoint':'observe'}}
            orig=mod.protected_file
            def fixture(path,root,**kw):
                if path==root/relative:
                    self.assertEqual(kw['maximum'],2_000_000)
                    return raw
                return orig(path,root,**kw)
            with patch.object(mod,'protected_file',side_effect=fixture):
                index.validate_manifest(m)
                m['hooks']['observe_fixture']['sha256']='0'*64
                with self.assertRaisesRegex(mod.RegistryDenied,'DYNAMIC_PROVIDER_HOOK_SOURCE_DRIFT:observe_fixture'):
                    index.validate_manifest(m)
    def test_shared_verifier_never_caches_reads(self):
        m=self.new;raw=b'fixture';relative='fixture/observation.py'
        with patch.object(NEW,'protected_file',side_effect=[raw,raw+b' changed']) as read:
            self.assertEqual(m._verify_pinned_bytes(relative,hashlib.sha256(raw).hexdigest(),'FIXTURE_DRIFT'),raw)
            with self.assertRaisesRegex(NEW.RegistryDenied,'FIXTURE_DRIFT'):
                m._verify_pinned_bytes(relative,hashlib.sha256(raw).hexdigest(),'FIXTURE_DRIFT')
            self.assertEqual(read.call_count,2)
    def test_index_manifest_tamper(self):
        for mod in (OLD,NEW):
            orig=mod.protected_file
            def corrupt(path,root,**kw):
                data=orig(path,root,**kw)
                return data+b' ' if path.name=='manifest.json' else data
            with patch.object(mod,'protected_file',side_effect=corrupt),self.assertRaisesRegex(mod.RegistryDenied,'REGISTRY_MANIFEST_DRIFT'):mod.Registry(ROOT)
if __name__=='__main__':unittest.main()
