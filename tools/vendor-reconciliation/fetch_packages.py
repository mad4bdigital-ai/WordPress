#!/usr/bin/env python3
"""Fetch official WordPress.org ZIPs into isolated staging, verify and compare.

Security: WordPress.org only, fixed slug URL, bounded downloads, ZIP traversal
protection, no extraction, no execution, no installation or deployment.
"""
import argparse
import hashlib
import json
import pathlib
import re
import urllib.request
import zipfile

from reconcile import read_manifest, latest, VERSION, key

MAX_BYTES = 80 * 1024 * 1024
MAX_ENTRIES = 20000
MAX_UNCOMPRESSED = 350 * 1024 * 1024
SLUG = re.compile(r"^[a-z0-9-]+$")


def fetch_zip(slug, version, destination, opener=urllib.request.urlopen):
    if not SLUG.fullmatch(slug) or not VERSION.fullmatch(version):
        raise ValueError("unsafe package identifier")
    url = f"https://downloads.wordpress.org/plugin/{slug}.{version}.zip"
    request = urllib.request.Request(url, headers={"User-Agent": "MAD4B-vendor-reconciler/1.0"})
    digest = hashlib.sha256()
    size = 0
    destination.parent.mkdir(parents=True, exist_ok=True)
    try:
        with opener(request, timeout=45) as response, destination.open("wb") as out:
            if response.geturl() != url:
                raise ValueError("unexpected package redirect")
            while True:
                block = response.read(1024 * 1024)
                if not block:
                    break
                size += len(block)
                if size > MAX_BYTES:
                    raise ValueError("package exceeds size limit")
                digest.update(block)
                out.write(block)
        with zipfile.ZipFile(destination) as archive:
            entries = archive.infolist()
            if len(entries) > MAX_ENTRIES:
                raise ValueError("too many ZIP entries")
            total = 0
            files = {}
            seen_paths = set()
            for info in entries:
                path = pathlib.PurePosixPath(info.filename)
                if (path.is_absolute() or ".." in path.parts or "\\" in info.filename
                        or not path.parts or path.parts[0] != slug):
                    raise ValueError("unsafe ZIP entry")
                if (info.external_attr >> 16) & 0o170000 == 0o120000:
                    raise ValueError("ZIP symlink forbidden")
                if info.filename in seen_paths:
                    raise ValueError("duplicate ZIP entry")
                seen_paths.add(info.filename)
                if info.file_size > 0 and info.compress_size == 0:
                    raise ValueError("invalid ZIP compression size")
                total += info.file_size
                if total > MAX_UNCOMPRESSED:
                    raise ValueError("uncompressed size exceeds limit")
                if not info.is_dir():
                    with archive.open(info) as member:
                        file_hash = hashlib.sha256()
                        while chunk := member.read(1024 * 1024):
                            file_hash.update(chunk)
                        files[str(path.relative_to(slug))] = {"bytes": info.file_size, "sha256": file_hash.hexdigest()}
        return {"slug": slug, "version": version, "download_url": url,
                "sha256": digest.hexdigest(), "bytes": size, "files": files}
    except Exception:
        destination.unlink(missing_ok=True)
        raise


def compare_files(upstream, local_root):
    """Compare ZIP manifest to existing repository files without altering either."""
    if local_root is None or not local_root.is_dir():
        return {"status": "local_source_not_supplied", "upstream_files": len(upstream["files"])}
    local = {}
    for path in local_root.rglob("*"):
        if path.is_symlink():
            raise ValueError("local symlink forbidden")
        if path.is_file():
            local[path.relative_to(local_root).as_posix()] = hashlib.sha256(path.read_bytes()).hexdigest()
    names = set(upstream["files"])
    changed = sorted(name for name in names & set(local) if upstream["files"][name]["sha256"] != local[name])
    return {"status": "compared",
            "upstream_only": sorted(names - set(local)),
            "local_only": sorted(set(local) - names),
            "common_files": len(names & set(local)),
            "changed_files": changed}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--manifest", type=pathlib.Path, default=pathlib.Path(__file__).with_name("vendor-manifest.json"))
    parser.add_argument("--directory", type=pathlib.Path, required=True)
    parser.add_argument("--local-source-root", type=pathlib.Path)
    parser.add_argument("--report", type=pathlib.Path, required=True)
    args = parser.parse_args()
    report = {"schema_version": 1, "source": "downloads.wordpress.org", "deployment": False, "packages": []}
    try:
        for item in read_manifest(args.manifest):
            slug = item["slug"]
            version = latest(slug)
            if key(version) < key(item["version"]):
                raise ValueError(f"upstream version older than baseline: {slug}")
            zip_path = args.directory / f"{slug}.{version}.zip"
            artifact = fetch_zip(slug, version, zip_path)
            if not artifact["files"]:
                raise ValueError(f"empty upstream package: {slug}")
            local = args.local_source_root / slug if args.local_source_root else None
            comparison = compare_files(artifact, local)
            report["packages"].append({k: v for k, v in artifact.items() if k != "files"} |
                                      {"comparison": comparison, "verification": "sha256_recorded_zip_structure_checked",
                                       "upstream_signature_verified": False,
                                       "approved_for_deployment": False})
    except Exception as exc:
        report["error"] = str(exc)
        report["fail_closed"] = True
        args.report.parent.mkdir(parents=True, exist_ok=True)
        args.report.write_text(json.dumps(report, indent=2) + "\n")
        return 2
    args.report.parent.mkdir(parents=True, exist_ok=True)
    args.report.write_text(json.dumps(report, indent=2) + "\n")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
