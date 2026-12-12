#!/usr/bin/env python3
"""Record actual runtime inputs without claiming complete environment identity.

Only allowlisted runner metadata, binary digests, PHP module names, WordPress
core (not wp-config.php or wp-content), WP-CLI and the service image ID are
captured. This observation is not proof of job success or reuse eligibility.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import platform
import re
import shutil
import stat
import subprocess
import sys

from ci_qualification_identity import canonical_digest, commit_tree, git

CONTRACT = "mad4b.ci-runtime-input-observation.v1"
RUNNER_KEYS = ("ImageOS", "ImageVersion", "RUNNER_OS", "RUNNER_ARCH")
CONTEXT_KEYS = ("GITHUB_REPOSITORY", "GITHUB_RUN_ID", "GITHUB_RUN_ATTEMPT",
                "GITHUB_JOB", "GITHUB_EVENT_NAME", "GITHUB_WORKFLOW_REF")


def file_digest(path):
    path = Path(path)
    if not path.is_file() or path.is_symlink():
        raise ValueError("regular file required")
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def core_identity(root):
    root = Path(root)
    if root.is_symlink() or not root.is_dir():
        raise ValueError("WordPress root must be a directory")
    paths = []
    for name in ("wp-admin", "wp-includes"):
        base = root / name
        if base.is_symlink() or not base.is_dir():
            raise ValueError("missing WordPress core directory")
        for current, dirs, files in os.walk(base, followlinks=False):
            current = Path(current)
            if any((current / d).is_symlink() for d in dirs):
                raise ValueError("unexpected core symlink")
            paths.extend(current / name for name in files)
    for p in root.iterdir():
        if p.name in ("index.php", "xmlrpc.php", "license.txt", "readme.html") or (
            re.fullmatch(r"wp-[a-z0-9-]+\.php", p.name)
            and not p.name.startswith("wp-config")
        ):
            paths.append(p)
    if not (root/"wp-includes/version.php").is_file() or not (root/"wp-settings.php").is_file():
        raise ValueError("incomplete WordPress core")
    rows = []
    for path in sorted(paths):
        rows.append([path.relative_to(root).as_posix(), stat.S_IMODE(path.stat().st_mode), file_digest(path)])
    return {"sha256": canonical_digest(rows), "file_count": len(rows)}


def executable(name):
    path = shutil.which(name)
    if not path:
        raise ValueError("executable unavailable: " + name)
    return file_digest(Path(path).resolve(strict=True))


def command_digest(argv):
    raw = subprocess.check_output(argv, stderr=subprocess.DEVNULL, timeout=15)
    return hashlib.sha256(raw).hexdigest()


def image_identity(container):
    if not re.fullmatch(r"[0-9a-f]{12,64}", container):
        raise ValueError("invalid service container ID")
    image = subprocess.check_output(["docker", "inspect", "--format", "{{.Image}}", container],
                                    text=True, timeout=15).strip()
    if not re.fullmatch(r"sha256:[0-9a-f]{64}", image):
        raise ValueError("invalid service image identity")
    return image.removeprefix("sha256:")


def observe(repo, source, *, wordpress=None, wpcli=None, service=None):
    tree = commit_tree(repo, source)
    if git(repo, "rev-parse", "HEAD").decode().strip() != source:
        raise ValueError("checkout does not match requested commit")
    if bool(wordpress) != bool(wpcli):
        raise ValueError("WordPress core and WP-CLI must be recorded together")
    runner = {key: os.environ.get(key, "") for key in RUNNER_KEYS}
    inputs = {
        "runner_metadata": canonical_digest(runner),
        "platform": canonical_digest([platform.system(), platform.release(), platform.machine()]),
        "python_binary": file_digest(Path(sys.executable).resolve(strict=True)),
        "python_version": canonical_digest(sys.version),
        "git_binary": executable("git"),
        "bash_binary": executable("bash"),
    }
    if Path("/etc/os-release").exists():
        inputs["os_release"] = file_digest(Path("/etc/os-release").resolve(strict=True))
    details = {"runner": runner}
    if wordpress:
        core = core_identity(wordpress)
        details["wordpress_core_files"] = core["file_count"]
        inputs["wordpress_core"] = core["sha256"]
        inputs["wpcli_phar"] = file_digest(wpcli)
        inputs["php_binary"] = executable("php")
        inputs["php_version"] = command_digest(["php", "-v"])
        inputs["php_modules"] = command_digest(["php", "-m"])
    if service:
        inputs["service_image"] = image_identity(service)
    return {
        "contract": CONTRACT, "source": source, "source_tree": tree,
        "context": {key: os.environ.get(key, "") for key in CONTEXT_KEYS},
        "inputs": inputs, "input_digest": canonical_digest(inputs), "details": details,
        "unknown_inputs": ["runner_full_image_digest", "shared_libraries_and_extension_binaries",
                           "action_implementation_and_transitive_network_inputs",
                           "test_state_and_execution_completion"],
        "runtime_evidence_verified": False, "reuse_authorized": False,
        "skip_authorized": False, "release_authorized": False,
    }


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--repo", type=Path, default=Path("."))
    p.add_argument("--source", required=True)
    p.add_argument("--wordpress", type=Path)
    p.add_argument("--wpcli", type=Path)
    p.add_argument("--service-container")
    p.add_argument("--output", type=Path, required=True)
    a = p.parse_args()
    r = observe(a.repo, a.source, wordpress=a.wordpress, wpcli=a.wpcli, service=a.service_container)
    a.output.write_text(json.dumps(r, indent=2, sort_keys=True) + "\n")
    print("Runtime input observation:", r["input_digest"], "inputs:", len(r["inputs"]))


if __name__ == "__main__":
    main()
