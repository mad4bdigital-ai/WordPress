"""Source-only regression for restored additive pricing/render integration."""
import re
import unittest
from collections import Counter
from pathlib import Path
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / 'wp-content/plugins/mad4b-pricing-registry'
MU = ROOT / 'wp-content/mu-plugins'

class AdditiveSourceContract(unittest.TestCase):
    def test_bootstrap_dependencies(self):
        source = (PLUGIN/'mad4b-pricing-registry.php').read_text()
        paths = re.findall(r'require_once\s+__DIR__\s*\.\s*[\x27\x22](/[^\x27\x22]+)[\x27\x22]', source)
        self.assertTrue(paths)
        self.assertEqual([p for p in paths if not (PLUGIN/p[1:]).is_file()], [])
        for name in ('transport-cost-bridge','transport-package-workflow','supplier-sheet-reference','package-component-readiness','package-seasonal-assignment'):
            self.assertEqual(paths.count('/includes/'+name+'.php'),1)

    def test_transport_dom_contract(self):
        panel = (PLUGIN/'assets/transport-distance-time-panel.html').read_text()
        js = (PLUGIN/'assets/transport-distance-time.js').read_text()
        ids = Counter(re.findall(r'data-id="([^"]+)"',panel))
        used = set(re.findall(r"\bq\(['\x22]([^'\x22]+)['\x22]\)",js))
        self.assertTrue(used)
        self.assertFalse(used-ids.keys())
        self.assertFalse([k for k,v in ids.items() if v>1])

    def test_program_relationships_are_copied(self):
        tree = ET.parse(PLUGIN/'wpml-config.xml')
        for name in ('related_program_terms','program_term_id'):
            self.assertEqual([e.get('action') for e in tree.findall('.//custom-field') if e.text==name],['copy'])

    def test_adaptive_profile_dependency(self):
        source=(MU/'mad4b-render-query-governor.php').read_text()
        name='includes/mad4b-adaptive-render-profile-v1.php'
        self.assertEqual(source.count(name),1)
        self.assertTrue((MU/name).is_file())

if __name__=='__main__':
    unittest.main()
