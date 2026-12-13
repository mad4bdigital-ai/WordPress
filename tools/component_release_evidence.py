"""Verify independent WordPress plugin package evidence for the exact CI invocation.

The common verdict and component-specific tests remain required. This module
does not certify installed runtime, confer deployment authority or replace the
Control Plane distribution contract.
"""
import hashlib
import json
import re
import subprocess
import tempfile
import sys
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parent))
import plugin_release_gate as gate
from tools.verify_reconcile_package_parity import verify_exact_git_package

PACKAGE_CHECK = 'Verify changed plugin versions and package ZIPs'
PACKAGE_WORKFLOW = '.github/workflows/mad4b-plugin-version-packages.yml'
DFSB = 'dynamic-filter-seo-bridge'
DFSB_CHECK = 'DFSB neutral exact source contract'
DFSB_WORKFLOW = '.github/workflows/dfsb-neutral-source-ci.yml'


def changed_slugs(paths):
    return sorted({p.split('/')[2] for p in paths
                   if p.startswith('wp-content/plugins/') and len(p.split('/')) >= 4
                   and not p.endswith('.zip')})



def scope_observation(paths, evidence, errors, critical_mode):
    """Describe component source changes separately from distribution gates.

    A component package can be independently verified even when the common
    distribution is not required. This observation never grants authority or
    changes the existing merge/release predicates.
    """
    slugs = sorted(set(changed_slugs(paths)) | set(evidence) | set(errors))
    components = {}
    for slug in slugs:
        prefix = 'wp-content/plugins/' + slug + '/'
        files = sorted({p for p in paths if p.startswith(prefix)})
        row = evidence.get(slug, {})
        components[slug] = {
            'changed_source_files': files,
            'php_source_paths_present': any(p.endswith('.php') for p in files),
            'package_verified': row.get('package_verified') is True,
            'review_ready': row.get('ready') is True,
            'evidence_error': errors.get(slug),
        }
    return {
        'contract': 'mad4b.component-release-scope-observation.v1',
        'distribution_check_mode': critical_mode,
        'component_source_changes_present': bool(changed_slugs(paths)),
        'components': components,
        'observation_only': True,
        'affects_release_authority': False,
        'deployment_authorized': False,
    }


def exact_job(jobs, name, workflow, source):
    row = jobs.get(name, {})
    if (row.get('name') != name or row.get('workflow_path') != workflow
            or row.get('head_sha') != source or row.get('status') != 'completed'
            or row.get('conclusion') != 'success'
            or type(row.get('workflow_run_id')) is not int or row['workflow_run_id'] < 1):
        raise ValueError('missing exact successful package check: ' + name)
    return row['workflow_run_id']


def download(run_id, name, root):
    subprocess.run(['gh', 'run', 'download', str(run_id), '-n', name, '-D', str(root)],
                   check=True, timeout=180)


def unique_file(root, name):
    paths = list(root.rglob(name))
    if len(paths) != 1 or paths[0].is_symlink() or not paths[0].is_file():
        raise ValueError('missing or ambiguous artifact member: ' + name)
    return paths[0]


def record(repo, archive, slug, source, version, digest, run_id, ready):
    if not re.fullmatch(r'[a-z0-9][a-z0-9-]*', slug):
        raise ValueError('invalid plugin slug')
    if not re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', version or ''):
        raise ValueError('invalid component version')
    if not re.fullmatch(r'[0-9a-f]{64}', digest or '') or hashlib.sha256(archive.read_bytes()).hexdigest() != digest:
        raise ValueError('component ZIP digest mismatch: ' + slug)
    actual_version, _ = gate.version(source, 'wp-content/plugins/' + slug)
    if actual_version != version:
        raise ValueError('component version mismatch: ' + slug)
    parity = verify_exact_git_package(repo, archive, slug, source, dfsb_identity=(slug == DFSB))
    return {'source_commit_sha': source, 'version': version, 'archive_sha256': digest,
            'workflow_run_id': run_id, 'verified_files': parity['verified_files'],
            'package_verified': True, 'ready': bool(ready),
            'review_only': True, 'deployment_authorized': False}


def collect(repo, *, source, base, paths, dfsb_required, jobs, ready):
    """Read exact run artifacts, never infer readiness from a different plugin."""
    results = {}
    errors = {}
    slugs = changed_slugs(paths)
    if slugs:
        try:
            run_id = exact_job(jobs, PACKAGE_CHECK, PACKAGE_WORKFLOW, source)
            with tempfile.TemporaryDirectory(prefix='plugin-release-evidence-') as tmp:
                root = Path(tmp)
                download(run_id, 'mad4b-changed-plugin-packages-' + source, root)
                manifest_path = unique_file(root, 'plugin-package-manifest.json')
                manifest = json.loads(manifest_path.read_text(encoding='utf-8'))
                if (manifest.get('schema_version') != 1 or manifest.get('head') != source
                        or manifest.get('base') != base or manifest.get('passed') is not True
                        or manifest.get('failures') != []):
                    raise ValueError('plugin package manifest identity mismatch')
                rows = manifest['plugins']
                legacy = manifest.get('legacy_compatibility', [])
                all_slugs = [p['slug'] for p in rows + legacy]
                if sorted(all_slugs) != slugs:
                    raise ValueError('plugin package inventory mismatch')
                for row in legacy:
                    if (row.get('package_eligible') is not False
                            or not gate.legacy_compatibility(base, source, row['slug'])):
                        raise ValueError('invalid legacy compatibility exclusion')
                for row in rows:
                    slug, version = row['slug'], row['version']
                    try:
                        filename = f'{slug}-{version}.zip'
                        if row.get('archive') != filename:
                            raise ValueError('plugin archive name mismatch')
                        results[slug] = record(repo, unique_file(root, filename), slug, source,
                                               version, row.get('sha256'), run_id, ready)
                    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as exc:
                        errors[slug] = str(exc)
        except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as exc:
            for slug in slugs:
                results.pop(slug, None)
                errors[slug] = str(exc)
    # The DFSB source workflow builds an exact package even for tooling-only
    # repairs. Its specialized verification remains mandatory, independently
    # of whether a Control Plane distribution or a version bump is needed.
    if dfsb_required:
        try:
            if DFSB in slugs and DFSB not in results:
                raise ValueError('changed DFSB package gate not verified')
            run_id = exact_job(jobs, DFSB_CHECK, DFSB_WORKFLOW, source)
            with tempfile.TemporaryDirectory(prefix='dfsb-release-evidence-') as tmp:
                root = Path(tmp)
                download(run_id, 'dfsb-unsigned-review-' + source, root)
                build = json.loads(unique_file(root, 'build.json').read_text(encoding='utf-8'))
                if (build.get('source_sha') != source or build.get('status') != 'PASS'
                        or build.get('release_review') is not True or build.get('unsigned') is not True
                        or build.get('certified') is not False):
                    raise ValueError('DFSB exact review build identity mismatch')
                row = record(repo, unique_file(root, 'candidate.zip'), DFSB, source,
                             build.get('version'), build.get('zip_sha256'), run_id, ready)
                previous = results.get(DFSB)
                if previous and previous['archive_sha256'] != row['archive_sha256']:
                    raise ValueError('DFSB independent package builds differ')
                results[DFSB] = row
        except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as exc:
            results.pop(DFSB, None)
            errors[DFSB] = str(exc)
    return results, errors
