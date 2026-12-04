#!/usr/bin/env python3
"""Static seed + adapter contract checks; no WordPress bootstrap or writes."""
import json
import re
from pathlib import Path

base = Path(__file__).resolve().parents[1]
contract = "mad4b.elementor-native-template-parity.v1"
adapter = (base / "includes/adapters/class-mad4b-scp-elementor-adapter.php").read_text()
policy = (base / "includes/class-mad4b-scp-elementor-native-template-parity.php").read_text()
seeder = (base / "includes/class-mad4b-scp-skill-seeder.php").read_text()
manifest = json.loads((base / "config/skill-seed-manifest.json").read_text())
assert contract in policy
assert "MAD4B_SCP_Elementor_Native_Template_Parity::verify" in adapter
assert adapter.count("update_post_meta(") == 1, "Do not add a parallel document write path"
writes = re.findall(r"\$this->persist_elements\s*\((.*?)\)", adapter)
assert len(writes) == 8, f"Expected all 8 forward/rollback routes, got {len(writes)}"
assert all("sha256" in x for x in writes), "Every write must bind current source SHA"
for name in ("elementor-dynamic-content", "wordpress-change-safety", "wordpress-browser-acceptance"):
    skill = (base / "skill-seeds" / name / "SKILL.md").read_text()
    assert contract in skill, f"Skill {name} missing canonical contract"
assert f"const SEED_VERSION = {manifest['seed_version']};" in seeder
assert type(manifest["seed_version"]) is int and manifest["seed_version"] > 0, "Seed version must be a positive integer; each enrolled source lineage has its own revision"
for name in ("elementor-dynamic-content", "wordpress-change-safety", "wordpress-browser-acceptance"):
    skill = (base / "skill-seeds" / name / "SKILL.md").read_text()
    assert "mad4b.page-layer-stack.v1" in skill, f"Skill {name} missing full-page stacking contract"
    assert "stacking context" in skill.lower() and "sticky" in skill.lower()
assert any(x.get("name") == "elementor-dynamic-content" and x.get("enabled") is False for x in manifest["skills"]), "Provider-level Elementor skill remains fail-closed by default"
assert all(any(x.get("name") == name and x.get("enabled") is True for x in manifest["skills"]) for name in ("wordpress-change-safety", "wordpress-browser-acceptance")), "General change-safety and browser acceptance policies must remain active"
adapter = (base / "includes" / "adapters" / "class-mad4b-scp-elementor-adapter.php").read_text()
for method in ("plan_widget_settings", "update_widget_settings", "clone_subtree", "move_element", "delete_element"):
    start = adapter.index("public function " + method + "(")
    end = adapter.find("public function ", start + 1)
    body = adapter[start:end if end >= 0 else len(adapter)]
    assert "layer_stack_write_preflight" in body, f"{method} must be bound to full-page stacking evidence"
assert "expected_layer_stack_sha256" in adapter and "elementor/inspect-page-layer-stack" in adapter
for method in ("clone_subtree", "move_element", "delete_element"):
    start = adapter.index("public function " + method + "(")
    end = adapter.find("public function ", start + 1)
    body = adapter[start:end if end >= 0 else len(adapter)]
    assert "layer_stack_write_preflight" in body and ",true)" in body, f"{method} must always require the page-wide baseline"
for method in ("update_widget_settings", "clone_subtree", "move_element", "delete_element"):
    start = adapter.index("public function " + method + "(")
    end = adapter.find("public function ", start + 1)
    body = adapter[start:end if end >= 0 else len(adapter)]
    assert "layer_stack_preflight" in body, f"{method} must return its non-authorizing baseline receipt"

assert "9999" not in adapter and "z-index:9999" not in adapter.lower(), "No arbitrary z-index injection"
resource_graph = (base / "includes" / "class-mad4b-scp-resource-dependencies.php").read_text()
for marker in ("get_builder_content_for_display", "get_builder_content", "do_shortcode[elementor-template]", "php_direct_render_invocation"):
    assert marker in resource_graph, f"direct template invocation evidence missing: {marker}"
assert "include_direct_invocations" in resource_graph and "consumer_coverage_complete'=>false" in resource_graph
impact = (base / "includes" / "trait-mad4b-scp-content-readiness-browser-impact.php").read_text()
assert "include_direct_invocations'=>true" in impact and "direct_template_invocation_candidates" in impact
browser = (base / "includes" / "class-mad4b-scp-presentation-browser-evidence.php").read_text()
assert "rendered_documents" in browser and "rendered_documents_complete" in browser
assert "discover_rendered_template_consumers" in browser
assert "loaded_at_scan" in resource_graph
assert "source_ordinal" in resource_graph and "source_sha256" in browser and "argument_state" in browser
assert "rendered_template_consumer_observation" in impact
print("PASS: common write path + three Skills + seed version")
