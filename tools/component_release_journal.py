"""Append-only local review evidence for independently observed Master releases.

This journal is not the certified source registry, a release signature or an
installer input. Host operators must protect its directory and retain backups.
Only fresh discovery through the existing verifier can record a candidate.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import tempfile
import fcntl

from tools.dynamic_component_release_plan import plan, version_parts, SHA, DIGEST
from tools.master_plugin_artifact_intake import unique_object

CONTRACT = 'mad4b.component-release-review-journal.v1'
RECORDABLE = {'EXACT_PENDING_CANDIDATE_VERIFIED', 'NEW_VERSION_REVIEW_REQUIRED',
              'NEW_COMPONENT_SOURCE_REVIEW_REQUIRED'}
SLUG = re.compile(r'[a-z0-9][a-z0-9-]*')


def canonical(value):
    return (json.dumps(value, sort_keys=True, separators=(',', ':'),
                       allow_nan=False) + '\n').encode()


def identity(row):
    handoff = row['handoff']
    return {'plugin': row['plugin'], 'version': row['version'],
            'archive_sha256': handoff['archive_sha256'],
            'source_commit_sha': handoff['source_commit_sha'],
            'source_tree_sha': handoff['source_tree_sha']}


def read_record(path):
    if path.is_symlink() or not path.is_file():
        raise ValueError('invalid journal record')
    raw = path.read_bytes()
    record = json.loads(raw, object_pairs_hook=unique_object)
    body = record['body']
    if (record.get('sha256') != hashlib.sha256(canonical(body)).hexdigest()
            or body.get('contract') != CONTRACT or body.get('authorizing') is not False
            or body.get('deployment_authorized') is not False):
        raise ValueError('journal record integrity mismatch')
    ident = body['identity']
    if (not SLUG.fullmatch(ident['plugin']) or version_parts(ident['version']) is None
            or not DIGEST.fullmatch(ident['archive_sha256'])
            or not SHA.fullmatch(ident['source_commit_sha'])
            or not SHA.fullmatch(ident['source_tree_sha'])
            or path.name != ident['plugin'] + '--' + ident['version'] + '.json'):
        raise ValueError('journal record identity mismatch')
    return body


def record_verified(repo, packages, verdict, journal, *, source, master, verdict_digest):
    result = plan(repo, packages, verdict, source=source, master=master,
                  verdict_digest=verdict_digest)
    journal = Path(journal)
    if journal.is_symlink() or not journal.is_dir():
        raise ValueError('existing protected journal directory required')
    st = journal.stat()
    if st.st_uid != os.geteuid() or stat.S_IMODE(st.st_mode) & 0o022:
        raise ValueError('journal must be owned by caller and not group/world writable')
    # All cooperative writers serialize. Atomic exclusive linking prevents
    # overwrites even if a competing writer does not honor the lock.
    fd = os.open(journal / '.lock', os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX)
        records = {}
        for path in journal.glob('*.json'):
            body = read_record(path)
            old = body['identity']
            records[(old['plugin'], old['version'])] = old
        outcomes = []
        for row in result['components']:
            out = {'plugin': row['plugin'], 'discovery_state': row['state'],
                   'deployment_authorized': False}
            outcomes.append(out)
            if row['state'] not in RECORDABLE:
                out['state'] = 'NOT_RECORDABLE'
                continue
            ident = identity(row)
            key = ident['plugin'], ident['version']
            prior = records.get(key)
            if prior is not None:
                out['state'] = ('ALREADY_RECORDED' if prior == ident
                                else 'IMMUTABLE_RELEASE_IDENTITY_CONFLICT')
                continue
            previous = [version_parts(v) for slug, v in records if slug == key[0]]
            if previous and version_parts(key[1]) < max(previous):
                out['state'] = 'OLDER_THAN_JOURNALED_RELEASE'
                continue
            body = {'contract': CONTRACT, 'identity': ident,
                    'observed_master_sha': master, 'verdict_sha256': verdict_digest,
                    'registry_sha256': result['registry_sha256'],
                    'package_workflow_run_id': row['handoff']['package_workflow_run_id'],
                    'verified_files': row['handoff']['verified_files'],
                    'discovery_state': row['state'], 'authorizing': False,
                    'deployment_authorized': False}
            digest = hashlib.sha256(canonical(body)).hexdigest()
            path = journal / (key[0] + '--' + key[1] + '.json')
            tmp = None
            try:
                with tempfile.NamedTemporaryFile(dir=journal, prefix='.candidate-', delete=False) as f:
                    tmp = Path(f.name)
                    f.write(canonical({'body': body, 'sha256': digest}))
                    f.flush()
                    os.fsync(f.fileno())
                os.link(tmp, path, follow_symlinks=False)
                dir_fd = os.open(journal, os.O_RDONLY | os.O_DIRECTORY)
                try:
                    os.fsync(dir_fd)
                finally:
                    os.close(dir_fd)
            finally:
                if tmp is not None:
                    tmp.unlink(missing_ok=True)
            records[key] = ident
            out.update(state='RECORDED_REVIEW_ONLY', record_sha256=digest)
        return {'contract': CONTRACT, 'components': outcomes,
                'registry_certification_changed': False, 'deployment_authorized': False,
                'production_authorized': False, 'wordpress_mutation_performed': False}
    finally:
        os.close(fd)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    for key in ('packages', 'verdict', 'journal'):
        p.add_argument('--' + key, type=Path, required=True)
    for key in ('source', 'master', 'verdict-digest'):
        p.add_argument('--' + key, required=True)
    a = p.parse_args()
    print(json.dumps(record_verified(a.repo, a.packages, a.verdict, a.journal,
        source=a.source, master=a.master, verdict_digest=a.verdict_digest), sort_keys=True))


if __name__ == '__main__':
    main()
