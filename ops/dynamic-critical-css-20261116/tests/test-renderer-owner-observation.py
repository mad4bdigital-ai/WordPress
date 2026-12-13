import importlib.util
from pathlib import Path
import unittest
import tempfile
import hashlib

p=Path(__file__).resolve().parents[1]/'renderer-owner-observation.py'
s=importlib.util.spec_from_file_location('owner',p)
m=importlib.util.module_from_spec(s);s.loader.exec_module(m)


class OwnerObservation(unittest.TestCase):
    def fixture(self,role='native'):
        expected={prefix+name:('a' if key=='native' else 'b')*64
                  for name in m.MODULES for key,prefix in m.PREFIXES.items()}
        owners={symbol:{'path':m.PREFIXES[role]+name,'sha256':expected[m.PREFIXES[role]+name]}
                for name,symbols in m.MODULES.items() for symbol in symbols}
        return {'contract':'mad4b.renderer.loaded-owner-observation.v1','site':'https://fixture.invalid','origin':'https://fixture.invalid',
                'environment':'staging','owners':owners,'mutation_performed':False},expected

    def assess(self,doc,expected):
        return m.assess(doc,expected,'https://fixture.invalid','staging')

    def test_native(self):
        r=self.assess(*self.fixture())
        self.assertTrue(r['all_native_exact'])
        self.assertFalse(r['authorizing'])
        self.assertFalse(r['certificate_verified'])

    def test_legacy(self):
        r=self.assess(*self.fixture('legacy'))
        self.assertEqual(r['counts'],{'exact_legacy':4})

    def test_wrong_file_digest(self):
        a,b=self.fixture()
        a['owners']['MAD4B_Public_Critical_CSS_Runtime_V1']['sha256']='f'*64
        self.assertEqual(self.assess(a,b)['counts']['source_drift'],1)

    def test_split_orchestrator(self):
        a,b=self.fixture()
        a['owners']['MAD4B_Predictive_CSS_Plan_V2']={'path':None,'sha256':None}
        self.assertEqual(self.assess(a,b)['counts']['mixed_or_partial'],1)

    def test_unexpected_owner(self):
        a,b=self.fixture()
        a['owners']['MAD4B_Public_Critical_CSS_Consumer_V2']['path']='external_or_unresolved'
        self.assertEqual(self.assess(a,b)['counts']['unexpected_owner'],1)

    def test_scope(self):
        a,b=self.fixture();a['environment']='production'
        with self.assertRaisesRegex(ValueError,'OBSERVATION_SCOPE_MISMATCH'):self.assess(a,b)

    def test_incomplete(self):
        a,b=self.fixture();a['owners'].pop('MAD4B_Public_Critical_CSS_Consumer_V2')
        with self.assertRaisesRegex(ValueError,'INCOMPLETE_SYMBOL_OBSERVATION'):self.assess(a,b)

    def transition_fixture(self):
        a,b=self.fixture()
        a['candidate_native_sha256']={n:b[m.PREFIXES['native']+n] for n in m.MODULES}
        a['certificate_bindings']={'v1':[],'v2':None}
        a['viewport_plan']={'native_mobile_breakpoint':767,'qa_widths':[320,390,414,767,768]}
        return a,b

    def test_runtime_change_requires_requalification(self):
        a,b=self.transition_fixture()
        a['certificate_bindings']['v1']=[{'file':'c'*64+'.json','status':'certified','runtime_sha':'b'*64}]
        t=self.assess(a,b)['transition_impact']
        self.assertTrue(t['candidate_native_exact'])
        self.assertEqual(t['certificates']['v1']['counts'],{'runtime_requalification_required':1})
        self.assertFalse(t['transition_authorized'])

    def test_matching_certificate_not_authorized(self):
        a,b=self.transition_fixture()
        a['certificate_bindings']['v2']=[{'file':'c'*64+'.json','status':'certified','runtime_sha':'a'*64,'consumer_sha':'a'*64}]
        t=self.assess(a,b)['transition_impact']
        self.assertEqual(t['certificates']['v2']['counts'],{'exact_bytes_only_other_checks_required':1})
        self.assertFalse(t['certificate_reuse_authorized'])

    def test_consumer_change(self):
        a,b=self.transition_fixture()
        a['certificate_bindings']['v2']=[{'file':'c'*64+'.json','status':'certified','runtime_sha':'a'*64,'consumer_sha':'b'*64}]
        self.assertEqual(self.assess(a,b)['transition_impact']['certificates']['v2']['counts'],{'consumer_review_required':1})

    def test_absent_storage(self):
        a,b=self.transition_fixture()
        t=self.assess(a,b)['transition_impact']
        self.assertFalse(t['certificates']['v2']['storage_present'])
        self.assertTrue(t['certificates']['v1']['storage_present'])

    def test_candidate_drift(self):
        a,b=self.transition_fixture()
        a['candidate_native_sha256'][next(iter(m.MODULES))]=None
        self.assertFalse(self.assess(a,b)['transition_impact']['candidate_native_exact'])

    def test_duplicate_certificate_row(self):
        a,b=self.transition_fixture()
        row={'file':'c'*64+'.json','invalid':True}
        a['certificate_bindings']['v1']=[row,row]
        with self.assertRaisesRegex(ValueError,'INVALID_CERTIFICATE_BINDING_ROW'):self.assess(a,b)

    def test_loaded_native_owner_not_shadow_legacy(self):
        a,b=self.fixture()
        name='422-mad4b-public-critical-css-runtime.php'
        symbol=m.MODULES[name][0]
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            for role,prefix in m.PREFIXES.items():
                f=root/(prefix+name);f.parent.mkdir(parents=True,exist_ok=True)
                f.write_bytes(role.encode())
            a['owners'][symbol]['sha256']=hashlib.sha256(b'native').hexdigest()
            native=root/(m.PREFIXES['native']+name)
            self.assertEqual(m.loaded_local_file(root,name,a,a['origin'],'staging'),native)
            native.write_bytes(b'drift')
            with self.assertRaisesRegex(ValueError,'LOCAL_OWNER_FILE_DRIFT'):
                m.loaded_local_file(root,name,a,a['origin'],'staging')

    def test_loaded_file_rejects_symlink_and_scope(self):
        a,b=self.fixture()
        name='422-mad4b-public-critical-css-runtime.php'
        symbol=m.MODULES[name][0]
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);real=root/'outside.php';real.write_bytes(b'native')
            f=root/(m.PREFIXES['native']+name);f.parent.mkdir(parents=True);f.symlink_to(real)
            a['owners'][symbol]['sha256']=hashlib.sha256(b'native').hexdigest()
            with self.assertRaisesRegex(ValueError,'LOCAL_OWNER_FILE_DRIFT'):
                m.loaded_local_file(root,name,a,a['origin'],'staging')
            with self.assertRaisesRegex(ValueError,'LOCAL_OWNER_SCOPE_MISMATCH'):
                m.loaded_local_file(root,name,a,'https://other.invalid','staging')


if __name__=='__main__':unittest.main()
