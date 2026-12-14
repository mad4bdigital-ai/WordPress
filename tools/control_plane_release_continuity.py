"""Observe unpublished Control Plane source changes without granting release authority."""
import hashlib
import json
import re
import subprocess
import tempfile
from pathlib import Path

TAG = "mad4b-site-control-plane-update-channel"
PREFIX = "mad4b-site-control-plane-update-"
POINTER = PREFIX + "pointer.json"
LEGACY = "mad4b-site-control-plane-update.json"
SHA = re.compile(r"[0-9a-f]{40}")
DIGEST = re.compile(r"[0-9a-f]{64}")


def published_source(repository, fetch):
    pointer = json.loads(fetch(POINTER))
    source = pointer.get("source_commit_sha", "")
    if not isinstance(source, str) or not SHA.fullmatch(source):
        raise ValueError("invalid published source")
    name = PREFIX + source + ".json"
    if pointer.get("contract") != "mad4b.control-plane-update-pointer.v1" or pointer.get("manifest_asset") != name:
        raise ValueError("invalid pointer contract")
    raw = fetch(name)
    if hashlib.sha256(raw).hexdigest() != pointer.get("manifest_sha256"):
        raise ValueError("immutable manifest digest mismatch")
    if fetch(LEGACY) != raw:
        raise ValueError("stable manifests disagree")
    manifest = json.loads(raw)
    if manifest.get("contract") != "mad4b.control-plane-update-channel.v1":
        raise ValueError("invalid manifest contract")
    for document in (pointer, manifest):
        if document.get("repository") != repository or document.get("release_tag") != TAG:
            raise ValueError("publication repository mismatch")
        if document.get("source_commit_sha") != source:
            raise ValueError("publication source mismatch")
        for flag in ("release_verdict_success", "release_root_trust_verified", "published_from_master"):
            if document.get(flag) is not True:
                raise ValueError("unverified publication")
    if type(pointer.get("release_verdict_run_id")) is not int or pointer["release_verdict_run_id"] <= 0:
        raise ValueError("invalid verdict identity")
    if manifest.get("release_verdict_run_id") != pointer["release_verdict_run_id"]:
        raise ValueError("verdict identity mismatch")
    archive = "mad4b-site-control-plane-" + source + ".zip"
    if manifest.get("package_url") != f"https://github.com/{repository}/releases/download/{TAG}/{archive}":
        raise ValueError("package URL mismatch")
    digest = manifest.get("archive_sha256", "")
    if not isinstance(digest, str) or not DIGEST.fullmatch(digest):
        raise ValueError("invalid package digest")
    package = fetch(archive)
    if type(manifest.get("size_bytes")) is not int or len(package) != manifest["size_bytes"] or hashlib.sha256(package).hexdigest() != digest:
        raise ValueError("published archive mismatch")
    return source


def release_debt(repository, head, fetch, git):
    """Unknown or incomplete publication requires full qualification."""
    try:
        source = published_source(repository, fetch)
        if not SHA.fullmatch(head):
            raise ValueError("invalid head")
        git("merge-base", "--is-ancestor", source, head)
        paths = git("diff", "--no-renames", "--name-only", "-z", source, head)
        return {"published_source": source, "paths": sorted(set(filter(None, paths.split("\0")))), "force_full": False}
    except (OSError, ValueError, TypeError, AttributeError, subprocess.SubprocessError):
        return {"published_source": None, "paths": [], "force_full": True}


def observe(repository, head):
    with tempfile.TemporaryDirectory(prefix="mad4b-release-continuity-") as directory:
        root = Path(directory)
        def fetch(name):
            subprocess.run(["gh", "release", "download", TAG, "--repo", repository, "--pattern", name, "--dir", directory], check=True, stdout=subprocess.DEVNULL, timeout=120)
            return (root / name).read_bytes()
        def git(*args):
            return subprocess.check_output(["git", *args], text=True, timeout=120)
        return release_debt(repository, head, fetch, git)
