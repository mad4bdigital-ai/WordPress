"""Enforce numeric MAJOR.MINOR.PATCH for MAD4B WordPress plugin headers."""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[1]
PLUGIN_ROOT = ROOT / "wp-content" / "plugins"
PLUGIN_ENTRYPOINTS = {
    "mad4b-site-control-plane": "mad4b-site-control-plane.php",
    "mad4b-commerce": "mad4b-commerce.php",
    "mad4b-company-portfolio-manager": "mad4b-company-portfolio-manager.php",
    "mad4b-content-creation-control": "mad4b-content-creation-control.php",
    "mad4b-tenant-sync": "mad4b-tenant-sync.php",
}
VERSION = re.compile(r"^\s*\*\s*Version:\s*(\S+)\s*$", re.MULTILINE)
NUMERIC = re.compile(r"^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$")


class PluginNumericVersionTests(unittest.TestCase):
    def test_all_release_plugin_headers_have_numeric_versions(self):
        for plugin, entrypoint in PLUGIN_ENTRYPOINTS.items():
            with self.subTest(plugin=plugin):
                source = (PLUGIN_ROOT / plugin / entrypoint).read_text(encoding="utf-8")
                match = VERSION.search(source)
                self.assertIsNotNone(match, f"{plugin}: missing Version header")
                self.assertRegex(match.group(1), NUMERIC, f"{plugin}: version must be numeric MAJOR.MINOR.PATCH")

    def test_control_plane_header_runtime_build_and_readme_share_exact_version(self):
        plugin = PLUGIN_ROOT / "mad4b-site-control-plane"
        bootstrap = (plugin / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
        header = VERSION.search(bootstrap)
        self.assertIsNotNone(header)
        expected = header.group(1)
        self.assertRegex(expected, NUMERIC)
        constant = re.search(
            r"define\\(\\s*['\\\"]MAD4B_SCP_VERSION['\\\"]\\s*,\\s*['\\\"]([^'\\\"]+)['\\\"]\\s*\\)",
            bootstrap,
        )
        self.assertIsNotNone(constant)
        self.assertEqual(constant.group(1), expected)
        build = (plugin / "MAD4B-RUNTIME-BUILD.txt").read_text(encoding="utf-8")
        self.assertEqual([line for line in build.splitlines() if line.startswith("release=")],
                         ["release=" + expected])
        readme = (plugin / "README.md").read_text(encoding="utf-8")
        self.assertIn("Current plugin version: **" + expected + "**.", readme)

    def test_rejects_environment_suffixes_and_leading_zeroes(self):
        for invalid in ("0.2.8-environment-neutral", "0.2.9-staging", "0.02.9", "v0.2.9", "0.2"):
            with self.subTest(invalid=invalid):
                self.assertIsNone(NUMERIC.fullmatch(invalid))


if __name__ == "__main__":
    unittest.main()
