#!/usr/bin/env python3
"""Blocking preventive CI gate for MAD4B control planes and capability modules.

Prevents future PRs from introducing new operational/admin control planes or
capability bridges with:
  1. Missing operational surfaces (CLI / REST / WP Abilities / dry_run)
  2. Missing or permissive (`__return_true`) permission_callback on REST/Abilities
  3. Missing `is_readable`/`file_exists` guard in the parent plugin bootstrap
  4. Missing hermetic test coverage for full control planes
  5. Regressions in JSF destination-activation sync or taxonomy ancestor closure
"""
import argparse
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def discover_modules(root: Path) -> dict:
    plugins_dir = root / "wp-content" / "plugins"
    full_controls = sorted(plugins_dir.glob("mad4b-*/**/*-control-v*.php"))
    bridges = sorted(plugins_dir.glob("mad4b-*/**/*-control-bridge.php"))
    abilities = sorted(plugins_dir.glob("mad4b-*/**/*-abilities.php"))
    return {
        "full_controls": [p for p in full_controls if "/tests/" not in p.as_posix()],
        "bridges": [p for p in bridges if "/tests/" not in p.as_posix()],
        "abilities": [p for p in abilities if "/tests/" not in p.as_posix()],
    }


def parent_plugin_dir(path: Path, root: Path) -> Path:
    rel = path.relative_to(root / "wp-content" / "plugins")
    return root / "wp-content" / "plugins" / rel.parts[0]


def check_permission_safety(src: str, rel: str, errors: list) -> None:
    if "register_rest_route" in src:
        if "permission_callback" not in src:
            errors.append(f"{rel}: register_rest_route missing permission_callback")
        if re.search(r"['\"]permission_callback['\"]\s*=>\s*['\"]__return_true['\"]", src):
            errors.append(f"{rel}: permissive __return_true permission_callback forbidden on control plane")
    if "wp_register_ability(" in src:
        if "permission_callback" not in src:
            errors.append(f"{rel}: wp_register_ability missing permission_callback")
        if re.search(r"['\"]permission_callback['\"]\s*=>\s*['\"]__return_true['\"]", src):
            errors.append(f"{rel}: permissive __return_true permission_callback forbidden on WP Ability")


def check_bootstrap_guard(path: Path, root: Path, errors: list) -> None:
    pdir = parent_plugin_dir(path, root)
    main_php = pdir / f"{pdir.name}.php"
    rel = path.relative_to(root).as_posix()
    if not main_php.is_file():
        errors.append(f"{rel}: parent plugin bootstrap not found ({main_php.name})")
        return
    boot = main_php.read_text(encoding="utf-8", errors="ignore")
    if path.name not in boot:
        errors.append(f"{rel}: not wired in {main_php.relative_to(root).as_posix()}")
        return
    # Ensure direct require/include of this module is guarded with is_readable() or file_exists()
    lines = boot.splitlines()
    for idx, line in enumerate(lines):
        if path.name not in line:
            continue
        if re.search(r"\b(require|include)(_once)?\b", line):
            window = "\n".join(lines[max(0, idx - 2) : idx + 1])
            if "is_readable" not in window and "file_exists" not in window:
                errors.append(f"{rel}: direct include in {main_php.name} must be guarded with is_readable() or file_exists()")


def check_runtime_invariants(root: Path, errors: list) -> None:
    jsf = root / "wp-content" / "plugins" / "mad4b-experience" / "includes" / "mu-compat" / "mad4b-jsf-destination-activation-v1.php"
    if not jsf.is_file():
        jsf = root / "wp-content" / "mu-plugins" / "mad4b-jsf-destination-activation-v1.php"
    if not jsf.is_file():
        errors.append("missing wp-content/mu-plugins/mad4b-jsf-destination-activation-v1.php")
    else:
        s = jsf.read_text(encoding="utf-8", errors="ignore")
        for token in ("jet-smart-filters/data/terms-for-options", "destination-activation", "wpml_object_id"):
            if token not in s:
                errors.append(f"mad4b-jsf-destination-activation-v1.php missing required invariant token: {token}")

    anc = root / "wp-content" / "plugins" / "mad4b-wpml-taxonomy-parity" / "includes" / "class-mad4b-taxonomy-ancestor-closure-v1.php"
    anc_main = root / "wp-content" / "plugins" / "mad4b-wpml-taxonomy-parity" / "mad4b-wpml-taxonomy-parity.php"
    if not anc.is_file():
        errors.append("missing class-mad4b-taxonomy-ancestor-closure-v1.php")
    else:
        s = anc.read_text(encoding="utf-8", errors="ignore")
        for token in ("set_object_terms", "get_ancestors", "location_jet"):
            if token not in s:
                errors.append(f"class-mad4b-taxonomy-ancestor-closure-v1.php missing required invariant token: {token}")
    if not anc_main.is_file() or "class-mad4b-taxonomy-ancestor-closure-v1.php" not in anc_main.read_text(encoding="utf-8", errors="ignore"):
        errors.append("mad4b-wpml-taxonomy-parity.php must load class-mad4b-taxonomy-ancestor-closure-v1.php")

    tci_scanner = root / "wp-content" / "plugins" / "mad4b-site-control-plane" / "includes" / "class-mad4b-scp-tour-card-integrity.php"
    tci_trait = root / "wp-content" / "plugins" / "mad4b-site-control-plane" / "includes" / "trait-mad4b-scp-content-readiness-scanning.php"
    if not tci_scanner.is_file():
        errors.append("missing wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-tour-card-integrity.php")
    else:
        ts = tci_scanner.read_text(encoding="utf-8", errors="ignore")
        for token in (
            "MAD4B_SCP_Tour_Card_Integrity",
            "tour_card_destinations_missing",
            "tour_card_destination_unpublished",
            "tour_card_duration_missing",
            "tour_card_price_missing",
            "tour_card_query_taxonomy_drift",
        ):
            if token not in ts:
                errors.append(f"class-mad4b-scp-tour-card-integrity.php missing required alert code/token: {token}")
    if not tci_trait.is_file() or "tour_card_integrity" not in tci_trait.read_text(encoding="utf-8", errors="ignore"):
        errors.append("trait-mad4b-scp-content-readiness-scanning.php must wire tour_card_integrity scope")

    guard = root / "wp-content" / "plugins" / "mad4b-commerce" / "modules" / "commerce" / "mad4b-tour-card-integrity-guard-v1.php"
    commerce_main = root / "wp-content" / "plugins" / "mad4b-commerce" / "mad4b-commerce.php"
    if not guard.is_file():
        errors.append("missing wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-tour-card-integrity-guard-v1.php")
    else:
        gs = guard.read_text(encoding="utf-8", errors="ignore")
        for token in ("MAD4B_Tour_Card_Integrity_Guard_V1", "destination_public_status", "duration-options", "set_object_terms", "save_post_tours-and-activities"):
            if token not in gs:
                errors.append(f"mad4b-tour-card-integrity-guard-v1.php missing required invariant token: {token}")
    if not commerce_main.is_file() or "mad4b-tour-card-integrity-guard-v1.php" not in commerce_main.read_text(encoding="utf-8", errors="ignore"):
        errors.append("mad4b-commerce.php must load mad4b-tour-card-integrity-guard-v1.php")

    cat_ops = root / "wp-content" / "plugins" / "mad4b-commerce" / "modules" / "commerce" / "mad4b-catalog-operations-control-v1.php"
    if cat_ops.is_file():
        cs = cat_ops.read_text(encoding="utf-8", errors="ignore")
        for token in ("audit_tour_card_integrity", "/catalog-ops/tour-card-integrity", "mad4b/audit-tour-card-integrity", "mad4b/repair-tour-card-integrity", "tour-card-integrity"):
            if token not in cs:
                errors.append(f"mad4b-catalog-operations-control-v1.php missing required tour-card-integrity surface token: {token}")


def audit_repo(root: Path) -> dict:
    discovered = discover_modules(root)
    errors = []
    checked = []

    for path in discovered["full_controls"]:
        rel = path.relative_to(root).as_posix()
        src = path.read_text(encoding="utf-8", errors="ignore")
        surfaces = {
            "cli": "WP_CLI::add_command" in src,
            "rest": "register_rest_route" in src,
            "abilities": "wp_register_ability(" in src,
            "dry_run": "dry_run" in src,
        }
        missing = [k for k, ok in surfaces.items() if not ok]
        if missing:
            errors.append(f"{rel}: full control plane missing required surfaces: {', '.join(missing)}")
        check_permission_safety(src, rel, errors)
        check_bootstrap_guard(path, root, errors)
        # Verify plugin has at least one hermetic test
        pdir = parent_plugin_dir(path, root)
        tests_dir = pdir / "tests"
        hermetic = sorted(tests_dir.glob("*-hermetic.php")) if tests_dir.is_dir() else []
        if not hermetic:
            errors.append(f"{rel}: parent plugin {pdir.name} has no *-hermetic.php test")
        checked.append({"path": rel, "kind": "full_control", "surfaces": surfaces})

    for path in discovered["bridges"]:
        rel = path.relative_to(root).as_posix()
        src = path.read_text(encoding="utf-8", errors="ignore")
        surfaces = {
            "cli": "WP_CLI::add_command" in src,
            "rest": "register_rest_route" in src,
            "abilities": "wp_register_ability(" in src,
        }
        if sum(1 for ok in surfaces.values() if ok) < 2:
            errors.append(f"{rel}: control bridge must expose at least 2 surfaces (CLI/REST/Abilities)")
        check_permission_safety(src, rel, errors)
        check_bootstrap_guard(path, root, errors)
        checked.append({"path": rel, "kind": "control_bridge", "surfaces": surfaces})

    legacy_core_plugins = {"mad4b-site-control-plane", "mad4b-pricing-registry"}
    for path in discovered["abilities"]:
        rel = path.relative_to(root).as_posix()
        src = path.read_text(encoding="utf-8", errors="ignore")
        pdir = parent_plugin_dir(path, root)
        if pdir.name not in legacy_core_plugins:
            if "wp_register_ability(" not in src and "register_ability(" not in src:
                errors.append(f"{rel}: abilities module does not call wp_register_ability(")
            check_bootstrap_guard(path, root, errors)
        check_permission_safety(src, rel, errors)
        checked.append({"path": rel, "kind": "abilities_module", "surfaces": {"abilities": True}})

    check_runtime_invariants(root, errors)

    return {
        "contract": "mad4b.control-plane-capability-parity.v1",
        "passed": len(errors) == 0,
        "checked_modules": len(checked),
        "modules": checked,
        "error_count": len(errors),
        "errors": errors,
    }


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--root", default=str(ROOT))
    ap.add_argument("--report", default="")
    ap.add_argument("--strict", action="store_true")
    args = ap.parse_args()
    res = audit_repo(Path(args.root))
    out = json.dumps(res, indent=2)
    if args.report:
        Path(args.report).write_text(out + "\n", encoding="utf-8")
    print(out)
    return 0 if res["passed"] else 1


if __name__ == "__main__":
    raise SystemExit(main())
