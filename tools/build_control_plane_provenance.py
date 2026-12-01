#!/usr/bin/env python3
"""Deterministic, non-authorizing per-package build provenance.

Generate into the disposable package staging directory, never into Git source.
The JSON lets live diagnostics identify exactly which commit and bytes were
packaged, without granting a site operation, deployment or owner approval.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import re

CONTRACT = "mad4b.build-provenance.v1"
FILENAME = "MAD4B-BUILD-PROVENANCE.json"
PLUGIN = "mad4b-site-control-plane"
SOURCE_RE = re.compile(r"[a-f0-9]{40}\Z")
VERSION_RE = re.compile(r"[0-9]+(?:\.[0-9]+){2,}\Z")


def digest(value: bytes) -> str:
    return hashlib.sha256(value).hexdigest()


def build(plugin_dir: Path, source_sha: str) -> dict:
    if not SOURCE_RE.fullmatch(source_sha):
        raise ValueError("SOURCE_SHA_MUST_BE_EXACT_COMMIT")
    if not plugin_dir.is_dir() or plugin_dir.is_symlink() or plugin_dir.name != PLUGIN:
        raise ValueError("INVALID_PLUGIN_STAGING_ROOT")
    bootstrap = plugin_dir / (PLUGIN + ".php")
    runtime = plugin_dir / "MAD4B-RUNTIME-BUILD.txt"
    if not bootstrap.is_file() or not runtime.is_file():
        raise ValueError("PLUGIN_BOOTSTRAP_OR_RUNTIME_BUILD_MISSING")
    source = bootstrap.read_text(encoding="utf-8")
    version = re.search(r"(?m)^\s*\*\s*Version:\s*([^\s]+)", source)
    release = version.group(1) if version else ""
    if not VERSION_RE.fullmatch(release):
        raise ValueError("INVALID_NUMERIC_PLUGIN_VERSION")
    expected_release = "release=" + release
    if expected_release not in runtime.read_text(encoding="utf-8").splitlines():
        raise ValueError("BUILD_RELEASE_DIFFERS_FROM_PLUGIN_HEADER")

    files = []
    for file in sorted(plugin_dir.rglob("*")):
        if file.is_symlink():
            raise ValueError("SYMLINK_NOT_ALLOWED_IN_PACKAGE")
        if not file.is_file():
            continue
        rel = file.relative_to(plugin_dir).as_posix()
        if rel == FILENAME:
            continue
        if ".." in Path(rel).parts or rel.startswith("/"):
            raise ValueError("UNSAFE_PACKAGE_PATH")
        data = file.read_bytes()
        files.append({"path": rel, "bytes": len(data), "sha256": digest(data)})
    if not files:
        raise ValueError("EMPTY_PLUGIN_PACKAGE")
    # Canonical identity hashes the exact packaged bytes, excluding this
    # self-referential evidence file. No timestamps or environment branches.
    manifest = json.dumps(files, sort_keys=True, separators=(",", ":"), ensure_ascii=False).encode("utf-8")
    package_manifest_digest = digest(manifest)
    fingerprint = digest(
        (CONTRACT + "\n" + source_sha + "\n" + release + "\n"
         + package_manifest_digest + "\n").encode("ascii")
    )
    return {
        "contract": CONTRACT,
        "source_commit_sha": source_sha,
        "release": release,
        "build_fingerprint": fingerprint,
        "package_manifest_digest": package_manifest_digest,
        "file_count": len(files),
        "authorizing": False,
        "production_authorized": False,
    }


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--plugin-root", required=True, type=Path)
    parser.add_argument("--source-sha", required=True)
    parser.add_argument("--verify", action="store_true")
    args = parser.parse_args()
    try:
        expected = build(args.plugin_root, args.source_sha.lower())
        path = args.plugin_root / FILENAME
        if args.verify:
            actual = json.loads(path.read_text(encoding="utf-8"))
            if actual != expected:
                raise ValueError("PACKAGED_PROVENANCE_MISMATCH")
        else:
            path.write_text(json.dumps(expected, sort_keys=True, indent=2) + "\n", encoding="utf-8")
        print("MAD4B_PACKAGE_BUILD_PROVENANCE_PASS source=" + expected["source_commit_sha"])
        return 0
    except (ValueError, OSError, UnicodeError, json.JSONDecodeError) as exc:
        print("MAD4B_PACKAGE_BUILD_PROVENANCE_FAIL " + str(exc))
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
