"""Keep the native legacy consumer inventory separate from migration authority."""
import json
import re
import unittest
from audit_consumer_readiness import (
    NEUTRAL_ENTRY, READ_ADAPTER, WRITE_ADAPTER, REGISTRY, SKILLS, MIRROR, SOURCES,
    audit, current, inspect_bundled_read_consumers,
)


class ConsumerReadinessTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.sources = {
            "read": READ_ADAPTER.read_text(encoding="utf-8"),
            "write": WRITE_ADAPTER.read_text(encoding="utf-8"),
            "neutral": NEUTRAL_ENTRY.read_text(encoding="utf-8"),
            "registry": json.loads(REGISTRY.read_text(encoding="utf-8")),
            "skills": json.loads(SKILLS.read_text(encoding="utf-8")),
            "mirror": MIRROR.read_text(encoding="utf-8"),
            "catalog": json.loads(SOURCES.read_text(encoding="utf-8")),
        }

    def run_audit(self, **updates):
        values = dict(self.sources)
        values.update(updates)
        return audit(
            values["read"], values["write"], values["neutral"],
            values["registry"], values["skills"], values["mirror"], values["catalog"],
        )

    def test_source_audit_never_authorizes_cutover(self):
        result = current()
        self.assertEqual(result["contract"], "mad4b.provider-consumer-readiness.v1")
        self.assertTrue(result["source_only_audit"])
        self.assertFalse(result["safe_to_cutover"])
        self.assertFalse(result["new_write_authority"])
        self.assertEqual(result["canonical_provider_id"], "dynamic-filter-seo-bridge")

    def test_distinct_actual_upstream_versions(self):
        result = current()
        self.assertTrue(result["legacy_version_alias_present"])
        self.assertTrue(result["legacy_read_class_reviewed"])
        self.assertTrue(result["legacy_write_class_reviewed"])
        self.assertTrue(result["legacy_read_skill_present"])
        self.assertTrue(result["legacy_option_mirror_present"])
        self.assertEqual(result["legacy_read_supported_version"], result["neutral_plugin_version"])
        self.assertEqual(result["legacy_write_supported_version"], result["neutral_plugin_version"])
        self.assertTrue(result["legacy_read_version_compatible"])
        self.assertTrue(result["legacy_write_version_compatible"])

    def test_reviewed_predecessors_and_unknown_versions(self):
        current_version = self.run_audit()["neutral_plugin_version"]
        marker = "define( 'DFSB_VERSION', '" + current_version + "' );"
        for version in ("0.4.30", "0.4.29", "0.4.28", "0.4.25", "0.4.24", "0.4.19",
                        "0.4.26", "0.4.27", "0.4.31", "0.4.30-dev"):
            with self.subTest(version=version):
                neutral = self.sources["neutral"].replace(marker, "define( 'DFSB_VERSION', '" + version + "' );")
                result = self.run_audit(neutral=neutral)
                compatible = version in ("0.4.30", "0.4.29", "0.4.28", "0.4.25", "0.4.24", "0.4.19")
                self.assertEqual(result["legacy_read_version_compatible"], compatible)
                self.assertEqual(result["legacy_write_version_compatible"], compatible)
                self.assertFalse(result["new_write_authority"])
                self.assertFalse(result["safe_to_cutover"])

    def test_legacy_ability_identifiers_still_inventory_only(self):
        result = current()
        self.assertIn("etg-dfsb/status", result["legacy_read_abilities"])
        self.assertIn("dfsb/slot-apply", result["legacy_write_abilities"])
        self.assertIn("dfsb/profile-apply", result["legacy_write_abilities"])
        self.assertFalse(result["new_write_authority"])

    def test_actual_entrypoint_consumers_follow_exact_includes(self):
        from audit_consumer_readiness import CONTROL_ENTRY, PLUGIN, NEUTRAL_READ_ADAPTER
        report = current()["bundled_read_consumers"]
        rows = {row["class"]: row for row in report["consumers"]}
        entry = CONTROL_ENTRY.read_text(encoding="utf-8")
        neutral_path = str(NEUTRAL_READ_ADAPTER.relative_to(PLUGIN))
        includes = re.findall(r"require_once\s+MAD4B_SCP_DIR\s*\.\s*'([^']+)'", entry)
        self.assertIn("MAD4B_SCP_DFSB_Adapter", rows)
        self.assertTrue(rows["MAD4B_SCP_DFSB_Adapter"]["exact_class_reviewed"])
        if neutral_path in includes:
            self.assertIn("dfsb/status", rows["MAD4B_SCP_DFSB_Adapter"]["declared_identifiers"])
            self.assertEqual(report["shared_provider_identity"], [])
            self.assertNotIn(neutral_path, report["unmounted_source_declarations"])
        else:
            self.assertNotIn("MAD4B_SCP_DFSB_Adapter", rows)
            self.assertEqual(report["shared_provider_identity"], [])
            self.assertIn(neutral_path, report["unmounted_source_declarations"])
        self.assertFalse(report["runtime_admission_verified"])
        self.assertTrue(all(not row["authorizing"] for row in rows.values()))

    def test_unloaded_declaration_is_not_entrypoint_consumer(self):
        report = inspect_bundled_read_consumers("", {"unused.php": "not a class"}, {}, {}, "0.4.16")
        self.assertEqual(report["consumers"], [])
        self.assertFalse(report["authorizing"])

    def test_alias_removed_still_no_authority(self):
        content = self.sources["neutral"].replace(
            "'ETG_DFSB_VERSION' => DFSB_VERSION",
            "'HISTORICAL_VERSION_REMOVED' => DFSB_VERSION",
        )
        result = self.run_audit(neutral=content)
        self.assertFalse(result["legacy_version_alias_present"])
        self.assertFalse(result["safe_to_cutover"])

    def test_even_matching_version_is_not_a_rollout_certificate(self):
        current_version = self.run_audit()["neutral_plugin_version"]
        before = "define( 'DFSB_VERSION', '" + current_version + "' );"
        after = "define( 'DFSB_VERSION', '0.0.0-test-drift' );"
        self.assertIn(before, self.sources["neutral"])
        neutral = self.sources["neutral"].replace(before, after)
        result = self.run_audit(neutral=neutral)
        self.assertFalse(result["legacy_read_version_compatible"])
        self.assertFalse(result["legacy_write_version_compatible"])
        self.assertFalse(result["new_write_authority"])
        self.assertFalse(result["safe_to_cutover"])

    def test_missing_reviewed_adapter_keeps_cutover_denied(self):
        reg = json.loads(json.dumps(self.sources["registry"]))
        reg["approved_classes"].remove("MAD4B_SCP_DFSB_Write_Adapter")
        result = self.run_audit(registry=reg)
        self.assertFalse(result["legacy_write_class_reviewed"])
        self.assertFalse(result["new_write_authority"])

    def test_candidate_version_drift_detected_without_promotion(self):
        data = json.loads(json.dumps(self.sources["catalog"]))
        source = next(row for row in data["sources"]
                      if row.get("id") == "dynamic-filter-seo-bridge")
        source["candidate_artifact_version"] = "0.0.0-unreviewed"
        report = self.run_audit(catalog=data)
        self.assertTrue(report["candidate_version_drift"])
        self.assertFalse(report["candidate_source_version_matches_checkout"])
        self.assertFalse(report["safe_to_cutover"])
        self.assertFalse(report["new_write_authority"])

    def test_matching_candidate_version_is_never_a_certificate(self):
        data = json.loads(json.dumps(self.sources["catalog"]))
        source = next(row for row in data["sources"]
                      if row.get("id") == "dynamic-filter-seo-bridge")
        source["candidate_artifact_version"] = self.run_audit()["neutral_plugin_version"]
        report = self.run_audit(catalog=data)
        self.assertTrue(report["candidate_source_version_matches_checkout"])
        self.assertFalse(report["candidate_version_drift"])
        self.assertFalse(report["safe_to_cutover"])
        self.assertFalse(report["new_write_authority"])

    def test_missing_or_duplicate_canonical_source_is_rejected(self):
        data = json.loads(json.dumps(self.sources["catalog"]))
        source = next(row for row in data["sources"]
                      if row.get("id") == "dynamic-filter-seo-bridge")
        data["sources"].append(json.loads(json.dumps(source)))
        with self.assertRaises(ValueError):
            self.run_audit(catalog=data)
        data["sources"] = [row for row in data["sources"]
                           if row.get("id") != "dynamic-filter-seo-bridge"]
        with self.assertRaises(ValueError):
            self.run_audit(catalog=data)

    def test_writer_must_share_exact_read_compatibility(self):
        source = self.sources["write"].replace(
            "MAD4B_SCP_DFSB_Adapter::supports_neutral_version(DFSB_VERSION)", "true"
        )
        with self.assertRaises(ValueError):
            self.run_audit(write=source)

    def test_removed_native_version_contract_is_detected(self):
        source = self.sources["read"].replace(
            "const SUPPORTED_VERSION = '" + self.run_audit()["legacy_read_supported_version"] + "';",
            "const REMOVED_VERSION = 'missing';",
        )
        with self.assertRaises(ValueError):
            self.run_audit(read=source)


if __name__ == "__main__":
    unittest.main()
