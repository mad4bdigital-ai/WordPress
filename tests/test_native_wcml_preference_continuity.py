"""Regression: native WCML AJAX must persist preference without full SCP boot."""
import pathlib
import subprocess
import tempfile
import unittest
import json
import shutil

ROOT = pathlib.Path(__file__).resolve().parents[1]
ENTRY = ROOT / "wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php"


class NativeWcmlPreferenceContinuityTest(unittest.TestCase):
    def test_exact_foreign_ajax_consumer_and_no_full_boot(self):
        source = ENTRY.read_text(encoding="utf-8")
        start = source.index("if ( '' !== $mad4b_scp_early_zero_touch_reason ) {")
        end = source.index("// Shared read-only viewport planner", start)
        kernel = source[start:end]
        self.assertIn("MAD4B_SCP_MCP_Request_Scope::bootstrap();", kernel)
        self.assertIn("'foreign_admin_ajax' === $mad4b_scp_early_zero_touch_reason", kernel)
        self.assertIn("'wcml_switch_currency' === $mad4b_scp_early_action", kernel)
        self.assertEqual(kernel.count("'native_wcml_manual'"), 1)
        self.assertNotIn("MAD4B_SCP_Market_Preferences::boot()", kernel)
        self.assertIn("return;", kernel)
        self.assertLess(kernel.index("'native_wcml_manual'"), kernel.index("return;"))

    @unittest.skipUnless(shutil.which("php"), "PHP runtime required")
    def test_hook_registration_is_exact_and_foreign_kernel_returns(self):
        source = ENTRY.read_text(encoding="utf-8")
        start = source.index("if ( '' !== $mad4b_scp_early_zero_touch_reason ) {")
        end = source.index("// Shared read-only viewport planner", start)
        kernel = source[start:end]
        with tempfile.TemporaryDirectory() as directory:
            root = pathlib.Path(directory)
            inc = root / "includes"
            inc.mkdir()
            for name in ("site-profile", "market-profiles", "market-context", "market-preferences"):
                (inc / ("class-mad4b-scp-" + name + ".php")).write_text("<?php\n")
            (inc / "class-mad4b-scp-mcp-request-scope.php").write_text(
                "<?php class MAD4B_SCP_MCP_Request_Scope { public static function bootstrap(){ $GLOBALS['scope_booted']=true; } }"
            )
            (root / "kernel.php").write_text("<?php\n" + kernel + "\n$GLOBALS['continued']=true;\n")
            probe = root / "probe.php"
            probe.write_text("""<?php
define('MAD4B_SCP_DIR', __DIR__.'/');
$hooks=[];
function add_action($name,$callback,$priority,$arity){$GLOBALS['hooks'][]=[$name,$callback,$priority,$arity];}
$mad4b_scp_early_zero_touch_reason=$argv[1];
$mad4b_scp_early_action=$argv[2];
require __DIR__.'/kernel.php';
echo json_encode(['hooks'=>$hooks,'scope_booted'=>$GLOBALS['scope_booted']??false,'continued'=>$GLOBALS['continued']??false]);
""")
            for reason, action, expected in (
                ("foreign_admin_ajax", "wcml_switch_currency", True),
                ("foreign_admin_ajax", "jet_smart_filters", False),
                ("foreign_admin_ajax", "wcml_switch_currency_extra", False),
                ("foreign_rest", "", False),
            ):
                with self.subTest(reason=reason, action=action):
                    result = json.loads(subprocess.check_output(["php", str(probe), reason, action], text=True))
                    self.assertTrue(result["scope_booted"])
                    self.assertFalse(result["continued"])
                    self.assertEqual(result["hooks"], [["wcml_switch_currency", ["MAD4B_SCP_Market_Preferences", "native_wcml_manual"], 10, 1]] if expected else [])


if __name__ == "__main__":
    unittest.main()
