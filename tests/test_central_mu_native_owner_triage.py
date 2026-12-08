import tempfile
import unittest
from pathlib import Path
from tools.central_mu_native_owner_triage import triage

class TriageTests(unittest.TestCase):
    def test_duplicate_is_not_retirement(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);mu=root/'mu';mu.mkdir();plugins=root/'plugins';plugins.mkdir()
            (mu/'old.php').write_text('<?php function example() {}')
            (plugins/'new.php').write_text('<?php function example() { return true; }')
            report={'rows':[{'file':'old.php','native_declaration_candidates':{'example':[{'file':'new.php'}]}}]}
            result=triage(report,mu,plugins)
            self.assertEqual(result['candidates'],1)
            self.assertGreater(result['rows'][0]['native_candidates'][0]['diff_lines'],0)
            self.assertFalse(result['rows'][0]['retirement_authorized'])

if __name__=='__main__':unittest.main()
