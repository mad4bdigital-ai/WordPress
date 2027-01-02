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


def build(plugin_dir: Path, source_sha: str, *, legacy_recovery: bool = False) -> dict:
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
    if not VERSION_RE.fullmatch(release) and not (legacy_recovery and re.fullmatch(r"[0-9]+(?:\.[0-9]+){2,}-rc\.[0-9]+", release)):
        raise ValueError("INVALID_NUMERIC_PLUGIN_VERSION")
    expected_release = "release=" + release
    runtime_stamp = runtime.read_text(encoding="utf-8")
    if legacy_recovery:
        runtime_stamp = runtime_stamp.replace("\\n", "\n")
    if expected_release not in runtime_stamp.splitlines():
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
    # The MU loader streams rows in order. Path objects compare components,
    # so "tests/a/file" can incorrectly precede "tests/a-unit.php".
    files.sort(key=lambda row: row["path"].encode("utf-8"))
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
        "manifest_file_count": len(files),
        "authorizing": False,
        "production_authorized": False,
    }


def append_package_provenance(archive: Path, source_sha: str) -> None:
    """Seal a newly built SCP ZIP from its archived bytes, never the checkout."""
    with tempfile.TemporaryDirectory() as tmp, zipfile.ZipFile(archive, "a") as z:
        root = Path(tmp) / PLUGIN
        for entry in z.infolist():
            parts = entry.filename.split("/")
            if (len(parts) < 2 or parts[0] != PLUGIN or "\\" in entry.filename
                    or any(p in ("", ".", "..") for p in parts)
                    or stat.S_ISLNK(entry.external_attr >> 16)
                    or entry.filename == PLUGIN + "/" + FILENAME):
                raise ValueError("INVALID_CONTROL_PLANE_PACKAGE_ENTRY")
            target = root.joinpath(*parts[1:])
            target.parent.mkdir(parents=True, exist_ok=True)
            with target.open("xb") as out:
                out.write(z.read(entry))
        data = build(root, source_sha)
        z.writestr(PLUGIN + "/" + FILENAME, json.dumps(data, sort_keys=True, indent=2) + "\n",
                   compress_type=zipfile.ZIP_DEFLATED)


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
        expected = build(plugin_dir, source_sha, legacy_recovery=True)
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
            if build(plugin_dir, source_sha, legacy_recovery=True) != expected:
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
                "build_fingerprint": original["build_fingerprint"],
                "package_manifest_digest": original["package_manifest_digest"],
                "artifact_identity": original["artifact_identity"],
                "verified_files": len(expected_files),
                "authorizing": False, "production_authorized": False,
                "mutation_performed": apply}


def reconcile_from_catalog(plugin_dir: Path, catalog: Path, apply: bool = False) -> dict:
    """Select an exact package from an explicitly trusted host-maintained catalog.

    A catalog must be provisioned independently of the installed plugin. A receipt
    adjacent to an arbitrary ZIP is not, by itself, a trusted catalog entry.
    The caller holds the deployment lock for apply; this function grants no authority.
    """
    if catalog.is_symlink() or not catalog.is_file():
        raise ValueError("TRUSTED_CATALOG_REQUIRED")
    data = json.loads(catalog.read_text(encoding="utf-8"))
    if (not isinstance(data, dict)
            or data.get("contract") != "mad4b.trusted-provenance-artifacts.v1"
            or not isinstance(data.get("artifacts"), list)):
        raise ValueError("TRUSTED_CATALOG_INVALID")
    if not plugin_dir.is_dir() or plugin_dir.is_symlink() or plugin_dir.name != PLUGIN:
        raise ValueError("INVALID_PLUGIN_STAGING_ROOT")
    target = plugin_dir / FILENAME
    if target.exists() or target.is_symlink():
        raise ValueError("EXISTING_MANIFEST_REQUIRES_REVIEW")
    # Inventory once to filter candidates by content, not version alone.
    observed = build(plugin_dir, "0" * 40, legacy_recovery=True)
    candidates = {}
    for entry in data["artifacts"]:
        if not isinstance(entry, dict):
            raise ValueError("TRUSTED_CATALOG_ENTRY_INVALID")
        source, sha = entry.get("source_commit_sha"), entry.get("archive_sha256")
        path, version = entry.get("archive_path"), entry.get("control_plane_version")
        fingerprint, manifest = entry.get("build_fingerprint"), entry.get("package_manifest_digest")
        if (not isinstance(source, str) or not SOURCE_RE.fullmatch(source)
                or not isinstance(path, str) or not Path(path).is_absolute()
                or not isinstance(version, str)
                or any(not isinstance(v, str) or not re.fullmatch(r"[a-f0-9]{64}", v)
                       for v in (sha, fingerprint, manifest))):
            raise ValueError("TRUSTED_CATALOG_ENTRY_INVALID")
        if version == observed["control_plane_version"] and manifest == observed["package_manifest_digest"]:
            candidates.setdefault((source, sha, fingerprint, manifest), []).append(Path(path))
    if not candidates:
        return {"status": "REVIEW_REQUIRED", "reason": "NO_EXACT_TRUSTED_ARTIFACT",
                "mutation_performed": False, "authorizing": False}
    verified = {}
    for (source, sha, fingerprint, manifest), paths in candidates.items():
        for path in sorted(set(paths)):
            try:
                result = restore_missing(plugin_dir, path, source, sha)
                if result["build_fingerprint"] != fingerprint or result["package_manifest_digest"] != manifest:
                    continue
                verified.setdefault((source, fingerprint, manifest, result["artifact_identity"]),
                                    (path, sha, result))
            except (ValueError, OSError, zipfile.BadZipFile):
                continue
    if len(verified) != 1:
        return {"status": "REVIEW_REQUIRED",
                "reason": "AMBIGUOUS_TRUSTED_IDENTITY" if verified else "NO_VERIFIED_ARTIFACT",
                "matching_identities": len(verified), "mutation_performed": False,
                "authorizing": False}
    (source, _, _, _), (path, sha, result) = next(iter(verified.items()))
    if apply:
        result = restore_missing(plugin_dir, path, source, sha, True)
    return {**result, "catalog_match": "unique_exact_identity",
            "next_action": "reobserve_runtime_without_replaying_old_checkpoint"}


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--plugin-root", required=True, type=Path)
    parser.add_argument("--source-sha")
    parser.add_argument("--trusted-artifact-catalog", type=Path)
    parser.add_argument("--verify", action="store_true")
    parser.add_argument("--restore-from-artifact", type=Path)
    parser.add_argument("--expected-artifact-sha256")
    parser.add_argument("--apply", action="store_true",
                        help="Explicit host-side consent to restore a missing manifest only")
    args = parser.parse_args()
    try:
        if args.trusted_artifact_catalog is not None:
            if args.source_sha or args.restore_from_artifact or args.expected_artifact_sha256 or args.verify:
                raise ValueError("CATALOG_MODE_ARGUMENT_CONFLICT")
            result = reconcile_from_catalog(args.plugin_root, args.trusted_artifact_catalog, args.apply)
            print(json.dumps(result, sort_keys=True))
            return 0 if result["status"] != "REVIEW_REQUIRED" else 3
        if not args.source_sha:
            raise ValueError("SOURCE_SHA_MUST_BE_EXACT_COMMIT")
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
