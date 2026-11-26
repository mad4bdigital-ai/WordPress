"""Read-only plugin source review bound to the original Host source selection.

Does not stage packages, modify selection, certify a release or authorize execution.
"""
import argparse
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys

from generic_plugin_source_review import review, SourceReviewError

CONFIG = Path('/opt/mad4b-company-provisioning/config/release-source-host-config.json')
PREFLIGHT = Path('/opt/mad4b-company-provisioning/bin/release-source-preflight-v1/source_preflight.py')
REPOSITORY = 'mad4bdigital-ai/WordPress'


def require(ok, reason):
    if not ok:
        raise SourceReviewError(reason)


def selected_identity(selection, resolve_ref):
    require(isinstance(selection, dict) and
            selection.get('contract') == 'mad4b.release-source-selection-status.v1' and
            selection.get('receipt_integrity_verified') is True and
            selection.get('production_deployment_allowed') is False,
            'ORIGINAL_SELECTION_RECEIPT_REQUIRED')
    source = selection.get('selected_source')
    require(isinstance(source, dict) and source.get('type') == 'local_integration' and
            source.get('repository') == REPOSITORY and
            source.get('origin_verified') == 'host_git_ref',
            'LOCAL_INTEGRATION_SELECTION_REQUIRED')
    ref, commit = source.get('reference'), source.get('immutable_git_sha')
    require(isinstance(ref, str) and re.fullmatch(r'[A-Za-z0-9_][A-Za-z0-9._/-]{0,119}', ref)
            and '..' not in ref and '//' not in ref and '@{' not in ref,
            'INVALID_SELECTED_BRANCH')
    require(isinstance(commit, str) and re.fullmatch(r'[a-f0-9]{40}', commit),
            'INVALID_SELECTED_COMMIT')
    require(resolve_ref(ref) == commit, 'SELECTED_SOURCE_HEAD_CHANGED_REFRESH_ORIGINAL_PREFLIGHT')
    return ref, commit


def command(argv):
    return subprocess.run(argv, capture_output=True, text=True, check=True, timeout=25,
                          env={**os.environ, 'GIT_TERMINAL_PROMPT': '0'}).stdout.strip()


def trusted_file(path):
    st = path.lstat()
    require(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and not st.st_mode & 0o022
            and path.resolve() == path, 'UNTRUSTED_ORIGINAL_SOURCE_INTERFACE')
    return path.read_bytes()


def canonical_repository():
    """Reuse the original deployed exact canonical Git reader.
    No caller-selected module, repository root or release authority.
    """
    import importlib.util
    path=PREFLIGHT.with_name('canonical_source_read.py')
    raw=trusted_file(path)
    spec=importlib.util.spec_from_file_location('_mad4b_original_canonical_source_read',path)
    require(spec is not None and spec.loader is not None,'ORIGINAL_CANONICAL_READER_UNAVAILABLE')
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    repo=module.repository()
    require(trusted_file(path)==raw,'ORIGINAL_CANONICAL_READER_CHANGED')
    return repo


def verify_repository(repo):
    require(repo.is_absolute() and repo.resolve()==repo and repo.is_dir()
            and repo.stat().st_uid==0 and not repo.stat().st_mode&0o022,
            'ORIGINAL_HOST_REPOSITORY_UNTRUSTED')
    if not str(repo).startswith('/opt/mad4b-company-provisioning/'):
        # Existing Host preflight also checks the exact canonical repository.
        # A different root is accepted only if the original reader confirms
        # the same identity, including the real Git common directory.
        require(repo==canonical_repository(),'ORIGINAL_HOST_REPOSITORY_UNTRUSTED')


def host_selection():
    raw = trusted_file(CONFIG)
    trusted_file(PREFLIGHT)
    config = json.loads(raw)
    require(config.get('contract') == 'mad4b.release-source-host-config.v1',
            'ORIGINAL_HOST_CONFIG_INVALID')
    repo = Path(config['repo'])
    verify_repository(repo)
    selection = json.loads(command([sys.executable, '-B', str(PREFLIGHT), '--show-selection']))
    require(trusted_file(CONFIG) == raw, 'ORIGINAL_HOST_CONFIG_CHANGED')
    verify_repository(repo)
    return repo, selection


def inspect_selected(plugin, read_selection=host_selection, run=command, inspect=review):
    repo, evidence = read_selection()
    def resolve(branch):
        return run(['git', '-C', str(repo), 'rev-parse', '--verify', 'refs/heads/'+branch+'^{commit}'])
    branch, commit = selected_identity(evidence, resolve)
    result = inspect(repo, plugin, commit)
    require(result.get('source_commit_sha') == commit and result.get('release_registered') is False
            and result.get('installation_authorized') is False and result.get('dispatch_performed') is False,
            'REVIEW_RESULT_NOT_EXACT_OR_NONAUTHORIZING')
    again_repo, again_evidence = read_selection()
    require(again_repo == repo and again_evidence == evidence,
            'ORIGINAL_SELECTION_CHANGED_DURING_REVIEW')
    require(selected_identity(again_evidence, resolve) == (branch, commit),
            'SELECTED_SOURCE_CHANGED_DURING_REVIEW')
    return {**result, 'selected_branch': branch, 'selection_receipt_integrity_verified': True,
            'preflight_status': evidence.get('preflight_status'), 'review_only': True,
            'release_authorized': False, 'write_authorized': False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--plugin', required=True)
    args = p.parse_args()
    try:
        print(json.dumps(inspect_selected(args.plugin), sort_keys=True))
    except (SourceReviewError, OSError, ValueError, KeyError, subprocess.SubprocessError) as exc:
        p.exit(3, 'SOURCE_REVIEW_HELD: '+str(exc)+'\n')


if __name__ == '__main__':
    main()
