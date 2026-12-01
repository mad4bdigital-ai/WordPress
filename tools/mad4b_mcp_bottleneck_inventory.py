#!/usr/bin/env python3
"""Read-only, portable dependency/boot inventory for MAD4B WordPress.

A static source inventory is NOT a benchmark, a performance pass, a release
verdict or permission to remove eager imports. Use live per-phase metrics
before changing boot/module loading semantics.
"""
import argparse
import collections
import hashlib
import json
import re
import tempfile
from pathlib import Path

IMPORT_RE = re.compile(r"require_once\s+MAD4B_SCP_DIR\s*\.\s*['\"]([^'\"]+)['\"]\s*;")
BOOT_RE = re.compile(r"\b(MAD4B_SCP_[A-Za-z0-9_]+)::(boot|bootstrap|boot_early|pre_boot)\s*\(")
HASH_RE = re.compile(r"\bhash_file\s*\(")


def inventory(root: Path) -> dict:
    root = root.resolve()
    plugin = root / "wp-content/plugins/mad4b-site-control-plane"
    entry = plugin / "mad4b-site-control-plane.php"
    text = entry.read_text(encoding="utf-8")
    matches = list(IMPORT_RE.finditer(text))
    modules = []
    errors = []
    for match in matches:
        relative = match.group(1)
        target = (plugin / relative).resolve()
        if plugin.resolve() not in target.parents:
            errors.append({"path": relative, "error": "unsafe_path"})
            continue
        if not target.is_file():
            errors.append({"path": relative, "error": "missing_file"})
            continue
        modules.append({"path": relative, "bytes": target.stat().st_size,
                        "line": text.count("\n", 0, match.start()) + 1})
    occurrences = collections.Counter(m["path"] for m in modules)
    large = sorted(modules, key=lambda x: (-x["bytes"], x["path"]))[:20]
    group_sizes = collections.defaultdict(lambda: {"imports": 0, "source_bytes": 0})
    for item in modules:
        group = "adapter" if item["path"].startswith("includes/adapters/") else (
            "admin_like" if "admin" in Path(item["path"]).name else "feature_or_core"
        )
        group_sizes[group]["imports"] += 1
        group_sizes[group]["source_bytes"] += item["bytes"]
    boot_calls = collections.Counter(
        cls + "::" + method for cls, method in BOOT_RE.findall(text)
    )
    data = {
        "contract": "mad4b.mcp-static-bootstrap-inventory.v1",
        "source_kind": "static_local_filesystem",
        "source_sha256": hashlib.sha256(text.encode("utf-8")).hexdigest(),
        "entrypoint": entry.relative_to(root).as_posix(),
        "direct_require_once_count": len(matches),
        "unique_literal_imports": len(occurrences),
        "unique_module_source_bytes": sum(
            next(m["bytes"] for m in modules if m["path"] == key) for key in occurrences
        ),
        "duplicate_literal_imports": [
            {"path": p, "occurrences": c} for p, c in sorted(occurrences.items()) if c > 1
        ],
        "eager_import_categories": dict(sorted(group_sizes.items())),
        "largest_eager_modules": large,
        "literal_hash_file_calls_in_entrypoint": len(HASH_RE.findall(text)),
        "bootstrap_registration_calls": sum(boot_calls.values()),
        "bootstrap_calls_by_name": [
            {"callback": name, "occurrences": count}
            for name, count in sorted(boot_calls.items())
        ],
        "input_errors": errors,
        "limitations": [
            "This static scan counts literal entrypoint imports, not all transitive WP/plugin includes.",
            "Module byte size is not PHP execution time or peak memory.",
            "No current write authority, runtime grant, server timing, DNS or gateway latency inferred.",
            "Do not change bootstrap semantics before native acceptance and rollback testing."
        ],
        "read_only": True,
        "mutation_performed": False,
    }
    return data



PROFILE_SYMBOL_RE = re.compile(r"\b(?:MAD4B_SCP_Site_Profile|mad4b_scp_site_profile[A-Za-z0-9_]*)\b")
PROFILE_METHOD_RE = re.compile(r"\bMAD4B_SCP_Site_Profile\s*::\s*([A-Za-z_][A-Za-z0-9_]*)\s*\(")

PROFILE_REFERENCE_RE = re.compile(
    r"\bMAD4B_SCP_Site_Profile\s*::\s*(configured|origin_enrolled|governed_write_ready|chatgpt_app_id|oauth_user_ids)\s*\("
)


# Reference dimensions describe the API being used, not a permission decision.
# Newly added API names are deliberately unclassified until reviewed.
PROFILE_METHOD_DIMENSIONS = {
    "identity_metadata": frozenset("agent_slug display_name profile profile_digest revision site_host site_origin site_uuid status observe_cached_record".split()),
    "origin_binding": frozenset("configured origin_enrolled current_host current_origin related_origin site_urls_match_enrollment deployment_binding_digest deployment_binding_proof verify_deployment_binding_proof diagnostic_mu_proof".split()),
    "environment": frozenset("current_environment environment_allowed environment_resolution nonproduction_governed suggested_environment wordpress_environment wordpress_environment_explicit".split()),
    "connection": frozenset("chatgpt_app_id oauth_enabled oauth_user_ids user_is_enrolled".split()),
    "managed_features": frozenset("acceptance_enabled managed_runtime_enabled provider_isolation_enabled skills_enabled write_enabled governed_write_ready".split()),
    "profile_lifecycle": frozenset("apply_legacy_migration boot bootstrap commit_record_with_audit disable_authority early_cache_runtime_binding early_managed_runtime_binding legacy_migration_plan persist_record_exact reset_cache save_current_site".split()),
}


def profile_method_dimension(method: str) -> str:
    for name, methods in PROFILE_METHOD_DIMENSIONS.items():
        if method in methods:
            return name
    return "unclassified_method"


def profile_reference_dimensions(methods: dict) -> dict:
    dimensions = collections.Counter()
    for name, count in methods.items():
        dimensions[profile_method_dimension(name)] += count
    return dict(sorted(dimensions.items())) or {"symbol_only": 0}


def profile_reference_inventory(root: Path) -> dict:
    """Discover literal Site Profile references, not execution or permission decisions."""
    root = root.resolve()
    plugins = root / "wp-content/plugins"
    files = []
    errors = []
    counts = collections.Counter()
    by_plugin = collections.Counter()
    scanned = collections.Counter()
    symbol_files = collections.Counter()
    all_methods = collections.Counter()
    broad_files = []
    dimensions_by_plugin = collections.defaultdict(collections.Counter)
    files_by_dimension = collections.Counter()
    if not plugins.is_dir():
        errors.append({"path": "wp-content/plugins", "error": "missing_directory"})
    for path in sorted(plugins.rglob("*.php")):
        rel = path.relative_to(plugins)
        if "tests" in rel.parts or path.is_symlink() or plugins.resolve() not in path.resolve().parents:
            continue
        try:
            source = path.read_text(encoding="utf-8")
        except (OSError, UnicodeError) as exc:
            errors.append({"path": rel.as_posix(), "error": type(exc).__name__})
            continue
        scanned[rel.parts[0]] += 1
        symbols = list(PROFILE_SYMBOL_RE.finditer(source))
        calls = list(PROFILE_METHOD_RE.finditer(source))
        if symbols:
            symbol_files[rel.parts[0]] += 1
            all_methods.update(m.group(1) for m in calls)
            method_counts = dict(sorted(collections.Counter(m.group(1) for m in calls).items()))
            dimensions = profile_reference_dimensions(method_counts)
            dimensions_by_plugin[rel.parts[0]].update(dimensions)
            files_by_dimension.update(dimensions.keys())
            broad_files.append({
                "path": rel.as_posix(),
                "source_sha256": hashlib.sha256(source.encode("utf-8")).hexdigest(),
                "symbol_lines": sorted({source.count("\n", 0, m.start()) + 1 for m in symbols}),
                "methods": method_counts,
                "reference_dimensions": dimensions,
                "semantic_review_required": True,
            })
        matches = list(PROFILE_REFERENCE_RE.finditer(source))
        if not matches:
            continue
        methods = collections.Counter(m.group(1) for m in matches)
        counts.update(methods)
        by_plugin[rel.parts[0]] += 1
        files.append({
            "path": rel.as_posix(),
            "source_sha256": hashlib.sha256(source.encode("utf-8")).hexdigest(),
            "methods": dict(sorted(methods.items())),
            "references": [{"method": m.group(1), "line": source.count("\n", 0, m.start()) + 1}
                           for m in matches],
        })
    return {
        "contract": "mad4b.site-profile-reference-inventory.v1",
        "source_kind": "static_local_filesystem",
        "files_with_references": len(files),
        "php_files_scanned": sum(scanned.values()),
        "plugin_directories_scanned": len(scanned),
        "plugins": [
            {"plugin": name, "php_files_scanned": count,
             "files_with_profile_symbols": symbol_files[name],
             "files_with_selected_methods": by_plugin[name]}
            for name, count in sorted(scanned.items())
        ],
        "files_with_profile_symbols": len(broad_files),
        "all_literal_methods": dict(sorted(all_methods.items())),
        "reference_dimensions": profile_reference_dimensions(dict(all_methods)),
        "files_by_reference_dimension": dict(sorted(files_by_dimension.items())),
        "reference_dimensions_by_plugin": {
            name: dict(sorted(dimensions_by_plugin[name].items()))
            for name in sorted(scanned)
        },
        "unclassified_literal_methods": sorted(
            name for name in all_methods if profile_method_dimension(name) == "unclassified_method"
        ),
        "profile_symbol_files": broad_files,
        "files_by_plugin": dict(sorted(by_plugin.items())),
        "references_by_method": dict(sorted(counts.items())),
        "files": files,
        "input_errors": errors,
        "limitations": [
            "Literal PHP references only; comments, strings and dead code may match.",
            "Plugin coverage counts directories containing scanned PHP; excluded tests and symlinks are not audited.",
            "Does not resolve aliases, dynamic dispatch or actual runtime dependencies.",
            "References require semantic review; no authorization or runtime readiness inferred.",
            "API dimensions classify references, not the purpose of their caller; a file can span multiple dimensions.",
            "No dimension is an instruction to remove a check; symbol-only and new methods remain reviewable.",
        ],
        "read_only": True,
        "mutation_performed": False,
    }


def profile_inventory_self_test():
    with tempfile.TemporaryDirectory(prefix="mad4b-profile-inventory-test-") as tmp:
        root = Path(tmp)
        plugins = root / "wp-content/plugins"
        fixtures = {
            "one/runtime.php": "<?php\nMAD4B_SCP_Site_Profile::site_uuid();\nMAD4B_SCP_Site_Profile::future_method();\n",
            "two/runtime.php": "<?php\nMAD4B_SCP_Site_Profile::origin_enrolled();\n",
            "three/runtime.php": "<?php\nclass_exists('MAD4B_SCP_Site_Profile');\n",
            "four/runtime.php": "<?php\n",
            "four/tests/test.php": "<?php\nMAD4B_SCP_Site_Profile::status();\n",
        }
        for rel, source in fixtures.items():
            path = plugins / rel
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(source, encoding="utf-8")
        first = profile_reference_inventory(root)
        assert first == profile_reference_inventory(root), "Non-deterministic report"
        assert first["php_files_scanned"] == 4
        assert first["plugin_directories_scanned"] == 4
        assert first["files_with_profile_symbols"] == 3
        assert first["files_with_references"] == 1
        assert first["unclassified_literal_methods"] == ["future_method"]
        assert first["files_by_reference_dimension"]["symbol_only"] == 1
        assert first["reference_dimensions"]["origin_binding"] == 1
        assert first["reference_dimensions"]["identity_metadata"] == 1
        assert first["reference_dimensions_by_plugin"]["four"] == {}
        assert not first["input_errors"]
        assert all(row["semantic_review_required"] for row in first["profile_symbol_files"])
        assert not first["mutation_performed"] and first["read_only"]
        (plugins / "four/bad.php").write_bytes(b"\xff")
        second = profile_reference_inventory(root)
        assert second["input_errors"] == [{"path": "four/bad.php", "error": "UnicodeDecodeError"}]
    print("PROFILE_INVENTORY_SELF_TEST_PASS")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--repository-root", type=Path, default=Path(__file__).resolve().parents[1])
    ap.add_argument("--output", type=Path, default=None,
                    help="Optional output JSON; leave absent to print without writing anything")
    ap.add_argument("--baseline", type=Path, default=None,
                    help="Optional prior exact-source JSON, for informational deltas")
    ap.add_argument("--site-profile-references", action="store_true",
                    help="Include literal Site Profile reference inventory across plugins")
    ap.add_argument("--self-test", action="store_true", help="Run isolated profile inventory regressions and exit")
    args = ap.parse_args()
    if args.self_test:
        profile_inventory_self_test()
        return
    current = inventory(args.repository_root)
    if args.site_profile_references:
        current["site_profile_references"] = profile_reference_inventory(args.repository_root)
    if args.baseline:
        prior = json.loads(args.baseline.read_text(encoding="utf-8"))
        current["baseline_deltas"] = {
            key: current[key] - int(prior[key])
            for key in ("direct_require_once_count", "unique_literal_imports",
                        "unique_module_source_bytes", "bootstrap_registration_calls")
            if isinstance(prior.get(key), int)
        }
    payload = json.dumps(current, ensure_ascii=False, sort_keys=True, indent=2) + "\n"
    if args.output:
        args.output.write_text(payload, encoding="utf-8")
    else:
        print(payload, end="")
    if args.site_profile_references and current["site_profile_references"]["input_errors"]:
        raise SystemExit("Site Profile reference inventory is incomplete")
    if current["input_errors"]:
        raise SystemExit("Required literal imports are missing or unsafe")


if __name__ == "__main__":
    main()

