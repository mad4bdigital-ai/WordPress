#!/usr/bin/env python3
"""Common diagnostic interface for exact local Git and GitHub release verification.

This interface verifies evidence, never issues deployment authority.
GitHub identity-only mode does not verify the cryptographic attestation.
"""
import argparse
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import zipfile

sys.dont_write_bytecode = True
from verify_release_root_trust import (
    verify as verify_github, verify_local_identity, preflight_bundle_policy
)
spec = importlib.util.spec_from_file_location(
    'local_git_verifier', Path(__file__).with_name('verify-local-control-plane-candidate.py'))
local = importlib.util.module_from_spec(spec)
spec.loader.exec_module(local)

def project(provider, evidence, level):
    source = evidence['source_commit_sha']
    archive = evidence.get('archive_sha256', evidence.get('artifact_sha256'))
    return {
        'contract': 'mad4b.source-verification-observation.v1',
        'provider': provider,
        'evidence_level': level,
        'source_commit_sha': source,
        'archive_sha256': archive,
        'build_fingerprint': evidence['build_fingerprint'],
        'package_manifest_digest': evidence['package_manifest_digest'],
        'package_identity_verified': True,
        'source_content_verified_against_git': provider == 'exact_git_archive',
        'github_attestation_verified': provider == 'github_release' and level == 'cryptographic_attestation',
        'host_signature_required_for_observation': False,
        'deployment_policy_evaluated': False,
        'authorizing': False,
        'deployment_authorized': False,
        'release_certified': False,
        'mutation_performed': False,
    }

def main():
    p = argparse.ArgumentParser(description=__doc__)
    sp = p.add_subparsers(dest='provider', required=True)
    l = sp.add_parser('local')
    l.add_argument('--repo', type=Path, required=True)
    l.add_argument('--commit', required=True)
    l.add_argument('--archive', type=Path, required=True)
    l.add_argument('--archive-sha256', required=True)
    l.add_argument('--adapter-version', required=True)
    l.add_argument('--adapter-sha256', required=True)
    g = sp.add_parser('github')
    g.add_argument('--commit', required=True)
    g.add_argument('--archive', type=Path, required=True)
    g.add_argument('--bundle', type=Path, required=True)
    g.add_argument('--install-manifest', type=Path, required=True)
    g.add_argument('--trusted-signer-digest', required=True)
    g.add_argument('--identity-only', action='store_true')
    a = p.parse_args()
    try:
        if a.provider == 'local':
            evidence = local.verify(a.repo,a.commit,a.archive,a.archive_sha256,a.adapter_version,a.adapter_sha256)
            report = project('exact_git_archive', evidence, 'exact_git_content')
        elif a.identity_only:
            evidence = verify_local_identity(a.archive,a.install_manifest,a.commit)
            preflight_bundle_policy(a.archive,a.bundle,a.trusted_signer_digest,additional_subjects=(a.install_manifest,))
            report = project('github_release', evidence, 'local_identity_and_bundle_structure_only')
        else:
            evidence = verify_github(a.archive,a.bundle,a.install_manifest,a.commit,a.trusted_signer_digest)
            if evidence.get('attestation_verified') is not True:
                raise ValueError('github_attestation_unverified')
            report = project('github_release', evidence, 'cryptographic_attestation')
        print(json.dumps(report,sort_keys=True))
        return 0
    except (ValueError, RuntimeError, OSError, subprocess.SubprocessError, zipfile.BadZipFile, KeyError, TypeError) as exc:
        print(json.dumps({'contract':'mad4b.source-verification-observation.v1','provider':a.provider,'package_identity_verified':False,'authorizing':False,'deployment_authorized':False,'release_certified':False,'mutation_performed':False,'error':str(exc)}))
        return 1

if __name__ == '__main__':
    raise SystemExit(main())
