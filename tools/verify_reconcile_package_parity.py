#!/usr/bin/env python3
"""Fail-closed parity for reconciliation files embedded in installable plugin ZIPs."""
import argparse
import hashlib
import json
import re
import stat
import subprocess
from pathlib import Path
import zipfile

def verify(root, archive, slug, exclude_tests=False):
    root = Path(root)
    archive = Path(archive)
    prefix = f"{slug}/"
    source_dir = root / "wp-content" / "plugins" / slug
    if not source_dir.is_dir():
        raise ValueError("SOURCE_PLUGIN_MISSING")
    def relevant(path):
        return "reconcil" in path.lower() or "company-start-reconcile" in path.lower()
    expected = {prefix + str(p.relative_to(source_dir)).replace("\\", "/"): hashlib.sha256(p.read_bytes()).hexdigest()
                for p in source_dir.rglob("*") if p.is_file() and relevant(str(p.relative_to(source_dir))) and not (exclude_tests and p.relative_to(source_dir).parts[0] == "tests")}
    if not expected:
        raise ValueError("NO_RECONCILIATION_FILES_IN_SOURCE")
    with zipfile.ZipFile(archive) as z:
        names = z.namelist()
        if len(names) != len(set(names)):
            raise ValueError("DUPLICATE_ARCHIVE_PATH")
        actual = {}
        for item in z.infolist():
            name = item.filename
            if name.startswith("/") or ".." in Path(name).parts:
                raise ValueError("UNSAFE_ARCHIVE_PATH")
            if item.is_dir() or not name.startswith(prefix) or not relevant(name[len(prefix):]):
                continue
            actual[name] = hashlib.sha256(z.read(item)).hexdigest()
    missing = sorted(set(expected) - set(actual))
    extra = sorted(set(actual) - set(expected))
    changed = sorted(k for k in expected.keys() & actual.keys() if expected[k] != actual[k])
    if missing or extra or changed:
        raise ValueError(f"RECONCILIATION_PACKAGE_DRIFT missing={missing} extra={extra} changed={changed}")
    return {"contract": "mad4b.reconcile.package-parity.v1", "slug": slug, "verified_files": len(expected), "valid": True, "write_admitted": False}

def verify_exact_git_package(root, archive, slug, head, *, candidate=False, dfsb_identity=False):
    """Compare every archived regular file to its exact Git blob.
    Candidate exclusions mirror the existing ZIP builder. Build provenance
    is the only generated member allowed and is verified separately.
    """
    if not re.fullmatch(r"[a-z0-9][a-z0-9-]*", slug) or not re.fullmatch(r"[0-9a-f]{40}", head):
        raise ValueError("EXACT_PACKAGE_SOURCE_REQUIRED")
    root=Path(root)
    def git(*args):
        return subprocess.check_output(["git","-C",str(root),*args])
    if git("rev-parse",head+"^{commit}").decode().strip()!=head:
        raise ValueError("EXACT_PACKAGE_COMMIT_REQUIRED")
    prefix="wp-content/plugins/"+slug+"/"
    expected={}
    for entry in git("ls-tree","-r","-z",head,"--",prefix).split(b"\0"):
        if not entry:continue
        meta,raw=entry.split(b"\t",1)
        mode,kind,oid=meta.decode("ascii").split()
        path=raw.decode("utf-8")
        if not path.startswith(prefix):
            raise ValueError("UNEXPECTED_GIT_SOURCE_PATH")
        rel=path[len(prefix):]
        if candidate and any(part in {".git","node_modules","tests"} for part in rel.split("/")[:-1]):
            continue
        if kind!="blob" or mode not in {"100644","100755"}:
            raise ValueError("UNSUPPORTED_PACKAGE_SOURCE_MODE:"+rel)
        expected[slug+"/"+rel]=oid
    if not expected:
        raise ValueError("EMPTY_PACKAGE_SOURCE")
    if dfsb_identity and (slug != 'dynamic-filter-seo-bridge' or candidate):
        raise ValueError('INVALID_DFSB_PACKAGE_MODE')
    identity_names = {slug+'/build-identity.json', slug+'/installed-content-manifest.json'} if dfsb_identity else set()
    if identity_names & expected.keys():
        raise ValueError('GENERATED_DFSB_IDENTITY_COLLIDES_WITH_SOURCE')
    identity_files = {}
    generated=slug+"/MAD4B-BUILD-PROVENANCE.json"
    if slug=="mad4b-site-control-plane" and generated in expected:
        raise ValueError("GENERATED_PROVENANCE_COLLIDES_WITH_SOURCE")
    actual={};provenance=None;members=set()
    with zipfile.ZipFile(archive) as z:
        for item in z.infolist():
            name=item.filename
            parts=name.rstrip("/").split("/")
            if (not name or name.startswith("/") or "\\" in name or any(part in {"",".",".."} for part in parts)
                or parts[0]!=slug or name in members or stat.S_IFMT(item.external_attr>>16)==stat.S_IFLNK):
                raise ValueError("UNSAFE_OR_DUPLICATE_PACKAGE_MEMBER:"+name)
            members.add(name)
            if item.is_dir():continue
            data=z.read(item)
            if name in identity_names:
                identity_files[name] = json.loads(data)
                continue
            if slug=="mad4b-site-control-plane" and name==generated:
                provenance=json.loads(data)
                continue
            # Repository is SHA-1 Git; hash original blob framing, not a
            # mutable working tree or the ZIP's metadata.
            actual[name]=hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
        missing=sorted(expected.keys()-actual.keys())
        extra=sorted(actual.keys()-expected.keys())
        changed=sorted(k for k in expected.keys()&actual.keys() if expected[k]!=actual[k])
        if missing or extra or changed:
            raise ValueError(f"EXACT_PACKAGE_DRIFT missing={missing} extra={extra} changed={changed}")
        if dfsb_identity:
            main = z.read(slug+'/dynamic-filter-seo-bridge.php').decode('utf-8')
            version = re.search(r'(?m)^\s*\* Version: ([^\s]+)', main)
            expected_identity = {'contract': 'etg.dfsb.embedded-build-identity.v1',
                                 'git_sha': head, 'tree_sha': git('rev-parse',head+'^{tree}').decode().strip(),
                                 'plugin_version': version.group(1) if version else None}
            if not version or identity_files.get(slug+'/build-identity.json') != expected_identity:
                raise ValueError('DFSB_BUILD_IDENTITY_MISMATCH')
            manifest = {'contract': 'etg.dfsb.installed-content-manifest.v1', 'algorithm': 'sha256',
                        'files': {name[len(slug)+1:]: hashlib.sha256(z.read(name)).hexdigest() for name in actual}}
            if identity_files.get(slug+'/installed-content-manifest.json') != manifest:
                raise ValueError('DFSB_CONTENT_MANIFEST_MISMATCH')
        if slug=="mad4b-site-control-plane":
            if not isinstance(provenance,dict) or provenance.get("source_commit_sha")!=head:
                raise ValueError("PACKAGE_PROVENANCE_SOURCE_MISMATCH")
            rows=provenance.get("package_files")
            if not isinstance(rows,list):
                raise ValueError("PACKAGE_PROVENANCE_INVENTORY_INVALID")
            declared={}
            for row in rows:
                if not isinstance(row,dict) or not isinstance(row.get("path"),str) or row["path"] in declared:
                    raise ValueError("PACKAGE_PROVENANCE_INVENTORY_INVALID")
                declared[row["path"]]=row
            if set(declared)!={k[len(slug)+1:] for k in actual}:
                raise ValueError("PACKAGE_PROVENANCE_INVENTORY_MISMATCH")
            if (provenance.get("contract") != "mad4b.build-provenance.v1"
                    or provenance.get("manifest_file_count") != len(actual)
                    or list(declared) != sorted(declared)):
                raise ValueError("PACKAGE_PROVENANCE_RUNTIME_INCOMPATIBLE")
            canonical = hashlib.sha256()
            for path, row in declared.items():
                canonical.update(f"{path}\0{row.get('bytes')}\0{row.get('sha256')}\n".encode())
            if canonical.hexdigest() != provenance.get("package_manifest_digest"):
                raise ValueError("PACKAGE_PROVENANCE_DIGEST_MISMATCH")
            for name in actual:
                data=z.read(name);row=declared[name[len(slug)+1:]]
                if row.get("bytes")!=len(data) or row.get("sha256")!=hashlib.sha256(data).hexdigest():
                    raise ValueError("PACKAGE_PROVENANCE_BYTES_MISMATCH:"+name)
    return {"contract":"mad4b.exact-plugin-package-parity.v1","slug":slug,"source_commit_sha":head,
            "verified_files":len(actual),"generated_provenance_verified":provenance is not None or dfsb_identity,
            "valid":True,"write_admitted":False}

def main():
    p = argparse.ArgumentParser()
    p.add_argument("--root", default=".")
    p.add_argument("--archive", required=True)
    p.add_argument("--slug", required=True)
    p.add_argument("--exclude-tests", action="store_true")
    p.add_argument("--exact-source-head")
    p.add_argument("--candidate", action="store_true")
    args = p.parse_args()
    try:
        if args.exact_source_head:
            result=verify_exact_git_package(args.root,args.archive,args.slug,args.exact_source_head,candidate=args.candidate)
        else:
            result=verify(args.root,args.archive,args.slug,args.exclude_tests)
        print(json.dumps(result, sort_keys=True))
    except (ValueError, OSError, zipfile.BadZipFile) as exc:
        print(json.dumps({"valid": False, "error": str(exc), "write_admitted": False}))
        raise SystemExit(2)

if __name__ == "__main__":
    main()
