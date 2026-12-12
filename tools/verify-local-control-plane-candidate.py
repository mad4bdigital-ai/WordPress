#!/usr/bin/env python3
"""Offline exact Git-to-package verification; never deployment authorization."""
import argparse
import hashlib
import io
import json
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import tarfile
import zipfile

PLUGIN = 'wp-content/plugins/mad4b-site-control-plane'
WRAPPER = 'mad4b-site-control-plane/'
PROVENANCE = 'MAD4B-BUILD-PROVENANCE.json'
MAX_BYTES = 512 * 1024 * 1024
MAX_FILES = 5000

def digest(raw):
    return hashlib.sha256(raw).hexdigest()

def need(condition, message):
    if not condition:
        raise ValueError(message)

def safe_name(name):
    p = PurePosixPath(name)
    return bool(name) and not p.is_absolute() and '..' not in p.parts and p.as_posix() == name and '\\' not in name

def verify(repo, sha, archive, archive_sha, adapter_version, adapter_sha):
    need(re.fullmatch('[0-9a-f]{40}', sha), 'exact_commit_required')
    need(re.fullmatch('[0-9a-f]{64}', archive_sha), 'exact_archive_digest_required')
    need(re.fullmatch('[0-9a-f]{64}', adapter_sha), 'exact_adapter_digest_required')
    need(bool(re.fullmatch('[A-Za-z0-9._+-]{1,64}', adapter_version)), 'adapter_version_invalid')
    def git(*args):
        return subprocess.check_output(['git', '-C', str(repo), *args], timeout=60)
    need(git('cat-file', '-t', sha).strip() == b'commit', 'not_a_commit')
    need(archive.is_file() and not archive.is_symlink(), 'archive_not_regular')
    need(0 < archive.stat().st_size <= MAX_BYTES, 'archive_size_invalid')
    raw = archive.read_bytes()
    need(digest(raw) == archive_sha, 'archive_sha256_mismatch')
    source = {}
    git_bytes = git('archive', '--format=tar', sha, PLUGIN)
    need(len(git_bytes) <= MAX_BYTES, 'git_archive_too_large')
    with tarfile.open(fileobj=io.BytesIO(git_bytes), mode='r:') as tree:
        for entry in tree:
            if entry.isdir():
                continue
            need(entry.name.startswith(PLUGIN + '/'), 'unexpected_git_path')
            rel = entry.name[len(PLUGIN)+1:]
            if rel.startswith('tests/') or rel == PROVENANCE:
                continue
            need(entry.isfile() and safe_name(rel) and not rel.lower().endswith('.bak'), 'unsafe_git_entry')
            need(rel not in source and len(source) < MAX_FILES, 'duplicate_or_excess_git_entries')
            data = tree.extractfile(entry).read()
            source[rel] = (len(data), digest(data))
    main = git('show', sha + ':' + PLUGIN + '/mad4b-site-control-plane.php').decode('utf-8')
    version = re.search(r'^\s*\* Version:\s*(\S+)', main, re.M)
    need(version is not None, 'source_version_missing')
    version = version.group(1)
    entries = [{'path': k, 'bytes': v[0], 'sha256': v[1]} for k,v in sorted(source.items())]
    manifest = digest(''.join(f"{e['path']}\0{e['bytes']}\0{e['sha256']}\n" for e in entries).encode())
    fingerprint = digest(f'mad4b.build-fingerprint.v1\n{version}\n{sha}\n{manifest}\n{adapter_version}\n{adapter_sha}\n'.encode())
    with zipfile.ZipFile(io.BytesIO(raw)) as z:
        files = z.infolist()
        need(len(files) <= MAX_FILES + 1, 'archive_file_count_exceeded')
        need(sum(x.file_size for x in files) <= MAX_BYTES, 'archive_expansion_exceeded')
        names = [x.filename for x in files]
        need(len(names) == len(set(names)), 'duplicate_zip_entries')
        need(set(names) == {WRAPPER+k for k in source} | {WRAPPER+PROVENANCE}, 'archive_inventory_mismatch')
        for x in files:
            need(stat.S_ISREG(x.external_attr >> 16) and x.compress_type == zipfile.ZIP_STORED, 'noncanonical_zip_entry')
            rel = x.filename[len(WRAPPER):]
            if rel != PROVENANCE:
                need((x.file_size, digest(z.read(x))) == source[rel], 'git_blob_mismatch:' + rel)
        prov = json.loads(z.read(WRAPPER+PROVENANCE))
        expected = {'contract':'mad4b.build-provenance.v1','control_plane_version':version,
                    'source_commit_sha':sha,'build_fingerprint':fingerprint,
                    'package_manifest_digest':manifest,'mcp_adapter_version':adapter_version,
                    'mcp_adapter_sha256':adapter_sha,'package_files':entries,
                    'manifest_file_count':len(entries),'archive_file_count':len(entries)+1,
                    'manifest_excluded_files':[PROVENANCE],'manifest_excludes_self':True}
        need(all(prov.get(k) == v for k,v in expected.items()), 'provenance_mismatch')
    return {'contract':'mad4b.local-source-verification.v1',
            'provider':'exact_git_archive','source_verified':True,
            'source_commit_sha':sha,'archive_sha256':archive_sha,
            'package_manifest_digest':manifest,'build_fingerprint':fingerprint,
            'matched_files':len(entries),'host_signature_required_for_this_observation':False,
            'adapter_identity_verified_against_expected':True,'adapter_archive_verified':False,
            'authorizing':False,'deployment_authorized':False,'release_certified':False}

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, required=True)
    p.add_argument('--commit', required=True)
    p.add_argument('--archive', type=Path, required=True)
    p.add_argument('--archive-sha256', required=True)
    p.add_argument('--adapter-version', required=True)
    p.add_argument('--adapter-sha256', required=True)
    a = p.parse_args()
    try:
        print(json.dumps(verify(a.repo, a.commit, a.archive, a.archive_sha256, a.adapter_version, a.adapter_sha256), sort_keys=True))
    except (ValueError, OSError, subprocess.SubprocessError, zipfile.BadZipFile, tarfile.TarError, KeyError, TypeError) as exc:
        print(json.dumps({'source_verified':False,'authorizing':False,'deployment_authorized':False,'error':str(exc)}))
        return 1
    return 0

if __name__ == '__main__':
    raise SystemExit(main())
