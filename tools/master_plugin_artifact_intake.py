#!/usr/bin/env python3
"""Inspect an original GitHub changed-plugin artifact without deploying anything.

The operator supplies the independently retrieved Actions artifact digest and
exact source commit. This tool does not attest the workflow or authorize a
target. It reuses the existing immutable Git package verifier.
"""
import argparse
import hashlib
import io
import json
import re
import subprocess
import tempfile
import zipfile
from pathlib import Path
from plugin_release_gate import version_from, historical_parts
from verify_reconcile_package_parity import verify_exact_git_package


def require(ok, reason):
    if not ok:
        raise ValueError(reason)


def sha(data):
    return hashlib.sha256(data).hexdigest()


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, 'DUPLICATE_MANIFEST_KEY')
        result[key] = value
    return result


def inspect(repo, artifact, digest, source, installed):
    repo, artifact = Path(repo), Path(artifact)
    def git(*args):
        return subprocess.check_output(['git', '-C', str(repo), *args]).decode().strip()
    require(re.fullmatch('[a-f0-9]{40}', source), 'EXACT_SOURCE_REQUIRED')
    require(git('rev-parse', source+'^{commit}') == source, 'SOURCE_MISMATCH')
    master = git('rev-parse', 'refs/remotes/origin/master^{commit}')
    require(subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', source, master]).returncode == 0,
            'SOURCE_NOT_IN_OBSERVED_MASTER')
    require(not artifact.is_symlink() and artifact.is_file() and re.fullmatch('[a-f0-9]{64}', digest),
            'ARTIFACT_IDENTITY_REQUIRED')
    data = artifact.read_bytes()
    require(sha(data) == digest, 'OUTER_ARTIFACT_DIGEST_MISMATCH')
    require(isinstance(installed, dict) and all(isinstance(k, str) and isinstance(v, str) for k,v in installed.items()),
            'INVALID_INSTALLED_VERSIONS')
    rows = []
    with zipfile.ZipFile(io.BytesIO(data)) as outer:
        names = outer.namelist()
        require(len(names) == len(set(names)), 'DUPLICATE_ARTIFACT_MEMBER')
        manifest = json.loads(outer.read('plugin-package-manifest.json'), object_pairs_hook=unique_object)
        require(manifest.get('schema_version') == 1 and manifest.get('head') == source
                and manifest.get('passed') is True and manifest.get('failures') == [],
                'RELEASE_MANIFEST_NOT_EXACT_PASS')
        require(isinstance(manifest.get('plugins'), list), 'INVALID_PACKAGE_ROWS')
        seen = set()
        for row in manifest['plugins']:
            slug, version = row['slug'], row['version']
            require(re.fullmatch('[a-z0-9][a-z0-9-]*', slug) and slug not in seen,
                    'INVALID_OR_DUPLICATE_SLUG')
            seen.add(slug)
            require(re.fullmatch(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)', version),
                    'NON_NUMERIC_PACKAGE_VERSION')
            filename = slug+'-'+version+'.zip'
            require(row.get('archive') == filename, 'PACKAGE_FILENAME_MISMATCH')
            raw = outer.read('plugins/'+filename)
            require(sha(raw) == row.get('sha256'), 'INNER_PACKAGE_DIGEST_MISMATCH')
            prefix = 'wp-content/plugins/'+slug
            entry = row['main_file']
            require(re.fullmatch(re.escape(prefix)+r'/[A-Za-z0-9_.-]+\.php', entry),
                    'INVALID_PLUGIN_ENTRY')
            entry_source = git('show', source+':'+entry)
            require(re.search(r'(?im)^\s*\*?\s*Plugin Name:', entry_source)
                    and version_from(entry_source) == version, 'ENTRY_VERSION_MISMATCH')
            with tempfile.TemporaryDirectory(prefix='master-package-parity-') as tmp:
                package = Path(tmp)/filename
                package.write_bytes(raw)
                parity = verify_exact_git_package(repo, package, slug, source,
                          dfsb_identity=(slug=='dynamic-filter-seo-bridge'))
            current = installed.get(slug)
            current_parts = historical_parts(current)
            target_parts = historical_parts(version)
            if git('rev-parse', source+':'+prefix) != git('rev-parse', master+':'+prefix):
                state = 'MASTER_PLUGIN_SOURCE_CHANGED'
            elif row.get('review_only') is True:
                state = 'REVIEW_ONLY_PACKAGE'
            elif current is None:
                state = 'INSTALLED_VERSION_NOT_OBSERVED'
            elif current_parts is None or current != '.'.join(map(str,current_parts)):
                state = 'INSTALLED_VERSION_REVIEW_REQUIRED'
            elif current_parts > target_parts:
                state = 'DOWNGRADE_REFUSED'
            elif current_parts == target_parts:
                state = 'VERSION_MATCH_FILE_READBACK_REQUIRED'
            else:
                state = 'NEWER_EXACT_PACKAGE_OBSERVED'
            rows.append({'slug':slug,'version':version,'installed_version':current,
                         'archive':filename,'sha256':sha(raw),'verified_files':parity['verified_files'],
                         'state':state,'install_authorized':False})
    return {'contract':'mad4b.master-plugin-artifact-intake.v1','source_sha':source,
            'observed_master_sha':master,'artifact_sha256':digest,'packages':rows,
            'workflow_attestation_verified':False,'target_identity_verified':False,
            'mutation_performed':False,'authorizing':False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', default='.')
    p.add_argument('--artifact', required=True)
    p.add_argument('--artifact-sha256', required=True)
    p.add_argument('--source', required=True)
    p.add_argument('--installed-versions-json', default='{}')
    a = p.parse_args()
    print(json.dumps(inspect(a.repo,a.artifact,a.artifact_sha256,a.source,
                             json.loads(a.installed_versions_json,object_pairs_hook=unique_object)),indent=2))


if __name__ == '__main__':
    main()
