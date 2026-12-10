import tempfile
import unittest
from pathlib import Path
from tools.central_mu_secondary_parity import verify, OLD, NEW
class SecondaryParityTests(unittest.TestCase):
    def test_exact_relocation_and_asset(self):
        with tempfile.TemporaryDirectory() as tmp:
            r=Path(tmp);a=r/'mu-plugins/mad4b-secondary-listing-lazy.php';b=r/'plugins/mad4b-platform/modules/presentation/secondary-listing-lazy.php';c=r/'mu-plugins/assets/mad4b-secondary-inner-native-v1.js';d=r/'plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-secondary-inner-native-v1.js'
            for p in (a,b,c,d):p.parent.mkdir(parents=True,exist_ok=True)
            a.write_text('<?php '+OLD);b.write_text('<?php '+NEW);c.write_bytes(b'code');d.write_bytes(b'code')
            self.assertTrue(verify(r)['php_relocation_parity'])
            d.write_bytes(b'changed')
            with self.assertRaisesRegex(ValueError,'JS_PARITY_FAILED'):verify(r)
if __name__=='__main__':unittest.main()
