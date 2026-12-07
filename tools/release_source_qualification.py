#!/usr/bin/env python3
"""Shared, non-executing and bounded source qualification for release paths."""
from __future__ import annotations

import ast
import hashlib
import json
import subprocess
import zipfile
from pathlib import Path

CONTRACT = "mad4b.release-source-qualification.v1"
MAX_FILES = 512
MAX_BYTES = 16 * 1024 * 1024


def qualify_python_blobs(blobs):
    """Qualify iterable (path, bytes) pairs; never import or execute source."""
    rows, total = [], 0
    items = sorted(blobs, key=lambda item: item[0])
    if len(items) > MAX_FILES:
        return {"contract": CONTRACT, "state": "DEFERRED", "reason": "SOURCE_FILE_BUDGET_EXCEEDED", "files": []}
    seen = set()
    for name, raw in items:
        if name in seen:
            return {"contract": CONTRACT, "state": "FAIL", "reason": "DUPLICATE_SOURCE_PATH", "failed_file": name, "files": rows}
        seen.add(name)
        if not isinstance(raw, bytes):
            return {"contract": CONTRACT, "state": "FAIL", "reason": "SOURCE_BYTES_REQUIRED", "failed_file": name, "files": rows}
        total += len(raw)
        if total > MAX_BYTES:
            return {"contract": CONTRACT, "state": "DEFERRED", "reason": "SOURCE_BYTE_BUDGET_EXCEEDED", "files": rows}
        try:
            ast.parse(raw, filename=name)
        except (SyntaxError, UnicodeDecodeError):
            return {"contract": CONTRACT, "state": "FAIL", "reason": "SOURCE_SYNTAX_INVALID", "failed_file": name, "files": rows}
        rows.append({"path": name, "sha256": hashlib.sha256(raw).hexdigest(), "bytes": len(raw), "syntax": "PASS"})
    receipt = {"contract": CONTRACT, "state": "PASS", "file_count": len(rows), "total_bytes": total,
               "files": rows, "execution_authorized": False, "behavior_verified": False}
    receipt["receipt_sha256"] = hashlib.sha256(json.dumps(receipt, sort_keys=True, separators=(",", ":")).encode()).hexdigest()
    return receipt


def qualify_zip(archive):
    """Qualify bounded Python sources and basic archive identity safely."""
    infos = archive.infolist()
    names = [item.filename for item in infos]
    if archive.testzip() is not None:
        return {"contract": CONTRACT, "state": "FAIL", "reason": "ARCHIVE_CRC_INVALID", "files": []}
    if len({name.casefold() for name in names}) != len(names):
        return {"contract": CONTRACT, "state": "FAIL", "reason": "DUPLICATE_ARCHIVE_PATH", "files": []}
    for name in names:
        path = Path(name)
        if (not name or path.is_absolute() or '..' in path.parts or '\\' in name
                or name.startswith('/') or ':' in path.parts[0]):
            return {"contract": CONTRACT, "state": "FAIL", "reason": "UNSAFE_ARCHIVE_PATH", "failed_file": name, "files": []}
    blobs = [(name, archive.read(name)) for name in names if name.endswith('.py')]
    return qualify_python_blobs(blobs)


def qualify_zip_path(path: Path):
    try:
        with zipfile.ZipFile(path) as archive:
            result = qualify_zip(archive)
    except (OSError, zipfile.BadZipFile):
        return {"contract": CONTRACT, "state": "FAIL", "reason": "INVALID_SOURCE_ARCHIVE", "files": []}
    return result


def qualify_git_paths(repo: Path, head: str, paths):
    blobs = []
    for name in sorted(set(paths)):
        if not name.endswith('.py'):
            continue
        exists = subprocess.run(["git", "cat-file", "-e", f"{head}:{name}"], cwd=repo,
                                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0
        if exists:
            blobs.append((name, subprocess.check_output(["git", "show", f"{head}:{name}"], cwd=repo)))
    return qualify_python_blobs(blobs)
