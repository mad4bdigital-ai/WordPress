"""The original release resolver admits only the first-party hook source."""
import json,sys,unittest
from pathlib import Path
from unittest.mock import patch
BASE=Path(__file__).resolve().parents[3]
sys.path.insert(0,str(BASE/'ops/company-code-release-v1'))
import company_code_release as release

class ManagedSolutionReleaseRoute(unittest.TestCase):
    def test_native_component_uses_original_catalog(self):
        catalog=json.loads((BASE/'wp-content/plugins/mad4b-site-control-plane/config/managed-compatibility-solutions.json').read_text())
        spec=catalog['solutions']['jetsearch.ajax-search-context']
        components=json.loads((BASE/'ops/company-code-release-v1/catalog/mad4b-release-components.json').read_text())['components']
        matches=[c for c in components if c['id']==spec['native_release_component']]
        self.assertEqual(len(matches),1)
        self.assertEqual(matches[0]['files'],[spec['native_release_source']])
        self.assertEqual(matches[0]['capabilities'],[spec['native_release_capability']])
        policy={'source_git_root':str(BASE)}
        entry={'allowed_targets':[],'release_catalog':'ops/company-code-release-v1/catalog/mad4b-release-components.json'}
        def git_bytes(repo,commit,path):
            return (BASE/path).read_bytes()
        with patch.object(release,'git_bytes',side_effect=git_bytes):
            allowed=release.registered_release_targets(policy,entry,'fixture')
        self.assertIn(spec['native_release_source'],allowed)
        self.assertEqual(entry['allowed_targets'],[])
        for recipe in catalog['patches']:
            path='wp-content/plugins/'+recipe['plugin']+'/'+recipe['entry'].removeprefix(recipe['plugin']+'/')
            self.assertNotIn(path,allowed)
            self.assertFalse(release.permitted_target(path))

if __name__=='__main__':unittest.main()
