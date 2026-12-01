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
import os
import stat
import tempfile
import zipfile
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
        if ".." in rel or "\\" in rel or rel.startswith("/") or "\0" in rel or "\n" in rel:
            raise ValueError("UNSAFE_PACKAGE_PATH")
        data = file.read_bytes()
        files.append({"path": rel, "bytes": len(data), "sha256": digest(data)})
    if not files:
        raise ValueError("EMPTY_PLUGIN_PACKAGE")
    # Canonical identity hashes the exact packaged bytes, excluding this
    # self-referential evidence file. No timestamps or environment branches.
    # Match the WordPress observer\'s byte-level contract exactly.
    manifest = b"".join(sorted(
        f"{row['path']}\0{row['bytes']}\0{row['sha256']}\n".encode("utf-8")
        for row in files
    ))
    package_manifest_digest = digest(manifest)
    fingerprint = digest(
        (CONTRACT + "\n" + source_sha + "\n" + release + "\n"
         + package_manifest_digest + "\n").encode("ascii")
    )
    return {
        "contract": CONTRACT,
        "source_commit_sha": source_sha,
        "release": release,
        "control_plane_version": release,
        "artifact_identity": PLUGIN + "-" + release + "-" + source_sha,
        "package_files": files,
        "build_fingerprint": fingerprint,
        "package_manifest_digest": package_manifest_digest,
        "file_count": len(files),
        "authorizing": False,
        "production_authorized": False,
    }


def restore_missing(plugin_dir: Path, archive: Path, source_sha: str,
                    expected_sha256: str, apply: bool = False) -> dict:
    """Restore only the original manifest from a separately trusted exact ZIP.

    The expected archive hash and source must come from an independent trusted
    release record, never from the untrusted installed files. No extraction,
    package installation, grants, or update checkpoint changes are performed.
    """
    if (not isinstance(expected_sha256, str)
            or not re.fullmatch(r"[a-f0-9]{64}", expected_sha256)
            or not SOURCE_RE.fullmatch(source_sha)):
        raise ValueError("TRUSTED_ARTIFACT_IDENTITY_REQUIRED")
    if archive.is_symlink() or not archive.is_file():
        raise ValueError("ARTIFACT_NOT_REGULAR_FILE")
    with archive.open("rb") as stream:
        hasher = hashlib.sha256()
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            hasher.update(chunk)
        if hasher.hexdigest() != expected_sha256:
            raise ValueError("ARTIFACT_DIGEST_MISMATCH")
        stream.seek(0)
        expected = build(plugin_dir, source_sha)
        target = plugin_dir / FILENAME
        if target.exists() or target.is_symlink():
            raise ValueError("EXISTING_MANIFEST_REQUIRES_REVIEW")
        prefix = PLUGIN + "/"
        manifest_name = prefix + FILENAME
        expected_files = {prefix + row["path"]: row for row in expected["package_files"]}
        with zipfile.ZipFile(stream) as package:
            inventory = {}
            for item in package.infolist():
                name = item.filename
                if (not name.startswith(prefix) or "\\" in name
                        or any(part in ("", ".", "..") for part in name.rstrip("/").split("/"))
                        or stat.S_ISLNK(item.external_attr >> 16)):
                    raise ValueError("UNSAFE_ARTIFACT_PATH")
                if item.is_dir():
                    continue
                if name in inventory:
                    raise ValueError("DUPLICATE_ARTIFACT_PATH")
                inventory[name] = item
            if set(inventory) != set(expected_files) | {manifest_name}:
                raise ValueError("INSTALLED_ARTIFACT_INVENTORY_MISMATCH")
            if inventory[manifest_name].file_size > 16 * 1024 * 1024:
                raise ValueError("ARTIFACT_MANIFEST_TOO_LARGE")
            raw = package.read(manifest_name)
            original = json.loads(raw)
            # Accept an earlier canonical runtime-compatible manifest from the
            # trusted artifact as well: never invent its historical fingerprint.
            if (not isinstance(original, dict)
                    or original.get("contract") != CONTRACT
                    or original.get("source_commit_sha") != source_sha
                    or original.get("control_plane_version") != expected["control_plane_version"]
                    or original.get("package_manifest_digest") != expected["package_manifest_digest"]
                    or not re.fullmatch(r"[a-f0-9]{64}", str(original.get("build_fingerprint", "")))
                    or not re.fullmatch(r"mad4b-site-control-plane-[A-Za-z0-9._-]+-" + source_sha,
                                        str(original.get("artifact_identity", "")))
                    or original.get("authorizing", False) is not False
                    or original.get("production_authorized", False) is not False):
                raise ValueError("ARTIFACT_MANIFEST_CONTRACT_MISMATCH")
            records = original.get("package_files")
            if (not isinstance(records, list) or len(records) != len(expected_files)
                    or any(not isinstance(row, dict) or set(row) != {"path", "bytes", "sha256"}
                           or not isinstance(row["path"], str)
                           or type(row["bytes"]) is not int for row in records)
                    or {prefix + row["path"]: row for row in records} != expected_files):
                raise ValueError("ARTIFACT_MANIFEST_INVENTORY_MISMATCH")
            for name, row in expected_files.items():
                if inventory[name].file_size != row["bytes"]:
                    raise ValueError("ARTIFACT_FILE_SIZE_MISMATCH:" + name)
                hasher = hashlib.sha256()
                with package.open(inventory[name]) as member:
                    for chunk in iter(lambda: member.read(1024 * 1024), b""):
                        hasher.update(chunk)
                if hasher.hexdigest() != row["sha256"]:
                    raise ValueError("ARTIFACT_FILE_HASH_MISMATCH:" + name)
        # Recheck the installed inventory immediately before the only write.
        # Execute while the host's existing deployment lock is held.
        if apply:
            if build(plugin_dir, source_sha) != expected:
                raise ValueError("INSTALLED_TREE_CHANGED_DURING_RECOVERY")
            fd, tmp = tempfile.mkstemp(prefix=".mad4b-provenance-", dir=plugin_dir)
            try:
                with os.fdopen(fd, "wb") as handle:
                    handle.write(raw)
                    handle.flush()
                    os.fsync(handle.fileno())
                os.chmod(tmp, 0o644)
                # Atomic create-only: another process's manifest is never overwritten.
                os.link(tmp, target)
            finally:
                os.unlink(tmp)
        return {"contract": "mad4b.provenance-recovery.v1",
                "status": "RESTORED" if apply else "EXACT_ARTIFACT_MATCH",
                "source_commit_sha": source_sha,
                "artifact_sha256": expected_sha256,
                "verified_files": len(expected_files),
                "authorizing": False, "production_authorized": False,
                "mutation_performed": apply}


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--plugin-root", required=True, type=Path)
    parser.add_argument("--source-sha", required=True)
    parser.add_argument("--verify", action="store_true")
    parser.add_argument("--restore-from-artifact", type=Path)
    parser.add_argument("--expected-artifact-sha256")
    parser.add_argument("--apply", action="store_true",
                        help="Explicit host-side consent to restore a missing manifest only")
    args = parser.parse_args()
    try:
        if args.restore_from_artifact is not None:
            result = restore_missing(args.plugin_root, args.restore_from_artifact,
                                     args.source_sha.lower(), args.expected_artifact_sha256,
                                     args.apply)
            print(json.dumps(result, sort_keys=True))
            return 0
        if args.apply or args.expected_artifact_sha256:
            raise ValueError("ARTIFACT_RESTORE_ARGUMENTS_REQUIRED")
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
    except (ValueError, OSError, UnicodeError, json.JSONDecodeError, zipfile.BadZipFile) as exc:
        print("MAD4B_PACKAGE_BUILD_PROVENANCE_FAIL " + str(exc))
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
