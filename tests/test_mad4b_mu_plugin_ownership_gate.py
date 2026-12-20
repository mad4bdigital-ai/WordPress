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

    print(f"PASS: mu-plugin ownership gate ({len(delegates)} thin delegates verified, {len(admin_required)} admin-API plugins verified, allowlist=0, base={base_ref or 'none'})")


if __name__ == "__main__":
    main()
