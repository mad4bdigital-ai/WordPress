#!/usr/bin/env python3
"""CI acceptance gate enforcing zero standalone MU-plugins and CLI/REST/MCP parity."""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
MANIFEST = ROOT / "governance" / "mu-plugin-ownership-baseline.json"
REQUIRED_SURFACES = ("WP_CLI::add_command", "register_rest_route", "wp_register_ability")


def fail(msg: str) -> None:
    print(f"FAIL: {msg}", file=sys.stderr)
    sys.exit(1)


def is_thin_delegate(path: Path, expected_target_rel: str) -> bool:
    lines = path.read_text(encoding="utf-8").splitlines()
    text = "\n".join(lines)
    if len(lines) > 40:
        return False
    if "\nclass " in text or "final class " in text:
        return False
    target_suffix = expected_target_rel.replace("wp-content/plugins/", "")
    return "WP_PLUGIN_DIR" in text and "require_once" in text and target_suffix in text


def main() -> None:
    if not MANIFEST.is_file():
        fail(f"Missing manifest: {MANIFEST}")
    data = json.loads(MANIFEST.read_text(encoding="utf-8"))
    delegates: dict = data.get("canonical_plugin_delegates", {})
    admin_required = set(data.get("admin_api_required_plugins", []))
    allowlist = set(data.get("transitional_standalone_allowlist", []))
    if allowlist:
        fail(f"transitional_standalone_allowlist must be empty; found {len(allowlist)} entries")

    for mu_rel, plugin_rel in delegates.items():
        mu_path = ROOT / mu_rel
        plugin_path = ROOT / plugin_rel
        if not mu_path.is_file():
            fail(f"Missing MU loader: {mu_rel}")
        if not plugin_path.is_file():
            fail(f"Missing canonical plugin file: {plugin_rel}")
        if not is_thin_delegate(mu_path, plugin_rel):
            fail(f"MU file {mu_rel} must be a thin delegating loader referencing {plugin_rel}")
        if plugin_rel in admin_required:
            src = plugin_path.read_text(encoding="utf-8")
            for token in REQUIRED_SURFACES:
                if token not in src:
                    fail(f"Plugin file {plugin_rel} missing required admin surface: {token}")

    base_ref = None
    for ref in ("origin/master", "master"):
        rc = subprocess.run(["git", "rev-parse", "--verify", "--quiet", ref], cwd=ROOT, capture_output=True)
        if rc.returncode == 0:
            base_ref = ref
            break
    if base_ref:
        diff = subprocess.run(
            ["git", "diff", "--name-only", "--diff-filter=A", f"{base_ref}...HEAD", "--", "wp-content/mu-plugins/*.php", "wp-content/mu-plugins/**/*.php"],
            cwd=ROOT,
            capture_output=True,
            text=True,
            check=True,
        )
        for rel in [ln.strip() for ln in diff.stdout.splitlines() if ln.strip()]:
            if rel in delegates:
                continue
            p = ROOT / rel
            if not p.is_file():
                continue
            txt = p.read_text(encoding="utf-8")
            if "WP_PLUGIN_DIR" in txt and "require_once" in txt and len(txt.splitlines()) <= 40:
                continue
            fail(f"New standalone MU-plugin outside wp-content/plugins/: {rel}")

    pkg_mu_checked = 0
    if base_ref:
        import hashlib
        pkg_diff = subprocess.run(
            ["git", "diff", "--name-only", "--diff-filter=AM", f"{base_ref}...HEAD", "--", "packages/*/mu-plugins/**/*.php"],
            cwd=ROOT,
            capture_output=True,
            text=True,
            check=True,
        )
        plan_path = ROOT / "wp-content/plugins/mad4b-commerce/runtime-phases/provider-plan.json"
        provider_plan = json.loads(plan_path.read_text(encoding="utf-8")).get("provider_sha256", {}) if plan_path.is_file() else {}
        for rel in [ln.strip() for ln in pkg_diff.stdout.splitlines() if ln.strip()]:
            pkg_mu_checked += 1
            src = ROOT / rel
            if not src.is_file():
                continue
            prefix = "packages/mad4b-shared-product-core/mu-plugins/shared-product-core/"
            if rel.startswith(prefix):
                sub = rel[len(prefix):]
                plugin_mirror = ROOT / "wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core" / sub
                if not plugin_mirror.is_file():
                    fail(f"Packaged MU-plugin {rel} missing localized plugin mirror: {plugin_mirror.relative_to(ROOT)}")
                src_sha = hashlib.sha256(src.read_bytes()).hexdigest()
                mir_sha = hashlib.sha256(plugin_mirror.read_bytes()).hexdigest()
                if src_sha != mir_sha:
                    fail(f"MU-plugin/plugin-package drift for {sub}: mu-plugins={src_sha[:12]} != plugin-mirror={mir_sha[:12]}")
                if sub in provider_plan and provider_plan[sub] != mir_sha:
                    fail(f"Provider plan fingerprint drift for {sub}: plan={provider_plan[sub][:12]} != plugin-mirror={mir_sha[:12]}")

    if pkg_mu_checked > 0:
        snap = subprocess.run(
            [sys.executable, str(ROOT / "packages/mad4b-shared-product-core/tests/verify-snapshot.py")],
            cwd=ROOT,
            capture_output=True,
            text=True,
        )
        if snap.returncode != 0:
            fail(f"Packaged MU-plugin snapshot drift: {(snap.stderr or snap.stdout).strip()}")
        phase = subprocess.run(
            ["php", str(ROOT / "tests/mad4b-presentation-projection-native-hermetic.php"), "phase-plan-source"],
            cwd=ROOT,
            capture_output=True,
            text=True,
        )
        if phase.returncode != 0:
            fail(f"Provider phase-plan drift: {(phase.stderr or phase.stdout).strip()}")

    print(f"PASS: mu-plugin ownership gate ({len(delegates)} thin delegates verified, {len(admin_required)} admin-API plugins verified, {pkg_mu_checked} packaged mu-plugin diffs localized, allowlist=0, base={base_ref or 'none'})")


if __name__ == "__main__":
    main()
