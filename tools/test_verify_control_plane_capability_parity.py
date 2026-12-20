#!/usr/bin/env python3
import tempfile
import unittest
from pathlib import Path
import sys
sys.path.insert(0, str(Path(__file__).resolve().parent))
from verify_control_plane_capability_parity import audit_repo


def _seed_minimal_valid_repo(root: Path) -> None:
    (root / "wp-content/mu-plugins").mkdir(parents=True, exist_ok=True)
    (root / "wp-content/mu-plugins/mad4b-jsf-destination-activation-v1.php").write_text(
        "<?php add_filter('jet-smart-filters/data/terms-for-options', function(){ get_option('destination-activation'); apply_filters('wpml_object_id',1); });\n"
    )
    (root / "wp-content/plugins/mad4b-wpml-taxonomy-parity/includes").mkdir(parents=True, exist_ok=True)
    (root / "wp-content/plugins/mad4b-wpml-taxonomy-parity/includes/class-mad4b-taxonomy-ancestor-closure-v1.php").write_text(
        "<?php add_action('set_object_terms', function(){ get_ancestors(1,'destinations'); $ex=['location_jet']; });\n"
    )
    (root / "wp-content/plugins/mad4b-wpml-taxonomy-parity/mad4b-wpml-taxonomy-parity.php").write_text(
        "<?php if (is_readable(__DIR__.'/includes/class-mad4b-taxonomy-ancestor-closure-v1.php')) { require_once __DIR__.'/includes/class-mad4b-taxonomy-ancestor-closure-v1.php'; }\n"
    )
    (root / "wp-content/plugins/mad4b-site-control-plane/includes").mkdir(parents=True, exist_ok=True)
    (root / "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-tour-card-integrity.php").write_text(
        "<?php class MAD4B_SCP_Tour_Card_Integrity { const C=['tour_card_destinations_missing','tour_card_destination_unpublished','tour_card_duration_missing','tour_card_price_missing','tour_card_query_taxonomy_drift']; }\n"
    )
    (root / "wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-content-readiness-scanning.php").write_text(
        "<?php $scope_rows['tour_card_integrity']=[];\n"
    )
    (root / "wp-content/plugins/mad4b-commerce/modules/commerce").mkdir(parents=True, exist_ok=True)
    (root / "wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-card-integrity-guard-v1.php").write_text(
        "<?php class MAD4B_Tour_Card_Integrity_Guard_V1 { public static function boot(){ add_action('set_object_terms',[]); add_action('save_post_tours-and-activities',[]); $m='destination_public_status'; $t='duration-options'; } }\n"
    )
    (root / "wp-content/plugins/mad4b-commerce/mad4b-commerce.php").write_text(
        "<?php if (is_readable(__DIR__.'/modules/commerce/mad4b-tour-card-integrity-guard-v1.php')) { require_once __DIR__.'/modules/commerce/mad4b-tour-card-integrity-guard-v1.php'; }\n"
    )


class ControlPlaneParityTests(unittest.TestCase):
    def test_valid_full_control_passes(self):
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            _seed_minimal_valid_repo(root)
            (root / "wp-content/plugins/mad4b-demo/tests").mkdir(parents=True, exist_ok=True)
            (root / "wp-content/plugins/mad4b-demo/mad4b-demo.php").write_text(
                "<?php if (is_readable(__DIR__.'/demo-control-v1.php')) { require_once __DIR__.'/demo-control-v1.php'; }\n"
            )
            (root / "wp-content/plugins/mad4b-demo/demo-control-v1.php").write_text(
                "<?php WP_CLI::add_command('x','y'); register_rest_route('a','b',['permission_callback'=>[self::class,'manageable']]); wp_register_ability('a/b',['permission_callback'=>[self::class,'manageable']]); $dry_run=true;\n"
            )
            (root / "wp-content/plugins/mad4b-demo/tests/demo-hermetic.php").write_text("<?php echo 'OK';\n")
            res = audit_repo(root)
            self.assertTrue(res["passed"], res["errors"])

    def test_blocks_permissive_return_true_and_missing_surfaces(self):
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            _seed_minimal_valid_repo(root)
            (root / "wp-content/plugins/mad4b-bad").mkdir(parents=True, exist_ok=True)
            (root / "wp-content/plugins/mad4b-bad/mad4b-bad.php").write_text(
                "<?php require_once __DIR__.'/bad-control-v1.php';\n"
            )
            (root / "wp-content/plugins/mad4b-bad/bad-control-v1.php").write_text(
                "<?php register_rest_route('a','b',['permission_callback'=>'__return_true']);\n"
            )
            res = audit_repo(root)
            self.assertFalse(res["passed"])
            joined = "\n".join(res["errors"])
            self.assertIn("missing required surfaces", joined)
            self.assertIn("__return_true", joined)
            self.assertIn("must be guarded", joined)
            self.assertIn("no *-hermetic.php test", joined)

    def test_blocks_missing_jsf_or_ancestor_closure(self):
        with tempfile.TemporaryDirectory() as td:
            res = audit_repo(Path(td))
            self.assertFalse(res["passed"])
            joined = "\n".join(res["errors"])
            self.assertIn("mad4b-jsf-destination-activation-v1.php", joined)
            self.assertIn("class-mad4b-taxonomy-ancestor-closure-v1.php", joined)
            self.assertIn("class-mad4b-scp-tour-card-integrity.php", joined)
            self.assertIn("mad4b-tour-card-integrity-guard-v1.php", joined)


if __name__ == "__main__":
    unittest.main()
