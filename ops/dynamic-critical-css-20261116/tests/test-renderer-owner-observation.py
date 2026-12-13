import importlib.util
from pathlib import Path
import unittest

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


if __name__=='__main__':unittest.main()
