#!/usr/bin/env python3
"""Bridge the original Master ZIP to the existing cross-plugin review, not an installer."""
import argparse
import hashlib
import importlib.util
import json
import re
import subprocess
import shutil
import tempfile
from pathlib import Path
import zipfile

from tools.independent_component_handoff import bind, header, _bind_snapshot
from tools.component_release_evidence import PACKAGE_CHECK, download, unique_file

REVIEW = Path(__file__).with_name('mad4b-cross-plugin-certification-review.py')
spec = importlib.util.spec_from_file_location('cross_plugin_certification_review', REVIEW)
review = importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)


def prepare(repo, registry, package, verdict, *, slug, source, master, version, verdict_digest):
    package, verdict, registry = Path(package), Path(verdict), Path(registry)
    if any(p.is_symlink() or not p.is_file() for p in (package, verdict, registry)):
        raise ValueError('regular review inputs required')
    if not 0 < package.stat().st_size <= review.MAX_COMPRESSED:
        raise ValueError('invalid archive byte budget')
    # Candidate values remain untrusted until the common reviewer independently binds them.
    verdict_row = json.loads(Path(verdict).read_text())['component_release_evidence'][slug]
    archive_digest = hashlib.sha256(package.read_bytes()).hexdigest()
    doc = json.loads(Path(registry).read_text())
    rows = [x for x in doc.get('sources', []) if x.get('id') == slug]
    if doc.get('contract') != 'mad4b.cross-plugin-sources.v1' or len(rows) != 1:
        raise ValueError('exact source registry row required')
    row = rows[0]
    identity = header(repo, source, slug)
    expected = {
        'repository': 'mad4bdigital-ai/WordPress',
        'plugin_subdirectory': 'wp-content/plugins/' + slug,
        'plugin_file': identity['entry'].removeprefix('wp-content/plugins/'),
        'provider_id': slug,
        'review_state': 'source_reviewed_artifact_pending',
        'candidate_source_commit_sha': source,
        'candidate_artifact_version': version,
        'build_contract': 'github-master-package.v1',
        'candidate_archive_sha256': archive_digest,
        'package_certification': 'pending',
        'source_commit_sha': '', 'artifact_sha256': '', 'artifact_version': '',
        'production_promotion_attestation': '',
    }
    if any(row.get(k) != v for k, v in expected.items()):
        raise ValueError('registry identity or review state mismatch')
    with zipfile.ZipFile(package) as z:
        entries = z.infolist()
        if len(entries) > review.MAX_ENTRIES or sum(x.file_size for x in entries) > review.MAX_UNCOMPRESSED:
            raise ValueError('archive inventory exceeds review budget')
        files = [{'path': x.filename, 'sha256': hashlib.sha256(z.read(x)).hexdigest(),
                  'bytes': x.file_size} for x in z.infolist() if not x.is_dir()]
    files.sort(key=lambda x: x['path'])
    receipt = {
        'contract': 'mad4b.cross-plugin-candidate-artifact.v1',
        'status': 'OFFICIAL_MASTER_PACKAGE_PENDING_INDEPENDENT_REVIEW',
        'source_id': slug, 'repository': row['repository'], 'source_commit_sha': source,
        'plugin_subdirectory': row['plugin_subdirectory'], 'plugin_file': row['plugin_file'],
        'version': version, 'build_contract': row['build_contract'],
        'archive_sha256': archive_digest, 'archive_bytes': package.stat().st_size,
        'archive_file_count': len(files), 'source_file_count': len(files),
        'archive_manifest_sha256': hashlib.sha256(json.dumps(files, sort_keys=True,
            separators=(',', ':')).encode()).hexdigest(),
        'artifact_origin': 'github_master_package_intake',
        'repository_verdict_sha256': verdict_digest,
        'observed_master_sha': master,
        'package_workflow_run_id': verdict_row['workflow_run_id'],
        'source_blob_verification': True, 'outcome_authorizes_deployment': False,
        'production_promotion_granted': False, 'wordpress_execution_performed': False,
    }
    # Reuse the existing independent review implementation against exact original bytes.
    import tempfile
    with tempfile.TemporaryDirectory(prefix='master-component-intake-') as tmp:
        path = Path(tmp) / 'receipt.json'
        path.write_text(json.dumps(receipt))
        result = review.verify(registry, slug, package, path, official_context={
            'repo': repo, 'verdict': verdict, 'master': master, 'verdict_digest': verdict_digest})
    handoff = result['verified_master_handoff']
    return {'handoff': handoff, 'candidate_receipt': receipt, 'certification_review': result,
            'native_next_phase': 'independent_certification_review',
            'mutation_performed': False, 'deployment_authorized': False}



def provider_identity(repo, package, handoff, *, slug, source, version):
    # Project provider identity from the verified ZIP and exact Git header.
    # This is evidence for the existing release consumer, never a synthetic
    # entry in the authority-bearing certified provider registry.
    identity = header(repo, source, slug)
    plugin_file = identity['entry'].removeprefix('wp-content/plugins/')
    with zipfile.ZipFile(package) as z:
        files = {x.filename.removeprefix(slug + '/'): hashlib.sha256(z.read(x)).hexdigest()
                 for x in z.infolist() if not x.is_dir()}
    if (len(files) != handoff['verified_files']
            or not plugin_file.startswith(slug + '/')
            or plugin_file.removeprefix(slug + '/') not in files
            or hashlib.sha256(package.read_bytes()).hexdigest() != handoff['archive_sha256']):
        raise ValueError('verified provider identity mismatch')
    return {
        'contract': 'mad4b.verified-master-provider-identity.v1',
        'provider_id': slug,
        'plugin_file': plugin_file,
        'version': version,
        'archive': package.name,
        'archive_sha256': handoff['archive_sha256'],
        'archive_bytes': package.stat().st_size,
        'source_commit_sha': source,
        'source_tree_sha': handoff['source_tree_sha'],
        'declared_dependencies': identity['declared_dependencies'],
        'file_manifest_sha256': hashlib.sha256(json.dumps(
            files, sort_keys=True, separators=(',', ':')).encode()).hexdigest(),
        'file_count': len(files),
        # Match the native WordPress update planner, which hashes the
        # plugin-prefixed file map as compact unescaped UTF-8 JSON.
        'native_archive_manifest_sha256': hashlib.sha256(json.dumps(
            {slug + '/' + name: digest for name, digest in files.items()},
            sort_keys=True, separators=(',', ':'), ensure_ascii=False).encode()).hexdigest(),
        'evidence_only': True,
        'provider_certificate_issued': False,
        'authorizing': False,
    }


def prepare_all(repo, packages_dir, verdict, *, master, verdict_digest):
    return _prepare_snapshot(repo, packages_dir, verdict, master=master,
                             verdict_digest=verdict_digest, tip=master)


def _prepare_snapshot(repo, packages_dir, verdict, *, master, verdict_digest, tip):
    """Automatically reuse exact Master verdict evidence for every ordinary component.

    The verdict and origin/master must be independently retrieved by the existing
    trusted release observer. No registry pin or human re-review is needed to
    collect this evidence. It is not a provider certificate or install approval.
    Specialized package lanes retain their original verification contracts.
    """
    verdict, packages_dir = Path(verdict), Path(packages_dir)
    if verdict.is_symlink() or not verdict.is_file():
        raise ValueError('regular verdict required')
    if packages_dir.is_symlink() or not packages_dir.is_dir():
        raise ValueError('regular package directory required')
    raw = verdict.read_bytes()
    if hashlib.sha256(raw).hexdigest() != verdict_digest:
        raise ValueError('verdict digest mismatch')
    doc = json.loads(raw)
    if (doc.get('contract') != 'mad4b.repository-release-verdict.v1'
            or doc.get('owner_attestation_required_for_exact_head') is not False
            or doc.get('repository_merge_gate_ready') is not True
            or doc.get('repository_governance_ready') is not True
            or doc.get('production_authorized') is not False):
        raise ValueError('master verdict not eligible for review')
    source = doc.get('source_commit_sha', '')
    if any(not isinstance(x, str) or not re.fullmatch(r'[a-f0-9]{40}', x) for x in (source, master)):
        raise ValueError('invalid Master source identity')
    observed = subprocess.check_output(['git', '-C', str(repo), 'rev-parse', 'refs/remotes/origin/master'], text=True).strip()
    if observed != tip or subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', source, master], capture_output=True).returncode:
        raise ValueError('stale Master or non-Master source')
    checks = doc.get('critical_checks')
    if (not isinstance(checks, dict) or not checks or len(checks) != doc.get('critical_check_count')
            or any(not isinstance(c, dict) or c.get('status') != 'completed' or c.get('conclusion') != 'success' for c in checks.values())):
        raise ValueError('critical check inventory not green')
    rows = doc.get('component_release_evidence')
    errors = doc.get('component_release_errors', {})
    if not isinstance(rows, dict) or not isinstance(errors, dict):
        raise ValueError('invalid component evidence inventory')
    specialized = {'mad4b-site-control-plane', 'mcp-adapter', 'dynamic-filter-seo-bridge'}
    if set(errors) - specialized:
        raise ValueError('unresolved component release evidence errors')
    if set(rows) - specialized and PACKAGE_CHECK not in checks:
        raise ValueError('exact package check missing')
    result = {}
    for slug, row in sorted(rows.items()):
        if slug in specialized:
            continue
        if (not re.fullmatch(r'[a-z0-9][a-z0-9-]*', slug)
                or not isinstance(row, dict)
                or not isinstance(row.get('version'), str)
                or not re.fullmatch(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)', row['version'])):
            raise ValueError('invalid component identity')
        version = row['version']
        package = packages_dir / f'{slug}-{version}.zip'
        if package.is_symlink() or not package.is_file():
            raise ValueError('exact official package missing: ' + slug)
        if not 0 < package.stat().st_size <= review.MAX_COMPRESSED:
            raise ValueError('invalid archive byte budget')
        with zipfile.ZipFile(package) as z:
            entries = z.infolist()
            if len(entries) > review.MAX_ENTRIES or sum(x.file_size for x in entries) > review.MAX_UNCOMPRESSED:
                raise ValueError('archive inventory exceeds review budget')
        handoff = _bind_snapshot(repo, package, verdict, slug=slug, tip=tip,
                       source=source, master=master,
                       version=version, verdict_digest=verdict_digest)
        handoff['provider_identity'] = provider_identity(repo, package, handoff, slug=slug, source=source, version=version)
        result[slug] = handoff
    return {
        'contract': 'mad4b.automatic-master-component-evidence.v1',
        'observed_master_sha': master,
        'repository_verdict_sha256': verdict_digest,
        'components': result,
        'specialized_lanes': sorted((set(rows) | set(errors)) & specialized),
        'manual_evidence_review_required': False,
        'deployment_authorized': False,
        'production_authorized': False,
        'mutation_performed': False,
    }

def retrieve_master_packages(verdict, destination):
    """Retrieve original ordinary-component ZIPs from the exact verdict run.
    Only call from the canonical Master workflow after successful verdict.
    The caller must run prepare_all before attestation or publication.
    """
    rows = json.loads(Path(verdict).read_text())['component_release_evidence']
    source = json.loads(Path(verdict).read_text())['source_commit_sha']
    if not re.fullmatch(r'[a-f0-9]{40}', source):
        raise ValueError('invalid source SHA')
    destination = Path(destination)
    destination.mkdir(parents=True, exist_ok=False)
    specialized = {'mad4b-site-control-plane', 'mcp-adapter', 'dynamic-filter-seo-bridge'}
    by_run = {}
    for slug, row in sorted(rows.items()):
        if slug in specialized:
            continue
        version = row.get('version', '')
        run_id = row.get('workflow_run_id')
        if (not re.fullmatch(r'[a-z0-9][a-z0-9-]*', slug)
                or not isinstance(version, str)
                or not re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', version)
                or type(run_id) is not int or run_id < 1
                or row.get('source_commit_sha') != source):
            raise ValueError('invalid component retrieval identity')
        by_run.setdefault(run_id, []).append(f'{slug}-{version}.zip')
    for run_id, names in sorted(by_run.items()):
        with tempfile.TemporaryDirectory(prefix='original-master-packages-') as tmp:
            download(run_id, 'mad4b-changed-plugin-packages-' + source, Path(tmp))
            for name in names:
                shutil.copyfile(unique_file(Path(tmp), name), destination / name)
    return sum(map(len, by_run.values()))


def match_native_update_plan(identity, plan):
    """Compare a verified provider identity with an existing read-only WP plan.
    The caller must independently authenticate the Master evidence. Matching
    does not replace the native planner, test certificate or execution approval.
    """
    if not isinstance(identity, dict) or not isinstance(plan, dict):
        raise ValueError('invalid native plan comparison input')
    if (identity.get('contract') != 'mad4b.verified-master-provider-identity.v1'
            or identity.get('evidence_only') is not True
            or identity.get('authorizing') is not False
            or identity.get('provider_certificate_issued') is not False
            or plan.get('contract') != 'mad4b.plugin-remote-update-plan.v1'
            or plan.get('operation') != 'remote_update'
            or plan.get('authorizing') is not False
            or plan.get('mutation_performed') is not False):
        raise ValueError('invalid evidence or native plan contract')
    mapping = {
        'plugin_file': 'plugin_file',
        'version': 'target_version',
        'archive_sha256': 'package_sha256',
        'archive_bytes': 'package_bytes',
        'native_archive_manifest_sha256': 'archive_manifest_sha256',
        'file_count': 'archive_file_count',
    }
    mismatches = [dst for src, dst in mapping.items()
                  if not identity.get(src) or type(identity[src]) is not type(plan.get(dst))
                  or identity[src] != plan.get(dst)]
    source = plan.get('source')
    if (not isinstance(source, dict)
            or source.get('server_resolved_update_offer') is not True
            or source.get('caller_supplied_package_allowed') is not False
            or source.get('archive_identity_verified') is not True
            or source.get('package_sha256_verified') is not True):
        mismatches.append('native_source')
    native_blockers = plan.get('blockers')
    native_eligible = (plan.get('eligible') is True and native_blockers == []
                       and isinstance(plan.get('plan_sha256'), str)
                       and re.fullmatch(r'[a-f0-9]{64}', plan['plan_sha256']) is not None)
    # A missing update offer is a distribution gap, not a corrupt ZIP.
    # Keep the existing planner's denial intact and report the actual next
    # diagnostic action without generating a synthetic WordPress offer.
    blockers = native_blockers if isinstance(native_blockers, list) else ['native_blockers_invalid']
    if 'plugin_not_installed' in blockers:
        channel_state = 'plugin_not_installed'
    elif 'wordpress_update_offer_missing' in blockers:
        channel_state = 'native_update_offer_missing'
    elif 'wordpress_update_target_version_missing' in blockers or 'wordpress_update_package_missing' in blockers:
        channel_state = 'native_update_offer_incomplete'
    elif mismatches:
        channel_state = 'native_update_artifact_mismatch'
    elif not native_eligible:
        channel_state = 'native_plan_blocked'
    else:
        channel_state = 'native_update_plan_matches'
    return {'contract': 'mad4b.master-native-update-plan-comparison.v1',
            'plugin_file': identity.get('plugin_file'),
            'channel_state': channel_state,
            'native_offer_registration_performed': False,
            'artifact_matches': not mismatches,
            'mismatches': sorted(mismatches),
            'native_plan_eligible': native_eligible,
            'native_blockers': native_blockers if isinstance(native_blockers, list) else ['native_blockers_invalid'],
            'native_plan_sha256': plan.get('plan_sha256') if not mismatches and native_eligible else '',
            'deployment_authorized': False, 'authorizing': False, 'mutation_performed': False}


def verify_attested_master_evidence(repo, packages_dir, verdict, evidence_path, bundle, *, master, verdict_digest, catalog_scope=None):
    """Authenticate canonical Master evidence before comparing native plans.

    GitHub's verifier uses its own trust root and a fixed signer workflow,
    repository, ref and source digest. Local JSON is never proof of signing.
    This is a read-only consumer; it does not register an update offer.
    """
    verdict, evidence_path, bundle = map(Path, (verdict, evidence_path, bundle))
    for path in (verdict, evidence_path, bundle):
        if path.is_symlink() or not path.is_file():
            raise ValueError('regular attestation inputs required')
    source = json.loads(verdict.read_text()).get('source_commit_sha', '')
    if not isinstance(source, str) or not re.fullmatch(r'[a-f0-9]{40}', source):
        raise ValueError('invalid attestation source identity')
    def verify(path):
        subprocess.run(['gh', 'attestation', 'verify', str(path),
                        '--repo', 'mad4bdigital-ai/WordPress', '--bundle', str(bundle),
                        '--signer-workflow', 'mad4bdigital-ai/WordPress/.github/workflows/mad4b-release-verdict.yml',
                        '--source-ref', 'refs/heads/master', '--signer-digest', source,
                        '--deny-self-hosted-runners', '--format', 'json'],
                       check=True, capture_output=True, timeout=180)
    before = {p: hashlib.sha256(p.read_bytes()).hexdigest() for p in (verdict, evidence_path, bundle)}
    if before[verdict] != verdict_digest:
        raise ValueError('verdict digest mismatch')
    verify(verdict)
    verify(evidence_path)
    signed = json.loads(evidence_path.read_text())
    observed = signed.get('observed_master_sha')
    if not isinstance(observed, str) or not re.fullmatch(r'[a-f0-9]{40}', observed):
        raise ValueError('invalid signed Master observation')
    if subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', observed, master],
                      capture_output=True).returncode:
        raise ValueError('signed Master observation is not current Master ancestry')
    if catalog_scope is None:
        actual = prepare_all(repo, packages_dir, verdict, master=master, verdict_digest=verdict_digest)
    else:
        # Reconstruct every signed subject at its original observation. Only the
        # requested current trees can leave this catalog-only verification.
        actual = _prepare_snapshot(repo, packages_dir, verdict, master=observed,
                                   verdict_digest=verdict_digest, tip=master)
        _check_catalog_scope(repo, master, actual['components'], catalog_scope)
    # An unrelated Master advance does not invalidate an unchanged plugin tree.
    expected = json.loads(json.dumps(actual))
    expected['observed_master_sha'] = observed
    for row in expected['components'].values():
        row['observed_master_sha'] = observed
    if signed != expected or not actual['components']:
        raise ValueError('signed evidence does not match independently verified packages')
    for row in actual['components'].values():
        identity = row['provider_identity']
        package = Path(packages_dir) / identity['archive']
        verify(package)
        if hashlib.sha256(package.read_bytes()).hexdigest() != identity['archive_sha256']:
            raise ValueError('package changed during attestation verification')
    if any(hashlib.sha256(p.read_bytes()).hexdigest() != d for p, d in before.items()):
        raise ValueError('attestation inputs changed during verification')
    actual['attestation_observation'] = {
        'contract': 'mad4b.master-component-attestation-observation.v1',
        'signature_verified': True, 'repository': 'mad4bdigital-ai/WordPress',
        'source_commit_sha': source, 'verified_subjects': len(actual['components']) + 2,
        'authorizing': False, 'deployment_authorized': False,
    }
    if catalog_scope is not None:
        actual['components'] = {s: actual['components'][s] for s in sorted(catalog_scope)}
        actual['attestation_observation']['catalog_subset'] = True
    return actual


def _check_catalog_scope(repo, master, components, scope):
    if not isinstance(scope, frozenset) or not scope or not scope.issubset(components):
        raise ValueError('missing or invalid catalog scope')
    for slug in sorted(scope):
        tree = subprocess.check_output(['git', '-C', str(repo), 'rev-parse',
                                        master + ':wp-content/plugins/' + slug], text=True).strip()
        if tree != components[slug]['source_tree_sha']:
            raise ValueError('component source changed on Master: ' + slug)


def prepare_distribution(repo, packages_dir, verdict, evidence_path, bundle, destination, *, master, verdict_digest):
    """Prepare durable content-addressed assets from verified signed subjects.
    No release writes, update offers, provider certificates or install grants.
    """
    verdict, evidence_path, bundle = map(Path, (verdict, evidence_path, bundle))
    destination = Path(destination)
    if destination.exists() or destination.is_symlink():
        raise ValueError('distribution destination must be new')
    # Snapshot all inputs in isolated storage before verifying signatures so
    # distribution cannot accidentally use a different file after verification.
    with tempfile.TemporaryDirectory(prefix='master-component-distribution-') as tmp:
        root = Path(tmp)
        packages = root / 'packages'
        packages.mkdir()
        original = Path(packages_dir)
        if original.is_symlink() or not original.is_dir():
            raise ValueError('regular package directory required')
        for source_path, target in ((verdict, root / 'MAD4B-RELEASE-VERDICT.json'),
                                    (evidence_path, root / 'component-evidence.json'),
                                    (bundle, root / 'attestation-bundle.json')):
            if source_path.is_symlink() or not source_path.is_file():
                raise ValueError('regular attestation inputs required')
            shutil.copyfile(source_path, target)
        for path in sorted(original.iterdir()):
            if path.is_symlink() or not path.is_file() or path.suffix != '.zip':
                raise ValueError('unexpected distribution package input')
            if not 0 < path.stat().st_size <= review.MAX_COMPRESSED:
                raise ValueError('invalid archive byte budget')
            shutil.copyfile(path, packages / path.name)
        v, e, b = [root / name for name in ('MAD4B-RELEASE-VERDICT.json',
                                            'component-evidence.json', 'attestation-bundle.json')]
        checked = verify_attested_master_evidence(repo, packages, v, e, b,
                                                    master=master, verdict_digest=verdict_digest)
        source = checked['attestation_observation']['source_commit_sha']
        names = {row['provider_identity']['archive'] for row in checked['components'].values()}
        if names != {p.name for p in packages.iterdir()}:
            raise ValueError('distribution package inventory mismatch')
        # All three documents are carried intact. Original ZIPs remain separate
        # subjects and are never rebuilt. Consumers reverify all signatures.
        evidence_zip = root / 'evidence.zip'
        with zipfile.ZipFile(evidence_zip, 'x', compression=zipfile.ZIP_STORED) as archive:
            for path in (v, e, b):
                info = zipfile.ZipInfo(path.name, date_time=(1980, 1, 1, 0, 0, 0))
                archive.writestr(info, path.read_bytes())
        digest = hashlib.sha256(evidence_zip.read_bytes()).hexdigest()
        evidence_asset = f'mad4b-component-evidence-{source}-{digest}.zip'
        destination.mkdir(parents=True, exist_ok=False)
        shutil.copyfile(evidence_zip, destination / evidence_asset)
        assets = {evidence_asset: digest}
        components = {}
        for slug, row in sorted(checked['components'].items()):
            identity = row['provider_identity']
            digest = identity['archive_sha256']
            name = f'mad4b-component-{slug}-{source}-{digest}.zip'
            path = packages / identity['archive']
            if hashlib.sha256(path.read_bytes()).hexdigest() != digest:
                raise ValueError('distribution original package drift')
            shutil.copyfile(path, destination / name)
            assets[name] = digest
            components[slug] = {'package_asset': name, 'archive_sha256': digest,
                                'plugin_file': identity['plugin_file'], 'version': identity['version']}
        return {'contract': 'mad4b.master-component-distribution-preparation.v1',
                'source_commit_sha': source, 'evidence_asset': evidence_asset,
                'assets': assets, 'components': components,
                'publication_performed': False, 'deployment_authorized': False,
                'authorizing': False, 'mutation_performed': False}


def inspect_distribution(repo, evidence_asset, assets_dir, *, master, catalog_scope=None):
    """Consume an immutable published asset set without registering an offer.

    Reuse the same signature and Git parity verifier as publication. The outer
    evidence ZIP is content addressed; its inner documents and original plugin
    ZIPs must each pass the canonical GitHub attestation check.
    """
    evidence_asset, assets_dir = Path(evidence_asset), Path(assets_dir)
    match = re.fullmatch(r'mad4b-component-evidence-([a-f0-9]{40})-([a-f0-9]{64})[.]zip',
                         evidence_asset.name)
    if (not match or evidence_asset.is_symlink() or not evidence_asset.is_file()
            or assets_dir.is_symlink() or not assets_dir.is_dir()):
        raise ValueError('invalid published distribution input')
    source, digest = match.groups()
    if not 0 < evidence_asset.stat().st_size <= review.MAX_COMPRESSED:
        raise ValueError('invalid distribution evidence size')
    raw = evidence_asset.read_bytes()
    if hashlib.sha256(raw).hexdigest() != digest:
        raise ValueError('published evidence digest mismatch')
    import io
    with tempfile.TemporaryDirectory(prefix='master-component-distribution-consumer-') as tmp:
        root = Path(tmp)
        packages = root / 'packages'
        packages.mkdir()
        names = {'MAD4B-RELEASE-VERDICT.json', 'component-evidence.json', 'attestation-bundle.json'}
        with zipfile.ZipFile(io.BytesIO(raw)) as archive:
            entries = archive.infolist()
            if (len(entries) != len(names) or {x.filename for x in entries} != names
                    or any(x.is_dir() for x in entries)
                    or sum(x.file_size for x in entries) > review.MAX_UNCOMPRESSED):
                raise ValueError('invalid published evidence inventory')
            for name in names:
                (root / name).write_bytes(archive.read(name))
        v, e, b = [root / name for name in ('MAD4B-RELEASE-VERDICT.json',
                                            'component-evidence.json', 'attestation-bundle.json')]
        doc = json.loads(v.read_text())
        if doc.get('source_commit_sha') != source:
            raise ValueError('published source identity mismatch')
        rows = doc.get('component_release_evidence')
        if not isinstance(rows, dict):
            raise ValueError('invalid published component inventory')
        specialized = {'mad4b-site-control-plane', 'mcp-adapter', 'dynamic-filter-seo-bridge'}
        for slug, row in sorted(rows.items()):
            if slug in specialized:
                continue
            if not re.fullmatch(r'[a-z0-9][a-z0-9-]*', slug) or not isinstance(row, dict):
                raise ValueError('invalid published component identity')
            version, sha = row.get('version'), row.get('archive_sha256')
            if (not isinstance(version, str) or not re.fullmatch(r'(0|[1-9][0-9]*)[.](0|[1-9][0-9]*)[.](0|[1-9][0-9]*)', version)
                    or not isinstance(sha, str) or not re.fullmatch(r'[a-f0-9]{64}', sha)):
                raise ValueError('invalid published package identity')
            path = assets_dir / f'mad4b-component-{slug}-{source}-{sha}.zip'
            if (path.is_symlink() or not path.is_file()
                    or not 0 < path.stat().st_size <= review.MAX_COMPRESSED):
                raise ValueError('published original package missing or invalid')
            target = packages / f'{slug}-{version}.zip'
            shutil.copyfile(path, target)
            if hashlib.sha256(target.read_bytes()).hexdigest() != sha:
                raise ValueError('published original package digest mismatch')
        checked = verify_attested_master_evidence(repo, packages, v, e, b, master=master,
                                                    verdict_digest=hashlib.sha256(v.read_bytes()).hexdigest(), catalog_scope=catalog_scope)
        checked['distribution_observation'] = {
            'contract': 'mad4b.master-component-distribution-observation.v1',
            'evidence_asset': evidence_asset.name, 'evidence_sha256': digest,
            'verified_original_packages': len(checked['components']),
            'signed_package_count': len(set(rows) - specialized),
            'source_commit_sha': source, 'native_offer_registration_performed': False,
            'authorizing': False, 'deployment_authorized': False,
        }
        return checked


def historical_candidates(repo, master):
    """Read pending original-package identities from exact observed Master."""
    if not re.fullmatch(r'[a-f0-9]{40}', master):
        raise ValueError('invalid observed Master')
    def git(*args):
        return subprocess.check_output(['git', '-C', str(repo), *args])
    if git('rev-parse', 'refs/remotes/origin/master').decode().strip() != master:
        raise ValueError('stale observed Master')
    raw = git('show', master + ':wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json')
    doc = json.loads(raw)
    if doc.get('contract') != 'mad4b.cross-plugin-sources.v1':
        raise ValueError('invalid Master source registry')
    candidates = {}
    specialized = {'mad4b-site-control-plane', 'mcp-adapter', 'dynamic-filter-seo-bridge'}
    for row in doc['sources']:
        if row.get('build_contract') != 'github-master-package.v1' or row.get('package_certification') != 'pending':
            continue
        slug, source = row.get('id'), row.get('candidate_source_commit_sha')
        version, digest = row.get('candidate_artifact_version'), row.get('candidate_archive_sha256')
        if not all(isinstance(x, str) for x in (slug, source, version, digest)):
            raise ValueError('invalid historical candidate identity')
        if slug in specialized:
            continue
        if (not re.fullmatch(r'[a-z0-9][a-z0-9-]*', slug) or slug in candidates
                or not re.fullmatch(r'[a-f0-9]{40}', source)
                or not re.fullmatch(r'(0|[1-9][0-9]*)[.](0|[1-9][0-9]*)[.](0|[1-9][0-9]*)', version)
                or not re.fullmatch(r'[a-f0-9]{64}', digest)
                or row.get('repository') != 'mad4bdigital-ai/WordPress'
                or row.get('provider_id') != slug
                or row.get('plugin_subdirectory') != 'wp-content/plugins/' + slug):
            raise ValueError('invalid historical candidate identity')
        candidates[slug] = {'source': source, 'version': version, 'archive_sha256': digest}
    return raw, candidates


def github_api(path):
    return json.loads(subprocess.check_output(
        ['gh', 'api', 'repos/mad4bdigital-ai/WordPress/' + path, '--paginate', '--slurp'],
        timeout=120))


def exact_verdict_run(run, source):
    """Allow a verified verdict producer to survive its own downstream intake failure."""
    workflow = 'mad4b-release-verdict.yml'
    if run.get('conclusion') != 'failure':
        return exact_historical_run(run, source, workflow)
    run_id = exact_historical_run(run, source, workflow, expected_conclusion='failure')
    attempt = run.get('run_attempt')
    if type(attempt) is not int or attempt < 1:
        raise ValueError('invalid verdict attempt')
    pages = github_api(f'actions/runs/{run_id}/attempts/{attempt}/jobs?per_page=100')
    jobs = [j for page in pages for j in page['jobs']]
    if (not jobs or any(page['total_count'] != len(jobs) for page in pages)
            or len({j['id'] for j in jobs}) != len(jobs)
            or any(j.get('run_id') != run_id or j.get('head_sha') != source
                   or j.get('run_attempt') != attempt or j.get('status') != 'completed'
                   or j.get('conclusion') not in ('success', 'skipped', 'failure') for j in jobs)):
        raise ValueError('invalid verdict job inventory')
    failed = [j['name'] for j in jobs if j['conclusion'] == 'failure']
    producer = [j for j in jobs if j['name'] == 'Repository release verdict']
    if (failed != ['Bind original historical Master components to current Master']
            or len(producer) != 1 or producer[0]['conclusion'] != 'success'):
        raise ValueError('historical verdict producer not independently successful')
    for name in ('Upload exact-head release verdict', 'Enforce release verdict'):
        if [s['conclusion'] for s in producer[0]['steps'] if s['name'] == name] != ['success']:
            raise ValueError('missing successful verdict step')
    return run_id


def exact_historical_run(run, source, workflow, *, expected_conclusion='success'):
    if (not isinstance(run, dict) or type(run.get('id')) is not int or run['id'] < 1
            or run.get('head_sha') != source or run.get('head_branch') != 'master'
            or run.get('event') != 'push' or run.get('status') != 'completed'
            or run.get('conclusion') != expected_conclusion or run.get('path') != '.github/workflows/' + workflow
            or (run.get('head_repository') or {}).get('full_name') != 'mad4bdigital-ai/WordPress'):
        raise ValueError('historical workflow identity mismatch')
    return run['id']


def fetch_historical_artifact(run_id, name, root):
    pages = github_api(f'actions/runs/{run_id}/artifacts?per_page=100')
    matches = [x for page in pages for x in page['artifacts'] if x.get('name') == name]
    if (len(matches) != 1 or matches[0].get('expired') is not False
            or not re.fullmatch(r'sha256:[a-f0-9]{64}', matches[0].get('digest') or '')):
        raise ValueError('historical artifact missing, ambiguous or expired')
    artifact = matches[0]
    artifact_id = artifact.get('id')
    if type(artifact_id) is not int or artifact_id < 1:
        raise ValueError('invalid historical artifact ID')
    root = Path(root)
    if root.is_symlink() or not root.is_dir() or any(root.iterdir()):
        raise ValueError('historical artifact requires empty private destination')
    # Download the exact identified archive, rather than selecting again by
    # name. Verify the GitHub-reported digest before reading any member.
    with tempfile.TemporaryDirectory(prefix='historical-artifact-bytes-') as tmp:
        outer = Path(tmp) / 'artifact.zip'
        with outer.open('xb') as output:
            subprocess.run(['gh', 'api', f'repos/mad4bdigital-ai/WordPress/actions/artifacts/{artifact_id}/zip'],
                           stdout=output, check=True, timeout=180)
        digest = hashlib.sha256()
        with outer.open('rb') as data:
            for chunk in iter(lambda: data.read(1024 * 1024), b''):
                digest.update(chunk)
        if 'sha256:' + digest.hexdigest() != artifact['digest']:
            raise ValueError('historical outer artifact digest mismatch')
        with zipfile.ZipFile(outer) as archive:
            import stat
            seen = set()
            for member in archive.infolist():
                path = member.filename.rstrip('/')
                parts = path.split('/')
                mode = stat.S_IFMT(member.external_attr >> 16)
                if (not path or '\\' in path or any(p in ('', '.', '..') for p in parts)
                        or ':' in parts[0] or path.casefold() in seen
                        or mode not in (0, stat.S_IFREG, stat.S_IFDIR)
                        or (member.is_dir() and mode == stat.S_IFREG)
                        or (not member.is_dir() and mode == stat.S_IFDIR)):
                    raise ValueError('unsafe historical artifact member')
                seen.add(path.casefold())
            # Only the files consumed by the existing verifier are needed.
            # Retain nested names for unambiguous member resolution.
            for member in archive.infolist():
                if member.is_dir():
                    continue
                filename = Path(member.filename).name
                if filename != 'MAD4B-RELEASE-VERDICT.json' and not filename.endswith('.zip'):
                    continue
                if not 0 < member.file_size <= review.MAX_COMPRESSED:
                    raise ValueError('invalid historical inner artifact size')
                target = root / member.filename
                target.parent.mkdir(parents=True, exist_ok=True)
                with archive.open(member) as data, target.open('xb') as output:
                    shutil.copyfileobj(data, output)
    return {'artifact_id': artifact_id, 'name': name, 'github_digest': artifact['digest'],
            'workflow_run_id': run_id, 'outer_digest_verified': True}


def historical_intake(repo, *, master, export_dir=None):
    """Retrieve historical originals for pending Master pins; no signing or deployment."""
    raw, candidates = historical_candidates(repo, master)
    results = {}
    if export_dir is not None:
        export_dir = Path(export_dir)
        export_dir.mkdir(parents=True, exist_ok=False)
    with tempfile.TemporaryDirectory(prefix='master-historical-intake-') as tmp:
        root = Path(tmp)
        registry = root / 'registry.json'
        registry.write_bytes(raw)
        verdicts = {}
        packages = {}
        for slug, candidate in sorted(candidates.items()):
            source, version = candidate['source'], candidate['version']
            phase = 'verdict_run_lookup'
            try:
                if source not in verdicts:
                    pages = github_api('actions/workflows/mad4b-release-verdict.yml/runs?head_sha='
                                       + source + '&event=push&branch=master&status=completed&per_page=100')
                    runs = [r for p in pages for r in p['workflow_runs']]
                    if len(runs) != 1:
                        raise ValueError('historical verdict run missing or ambiguous')
                    run_id = exact_verdict_run(runs[0], source)
                    phase = 'verdict_artifact_fetch'
                    target = root / ('verdict-' + source)
                    target.mkdir()
                    artifact = fetch_historical_artifact(run_id, 'mad4b-release-verdict-' + source, target)
                    verdicts[source] = (unique_file(target, 'MAD4B-RELEASE-VERDICT.json'), artifact)
                phase = 'verdict_component_lookup'
                verdict, verdict_artifact = verdicts[source]
                row = json.loads(verdict.read_text())['component_release_evidence'][slug]
                run_id = row['workflow_run_id']
                if type(run_id) is not int or run_id < 1:
                    raise ValueError('invalid historical package run')
                key = (source, run_id)
                if key not in packages:
                    phase = 'package_run_lookup'
                    pages = github_api(f'actions/runs/{run_id}')
                    if len(pages) != 1 or exact_historical_run(
                            pages[0], source, 'mad4b-plugin-version-packages.yml') != run_id:
                        raise ValueError('historical package workflow mismatch')
                    phase = 'package_artifact_fetch'
                    target = root / ('packages-' + source + '-' + str(run_id))
                    target.mkdir()
                    artifact = fetch_historical_artifact(run_id, 'mad4b-changed-plugin-packages-' + source, target)
                    packages[key] = (target, artifact)
                phase = 'package_identity_check'
                target, package_artifact = packages[key]
                package = unique_file(target, f'{slug}-{version}.zip')
                if hashlib.sha256(package.read_bytes()).hexdigest() != candidate['archive_sha256']:
                    raise ValueError('historical package differs from Master pin')
                phase = 'source_review'
                result = prepare(repo, registry, package, verdict, slug=slug, source=source,
                                 master=master, version=version,
                                 verdict_digest=hashlib.sha256(verdict.read_bytes()).hexdigest())
                results[slug] = {'state': 'ORIGINAL_HISTORICAL_CANDIDATE_VERIFIED',
                                 'verdict_artifact': verdict_artifact, 'package_artifact': package_artifact,
                                 'handoff': result['handoff'], 'deployment_authorized': False}
                if export_dir is not None:
                    phase = 'export'
                    if not all(a.get('outer_digest_verified') is True for a in (verdict_artifact, package_artifact)):
                        raise ValueError('historical export requires verified original outer artifacts')
                    target = export_dir / slug
                    target.mkdir()
                    shutil.copyfile(package, target / package.name)
                    shutil.copyfile(verdict, target / 'MAD4B-RELEASE-VERDICT.json')
                    receipt = {'contract': 'mad4b.historical-master-release-binding.v1',
                               'signer_master_sha': master, 'source_commit_sha': source,
                               'registry_sha256': hashlib.sha256(raw).hexdigest(),
                               'verdict_artifact': verdict_artifact, 'package_artifact': package_artifact,
                               'verdict_workflow_run_id': verdict_artifact['workflow_run_id'],
                               'package_workflow_run_id': run_id,
                               'handoff': result['handoff'], 'candidate_receipt': result['candidate_receipt'],
                               'historical_original': True, 'rebuilt': False,
                               'authorizing': False, 'deployment_authorized': False}
                    (target / 'historical-receipt.json').write_text(json.dumps(receipt, sort_keys=True))
            except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError, zipfile.BadZipFile) as exc:
                results[slug] = {'state': 'HISTORICAL_INTAKE_REJECTED', 'reason': str(exc),
                                 'phase': phase, 'source_commit_sha': source, 'version': version,
                                 'deployment_authorized': False}
    return {'contract': 'mad4b.historical-master-component-intake.v1',
            'observed_master_sha': master, 'components': results,
            'all_candidates_verified': bool(results) and all(
                x['state'] == 'ORIGINAL_HISTORICAL_CANDIDATE_VERIFIED' for x in results.values()),
            'publication_performed': False, 'deployment_authorized': False,
            'authorizing': False, 'wordpress_mutation_performed': False}


def prepare_historical_distribution(repo, export_dir, bundle, destination, *, master):
    """Verify newly attested historical originals; prepare immutable release assets."""
    export_dir, bundle, destination = map(Path, (export_dir, bundle, destination))
    if (export_dir.is_symlink() or not export_dir.is_dir()
            or bundle.is_symlink() or not bundle.is_file()
            or destination.exists() or destination.is_symlink()):
        raise ValueError('invalid historical distribution paths')
    raw, candidates = historical_candidates(repo, master)
    if not candidates or {p.name for p in export_dir.iterdir()} != set(candidates):
        raise ValueError('historical export inventory mismatch')
    assets = {}
    with tempfile.TemporaryDirectory(prefix='historical-distribution-') as tmp:
        root = Path(tmp)
        registry = root / 'registry.json'
        registry.write_bytes(raw)
        for slug, candidate in sorted(candidates.items()):
            folder = export_dir / slug
            if folder.is_symlink() or not folder.is_dir():
                raise ValueError('invalid historical component export')
            version, source = candidate['version'], candidate['source']
            names = (f'{slug}-{version}.zip', 'MAD4B-RELEASE-VERDICT.json', 'historical-receipt.json')
            if {p.name for p in folder.iterdir()} != set(names):
                raise ValueError('historical component export inventory mismatch')
            work = root / slug
            work.mkdir()
            for name in names:
                p = folder / name
                if p.is_symlink() or not p.is_file() or not 0 < p.stat().st_size <= review.MAX_COMPRESSED:
                    raise ValueError('invalid historical signed subject')
                shutil.copyfile(p, work / name)
            package, verdict, receipt_path = [work / name for name in names]
            for p in (package, verdict, receipt_path):
                subprocess.run(['gh', 'attestation', 'verify', str(p),
                                '--repo', 'mad4bdigital-ai/WordPress', '--bundle', str(bundle),
                                '--signer-workflow', 'mad4bdigital-ai/WordPress/.github/workflows/mad4b-release-verdict.yml',
                                '--source-ref', 'refs/heads/master', '--signer-digest', master,
                                '--deny-self-hosted-runners', '--format', 'json'],
                               check=True, capture_output=True, timeout=180)
            receipt = json.loads(receipt_path.read_text())
            if (receipt.get('contract') != 'mad4b.historical-master-release-binding.v1'
                    or receipt.get('signer_master_sha') != master
                    or receipt.get('source_commit_sha') != source
                    or receipt.get('registry_sha256') != hashlib.sha256(raw).hexdigest()
                    or receipt.get('historical_original') is not True or receipt.get('rebuilt') is not False
                    or receipt.get('authorizing') is not False or receipt.get('deployment_authorized') is not False):
                raise ValueError('historical signed receipt identity mismatch')
            for kind, expected_name in (('verdict', 'mad4b-release-verdict-' + source),
                                        ('package', 'mad4b-changed-plugin-packages-' + source)):
                row = receipt.get(kind + '_artifact', {})
                if (row.get('name') != expected_name or row.get('outer_digest_verified') is not True
                        or not re.fullmatch(r'sha256:[a-f0-9]{64}', row.get('github_digest') or '')
                        or type(row.get('artifact_id')) is not int or row['artifact_id'] < 1
                        or type(row.get('workflow_run_id')) is not int or row['workflow_run_id'] < 1
                        or receipt.get(kind + '_workflow_run_id') != row['workflow_run_id']):
                    raise ValueError('historical signed artifact binding mismatch')
            checked = prepare(repo, registry, package, verdict, slug=slug, source=source,
                              master=master, version=version,
                              verdict_digest=hashlib.sha256(verdict.read_bytes()).hexdigest())
            if (checked['handoff'] != receipt.get('handoff')
                    or checked['candidate_receipt'] != receipt.get('candidate_receipt')
                    or checked['handoff']['package_workflow_run_id'] != receipt['package_workflow_run_id']):
                raise ValueError('historical receipt differs from exact original')
            package_digest = checked['handoff']['archive_sha256']
            package_name = f'mad4b-component-{slug}-{source}-{package_digest}.zip'
            # The historical evidence identifies both the original source and
            # the later canonical attestation, without claiming a rebuild.
            evidence_zip = work / 'evidence.zip'
            with zipfile.ZipFile(evidence_zip, 'x', compression=zipfile.ZIP_STORED) as archive:
                for p in (verdict, receipt_path, bundle):
                    info = zipfile.ZipInfo(p.name, date_time=(1980, 1, 1, 0, 0, 0))
                    archive.writestr(info, p.read_bytes())
            digest = hashlib.sha256(evidence_zip.read_bytes()).hexdigest()
            evidence_name = f'mad4b-component-history-{slug}-{source}-{digest}.zip'
            assets[package_name] = (package, package_digest)
            assets[evidence_name] = (evidence_zip, digest)
        destination.mkdir(parents=True, exist_ok=False)
        for name, (path, digest) in assets.items():
            target = destination / name
            shutil.copyfile(path, target)
            if hashlib.sha256(target.read_bytes()).hexdigest() != digest:
                raise ValueError('historical distribution copy drift')
    return {'contract': 'mad4b.historical-master-component-distribution.v1',
            'signer_master_sha': master,
            'assets': {name: digest for name, (_, digest) in assets.items()},
            'components': sorted(candidates), 'publication_performed': False,
            'authorizing': False, 'deployment_authorized': False}


def observe_first_party_catalog(repo, master, identity, package):
    """Compare published identity to the repository baseline, never certify it.

    Version-profile selection and runtime admission remain WordPress owners.
    This observation is only called after the original signed bytes are verified.
    """
    result = {'contract': 'mad4b.first-party-provider-catalog-observation.v1',
              'provider_id': identity['provider_id'], 'target_version': identity['version'],
              'baseline_metadata_matches': False, 'critical_file_hashes_match': False,
              'blockers': [], 'authorizing': False, 'provider_certificate_issued': False,
              'deployment_authorized': False}
    path = 'wp-content/plugins/mad4b-site-control-plane/config/certified-providers.json'
    observed = subprocess.run(['git', '-C', str(repo), 'show', master + ':' + path],
                              capture_output=True, timeout=30)
    if observed.returncode:
        result['blockers'] = ['provider_catalog_unavailable']
        return result
    try:
        catalog = json.loads(observed.stdout)
    except (ValueError, UnicodeError):
        result['blockers'] = ['provider_catalog_invalid']
        return result
    if (not isinstance(catalog, dict) or catalog.get('contract') != 'mad4b.site-control-plane.certified-providers.v1'
            or not isinstance(catalog.get('providers'), dict)):
        result['blockers'] = ['provider_catalog_invalid']
        return result
    result['catalog_sha256'] = hashlib.sha256(observed.stdout).hexdigest()
    row = catalog['providers'].get(identity['provider_id'])
    if not isinstance(row, dict):
        result['blockers'] = ['provider_contract_missing']
        return result
    result['baseline_version'] = row.get('version', '')
    if row.get('version') != identity['version']:
        result['blockers'] = ['exact_version_profile_review_required']
        return result
    slug, source, digest = (identity[k] for k in ('provider_id', 'source_commit_sha', 'archive_sha256'))
    asset = f'mad4b-component-{slug}-{source}-{digest}.zip'
    expected = {'plugin_file': identity['plugin_file'], 'version': identity['version'],
                'archive': asset, 'archive_sha256': digest, 'archive_bytes': identity['archive_bytes'],
                'certification_authority': 'first_party_master_release:' + source,
                'package_url': 'https://github.com/mad4bdigital-ai/WordPress/releases/download/mad4b-site-control-plane-update-channel/' + asset}
    result['blockers'] = ['baseline_' + k + '_mismatch' for k, v in expected.items()
                          if type(row.get(k)) is not type(v) or row.get(k) != v]
    result['baseline_metadata_matches'] = not result['blockers']
    critical = row.get('critical_files')
    if not isinstance(critical, dict) or not critical:
        result['blockers'].append('critical_file_inventory_missing')
        return result
    with zipfile.ZipFile(package) as z:
        members = set(z.namelist())
        bad = [name for name, sha in critical.items()
               if slug + '/' + name not in members or not isinstance(sha, str)
               or hashlib.sha256(z.read(slug + '/' + name)).hexdigest() != sha]
    result['critical_file_hashes_match'] = not bad
    if bad:
        result['blockers'].append('critical_file_hash_mismatch')
    result['critical_files_observed'] = len(critical)
    return result


def inspect_historical_distribution(repo, evidence_asset, assets_dir, *, master, native_plan=None):
    """Consume permanent historical evidence without relying on expired Actions artifacts.

    Check the current registry candidate, the original signed receipt and all three
    attested subjects. A later unrelated Master commit does not invalidate an
    unchanged component. This returns evidence, not installation authority.
    """
    evidence_asset, assets_dir = map(Path, (evidence_asset, assets_dir))
    if (evidence_asset.is_symlink() or not evidence_asset.is_file()
            or assets_dir.is_symlink() or not assets_dir.is_dir()):
        raise ValueError('regular historical evidence and asset directory required')
    match = re.fullmatch(r'mad4b-component-history-([a-z0-9][a-z0-9-]*)-([a-f0-9]{40})-([a-f0-9]{64})[.]zip',
                         evidence_asset.name)
    if not match or not 0 < evidence_asset.stat().st_size <= review.MAX_COMPRESSED:
        raise ValueError('historical evidence asset identity invalid')
    slug, source, expected = match.groups()
    raw = evidence_asset.read_bytes()
    if hashlib.sha256(raw).hexdigest() != expected:
        raise ValueError('historical evidence asset digest mismatch')
    current_registry, candidates = historical_candidates(repo, master)
    candidate = candidates.get(slug)
    if not candidate or candidate['source'] != source:
        raise ValueError('historical source not current reviewed candidate')
    version, archive_digest = candidate['version'], candidate['archive_sha256']
    package_asset = assets_dir / f'mad4b-component-{slug}-{source}-{archive_digest}.zip'
    if package_asset.is_symlink() or not package_asset.is_file() or not 0 < package_asset.stat().st_size <= review.MAX_COMPRESSED:
        raise ValueError('original historical package asset missing')
    with tempfile.TemporaryDirectory(prefix='published-historical-evidence-') as tmp:
        root = Path(tmp)
        names = {'MAD4B-RELEASE-VERDICT.json', 'historical-receipt.json', 'attestation-bundle.json'}
        import io
        import stat
        with zipfile.ZipFile(io.BytesIO(raw)) as z:
            entries = z.infolist()
            if len(entries) != len(names) or {x.filename for x in entries} != names:
                raise ValueError('historical evidence member inventory mismatch')
            for item in entries:
                if (item.is_dir() or stat.S_IFMT(item.external_attr >> 16) not in (0, stat.S_IFREG)
                        or not 0 < item.file_size <= review.MAX_COMPRESSED):
                    raise ValueError('invalid historical evidence member')
                (root / item.filename).write_bytes(z.read(item))
        verdict, receipt_path, bundle = (root / name for name in
            ('MAD4B-RELEASE-VERDICT.json', 'historical-receipt.json', 'attestation-bundle.json'))
        package = root / f'{slug}-{version}.zip'
        shutil.copyfile(package_asset, package)
        if hashlib.sha256(package.read_bytes()).hexdigest() != archive_digest:
            raise ValueError('original historical package digest mismatch')
        receipt = json.loads(receipt_path.read_text())
        signer = receipt.get('signer_master_sha', '')
        if (not isinstance(signer, str) or not re.fullmatch(r'[a-f0-9]{40}', signer)
                or subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', source, signer],
                                  capture_output=True).returncode
                or subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', signer, master],
                                  capture_output=True).returncode):
            raise ValueError('historical signer not in canonical Master ancestry')
        for p in (package, verdict, receipt_path):
            subprocess.run(['gh', 'attestation', 'verify', str(p),
                            '--repo', 'mad4bdigital-ai/WordPress', '--bundle', str(bundle),
                            '--signer-workflow', 'mad4bdigital-ai/WordPress/.github/workflows/mad4b-release-verdict.yml',
                            '--source-ref', 'refs/heads/master', '--signer-digest', signer,
                            '--deny-self-hosted-runners', '--format', 'json'],
                           check=True, capture_output=True, timeout=180)
        registry_path = 'wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json'
        signed_registry = subprocess.check_output(['git', '-C', str(repo), 'show', signer + ':' + registry_path])
        if (receipt.get('contract') != 'mad4b.historical-master-release-binding.v1'
                or receipt.get('source_commit_sha') != source
                or receipt.get('registry_sha256') != hashlib.sha256(signed_registry).hexdigest()
                or receipt.get('historical_original') is not True or receipt.get('rebuilt') is not False
                or receipt.get('authorizing') is not False or receipt.get('deployment_authorized') is not False):
            raise ValueError('historical signed receipt identity mismatch')
        for kind, expected_name in (('verdict', 'mad4b-release-verdict-' + source),
                                    ('package', 'mad4b-changed-plugin-packages-' + source)):
            row = receipt.get(kind + '_artifact', {})
            if (row.get('name') != expected_name or row.get('outer_digest_verified') is not True
                    or not re.fullmatch(r'sha256:[a-f0-9]{64}', row.get('github_digest') or '')
                    or type(row.get('artifact_id')) is not int or row['artifact_id'] < 1
                    or type(row.get('workflow_run_id')) is not int or row['workflow_run_id'] < 1
                    or receipt.get(kind + '_workflow_run_id') != row['workflow_run_id']):
                raise ValueError('historical signed artifact binding mismatch')
        registry = root / 'registry.json'
        registry.write_bytes(current_registry)
        checked = prepare(repo, registry, package, verdict, slug=slug, source=source,
                          master=master, version=version,
                          verdict_digest=hashlib.sha256(verdict.read_bytes()).hexdigest())
        # The signed observation is historical; all other fields must match.
        for key in ('handoff', 'candidate_receipt'):
            normalized = dict(checked[key], observed_master_sha=signer)
            if normalized != receipt.get(key):
                raise ValueError('historical receipt differs from independently verified original')
        if checked['handoff']['package_workflow_run_id'] != receipt['package_workflow_run_id']:
            raise ValueError('historical package run mismatch')
        signed_rows = [r for r in json.loads(signed_registry)['sources'] if r.get('id') == slug]
        current_rows = [r for r in json.loads(current_registry)['sources'] if r.get('id') == slug]
        if len(signed_rows) != 1 or signed_rows != current_rows:
            raise ValueError('historical reviewed candidate registry row changed')
        identity = provider_identity(repo, package, checked['handoff'], slug=slug, source=source, version=version)
        result = {'provider_identity': identity, 'contract': 'mad4b.published-historical-component-inspection.v1',
                'state': 'VERIFIED_PUBLISHED_ORIGINAL', 'provider_id': slug,
                'plugin_file': checked['candidate_receipt']['plugin_file'],
                'version': version, 'source_commit_sha': source, 'signer_master_sha': signer,
                'observed_master_sha': master, 'archive_sha256': archive_digest,
                'archive_bytes': package.stat().st_size,
                'archive_file_count': checked['handoff']['verified_files'],
                'archive_manifest_sha256': checked['candidate_receipt']['archive_manifest_sha256'],
                'package_asset': package_asset.name, 'evidence_asset': evidence_asset.name,
                'signature_verified': True, 'verified_subjects': 3,
                'original_artifact_retrieval_required': False,
                'provider_certificate_issued': False, 'deployment_authorized': False,
                'authorizing': False, 'wordpress_mutation_performed': False}
        result['provider_catalog_observation'] = observe_first_party_catalog(repo, master, identity, package)
        if native_plan is not None:
            result['native_update_plan_comparison'] = match_native_update_plan(identity, native_plan)
        return result



def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    for key in ('registry','package','packages-dir'):
        p.add_argument('--' + key, type=Path)
    p.add_argument('--verdict', type=Path)
    p.add_argument('--historical-intake', action='store_true')
    p.add_argument('--historical-export-dir', type=Path)
    p.add_argument('--historical-distribution-input', type=Path)
    p.add_argument('--published-evidence', type=Path)
    p.add_argument('--published-historical-evidence', type=Path)
    p.add_argument('--published-assets-dir', type=Path)
    p.add_argument('--retrieve-original-packages', action='store_true')
    p.add_argument('--attested-evidence', type=Path)
    p.add_argument('--attestation-bundle', type=Path)
    p.add_argument('--distribution-dir', type=Path)
    p.add_argument('--native-plan', type=Path, action='append', default=[],
                   help='Compare an existing server-resolved native update plan, read-only')
    p.add_argument('--master', required=True)
    p.add_argument('--verdict-digest')
    for key in ('slug','source','version'):
        p.add_argument('--' + key)
    a = p.parse_args()
    manual = (a.registry, a.package, a.slug, a.source, a.version)
    if a.published_historical_evidence:
        if not a.published_assets_dir or len(a.native_plan) > 1 or any(manual) or any((a.verdict, a.verdict_digest, a.packages_dir, a.attested_evidence, a.attestation_bundle, a.distribution_dir, a.retrieve_original_packages, a.published_evidence, a.historical_intake, a.historical_export_dir, a.historical_distribution_input)):
            p.error('historical published inspection requires evidence asset, asset directory and observed Master')
        native = None
        if a.native_plan:
            path = a.native_plan[0]
            if path.is_symlink() or not path.is_file():
                p.error('regular native plan file required')
            native = json.loads(path.read_text())
        print(json.dumps(inspect_historical_distribution(a.repo, a.published_historical_evidence,
            a.published_assets_dir, master=a.master, native_plan=native), sort_keys=True))
        return
    if a.historical_distribution_input:
        if (not a.attestation_bundle or not a.distribution_dir or any(manual)
                or any((a.verdict, a.verdict_digest, a.packages_dir, a.attested_evidence, a.historical_intake, a.historical_export_dir, a.retrieve_original_packages, a.native_plan, a.published_evidence, a.published_assets_dir))):
            p.error('historical distribution requires export directory, signed bundle and new output directory')
        print(json.dumps(prepare_historical_distribution(a.repo, a.historical_distribution_input,
            a.attestation_bundle, a.distribution_dir, master=a.master), sort_keys=True))
        return
    if a.historical_export_dir and not a.historical_intake:
        p.error('historical export requires historical intake')
    if a.historical_intake:
        if any(manual) or any((a.verdict, a.verdict_digest, a.packages_dir, a.attested_evidence, a.attestation_bundle, a.distribution_dir, a.retrieve_original_packages, a.native_plan, a.published_evidence, a.published_assets_dir)):
            p.error('historical intake requires only repo and observed Master')
        result = historical_intake(a.repo, master=a.master, export_dir=a.historical_export_dir)
        print(json.dumps(result, sort_keys=True))
        if a.historical_export_dir and result['components'] and not result['all_candidates_verified']:
            raise SystemExit('historical export incomplete; refusing attestation')
        return
    if a.published_evidence or a.published_assets_dir:
        if not (a.published_evidence and a.published_assets_dir) or any(manual) or any((a.verdict, a.verdict_digest, a.packages_dir, a.attested_evidence, a.attestation_bundle, a.distribution_dir, a.retrieve_original_packages, a.native_plan)):
            p.error('published inspection requires only published evidence, assets directory and observed Master')
        print(json.dumps(inspect_distribution(a.repo, a.published_evidence, a.published_assets_dir,
                                              master=a.master), sort_keys=True))
        return
    if not a.verdict or not a.verdict_digest:
        p.error('verdict and verdict digest are required')
    if a.distribution_dir and (not a.attested_evidence or not a.packages_dir or a.native_plan or a.retrieve_original_packages):
        p.error('distribution requires existing packages and signed evidence, without native plan or retrieval options')
    if bool(a.attested_evidence) != bool(a.attestation_bundle):
        p.error('attested evidence and bundle must be supplied together')
    if a.packages_dir:
        if any(manual):
            p.error('--packages-dir cannot be combined with single-package arguments')
        if a.retrieve_original_packages:
            if hashlib.sha256(a.verdict.read_bytes()).hexdigest() != a.verdict_digest:
                p.error('verdict digest mismatch')
            retrieve_master_packages(a.verdict, a.packages_dir)
        if a.distribution_dir:
            print(json.dumps(prepare_distribution(a.repo, a.packages_dir, a.verdict,
                a.attested_evidence, a.attestation_bundle, a.distribution_dir,
                master=a.master, verdict_digest=a.verdict_digest), sort_keys=True))
            return
        if a.attested_evidence:
            evidence = verify_attested_master_evidence(a.repo, a.packages_dir, a.verdict,
                a.attested_evidence, a.attestation_bundle, master=a.master, verdict_digest=a.verdict_digest)
        else:
            evidence = prepare_all(a.repo, a.packages_dir, a.verdict, master=a.master,
                                   verdict_digest=a.verdict_digest)
        comparisons = {}
        identities = {x['provider_identity']['plugin_file']: x['provider_identity']
                      for x in evidence['components'].values()}
        for path in a.native_plan:
            if path.is_symlink() or not path.is_file():
                p.error('regular native plan file required')
            plan = json.loads(path.read_text())
            plugin = plan.get('plugin_file') if isinstance(plan, dict) else None
            if not isinstance(plugin, str) or plugin not in identities or plugin in comparisons:
                p.error('native plan must match one unique verified component')
            comparisons[plugin] = match_native_update_plan(identities[plugin], plan)
        if a.native_plan:
            evidence['native_update_plan_comparisons'] = comparisons
        print(json.dumps(evidence, sort_keys=True))
        return
    if a.retrieve_original_packages or a.native_plan or a.attested_evidence:
        p.error('retrieval and native plan comparison require --packages-dir')
    if not all(manual):
        p.error('single-package mode requires registry, package, slug, source and version')
    print(json.dumps(prepare(a.repo, a.registry, a.package, a.verdict, slug=a.slug,
                             source=a.source, master=a.master, version=a.version,
                             verdict_digest=a.verdict_digest), sort_keys=True))


if __name__ == '__main__':
    main()
