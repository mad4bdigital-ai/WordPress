#!/usr/bin/env python3
"""Verify a built plugin release ZIP embeds exact identity and SHA-256 manifests.

Prevents shipping raw ZIPs that trigger BootGuard hold
(`installed_content_manifest_missing`) on WordPress sites.
"""
import argparse
import hashlib
import json
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

IDENTITY_NAME = "build-identity.json"
MANIFEST_NAME = "installed-content-manifest.json"
IDENTITY_CONTRACT = "etg.dfsb.embedded-build-identity.v1"
MANIFEST_CONTRACT = "etg.dfsb.installed-content-manifest.v1"


def fail(msg: str) -> None:
    print(f"FAIL: {msg}", file=sys.stderr)
    sys.exit(1)


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--zip", type=Path, required=True)
    ap.add_argument("--plugin", default="dynamic-filter-seo-bridge")
    ap.add_argument("--expected-git-sha", default="")
    ap.add_argument("--expected-tree-sha", default="")
    ap.add_argument("--skip-php", action="store_true")
    args = ap.parse_args()

    if not args.zip.is_file():
        fail(f"ZIP not found: {args.zip}")

    prefix = f"{args.plugin}/"
    id_path = f"{prefix}{IDENTITY_NAME}"
    mf_path = f"{prefix}{MANIFEST_NAME}"

    with zipfile.ZipFile(args.zip, "r") as zf:
        names = set(zf.namelist())
        if id_path not in names:
            fail(f"missing {id_path}")
        if mf_path not in names:
            fail(f"missing {mf_path}")

        identity = json.loads(zf.read(id_path).decode("utf-8"))
        manifest = json.loads(zf.read(mf_path).decode("utf-8"))

        if identity.get("contract") != IDENTITY_CONTRACT:
            fail(f"unexpected identity contract: {identity.get('contract')}")
        git_sha = str(identity.get("git_sha", ""))
        tree_sha = str(identity.get("tree_sha", ""))
        if not re.fullmatch(r"[0-9a-f]{40}", git_sha):
            fail(f"invalid git_sha: {git_sha}")
        if not re.fullmatch(r"[0-9a-f]{40}", tree_sha):
            fail(f"invalid tree_sha: {tree_sha}")
        if args.expected_git_sha and git_sha != args.expected_git_sha:
            fail(f"git_sha mismatch: {git_sha} != {args.expected_git_sha}")
        if args.expected_tree_sha and tree_sha != args.expected_tree_sha:
            fail(f"tree_sha mismatch: {tree_sha} != {args.expected_tree_sha}")

        if manifest.get("contract") != MANIFEST_CONTRACT or manifest.get("algorithm") != "sha256":
            fail("unexpected manifest contract or algorithm")

        expected_files = manifest.get("files")
        if not isinstance(expected_files, dict) or not expected_files:
            fail("manifest files map is empty or invalid")

        actual_files = {}
        for name in sorted(names):
            if name.endswith("/") or name in (id_path, mf_path):
                continue
            if not name.startswith(prefix):
                fail(f"unexpected entry outside {prefix}: {name}")
            rel = name[len(prefix):]
            actual_files[rel] = hashlib.sha256(zf.read(name)).hexdigest()

        if actual_files != expected_files:
            missing = sorted(set(actual_files) - set(expected_files))
            extra = sorted(set(expected_files) - set(actual_files))
            mismatched = sorted(k for k in set(actual_files) & set(expected_files)
                                if actual_files[k] != expected_files[k])
            fail(f"manifest mismatch (missing={missing[:5]}, extra={extra[:5]}, bad_sha={mismatched[:5]})")

        if not args.skip_php and shutil.which("php"):
            with tempfile.TemporaryDirectory(prefix="plugin-manifest-check-") as td:
                zf.extractall(td)
                root = Path(td) / args.plugin
                target = root / "includes/Diagnostics/BuildIdentity.php"
                if target.is_file():
                    probe = subprocess.run(
                        ["php", "-r", "exit(is_file($argv[1]) ? 0 : 3);", str(target)],
                        capture_output=True, text=True,
                    )
                    if probe.returncode == 0:
                        php_check = (
                            "$root = $argv[1];"
                            "define('ABSPATH', $root . '/');"
                            "define('DFSB_DIR', $root . '/');"
                            "require $root . '/includes/Diagnostics/BuildIdentity.php';"
                            "$r = DynamicFilterSEOBridge\\Diagnostics\\BuildIdentity::installedContentStatus();"
                            "echo json_encode($r);"
                            "exit(!empty($r['installed_content_valid']) ? 0 : 2);"
                        )
                        proc = subprocess.run(["php", "-r", php_check, str(root)], capture_output=True, text=True)
                        if proc.returncode != 0:
                            fail(f"PHP installedContentStatus failed (rc={proc.returncode}): {proc.stdout} {proc.stderr}")

    print(json.dumps({
        "status": "PASS",
        "plugin": args.plugin,
        "version": identity.get("plugin_version"),
        "git_sha": git_sha,
        "tree_sha": tree_sha,
        "files_verified": len(actual_files),
        "zip_sha256": hashlib.sha256(args.zip.read_bytes()).hexdigest(),
    }))


if __name__ == "__main__":
    main()
