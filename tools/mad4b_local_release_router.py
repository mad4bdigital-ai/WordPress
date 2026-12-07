#!/usr/bin/env python3
"""MAD4B bounded local-first source router for Control Plane Staging packages.

The Host routes locally pinned Git *bytes* into private release handoff, never
accepts arbitrary URLs/paths from a site, and never issues approval/deploys.
Separate independent Original312/313/Owner signed receipts remain mandatory.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import zipfile
from release_source_qualification import qualify_zip_path

import mad4b_standalone_build as canonical

CONTRACT = 'mad4b.local-first-release-router.v1'
GIT_ROOT = Path('/opt/mad4b-company-provisioning/local-git')
DEFAULT_INDEX = GIT_ROOT / 'selected-unified-control-plane-candidate.json'
CANONICAL_REPO = Path('/opt/hostinger-migrations/hosting-3/etg-commerce-staging/source-git/wordpress')
SNAPSHOT_ROOT = Path('/opt/mad4b-company-provisioning/worktrees/unified-release-snapshots')
ARCHIVED_TAG_PREFIX = 'refs/archive/local-control-plane-20261125/tags/'
PRIVATE_STAGE_ROOT = Path('/opt/mad4b-company-provisioning/reports/live-source-adoption-20261123/host-release-router')
MAX_BYTES = 24 * 1024 * 1024
TRANSPORT = Path('/opt/mad4b-company-transport')
EXACT_INDEX = GIT_ROOT / 'registered-release-candidates'
REQUEST_ROOT = PRIVATE_STAGE_ROOT.parent / 'exact-install-requests'
INSTALL_OPERATION = 'site.code.atomic.install'
BROKER_PLAN_CONTRACT = 'mad4b.site-code-atomic-install.plan.v1'
PREIMAGE_ROOT = REQUEST_ROOT.parent / 'are-live-preimage-rehearsals'
SOURCE_MODE = 'host_pinned_local_git'
SNAPSHOT_POLICY = 'locked_release_snapshot_v1'
LEGACY_POLICY = 'exact_development_checkout_v1'
SITES = {
    'are': 'https://staging.allroyalegypt.com',
    'etg': 'https://staging.egypttourgates.com',
}
BLOCKERS = [
    'independent_original313_release_certificate_required',
    'owner_device_signed_original305_intent_required',
    'original312_host_enrollment_required',
    'per_site_write_grant_reconciliation_required',
]


class RouteBlocked(Exception):
    pass


def ensure(ok: bool, message: str) -> None:
    if not ok:
        raise RouteBlocked(message)


def sha256(path: Path) -> str:
    h = hashlib.sha256()
    with path.open('rb') as f:
        for b in iter(lambda: f.read(1024 * 1024), b''):
            h.update(b)
    return h.hexdigest()


def read_json(path: Path) -> dict:
    ensure(path.is_file() and not path.is_symlink(), 'source_evidence_unavailable')
    ensure(path.stat().st_size <= 1024 * 1024, 'source_evidence_oversize')
    item = json.loads(path.read_text(encoding='utf-8'))
    ensure(isinstance(item, dict), 'source_evidence_not_an_object')
    return item


def git(root: Path, *args: str) -> str:
    try:
        p = subprocess.run(['git', '-C', str(root), *args], check=False,
                           capture_output=True, text=True, timeout=15)
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise RouteBlocked('local_git_unavailable') from exc
    ensure(p.returncode == 0, 'local_git_query_failed')
    return p.stdout.strip()


def canonical_repo(repo):
    ensure(repo == CANONICAL_REPO and repo.is_dir() and repo.resolve() == repo,
           'unpinned_local_git_path')
    for path in (repo,repo/'.git'):
        st=path.lstat()
        ensure(not path.is_symlink() and st.st_uid==0 and not st.st_mode & 0o022,
               'canonical_repository_untrusted')
    ensure(git(repo,'rev-parse','--path-format=absolute','--git-common-dir')==str(repo/'.git'),
           'canonical_repository_identity_mismatch')
    # The canonical repository has an upstream, but this router never fetches
    # from it; package identity is pinned to local immutable objects.
    return repo

def archived_tag(repo, data):
    tag=data.get('immutable_local_tag')
    ensure(isinstance(tag,str) and re.fullmatch(r'local-staging-candidate/[A-Za-z0-9._-]+',tag) is not None,
           'local_git_tag_invalid')
    return git(repo,'rev-parse','--verify',ARCHIVED_TAG_PREFIX+tag+'^{commit}')

def verified_source(index_path: Path) -> dict:
    # The release router accepts only the Host-owned pinned index, not caller
    # supplied path, branch, repo URL, archive bytes, signer status or credentials.
    ensure(index_path == DEFAULT_INDEX, 'untrusted_source_index')
    data = read_json(index_path)
    ensure(data.get('contract') == 'mad4b.local-control-plane-release-index.v1', 'index_contract_invalid')
    for key in ('owner_certified', 'write_grants_authorized', 'site_modified', 'automatic_deploy'):
        ensure(not data.get(key), 'index_must_not_claim_approval')
    policy = data.get('release_checkout_policy', LEGACY_POLICY)
    ensure(policy in (LEGACY_POLICY, SNAPSHOT_POLICY), 'unknown_release_checkout_policy')
    if policy == SNAPSHOT_POLICY:
        source, _ = _verified_snapshot_source(index_path, require_locked=True)
        ensure(source['index'] == data, 'source_index_changed_during_verification')
        return source
    raise RouteBlocked('legacy_development_checkout_requires_locked_snapshot_migration')


CONTROL_PLANE_ENTRY = 'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php'
CENTRAL_SOURCE_READER = Path('/opt/mad4b-company-provisioning/bin/release-source-preflight-v1/central_source_identity.py')


def header_version(header):
    versions = re.findall(r'(?mi)^\s*\*?\s*Version:\s*([^\r\n]+)', header[:8192])
    ensure(len(versions)==1 and re.fullmatch(r'[0-9A-Za-z._+-]{1,80}',versions[0].strip()) is not None,
           'source_plugin_version_invalid')
    return versions[0].strip()


def committed_version(repo, commit):
    ensure(re.fullmatch(r'[a-f0-9]{40}',commit or '') is not None,'exact_source_commit_required')
    return header_version(git(repo,'show',commit+':'+CONTROL_PLANE_ENTRY))


def selected_source_status():
    # Current dashboard selection is advisory. It cannot register a package,
    # replace an immutable snapshot, or confer install authority.
    path=CENTRAL_SOURCE_READER
    st=path.lstat()
    ensure(path.resolve()==path and stat.S_ISREG(st.st_mode) and st.st_uid==0
           and not st.st_mode&0o022,'central_source_reader_untrusted')
    # The original reader makes two enrolled WordPress reads (35s each)
    # and a bounded Git inventory/archive. Do not prematurely terminate it
    # at 55s, or fall back to an obsolete selected-source receipt.
    try:
        run=subprocess.run([sys.executable,'-B',str(path)],capture_output=True,text=True,timeout=150,check=False)
    except subprocess.TimeoutExpired as exc:
        raise RouteBlocked('central_source_observation_timeout') from exc
    except OSError as exc:
        raise RouteBlocked('central_source_observation_reader_unavailable') from exc
    ensure(len(run.stdout)<=65536,'central_source_observation_oversize')
    try:
        row=json.loads(run.stdout)
    except ValueError as exc:
        raise RouteBlocked('central_source_observation_response_invalid') from exc
    ensure(isinstance(row,dict),'central_source_observation_response_invalid')
    if (run.returncode!=0 and row.get('contract')=='mad4b.canonical-source-identity.v1'
            and row.get('state')=='BLOCKED' and row.get('authorizing') is False
            and row.get('release_authorized') is False):
        # Preserve temporary worker admission refusal. Never substitute
        # a cached source or retry around the original executor's gate.
        if row.get('reason')=='command_failed:docker:75':
            raise RouteBlocked('central_source_observation_deferred')
        reason=row.get('reason')
        if isinstance(reason,str) and re.fullmatch(r'[a-zA-Z0-9_:-]{1,100}',reason):
            raise RouteBlocked('central_source_observation_blocked:'+reason)
    ensure(run.returncode==0 and row.get('contract')=='mad4b.canonical-source-identity.v1'
           and row.get('source_kind')=='local_integration'
           and row.get('repository_id')=='mad4bdigital-ai/WordPress'
           and row.get('request_option')=='mad4b_release_source_request_v1'
           and all(row.get(k) is False for k in ('authorizing','release_authorized','production_deployment_allowed')),
           'central_source_observation_unavailable')
    repo=canonical_repo(Path(row['repository_path']))
    ref=row['integration_ref'];commit=row['resolved_commit']
    ensure(isinstance(ref,str) and ref.startswith('refs/heads/') and
           re.fullmatch(r'refs/heads/[A-Za-z0-9_][A-Za-z0-9._/-]{0,119}',ref)
           and '..' not in ref and '//' not in ref,'selected_source_ref_invalid')
    ensure(re.fullmatch(r'[a-f0-9]{40}',commit or '') is not None
           and re.fullmatch(r'[a-f0-9]{64}',row.get('source_generation','')) is not None,
           'selected_source_identity_invalid')
    ensure(git(repo,'rev-parse','--verify',ref+'^{commit}')==commit,'selected_source_head_changed')
    version=committed_version(repo,commit)
    ensure(git(repo,'rev-parse','--verify',ref+'^{commit}')==commit,'selected_source_head_changed')
    return {'contract':'mad4b.selected-control-plane-source-status.v1','state':'SOURCE_OBSERVED',
            'selected_ref':ref,'source_commit_sha':commit,'selected_source_version':version,
            'source_generation':row['source_generation'],'observation_only':True,
            'release_certified':False,'write_authorized':False,'authorizing':False}


def verify_registered_package_source(repo: Path, archive: Path, receipt: dict, commit: str) -> dict:
    """Recompute source evidence at the router boundary; never treat it as a grant."""
    try:
        canonical.verify_zip(archive, receipt, commit)
        return canonical.verify_git_package_bytes(repo, archive, commit)
    except canonical.BuildBlocked as exc:
        raise RouteBlocked("registered_package_source_verification_failed:" + str(exc)) from exc


def verify_candidate_package(root: Path, commit: str, data: dict) -> dict:
    # Shared artifact checks: both original routing and snapshot review use these.
    bundle = Path(data.get('canonical_build_dir', ''))
    ensure(bundle.is_dir() and not bundle.is_symlink(), 'build_receipt_unavailable')
    report = read_json(bundle / 'STANDALONE-BUILD-REPORT.json')
    receipt_file = bundle / 'CANONICAL-PACKAGE-RECEIPT.json'
    receipt = read_json(receipt_file)
    ensure(sha256(receipt_file) == data.get('canonical_receipt_sha256'), 'canonical_receipt_tampered')
    name = report.get('zip_filename', '')
    ensure(isinstance(name, str) and re.fullmatch(r'mad4b-site-control-plane-[a-f0-9]{40}\.zip', name),
           'archive_filename_untrusted')
    archive = bundle / name
    ensure(archive.is_file() and not archive.is_symlink(), 'candidate_archive_unavailable')
    ensure(0 < archive.stat().st_size <= MAX_BYTES, 'archive_outside_bounded_24mib')
    ensure(report.get('source_commit_sha') == commit and receipt.get('source_commit_sha') == commit,
           'artifact_source_not_exact_local_head')
    ensure(report.get('build_state') == 'BUILT_UNVERIFIED', 'candidate_build_not_verified')
    ensure(report.get('tests', {}).get('local_tests_passed') is True, 'local_native_tests_not_passed')
    ensure(report.get('php83_syntax_gate', {}).get('state') == 'PASS', 'php83_lint_not_passed')
    ensure(not report.get('staging_certified') and not report.get('publish_authorized'), 'unexpected_certification_claim')
    ensure(archive.stat().st_size == data.get('archive_bytes'), 'candidate_archive_bytes_changed')
    ensure(sha256(archive) == data.get('archive_sha256'), 'candidate_archive_sha_changed')
    source_review = verify_registered_package_source(root, archive, receipt, commit)
    source_qualification = qualify_zip_path(archive)
    ensure(source_qualification.get('state') == 'PASS', 'candidate_python_source_qualification_failed')
    with zipfile.ZipFile(archive) as z:
        ensure(z.testzip() is None, 'candidate_archive_crc_invalid')
        provenance = json.loads(z.read('mad4b-site-control-plane/MAD4B-BUILD-PROVENANCE.json'))
        ensure(provenance.get('source_commit_sha') == commit, 'embedded_provenance_head_mismatch')
        expected_version=committed_version(root,commit)
        ensure(provenance.get('control_plane_version')==receipt.get('control_plane_version')==expected_version
               and header_version(z.read('mad4b-site-control-plane/mad4b-site-control-plane.php').decode('utf-8'))==expected_version,
               'artifact_version_not_exact_committed_source')
    return {'repo': root, 'commit': commit, 'bundle': bundle, 'archive': archive,
            'report': report, 'receipt': receipt, 'index': data, 'git_package_byte_review':source_review,
            'source_qualification': source_qualification}


def require_locked_snapshot(repo: Path, root: Path, commit: str, index_path: Path) -> None:
    # Only host-owned paths and an exact registered, detached, locked checkout.
    for item in (GIT_ROOT, repo, root.parent, root, index_path):
        st = item.lstat()
        ensure(not item.is_symlink() and st.st_uid == 0 and not st.st_mode & 0o022,
               'snapshot_host_ownership_required')
    ensure(stat.S_ISREG(index_path.lstat().st_mode) and not index_path.lstat().st_mode & 0o077,
           'snapshot_index_not_private')
    records = git(repo, 'worktree', 'list', '--porcelain', '-z').split('\0\0')
    fields = [r.split('\0') for r in records]
    matches = [r for r in fields if 'worktree ' + str(root) in r]
    ensure(len(matches) == 1 and 'HEAD ' + commit in matches[0] and 'detached' in matches[0]
           and any(v == 'locked' or v.startswith('locked ') for v in matches[0]), 'snapshot_not_registered_and_locked')


def _verified_snapshot_source(index_path: Path, *, require_locked=False) -> tuple:
    # Exact snapshot checks shared by observation and explicitly selected unsigned source policy.
    # Does not authorize a site install or issue any approval.
    ensure(index_path == DEFAULT_INDEX, 'untrusted_source_index')
    data = read_json(index_path)
    ensure(data.get('contract') == 'mad4b.local-control-plane-release-index.v1', 'index_contract_invalid')
    for key in ('owner_certified', 'write_grants_authorized', 'site_modified', 'automatic_deploy', 'release_authorizing'):
        ensure(data.get(key) is False, 'index_must_not_claim_approval')
    repo = Path(data.get('local_git_path', ''))
    canonical_repo(repo)
    commit = str(data.get('exact_local_commit_sha', ''))
    ensure(re.fullmatch(r'[a-f0-9]{40}', commit) is not None, 'commit_sha_invalid')
    root = SNAPSHOT_ROOT / commit
    ensure(root.is_dir() and root.resolve() == root, 'exact_snapshot_missing')
    ensure(archived_tag(repo,data) == commit, 'local_git_tag_drift')
    ensure(git(root, 'rev-parse', '--path-format=absolute', '--git-common-dir') == git(repo, 'rev-parse', '--path-format=absolute', '--git-common-dir'), 'snapshot_repository_mismatch')
    ensure(git(root, 'rev-parse', 'HEAD') == commit, 'snapshot_head_drift')
    ensure(not git(root, 'branch', '--show-current'), 'snapshot_not_detached')
    ensure(not git(root, 'status', '--porcelain', '--untracked-files=all'), 'dirty_local_source')
    ensure(data.get('release_checkout_policy') == SNAPSHOT_POLICY, 'snapshot_policy_not_selected')
    require_locked_snapshot(repo, root, commit, index_path)
    source = verify_candidate_package(root, commit, data)
    if require_locked:
        require_locked_snapshot(repo, root, commit, index_path)
        ensure(archived_tag(repo,data) == commit and not git(root, 'branch', '--show-current'), 'snapshot_identity_changed_during_verification')
    ensure(read_json(index_path) == data and git(root, 'rev-parse', 'HEAD') == commit and not git(root, 'status', '--porcelain', '--untracked-files=all'), 'snapshot_changed_during_review')
    return source, repo

def development_observation(repo):
    """Resolve only the original selected branch, not the incidental checkout HEAD."""
    from selected_plugin_source_review import host_selection, selected_identity, SourceReviewError
    try:
        selected_repo, evidence=host_selection()
        ensure(git(selected_repo,'rev-parse','--path-format=absolute','--git-common-dir')==
               git(repo,'rev-parse','--path-format=absolute','--git-common-dir'),
               'selected_repository_identity_mismatch')
        branch, selected=selected_identity(evidence,lambda ref:(evidence.get('selected_source') or {}).get('immutable_git_sha'))
        ref='refs/heads/'+branch+'^{commit}'
        head=git(repo,'rev-parse','--verify',ref)
        ensure(re.fullmatch(r'[a-f0-9]{40}',head) is not None,'development_head_invalid')
        again_repo,again=host_selection()
        ensure(again_repo==selected_repo and again==evidence and git(repo,'rev-parse','--verify',ref)==head,
               'development_source_changed_during_review')
        return {'development_head':head,'development_branch':branch,'current_source_receipt_commit':selected,
                'development_observation_state':'CURRENT_RECEIPT' if head==selected else 'SOURCE_PREFLIGHT_REFRESH_REQUIRED'}
    except (RouteBlocked,SourceReviewError,OSError,ValueError,KeyError,subprocess.SubprocessError):
        return {'development_head':None,'development_branch':None,'current_source_receipt_commit':None,
                'development_observation_state':'ORIGINAL_SOURCE_OBSERVATION_UNAVAILABLE'}

def package_identity_observation(source, commit, version, artifact):
    """Project the canonical receipt only after the original byte verifier ran.

    The result is technical evidence, never a signed release manifest or grant.
    """
    receipt=source.get('receipt')
    review=source.get('git_package_byte_review')
    qualification=source.get('source_qualification')
    ensure(isinstance(receipt,dict) and isinstance(review,dict) and isinstance(qualification,dict),
           'verified_package_identity_unavailable')
    ensure(qualification.get('contract')=='mad4b.release-source-qualification.v1'
           and qualification.get('state')=='PASS'
           and qualification.get('execution_authorized') is False
           and qualification.get('behavior_verified') is False,
           'release_source_qualification_receipt_invalid')
    qualification_sha=hashlib.sha256(json.dumps(qualification,sort_keys=True,separators=(',',':')).encode()).hexdigest()
    ensure(receipt.get('contract')=='mad4b.deterministic-control-plane-package.v1'
           and review.get('contract')=='mad4b.local-git-archive-byte-review.v1'
           and review.get('observation_only') is True
           and review.get('release_authorized') is False
           and review.get('deployment_performed') is False,
           'verified_package_identity_contract_invalid')
    ensure(re.fullmatch(r'[a-f0-9]{40}',commit or '') is not None
           and re.fullmatch(r'[a-f0-9]{64}',artifact or '') is not None
           and isinstance(version,str) and 0<len(version)<=64
           and receipt.get('source_commit_sha')==review.get('source_commit_sha')==commit
           and receipt.get('archive_sha256')==review.get('archive_sha256')==artifact
           and receipt.get('control_plane_version')==version,
           'verified_package_identity_mismatch')
    size=receipt.get('archive_bytes')
    count=review.get('source_blob_matches')
    ensure(type(size) is int and 0<size<=MAX_BYTES
           and type(count) is int and count>0
           and receipt.get('manifest_file_count')==count
           and all(isinstance(receipt.get(k),str) and re.fullmatch(r'[a-f0-9]{64}',receipt[k])
                   for k in ('build_fingerprint','package_manifest_digest')),
           'verified_package_identity_fields_invalid')
    return {'contract':'mad4b.local-package-identity-observation.v1',
            'version':version,'source_commit_sha':commit,'archive_sha256':artifact,
            'size_bytes':size,'build_fingerprint':receipt['build_fingerprint'],
            'package_manifest_digest':receipt['package_manifest_digest'],
            'source_blob_matches':count,'source_qualification':qualification,
            'source_qualification_sha256':qualification_sha,'observation_only':True,
            'release_certified':False,'authorizing':False}


def verified_snapshot_review(index_path: Path) -> dict:
    source, repo = _verified_snapshot_source(index_path)
    commit, root = source['commit'], source['repo']
    return {'contract': 'mad4b.local-release-snapshot-review.v1', 'state': 'VERIFIED_UNSIGNED_SNAPSHOT',
            'selected_commit': commit, **development_observation(repo),
            'artifact_sha256': source['report']['archive_sha256'], 'snapshot_path': str(root),
            'package_identity': package_identity_observation(source,commit,
                committed_version(repo,commit),source['report']['archive_sha256']),
            'observation_only': True, 'eligible_to_stage_in_private_host_directory': False,
            'eligible_to_install_on_site': False, 'release_certified': False, 'write_authorized': False,
            'blockers': BLOCKERS}


def plan(site: str, source: dict) -> dict:
    ensure(site in SITES, 'target_not_allowlisted_staging')
    report = source['report']
    return {
        'contract': CONTRACT,
        'target_site': site,
        'target_origin': SITES[site],
        'environment': 'staging',
        'selected_route': SOURCE_MODE,
        'selected_source_sha': source['commit'],
        'local_source_tag': source['index']['immutable_local_tag'],
        'artifact_sha256': report['archive_sha256'],
        'archive_bytes': report['archive_bytes'],
        'build_fingerprint': report['build_fingerprint'],
        'package_manifest_digest': report['package_manifest_digest'],
        'source_integrity_passed': True,
        'fallback_to_github': False,
        'github_access_performed': False,
        'caller_url_or_path_accepted': False,
        'original_host_broker_required': True,
        'host_authority_proof_verified': False,
        'owner_approval_verified': False,
        'release_certified': False,
        'eligible_to_stage_in_private_host_directory': True,
        'eligible_to_install_on_site': False,
        'auto_install': False,
        'mutation_performed': False,
        'blockers': BLOCKERS,
        'existing_host_runner_operation': 'wordpress_plugin_deploy',
        'existing_wordpress_review_ability': 'mad4b/host-source-release',
    }


HANDOFF_METADATA = ('CANONICAL-PACKAGE-RECEIPT.json', 'BUILD-FINGERPRINT.txt',
                    'PACKAGE-MANIFEST-DIGEST.txt', 'MAD4B-BUILD-PROVENANCE.json',
                    'STANDALONE-BUILD-REPORT.json')

def verify_existing_handoff(site: str, source: dict) -> dict:
    # Existing private artifacts only. Never stage, repair, dispatch or grant.
    expected = plan(site, source)
    dest = PRIVATE_STAGE_ROOT / site / source['commit']
    ensure(dest.is_dir() and dest.resolve() == dest, 'existing_handoff_unavailable')
    ensure(dest.stat().st_uid == 0 and dest.stat().st_mode & 0o077 == 0, 'existing_handoff_permissions_invalid')
    names = (*HANDOFF_METADATA, 'ROUTE-PLAN.json', source['archive'].name)
    ensure(set(x.name for x in dest.iterdir()) == set(names), 'existing_handoff_inventory_mismatch')
    for name in names:
        item = dest / name
        ensure(item.is_file() and not item.is_symlink() and item.stat().st_uid == 0 and item.stat().st_mode & 0o077 == 0, 'existing_handoff_file_untrusted')
    ensure(read_json(dest / 'ROUTE-PLAN.json') == expected, 'staging_handoff_identity_conflict')
    for name in HANDOFF_METADATA:
        ensure(sha256(dest / name) == sha256(source['bundle'] / name), 'existing_handoff_metadata_mismatch:' + name)
    archive = dest / source['archive'].name
    ensure(archive.stat().st_size == expected['archive_bytes'] and sha256(archive) == expected['artifact_sha256'], 'staged_archive_mutated')
    canonical.verify_zip(archive, source['receipt'], source['commit'])
    return {'contract':'mad4b.existing-snapshot-handoff-verification.v1',
            'state':'EXISTING_UNSIGNED_HANDOFF_VERIFIED', 'target_site':site,
            'target_origin':expected['target_origin'], 'selected_commit':source['commit'],
            'artifact_sha256':expected['artifact_sha256'], 'files_verified':len(names),
            'observation_only':True, 'new_handoff_created':False,
            'execution_authorized':False, 'eligible_to_install_on_site':False,
            'release_certified':False, 'write_authorized':False, 'blockers':BLOCKERS}

def private_stage(site: str, route: dict, source: dict) -> dict:
    # This is only private VPS artifact staging. The authorised Original host
    # broker must independently verify signatures and issue execution ticket.
    root = PRIVATE_STAGE_ROOT
    ensure(root.parent.is_dir() and not root.parent.is_symlink(), 'private_staging_root_unavailable')
    ensure(not root.is_symlink(), 'private_staging_symlink_denied')
    root.mkdir(mode=0o700, exist_ok=True)
    dest = root / site / route['selected_source_sha']
    ensure(not dest.is_symlink(), 'staging_handoff_symlink_denied')
    if dest.exists():
        prior = read_json(dest / 'ROUTE-PLAN.json')
        ensure(prior == route, 'staging_handoff_identity_conflict')
        ensure(sha256(dest / source['archive'].name) == route['artifact_sha256'], 'staged_archive_mutated')
        return {'state': 'PRIVATE_STAGING_EXISTING_VERIFIED', 'private_handoff_dir': str(dest), 'plan': route}
    dest.parent.mkdir(mode=0o700, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix='.local-release-router-', dir=dest.parent) as tmp:
        tmp_path = Path(tmp)
        for filename in HANDOFF_METADATA:
            shutil.copyfile(source['bundle'] / filename, tmp_path / filename)
            (tmp_path / filename).chmod(0o600)
        shutil.copyfile(source['archive'], tmp_path / source['archive'].name)
        (tmp_path / source['archive'].name).chmod(0o600)
        (tmp_path / 'ROUTE-PLAN.json').write_text(json.dumps(route, sort_keys=True, indent=2) + '\n')
        (tmp_path / 'ROUTE-PLAN.json').chmod(0o600)
        ensure(sha256(tmp_path / source['archive'].name) == route['artifact_sha256'], 'staged_archive_hash_mismatch')
        os.replace(tmp_path, dest)
    return {'state': 'PRIVATE_STAGING_PREPARED_UNSIGNED', 'private_handoff_dir': str(dest), 'plan': route}


def resolve_install_target(target, site_uuid):
    ensure(re.fullmatch(r'[a-z][a-z0-9-]{2,47}:[a-z][a-z0-9_-]{1,39}', target or '') is not None,
           'exact_company_environment_required')
    ensure(re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}', site_uuid or '') is not None,
           'exact_site_uuid_required')
    try:
        result = subprocess.run([sys.executable, '-B', str(TRANSPORT / 'dynamic-site-binding-v1/resolver.py'),
                                 'plan', '--target', target, '--site-uuid', site_uuid, '--operation', INSTALL_OPERATION],
                                check=True, capture_output=True, text=True, timeout=90)
        data = json.loads(result.stdout)
    except (OSError, ValueError, subprocess.SubprocessError) as exc:
        raise RouteBlocked('destination_lookup_unavailable') from exc
    if 'destination' in data:
        d = data['destination']
        ensure(d['site_uuid'] == site_uuid and d['company_id'] + ':' + d['environment'] == target,
               'destination_scope_mismatch')
    return data


def private_root_file(path):
    ensure(path.is_file() and path.resolve() == path and path.stat().st_uid == 0
           and not path.stat().st_mode & 0o077, 'untrusted_host_registration')


def exact_candidate(commit, artifact):
    ensure(re.fullmatch(r'[a-f0-9]{40}', commit or '') is not None and
           re.fullmatch(r'[a-f0-9]{64}', artifact or '') is not None, 'exact_commit_and_artifact_required')
    pinned = read_json(DEFAULT_INDEX)
    if pinned.get('exact_local_commit_sha') == commit and pinned.get('archive_sha256') == artifact:
        return verified_source(DEFAULT_INDEX)
    path = EXACT_INDEX / (artifact + '.json')
    private_root_file(path)
    row = read_json(path)
    ensure(row.get('contract') == 'mad4b.registered-exact-release-candidate.v1' and
           row.get('source_commit_sha') == commit and row.get('archive_sha256') == artifact,
           'registered_candidate_identity_mismatch')
    repo = canonical_repo(CANONICAL_REPO)
    audit = row['audit_commit']
    ensure(re.fullmatch(r'[a-f0-9]{40}', audit) is not None and
           re.fullmatch(r'reports/[a-zA-Z0-9._-]+[.]json', row['receipt_git_path']) is not None,
           'registered_receipt_reference_invalid')
    ensure(git(repo, 'cat-file', '-t', commit) == 'commit', 'source_commit_unavailable')
    receipt = json.loads(git(repo, 'show', audit + ':' + row['receipt_git_path']))
    archive = Path(row['archive_path'])
    ensure(archive.resolve() == archive and archive.is_file() and archive.stat().st_uid == 0
           and not archive.stat().st_mode & 0o022 and 0 < archive.stat().st_size <= MAX_BYTES,
           'registered_archive_untrusted')
    ensure(receipt['archive_sha256'] == artifact and sha256(archive) == artifact,
           'registered_archive_digest_mismatch')
    source_review = verify_registered_package_source(repo, archive, receipt, commit)
    return {'commit':commit, 'archive':archive, 'receipt':receipt, 'report':receipt,
            'git_package_byte_review':source_review,
            'allowed_target':row.get('allowed_target'), 'allowed_site_uuid':row.get('allowed_site_uuid')}


LOCAL_BUILD_SCOPES=(canonical.PLUGIN.as_posix(),
                    'tools/mad4b_standalone_build.py',
                    'wp-content/plugins/mcp-adapter.zip')
COMPANY_MANAGER_SCOPE='wp-content/plugins/mad4b-company-portfolio-manager'

def compare_release_source_scope(repo,previous,target,*,scopes=LOCAL_BUILD_SCOPES,read_git=None):
    """Compare immutable Git scopes; do not infer a verified build or a grant."""
    reader=git if read_git is None else read_git
    ensure(all(isinstance(c,str) and re.fullmatch(r'[a-f0-9]{40}',c)
               for c in (previous,target)), 'exact_comparison_commits_required')
    kind=reader(repo,'cat-file','-t',target).strip()
    ensure(kind in ('commit',b'commit'),'comparison_target_commit_required')
    reader(repo,'merge-base','--is-ancestor',previous,target)
    rows=[]
    for path in scopes:
        old=reader(repo,'ls-tree','-z',previous,'--',path)
        new=reader(repo,'ls-tree','-z',target,'--',path)
        ensure(bool(old) and bool(new),'comparison_source_scope_unavailable')
        old=old.encode() if isinstance(old,str) else old
        new=new.encode() if isinstance(new,str) else new
        rows.append({'path':path,'unchanged':old==new,
            'previous_tree_entry_sha256':hashlib.sha256(old).hexdigest(),
            'target_tree_entry_sha256':hashlib.sha256(new).hexdigest()})
    return rows

def historical_reference_comparison(repo,commit,references):
    # References are observed from the original private index only.
    # No historical artifact is considered a current candidate.
    rows=[]
    refs=sorted(set(references)-{commit})
    for previous in refs[:8]:
        try:
            scopes=compare_release_source_scope(repo,previous,commit,
                scopes=LOCAL_BUILD_SCOPES+(COMPANY_MANAGER_SCOPE,))
            rows.append({'source_commit':previous,'state':'SOURCE_SCOPE_COMPARED',
                         'scopes':scopes,
                         'local_build_scope_unchanged':all(r['unchanged'] for r in scopes[:len(LOCAL_BUILD_SCOPES)]),
                         'authorizing':False})
        except (RouteBlocked,OSError,ValueError,KeyError,TypeError,subprocess.SubprocessError):
            rows.append({'source_commit':previous,'state':'SOURCE_COMPARISON_UNAVAILABLE',
                         'authorizing':False})
    return {'contract':'mad4b.selected-source-reference-comparison.v1',
            'selected_commit':commit,'references':rows,'reference_count':len(refs),
            'comparison_budget_exceeded':len(refs)>8,'source_comparison_only':True,
            'prior_test_results_verified':False,'mandatory_gate_reuse_authorized':False,
            'release_certified':False,'authorizing':False}

def artifact_review(commit):
    """One advisory reader of the original exact artifact records.

    Historical snapshots remain strict for execution. A missing old snapshot
    must not hide a different selected Git commit or its registered artifacts.
    """
    ensure(isinstance(commit,str) and re.fullmatch(r'[a-f0-9]{40}',commit), 'exact_commit_required')
    repo=canonical_repo(CANONICAL_REPO)
    version=committed_version(repo,commit)
    result={'contract':'mad4b.selected-release-artifact-review.v1','selected_commit':commit,
            'source_version':version,'state':'EXACT_RELEASE_ARTIFACT_REQUIRED',
            'artifacts':[],'artifact_sha256':None,'historical_snapshot_state':'NOT_APPLICABLE',
            'observation_only':True,'release_certified':False,'write_authorized':False,
            'eligible_to_install_on_site':False,'authorizing':False}
    candidates={}
    references=set()
    try:
        private_root_file(DEFAULT_INDEX)
        historical=read_json(DEFAULT_INDEX)
        result['historical_snapshot_state']='HISTORICAL_REFERENCE_ONLY'
        previous=historical.get('exact_local_commit_sha')
        if historical.get('contract')=='mad4b.local-control-plane-release-index.v1' and isinstance(previous,str) and re.fullmatch(r'[a-f0-9]{40}',previous):
            references.add(previous)
        if historical.get('exact_local_commit_sha')==commit:
            try:
                old=verified_snapshot_review(DEFAULT_INDEX)
                candidates[old['artifact_sha256']]={'archive_sha256':old['artifact_sha256'],
                    'record_kind':'locked_snapshot','package_identity':old['package_identity']}
                result['historical_snapshot_state']='VERIFIED'
            except (RouteBlocked,OSError,ValueError,KeyError,subprocess.SubprocessError):
                result['historical_snapshot_state']='HISTORICAL_SNAPSHOT_UNAVAILABLE'
    except (RouteBlocked,OSError,ValueError,KeyError):
        result['historical_snapshot_state']='HISTORICAL_REFERENCE_UNAVAILABLE'
    try:
        st=EXACT_INDEX.lstat()
        ensure(stat.S_ISDIR(st.st_mode) and not EXACT_INDEX.is_symlink() and st.st_uid==0
               and not st.st_mode&0o077,'exact_registry_untrusted')
        paths=sorted(EXACT_INDEX.glob('*.json'))
        ensure(len(paths)<=256,'exact_registry_budget_exceeded')
        for path in paths:
            try:
                private_root_file(path)
                row=read_json(path)
                previous=row.get('source_commit_sha')
                digest=row.get('archive_sha256')
                if (row.get('contract')=='mad4b.registered-exact-release-candidate.v1'
                        and isinstance(previous,str) and re.fullmatch(r'[a-f0-9]{40}',previous)
                        and isinstance(digest,str) and re.fullmatch(r'[a-f0-9]{64}',digest)
                        and path.name==digest+'.json'):
                    references.add(previous)
                if previous!=commit:continue
                ensure(isinstance(digest,str) and path.name==digest+'.json','exact_registry_filename_mismatch')
                source=exact_candidate(commit,digest)
                with zipfile.ZipFile(source['archive']) as z:
                    ensure(header_version(z.read(CONTROL_PLANE_ENTRY.removeprefix('wp-content/plugins/')).decode('utf-8'))==version,
                           'registered_archive_version_mismatch')
                candidates[digest]={'archive_sha256':digest,'record_kind':'exact_registry',
                    'allowed_target':source.get('allowed_target'),'allowed_site_uuid':source.get('allowed_site_uuid'),
                    'package_identity':package_identity_observation(source,commit,version,digest)}
            except (RouteBlocked,OSError,ValueError,KeyError,TypeError,zipfile.BadZipFile,subprocess.SubprocessError):
                continue
    except (RouteBlocked,OSError):
        result['registry_state']='EXACT_REGISTRY_UNAVAILABLE'
    result['source_reference_comparison']=historical_reference_comparison(repo,commit,references)
    result['artifacts']=list(candidates.values())
    if len(candidates)==1:
        result.update(state='VERIFIED_UNSIGNED_BUILD',artifact_sha256=next(iter(candidates)),
                      package_identity=next(iter(candidates.values()))['package_identity'])
    elif len(candidates)>1:
        result['state']='MULTIPLE_VERIFIED_ARTIFACTS_REVIEW_REQUIRED'
    return result


def original_registrar_observation():
    """Read the original registrar status, never infer site grants from it."""
    path = TRANSPORT / 'native-313-independent/original-v3-registrar-v1/root_intake.py'
    unavailable = {'state': 'ORIGINAL_REGISTRAR_STATUS_UNAVAILABLE',
                   'observed': False, 'authorizing': False}
    try:
        st = path.lstat()
        ensure(path.resolve() == path and stat.S_ISREG(st.st_mode)
               and st.st_uid == 0 and not st.st_mode & 0o022,
               'original_registrar_status_untrusted')
        run = subprocess.run([sys.executable, '-B', str(path), 'status'],
                             capture_output=True, text=True, timeout=20, check=True)
        ensure(len(run.stdout) <= 65536, 'original_registrar_status_oversize')
        row = json.loads(run.stdout)
        ensure(isinstance(row, dict)
               and row.get('contract') == 'mad4b.original-v3.provider-registrar-status.v1'
               and row.get('scope') == 'mad4b-central:staging'
               and all(row.get(k) is False for k in
                       ('job_dispatched', 'tenant_grants_created', 'wordpress_changed')),
               'original_registrar_status_invalid')
        owner = row.get('global_owner')
        ensure(isinstance(owner, dict) and owner.get('authorization_conferred') is False
               and owner.get('state') in ('OWNER_NOT_REGISTERED', 'OWNER_IDENTITY_VERIFIED', 'OWNER_REVOKED')
               and isinstance(row.get('signed_registration_state'), str)
               and all(type(row.get(k)) is bool for k in
                       ('signed_registration_received', 'role_provenance_verified', 'signer_handles_activated')),
               'original_registrar_owner_status_invalid')
        ensure(owner['state'] != 'OWNER_IDENTITY_VERIFIED' or
               (row['signed_registration_received'] and row['role_provenance_verified']
                and bool(owner.get('global_owner_uuid'))),
               'original_owner_identity_unverified')
        return {'state': owner['state'], 'observed': True, 'authorizing': False,
                'signed_registration_state': row['signed_registration_state'],
                'role_provenance_verified': row['role_provenance_verified'],
                'signer_handles_activated': row['signer_handles_activated']}
    except (RouteBlocked, OSError, ValueError, TypeError, KeyError, subprocess.SubprocessError):
        return unavailable


def authority_readiness():
    # Registration and unsigned defaults are evidence of policy/availability,
    # never evidence of an issued or currently active tenant grant.
    base = TRANSPORT / 'host-authority-v133-v3-issuer-standby'
    policy_state = 'UNVERIFIED'
    try:
        path = base / 'INSTALL-MANIFEST.json'
        private_root_file(path)
        row = read_json(path)
        ensure(row.get('contract') == 'mad4b.host-v133.verified-original-v3-source-standby.v1',
               'v3_registration_contract_invalid')
        standby = row.get('activation_state') == 'VERIFIED_ROOT_PRIVATE_SOURCE_STANDBY_NOT_EXECUTABLE'
        reason = 'V3_PROVIDER_STANDBY' if standby else 'V3_TENANT_LOOKUP_BINDING_UNAVAILABLE'
        policy_path = base / 'standing_write_policy.json'
        private_root_file(policy_path)
        ensure(sha256(policy_path) == row['files']['standing_write_policy.json'],
               'standing_policy_digest_mismatch')
        policy = read_json(policy_path)
        ensure(policy.get('contract') == 'mad4b.host-v130.standing-write-defaults.v1'
               and policy.get('default_connection_mode') == 'persistent'
               and policy.get('default_write_mode') == 'persistent'
               and 'write_entitlement_expires_epoch' in policy
               and policy['write_entitlement_expires_epoch'] is None
               and policy.get('default_write_enabled_after_signed_enrollment') is True
               and policy.get('independent_highwater_required') is True
               and policy.get('exact_operation_grant_required') is True
               and policy.get('auto_activate_unsigned_grants') is False
               and policy.get('production_requires_independent_authorization') is True,
               'standing_policy_invalid')
        policy_state = 'PERSISTENT_UNTIL_REVOKED'
    except (RouteBlocked, OSError, ValueError, KeyError, TypeError):
        reason = 'V3_REGISTRATION_OR_POLICY_UNAVAILABLE'
    # Legacy Original305 lease expiry is not a tenant V3 revocation decision.
    registrar = original_registrar_observation()
    return {'state':reason, 'tenant_grants_checked':False, 'tenant_grant_state':'UNKNOWN',
            'exact_grant_verified':False, 'standing_policy_state':policy_state,
            'standing_capability_verified':False,
            'independent_highwater_state':'NOT_CHECKED',
            'legacy_lease_expiry_implies_v3_revocation':False,
            'owner_renewal_required':None,
            'automatic_highwater_refresh_available':False,
            'original_registrar':registrar,
            'next_action':('REVIEW_ORIGINAL_OWNER_REGISTRATION' if registrar['state']=='OWNER_NOT_REGISTERED'
                           else 'RESOLVE_REGISTERED_V3_READ_PROVIDER')}


def native_install_provider_status():
    import importlib.util
    base = TRANSPORT / 'native-313-independent/dynamic-operation-registry-v1/enrolled'
    try:
        path = base / 'registry.py'
        private_root_file(path)
        spec = importlib.util.spec_from_file_location('mad4b_exact_release_registry_reader', path)
        ensure(spec is not None and spec.loader is not None, 'native_registry_import_unavailable')
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        registry = module.Registry(base)
        enrolled = INSTALL_OPERATION in registry.manifests
        return {'state':'NATIVE_INSTALL_PROVIDER_ENROLLED' if enrolled else 'NATIVE_INSTALL_PROVIDER_NOT_ENROLLED',
                'registry_verified':True, 'operation_enrolled':enrolled, 'dispatch_binding_verified':False}
    except (RouteBlocked, OSError, ValueError, ImportError, RuntimeError, AttributeError, KeyError, TypeError):
        return {'state':'NATIVE_OPERATION_REGISTRY_UNAVAILABLE','registry_verified':False,
                'operation_enrolled':False,'dispatch_binding_verified':False}


def exact_install_plan(target, site_uuid, commit, artifact):
    source = exact_candidate(commit, artifact)
    ensure(source.get('allowed_target') in (None, target) and
           source.get('allowed_site_uuid') in (None, site_uuid), 'artifact_target_scope_mismatch')
    resolved = resolve_install_target(target, site_uuid)
    authority = authority_readiness()
    native = native_install_provider_status()
    destination = resolved.get('destination')
    blockers = [] if destination else [resolved['state']]
    if not authority['exact_grant_verified']:
        blockers.append(authority['state'])
    if not native['operation_enrolled']:
        blockers.append(native['state'])
    if not native['dispatch_binding_verified']:
        blockers.append('NATIVE_INSTALL_DISPATCH_BINDING_UNAVAILABLE')
    # The existing broker only admits staging execution. Private preparation is target-neutral.
    if not target.endswith(':staging'):
        blockers.append('target_execution_policy_not_verified')
    plan = {'contract':'mad4b.exact-install-request.v1', 'target':target, 'site_uuid':site_uuid,
            'operation':INSTALL_OPERATION, 'source_commit_sha':commit, 'artifact_sha256':artifact,
            'archive_bytes':source['archive'].stat().st_size, 'destination':destination,
            'target_certification_state':'NOT_EVALUATED',
            'authority':authority, 'native_executor':native, 'blockers':blockers, 'source_integrity_passed':True,
            'git_package_byte_review':source.get('git_package_byte_review'),
            'eligible_to_install_on_site':bool(destination and authority['exact_grant_verified'] and not blockers),
            'eligible_to_stage_in_private_host_directory':bool(destination),
            'dispatch_performed':False, 'mutation_performed':False}
    return plan, source


def stage_exact_request(plan, source):
    ensure(plan['eligible_to_stage_in_private_host_directory'], 'exact_handoff_destination_not_eligible')
    # Private handoff is independent of execution eligibility; it never dispatches.
    request = {k:plan[k] for k in ('contract','target','site_uuid','operation','source_commit_sha',
                                   'artifact_sha256','archive_bytes','destination')}
    request['state'] = 'PRIVATE_UNSIGNED_REQUEST_NOT_DISPATCHABLE'
    identity = hashlib.sha256(json.dumps(request,sort_keys=True,separators=(',',':')).encode()).hexdigest()
    REQUEST_ROOT.mkdir(mode=0o700, exist_ok=True)
    ensure(REQUEST_ROOT.resolve() == REQUEST_ROOT and REQUEST_ROOT.stat().st_uid == 0
           and not REQUEST_ROOT.stat().st_mode & 0o077, 'untrusted_request_root')
    dest = REQUEST_ROOT / identity
    def check():
        ensure(dest.is_dir() and dest.resolve() == dest and dest.stat().st_uid == 0
               and not dest.stat().st_mode & 0o077, 'untrusted_existing_request')
        for name in ('REQUEST.json','candidate.zip','RECEIPT.json'):
            private_root_file(dest / name)
        ensure(read_json(dest/'REQUEST.json') == request and read_json(dest/'RECEIPT.json') == source['receipt']
               and sha256(dest/'candidate.zip') == plan['artifact_sha256'], 'staged_request_drift')
    if not dest.exists():
        with tempfile.TemporaryDirectory(prefix='.request-',dir=REQUEST_ROOT) as tmp:
            t = Path(tmp)
            for name, value in (('REQUEST.json',request),('RECEIPT.json',source['receipt'])):
                (t/name).write_text(json.dumps(value,sort_keys=True,indent=2)+'\n')
                (t/name).chmod(0o600)
            shutil.copyfile(source['archive'],t/'candidate.zip')
            (t/'candidate.zip').chmod(0o600)
            ensure(sha256(t/'candidate.zip') == plan['artifact_sha256'], 'staged_request_drift')
            try:
                os.rename(t,dest)
            except OSError:
                if not dest.is_dir():
                    raise
    check()
    return dict(plan, state=request['state'], request_id=identity, private_handoff_dir=str(dest), dispatch_performed=False, mutation_performed=False)


def broker_plan_candidate(plan, source, rehearsal_id):
    """Create an unsigned exact native-plan candidate, never a live Broker job."""
    ensure(re.fullmatch(r'[0-9]{10}-[a-f0-9]{16}', rehearsal_id or '') is not None,
           'invalid_preimage_receipt_id')
    dest = plan.get('destination') or {}
    ensure(plan['eligible_to_stage_in_private_host_directory'] and
           plan['target'] == f"{dest.get('company_id')}:{dest.get('environment')}" and
           plan['site_uuid'] == dest.get('site_uuid'), 'broker_plan_target_not_eligible')
    # Only the existing protected backup capture root; no caller paths.
    root = PREIMAGE_ROOT / rehearsal_id
    ensure(root.is_dir() and root.resolve() == root and root.stat().st_uid == 0
           and not root.stat().st_mode & 0o077, 'untrusted_preimage_root')
    for name in ('receipt.json','manifest.json','preimage.tar.gz'):
        private_root_file(root/name)
    receipt = read_json(root/'receipt.json')
    manifest = read_json(root/'manifest.json')
    ensure(receipt.get('contract') == 'mad4b.live-plugin-preimage-isolated-rehearsal.v1'
           and receipt.get('target') == plan['target']
           and receipt.get('site_uuid') == plan['site_uuid']
           and receipt.get('artifact_sha256') == plan['artifact_sha256']
           and receipt.get('live_preimage_stable') is True
           and receipt.get('isolated_install_verified') is True
           and receipt.get('remote_write_performed') is False
           and receipt.get('live_install_performed') is False
           and receipt.get('signed_operation_grant_issued') is False
           and receipt.get('captured_live_files') == len(manifest)
           and receipt.get('isolated_restore_verified_files') == len(manifest)
           and receipt.get('backup_bytes') == (root/'preimage.tar.gz').stat().st_size
           and receipt.get('backup_sha256') == sha256(root/'preimage.tar.gz'),
           'preimage_receipt_scope_or_integrity_mismatch')
    handoff = stage_exact_request(plan, source)
    body = {'contract':BROKER_PLAN_CONTRACT, 'company':dest['company_id'],
            'environment':dest['environment'], 'site_uuid':plan['site_uuid'],
            'origin':dest['canonical_origin'], 'target_host_id':dest['host_id'],
            'binding_fingerprint':dest['binding_fingerprint'],
            'operation_id':INSTALL_OPERATION, 'source_commit_sha':plan['source_commit_sha'],
            'artifact_sha256':plan['artifact_sha256'], 'archive_bytes':plan['archive_bytes'],
            'request_id':handoff['request_id'], 'preimage_receipt_id':rehearsal_id,
            'preimage_receipt_sha256':sha256(root/'receipt.json'),
            'preimage_manifest_sha256':sha256(root/'manifest.json'),
            'preimage_archive_sha256':receipt['backup_sha256'],
            'preimage_files':len(manifest), 'candidate_files':receipt['candidate_files'],
            'commit_time_preimage_recheck_required':True,
            'independent_signed_grant_required':True,
            'independent_postwrite_readback_required':True}
    # Same canonical hash convention as Original306 admission.checked_plan.
    digest = hashlib.sha256(json.dumps(body,sort_keys=True,ensure_ascii=False,
                                      separators=(',',':')).encode('utf-8')).hexdigest()
    body['plan_sha256'] = digest
    store = REQUEST_ROOT / handoff['request_id']
    name = store / ('BROKER-PLAN-CANDIDATE-'+digest+'.json')
    # Immutable content-addressed review evidence. Not the live Broker store.
    if not name.exists():
        with tempfile.NamedTemporaryFile(mode='w',dir=store,prefix='.broker-plan-',delete=False) as f:
            tmp=Path(f.name)
            try:
                os.fchmod(f.fileno(),0o600)
                json.dump(body,f,sort_keys=True,indent=2)
                f.write('\n');f.flush();os.fsync(f.fileno())
                try: os.link(tmp,name,follow_symlinks=False)
                except FileExistsError: pass
            finally:
                tmp.unlink(missing_ok=True)
    private_root_file(name)
    ensure(read_json(name) == body,'broker_plan_candidate_drift')
    return {'state':'UNSIGNED_BROKER_PLAN_CANDIDATE', 'plan':body,
            'candidate_path':str(name), 'broker_plan_registered':False,
            'standing_authority_verified':False,'job_created':False,
            'dispatch_performed':False,'mutation_performed':False}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=('status', 'plan', 'stage', 'snapshot-review', 'verify-existing-handoff', 'resolve-install-target', 'broker-plan', 'plugin-source-review', 'plugin-build-preview', 'plugin-contract-review', 'runtime-component-review', 'selected-source-status', 'artifact-review'))
    parser.add_argument('--site', choices=tuple(SITES))
    parser.add_argument('--source', default='local-git', help='Local Git only; no implicit GitHub fallback')
    parser.add_argument('--target', help='Registered company:environment')
    parser.add_argument('--site-uuid', help='Exact registered WordPress site identity')
    parser.add_argument('--commit', help='Exact registered source commit')
    parser.add_argument('--artifact-sha256', help='Exact registered archive digest')
    parser.add_argument('--preimage-receipt-id')
    parser.add_argument('--plugin', help='Exact plugin slug for non-authorizing source review')
    parser.add_argument('--review-version', help='Inspect an existing Git review snapshot, not an admitted release')
    parser.add_argument('--baseline-commit', help='Exact ancestor for non-authorizing component version review')
    args = parser.parse_args()
    if args.action == 'artifact-review':
        ensure(args.source=='local-git' and args.commit and not any((args.site,args.target,args.site_uuid,args.artifact_sha256,args.preimage_receipt_id,args.plugin,args.review_version,args.baseline_commit)),
               'artifact_review_exact_commit_only')
        print(json.dumps(artifact_review(args.commit),sort_keys=True,indent=2))
        return 0
    if args.action == 'status':
        ensure(args.source=='local-git' and not any((args.site,args.target,args.site_uuid,args.commit,args.artifact_sha256,args.preimage_receipt_id,args.plugin,args.review_version,args.baseline_commit)),
               'status_has_no_caller_scope')
        source=selected_source_status()
        result=artifact_review(source['source_commit_sha'])
        ensure(selected_source_status()==source,'selected_source_changed_during_review')
        print(json.dumps({**result,'selected_source':source},sort_keys=True,indent=2))
        return 0
    if args.action == 'selected-source-status':
        ensure(args.source=='local-git' and not any((args.site,args.target,args.site_uuid,args.commit,args.artifact_sha256,args.preimage_receipt_id,args.plugin,args.review_version,args.baseline_commit)),
               'selected_source_status_has_no_caller_scope')
        print(json.dumps(selected_source_status(),sort_keys=True,indent=2))
        return 0
    if args.action == 'runtime-component-review':
        ensure(args.commit and args.baseline_commit and args.source == 'local-git'
               and not any((args.plugin,args.review_version,args.site,args.target,args.site_uuid,args.artifact_sha256,args.preimage_receipt_id)),
               'runtime_component_review_arguments_required')
        from runtime_release_set_review import prepare
        print(json.dumps(prepare(canonical_repo(CANONICAL_REPO),args.baseline_commit,args.commit),sort_keys=True,indent=2))
        return 0
    ensure(args.baseline_commit is None,'unexpected_baseline_commit')
    if args.action == 'plugin-contract-review':
        ensure(args.plugin and args.commit and args.target and args.site_uuid
               and args.source == 'local-git' and not any((args.site,args.artifact_sha256,args.preimage_receipt_id)),
               'plugin_contract_review_arguments_required')
        from generic_plugin_contract_preflight import contract_preflight
        observed = resolve_install_target(args.target,args.site_uuid)
        result = contract_preflight(canonical_repo(CANONICAL_REPO),
                                    args.plugin,args.commit,args.review_version,
                                    args.target,args.site_uuid,observed)
        print(json.dumps(result,sort_keys=True,indent=2))
        return 0
    if args.action in ('plugin-source-review','plugin-build-preview'):
        ensure(args.plugin and args.commit and args.source == 'local-git'
               and not any((args.site,args.target,args.site_uuid,args.artifact_sha256,args.preimage_receipt_id)),
               'plugin_source_review_arguments_required')
        from generic_plugin_source_review import review, build_candidate
        repo = canonical_repo(CANONICAL_REPO)
        if args.action == 'plugin-build-preview':
            result, _ = build_candidate(repo, args.plugin, args.commit, args.review_version)
        else:
            result = review(repo, args.plugin, args.commit, args.review_version)
        print(json.dumps(result, sort_keys=True, indent=2))
        return 0
    ensure(args.plugin is None and args.review_version is None, 'unexpected_plugin_review_arguments')
    if args.action == 'broker-plan':
        ensure(args.target and args.site_uuid and args.site is None and args.source == 'local-git', 'exact_target_arguments_required')
        p, source = exact_install_plan(args.target, args.site_uuid, args.commit, args.artifact_sha256)
        result = broker_plan_candidate(p, source, args.preimage_receipt_id)
        print(json.dumps(result, sort_keys=True, indent=2))
        return 0
    ensure(args.preimage_receipt_id is None, 'unexpected_preimage_receipt')
    if args.action in ('plan', 'stage') and args.target is not None:
        ensure(args.site is None and args.source == 'local-git', 'exact_target_arguments_required')
        p, source = exact_install_plan(args.target, args.site_uuid, args.commit, args.artifact_sha256)
        result = stage_exact_request(p, source) if args.action == 'stage' else p
        print(json.dumps(result, sort_keys=True, indent=2))
        return 0 if args.action == 'plan' or result.get('request_id') else 3
    ensure(args.commit is None and args.artifact_sha256 is None, 'unexpected_artifact_arguments')
    if args.action == 'resolve-install-target':
        ensure(args.target and args.site_uuid and args.site is None and args.source == 'local-git',
               'exact_company_environment_and_uuid_required')
        result = resolve_install_target(args.target, args.site_uuid)
        print(json.dumps(result, sort_keys=True))
        return 0 if 'destination' in result else 3
    ensure(args.target is None and args.site_uuid is None, 'unexpected_target_arguments')
    ensure(args.source == 'local-git', 'remote_source_disabled_by_owner_policy')
    if args.action == 'snapshot-review':
        ensure(args.site is None, 'snapshot_review_has_no_target_dispatch')
        print(json.dumps(verified_snapshot_review(DEFAULT_INDEX), sort_keys=True, indent=2))
        return 0
    if args.action == 'verify-existing-handoff':
        ensure(args.site in SITES, 'allowlisted_site_required')
        source, _ = _verified_snapshot_source(DEFAULT_INDEX)
        print(json.dumps(verify_existing_handoff(args.site, source), sort_keys=True, indent=2))
        return 0
    ensure(args.site in SITES, 'allowlisted_site_required')
    source = verified_source(DEFAULT_INDEX)
    if args.action == 'plan':
        result = plan(args.site, source)
    else:
        route = plan(args.site, source)
        result = private_stage(args.site, route, source)
    print(json.dumps(result, sort_keys=True, indent=2))
    return 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except (RouteBlocked, ValueError, KeyError, OSError, json.JSONDecodeError, zipfile.BadZipFile, subprocess.SubprocessError) as exc:
        print('BLOCKED: ' + str(exc), file=sys.stderr)
        raise SystemExit(3)
