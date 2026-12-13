import hashlib
import unittest
from pathlib import Path
from render_bulk_rest_meta_profile import render, SOURCE, SOURCE_SHA, STRING_CONTRACT, ARE_CONTRACT

class ProfileContract(unittest.TestCase):
    def setUp(self):
        self.raw = Path(__file__).with_name(SOURCE).read_bytes()

    def test_canonical_exact(self):
        self.assertEqual(hashlib.sha256(self.raw).hexdigest(), SOURCE_SHA)
        self.assertEqual(render(self.raw, "central-etg"), self.raw)

    def test_are_exact_and_reversible(self):
        are = render(self.raw, "are")
        self.assertEqual(hashlib.sha256(are).hexdigest(), "df72b5a21acedb1ac43b2f58c822527d1023bf5db169a53c1019286361dd2f92")
        self.assertEqual(are, render(self.raw, "are"))
        expected = self.raw.decode().replace("Version: 1.2.2\n", "Version: 1.2.2-are.1\n", 1).replace(STRING_CONTRACT, ARE_CONTRACT, 1)
        self.assertEqual(are.decode(), expected)

    def test_unreviewed_source_rejected(self):
        with self.assertRaises(ValueError):
            render(self.raw + b"\n", "are")

    def test_unknown_profile_rejected(self):
        with self.assertRaises(ValueError):
            render(self.raw, "production")

if __name__ == "__main__":
    unittest.main()
