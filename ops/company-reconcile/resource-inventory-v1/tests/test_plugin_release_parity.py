import sys,unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import compare as c
from test_compare import ReadonlyInventory
class VersionParity(unittest.TestCase):
    def rows(self,a,b):
        result=c.plugin_release_observation(a,b)
        self.assertFalse(result['artifact_parity_verified'])
        self.assertFalse(result['environment_parity_accepted'])
        self.assertFalse(result['authorizing'])
        return {r['plugin']:r for r in result['rows']}
    def test_header_match_not_byte_parity_and_activation_separate(self):
        r=self.rows({'a':{'version':'1.2.3','active':True}},{'a':{'version':'1.2.3','active':False}})['a']
        self.assertEqual(r['state'],'VERSION_HEADER_MATCH')
        self.assertFalse(r['activation_matches']);self.assertFalse(r['artifact_parity_verified'])
    def test_legacy_and_numeric_not_equated(self):
        r=self.rows({'a':{'version':'0.4.16'}},{'a':{'version':'0.4.0-alpha.15-rc.2'}})['a']
        self.assertEqual(r['state'],'VERSION_DIFFERS')
        self.assertTrue(r['source_numeric']);self.assertFalse(r['target_numeric'])
    def test_missing_and_invalid_not_match(self):
        r=self.rows({'a':{'version':'1.2.3'},'b':{},'d':{'version':'bad value'}},{'b':{},'c':{'version':'2.1.0'},'d':{'version':'bad value'}})
        self.assertEqual(r['a']['state'],'SOURCE_ONLY_SCOPE_REVIEW')
        self.assertEqual(r['c']['state'],'TARGET_ONLY_SCOPE_REVIEW')
        self.assertEqual(r['b']['state'],'VERSION_UNOBSERVED')
        self.assertEqual(r['d']['state'],'VERSION_UNOBSERVED')
        self.assertTrue(all(not v['mutation_eligible'] for v in r.values()))
    def test_plan_includes_version_observations(self):
        a=ReadonlyInventory().fixture();a['plugins']={'a':{'version':'1.2.3','active':True}}
        b=dict(a,site_uuid='target',origin='https://example.test',plugins={'a':{'version':'1.2.4','active':True}})
        p={'contract':'mad4b.company-start-reconcile-completeness.v1','stages':{'functional':['plugin_activation']}}
        out=c.plan(a,b,p,'target',b['origin'])
        self.assertEqual(out['observations']['plugin_release_parity']['counts'],{'VERSION_DIFFERS':1})
        self.assertFalse(out['reconcile_closure_accepted'])
    def test_all_providers_observed_not_owned(self):
        r=self.rows({'vendor/plugin.php':{'version':'1.2.3'}},{'vendor/plugin.php':{'version':'1.2.3'}})
        self.assertFalse(r['vendor/plugin.php']['ownership_verified'])
