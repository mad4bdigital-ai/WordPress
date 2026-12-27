"""Same-PR CI-only surface integrity check for PR #1348 capability coverage."""
from pathlib import Path
import subprocess, unittest

ROOT = Path(__file__).resolve().parents[1]
COVERED_SOURCES = [
  "wp-content/plugins/mad4b-site-control-plane/includes/00-mad4b-oauth-private-key-path.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-chatgpt-root-oauth-compat.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/322-mad4b-optional-company-authorization-center.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/393-mad4b-host-authority-owner-console.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/396-wayfa-first-paint-controls.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/420-mad4b-host-v3-owner-console.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/423-mad4b-translation-execution-governance.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/501-mad4b-company-role-reduction-guard.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/assets/mad4b-tour-story-gallery.css",
  "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-native-migrated-mu-loader.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-abilities.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-admin-ui.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-adaptive-controls.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-credential-manager.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-credential-received.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-executor-time-cas-v1.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-configuration-jobs.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-credential-provider-adapters.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-gtm-consent-governance.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-jetsearch-accessible-labels.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-licensed-term-media-apply-v1.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-mcp-entity-labels-v1.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-plugin-license-provider-adapters.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-plugin-native-license-activation.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-secure-credential-envelope.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-story-observability.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-tour-leader-itinerary-audit-v1.php",
  "wp-content/plugins/mad4b-site-control-plane/includes/mad4b-z-company-media-mcp.php",
  "wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php"
]

class Pr1348ScpSurfaceContract(unittest.TestCase):
    def test_covered_sources_exist_and_lint_clean(self):
        for rel in COVERED_SOURCES:
            p = ROOT / rel
            self.assertTrue(p.exists(), f"Missing covered source: {rel}")
            if rel.endswith(".php"):
                r = subprocess.run(["php", "-l", str(p)], capture_output=True, text=True)
                self.assertEqual(r.returncode, 0, f"PHP syntax error in {rel}: {r.stderr or r.stdout}")

if __name__ == "__main__":
    unittest.main()
