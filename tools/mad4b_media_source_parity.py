#!/usr/bin/env python3
"""Read-only first-party media source preflight. Never copies or deploys files.

A missing Git file is an unclassified ownership question, NOT a request to
reinstall a legacy MU file that may have moved into a native plugin. Only a
reviewed provider release plan can decide ownership and resolve these holds.
"""
from __future__ import annotations
import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import sys

_MEDIA_NAMES = (
    'media', 'photo', 'gallery', 'image', 'focus', 'portrait', 'coverage',
    'tour-content-layout-control', 'page-dependency-cache',
)


def digest(path: Path) -> str | None:
    if not path.is_file() or path.is_symlink():
        return None
    h = hashlib.sha256()
    with path.open('rb') as file:
        for block in iter(lambda: file.read(1024 * 1024), b''):
            h.update(block)
    return h.hexdigest()


def audit(live: Path, tracked: Path, source: Path | None) -> dict:
    paths: set[Path] = set()
    for root in (live / 'mu-plugins', live / 'plugins/mad4b-commerce/modules'):
        if not root.is_dir():
            continue
        for file in root.rglob('*.php'):
            rel = file.relative_to(live)
            if ('/vendor/' in '/' + rel.as_posix() + '/') or not any(
                word in rel.as_posix() for word in _MEDIA_NAMES
            ) or not file.is_file() or file.stat().st_size < 512:
                continue
            paths.add(rel)
    results = []
    for rel in sorted(paths, key=str):
        live_sha = digest(live / rel)
        git_sha = digest(tracked / rel)
        source_sha = digest(source / rel) if source is not None else None
        status = ('unmapped_git_owner' if git_sha is None else
                  'unreconciled_git_runtime' if git_sha != live_sha else 'tracked_same')
        source_status = ('not_inspected' if source is None else
                         'not_in_source' if source_sha is None else
                         'source_differs_from_live' if source_sha != live_sha else 'source_matches_live')
        results.append({
            'path': rel.as_posix(), 'status': status,
            'source_status': source_status,
            'live_sha256': live_sha, 'git_sha256': git_sha,
            'source_sha256': source_sha,
        })
    counts = Counter(row['status'] for row in results)
    source_counts = Counter(row['source_status'] for row in results)
    safe = bool(results) and counts['unmapped_git_owner'] == 0 and counts['unreconciled_git_runtime'] == 0
    return {
        'contract': 'mad4b.media-runtime-source-parity-preflight.v1',
        'read_only': True, 'media_modules_examined': len(results),
        'status': 'exact_git_runtime_parity' if safe else 'hold_for_owner_aware_reconciliation',
        'git_parity': dict(sorted(counts.items())),
        'source_parity': dict(sorted(source_counts.items())),
        'missing_git_does_not_imply_file_should_be_copied': True,
        'source_copy_and_grants_issued': False,
        'files': results,
    }



def preflight_media_rights_cct(source_rows: list[dict], attachment_map: dict,
                               destination_registered: bool) -> dict:
    """Read-only gate: never import credits before CCT and attachment identity resolve.

    This intentionally does not infer target attachment IDs from source numeric IDs,
    and never upgrades a draft credit to published status.
    """
    issues = []
    keys = set()
    mapped = 0
    for index, row in enumerate(source_rows):
        key = row.get('credit_key') if isinstance(row, dict) else None
        status = row.get('cct_status') if isinstance(row, dict) else None
        source_id = row.get('attachment_id') if isinstance(row, dict) else None
        if not isinstance(key, str) or not key.strip() or key in keys:
            issues.append({'row': index, 'reason': 'invalid_or_duplicate_credit_key'})
        else:
            keys.add(key)
        if status not in ('draft', 'publish'):
            issues.append({'row': index, 'reason': 'missing_source_status'})
        if source_id not in (None, '', 0, '0'):
            target_id = attachment_map.get(str(source_id))
            if not isinstance(target_id, int) or isinstance(target_id, bool) or target_id <= 0:
                issues.append({'row': index, 'reason': 'unresolved_attachment_identity'})
            else:
                mapped += 1
    if not destination_registered:
        issues.append({'reason': 'destination_cct_not_registered'})
    return {
        'contract': 'mad4b.media-rights-cct-migration-preflight.v1',
        'read_only': True, 'source_rows': len(source_rows),
        'mapped_attachment_references': mapped,
        'status': 'ready_for_reviewed_import' if not issues else 'hold',
        'preserve_source_cct_status': True,
        'never_assume_attachment_id_parity': True,
        'issues': issues,
    }


def validate_media_rights_schema(cct: dict) -> list[str]:
    """Check the actual source CCT definition, never synthesize a replacement."""
    if not isinstance(cct, dict) or cct.get('slug') != 'media_rights':
        return ['invalid_source_cct_slug']
    args = cct.get('args')
    fields = cct.get('fields')
    if not isinstance(args, dict) or not isinstance(fields, list):
        return ['invalid_source_cct_definition']
    errors = []
    if args.get('capability') != 'manage_options':
        errors.append('source_cct_capability_not_manage_options')
    for action in ('get', 'put', 'post', 'delete'):
        if args.get('rest_' + action + '_enabled') is not False:
            errors.append('source_cct_rest_' + action + '_not_disabled')
    names = [f.get('name') for f in fields if isinstance(f, dict)]
    if len(names) != len(fields) or len(set(names)) != len(names):
        errors.append('invalid_or_duplicate_source_field')
    required = {'credit_key', 'subject', 'author', 'source_url', 'license_url',
                'license_label', 'source_sha256', 'attachment_id', 'cct_status',
                'cct_author_id', 'cct_created', 'cct_modified'}
    if not required.issubset(set(names)):
        errors.append('missing_source_cct_fields')
    return errors


def media_rights_binary_evidence_preflight(report: dict) -> dict:
    """Require exact source/target hashes; distinguish files from WP attachment rows."""
    if report.get('contract') != 'mad4b.media-rights-binary-evidence.v1':
        raise ValueError('invalid_binary_evidence_contract')
    rows = report.get('results')
    if not isinstance(rows, list) or len(rows) != report.get('count'):
        raise ValueError('invalid_binary_evidence_count')
    counters = Counter()
    for row in rows:
        if not isinstance(row, dict) or row.get('bucket') not in ('exact_id_and_path', 'unique_path', 'missing'):
            raise ValueError('invalid_binary_evidence_row')
        source, target = row.get('source'), row.get('target')
        if not isinstance(source, dict) or not isinstance(source.get('sha256'), str) or len(source['sha256']) != 64:
            counters['source_missing_or_invalid'] += 1
        elif not isinstance(target, dict):
            counters['destination_file_missing'] += 1
        elif source['sha256'] != target.get('sha256') or source.get('size') != target.get('size'):
            counters['destination_binary_mismatch'] += 1
        elif row['bucket'] == 'missing':
            counters['file_present_attachment_unresolved'] += 1
        else:
            counters['file_and_attachment_matched'] += 1
    return {'contract': 'mad4b.media-rights-binary-readiness.v1', 'read_only': True,
            'counts': dict(sorted(counters.items())),
            'status': 'ready_for_attachment_identity_review' if not (counters['source_missing_or_invalid'] or counters['destination_file_missing'] or counters['destination_binary_mismatch']) else 'hold_for_binary_reconciliation',
            'binary_equality_does_not_prove_wp_attachment_identity': True}


def media_rights_snapshot_preflight(snapshot: dict, resolution: dict,
                                    destination_registered: bool) -> dict:
    """Bridge source snapshot and evidence-based identity resolution to import gate."""
    if snapshot.get('contract') != 'mad4b.media-rights.source-snapshot.v1':
        raise ValueError('unrecognized_media_rights_snapshot_contract')
    rows = snapshot.get('rows')
    if not isinstance(rows, list):
        raise ValueError('invalid_media_rights_rows')
    if not isinstance(resolution, dict):
        raise ValueError('invalid_attachment_resolution')
    mapping = {}
    conflicts = []
    evidence_errors = []
    by_row = {}
    for index, row in enumerate(rows):
        if isinstance(row, dict):
            try:
                source_row_id = int(row.get('_ID', index + 1))
            except (TypeError, ValueError):
                source_row_id = -1
            if source_row_id > 0:
                by_row[source_row_id] = row
    for bucket in ('exact_id_and_path', 'unique_path'):
        entries = resolution.get(bucket, [])
        if not isinstance(entries, list):
            raise ValueError('invalid_resolution_bucket')
        for entry in entries:
            if not isinstance(entry, dict):
                raise ValueError('invalid_resolution_entry')
            source_id, target_id = entry.get('source_id'), entry.get('target_id')
            row_index = entry.get('row')
            if row_index is not None:
                original = by_row.get(row_index) if isinstance(row_index, int) and not isinstance(row_index, bool) else None
                if not original or str(original.get('attachment_id')) != str(source_id):
                    evidence_errors.append({'reason': 'resolution_row_source_mismatch', 'row': row_index})
            if isinstance(source_id, bool) or not isinstance(source_id, int) or source_id <= 0:
                raise ValueError('invalid_source_attachment_id')
            if isinstance(target_id, bool) or not isinstance(target_id, int) or target_id <= 0:
                raise ValueError('invalid_target_attachment_id')
            key = str(source_id)
            if key in mapping and mapping[key] != target_id:
                conflicts.append(key)
            mapping[key] = target_id
    result = preflight_media_rights_cct(rows, mapping, destination_registered)
    if evidence_errors:
        result['issues'].extend(evidence_errors)
        result['status'] = 'hold'
    if conflicts:
        result['issues'].append({'reason': 'conflicting_attachment_mapping',
                                 'source_ids': sorted(set(conflicts))})
        result['status'] = 'hold'
    schema_errors = validate_media_rights_schema(snapshot.get('cct'))
    if schema_errors:
        result['issues'].extend({'reason': reason} for reason in schema_errors)
        result['status'] = 'hold'
    result['source_cct_schema_verified'] = not schema_errors
    result['source_contract'] = snapshot['contract']
    result['source_status_counts'] = dict(sorted(Counter(str(row.get('cct_status', ''))
                                            for row in rows if isinstance(row, dict)).items()))
    result['unresolved_source_attachments'] = len(resolution.get('missing', []))
    result['source_snapshot_is_not_import_authorization'] = True
    return result


def verify_company_overlay(live: Path, overlay: Path) -> dict:
    """Verify every mirrored file against both its manifest and live bytes.

    Passing this check proves a saved source snapshot, not ownership approval
    for promoting a company MU file to the common plugin runtime.
    """
    manifest_file = overlay / 'manifest.json'
    try:
        data = json.loads(manifest_file.read_text())
        rows = data['source_files']
    except (OSError, ValueError, KeyError, TypeError):
        return {'status': 'invalid_overlay_manifest', 'verified': 0, 'drift': []}
    if data.get('contract') != 'mad4b.wayfatours.production-media-runtime-source-mirror.v1' or not isinstance(rows, list):
        return {'status': 'invalid_overlay_manifest', 'verified': 0, 'drift': []}
    issues, checked = [], 0
    if len(rows) != data.get('total_files') or not rows:
        issues.append('manifest_file_count_mismatch')
    present = {x.relative_to(overlay / 'wp-content').as_posix()
               for x in (overlay / 'wp-content').rglob('*') if x.is_file()}
    manifest_paths = {row.get('relative_path') for row in rows if isinstance(row, dict)}
    if present != manifest_paths:
        issues.append('unlisted_or_missing_overlay_file')
    for row in rows:
        if not isinstance(row, dict):
            issues.append('invalid_manifest_row')
            continue
        rel = row.get('relative_path')
        if not isinstance(rel, str) or rel.startswith('/') or not rel or '..' in Path(rel).parts:
            issues.append('invalid_relative_path')
            continue
        expected = row.get('sha256')
        if not isinstance(expected, str) or len(expected) != 64:
            issues.append(rel + ':invalid_sha256')
            continue
        if digest(overlay / 'wp-content' / rel) != expected:
            issues.append(rel + ':git_overlay_hash_drift')
            continue
        if digest(live / rel) != expected:
            issues.append(rel + ':production_hash_drift')
            continue
        checked += 1
    return {'contract': 'mad4b.media-company-overlay-identity.v1',
            'status': 'exact_live_source_mirror' if not issues else 'mirror_drift',
            'declared': len(rows), 'verified': checked, 'drift': issues,
            'never_auto_deploy_or_grant_from_mirror': True}



def verify_company_ownership(report: dict, contract_file: Path) -> dict:
    """Admit a scoped *source identity* only; never a deployment grant.

    Unlisted divergence is a hard HOLD, even when the company overlay is
    valid. A newer common module remains a version-pinned candidate until
    its semantics are explicitly accepted for the site.
    """
    problems=[]
    if report.get('company_overlay', {}).get('status') != 'exact_live_source_mirror':
        problems.append('exact_company_runtime_mirror_required')
    try:
        contract = json.loads(contract_file.read_text())
    except (OSError, ValueError):
        contract = None
    if not isinstance(contract, dict) or contract.get('contract') != 'mad4b.media.company-scoped-runtime-ownership.v1':
        problems.append('company_ownership_contract_invalid')
        contract = {}
    if contract.get('site') != 'https://wayfatours.com':
        problems.append('company_site_not_exactly_bound')
    declared=contract.get('exceptions',[])
    if not isinstance(declared,list):
        declared=[];problems.append('exceptions_not_array')
    keyed={}
    for row in declared:
        key=row.get('path') if isinstance(row,dict) else None
        if not isinstance(key,str) or key in keyed:
            problems.append('duplicate_or_invalid_exception_path')
        else:keyed[key]=row
    discrepancies={x['path']:x for x in report['files'] if x['status']!='tracked_same'}
    if set(discrepancies)!=set(keyed):
        problems.append('unlisted_or_stale_runtime_differences')
    covered=0
    for path,record in keyed.items():
        current=discrepancies.get(path)
        if current is None:continue
        if record.get('owner_scope')!='wayfatours_only' or record.get('site_overlay_immutable_source') is not True:
            problems.append(path+':scope_not_bound');continue
        if record.get('live_sha256') != current['live_sha256'] or record.get('common_candidate_sha256') != current['git_sha256'] or record.get('source_site_expected_sha256') != current['source_sha256']:
            problems.append(path+':source_digest_changed');continue
        decision=record.get('decision')
        if decision=='company_only':
            if current['status']!='unmapped_git_owner' or current['source_status']!='not_in_source':
                problems.append(path+':not_company_unique');continue
        elif decision=='company_runtime_version_pin':
            if current['status']!='unreconciled_git_runtime' or current['source_status']!='source_matches_live':
                problems.append(path+':unreviewed_common_release_candidate');continue
        elif decision=='company_runtime_version_pin_source_diverged':
            # A company-native module may be newer than the central source.
            # Record all three exact SHAs, never silently copy either runtime.
            if current['status']!='unreconciled_git_runtime' or current['source_status']!='source_differs_from_live':
                problems.append(path+':unreviewed_cross_site_release_candidate');continue
        else:
            problems.append(path+':unrecognized_ownership_decision');continue
        covered+=1
    return {'contract':'mad4b.media.company-source-ownership-preflight.v1',
            'status':'exact_company_source_ownership_reconciled' if not problems else 'hold_for_ownership_reassessment',
            'declared_exceptions':len(keyed),'verified_exceptions':covered,
            'unlisted_runtime_differences':len(set(discrepancies)-set(keyed)),
            'reasons':problems,
            'original313_release_grant_issued':False,
            'copyright_clearance_issued':False,
            'unreviewed_common_code_auto_promoted':False}


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--media-rights-binary-evidence', type=Path, help='read-only source and destination file hashes')
    parser.add_argument('--media-rights-snapshot', type=Path, help='read-only source CCT snapshot')
    parser.add_argument('--attachment-resolution', type=Path, help='read-only identity evidence')
    parser.add_argument('--destination-cct-registered', action='store_true')
    parser.add_argument('--require-media-rights-ready', action='store_true', help='exit 7 on CCT migration hold')
    parser.add_argument('--live-wp-content', type=Path)
    parser.add_argument('--git-wp-content', type=Path)
    parser.add_argument('--source-wp-content', type=Path)
    parser.add_argument('--require-parity', action='store_true', help='exit 4 on unresolved source ownership')
    parser.add_argument('--company-overlay', type=Path, help='verify exact company-owned source mirror')
    parser.add_argument('--company-ownership', type=Path, help='verify approved company-scoped source-version pins')
    parser.add_argument('--require-company-source', action='store_true', help='exit 6 if company-scope source mapping is not exact')
    parser.add_argument('--require-overlay-match', action='store_true', help='exit 5 if saved company files drift from live')
    args = parser.parse_args(argv)
    if args.media_rights_binary_evidence:
        binary = media_rights_binary_evidence_preflight(json.loads(args.media_rights_binary_evidence.read_text()))
        print(json.dumps(binary, indent=2, ensure_ascii=False))
        return 8 if binary['status'] != 'ready_for_attachment_identity_review' else 0
    if args.media_rights_snapshot or args.attachment_resolution:
        if not args.media_rights_snapshot or not args.attachment_resolution:
            parser.error('both snapshot and attachment resolution are required')
        snapshot = json.loads(args.media_rights_snapshot.read_text())
        resolution = json.loads(args.attachment_resolution.read_text())
        report = media_rights_snapshot_preflight(snapshot, resolution, args.destination_cct_registered)
        print(json.dumps(report, indent=2, ensure_ascii=False))
        return 7 if args.require_media_rights_ready and report['status'] != 'ready_for_reviewed_import' else 0
    if args.live_wp_content is None or args.git_wp_content is None:
        parser.error('both live and Git wp-content directories are required for source parity audit')
    if not args.live_wp_content.is_dir() or not args.git_wp_content.is_dir():
        parser.error('both live and Git wp-content directories must exist')
    report = audit(args.live_wp_content, args.git_wp_content, args.source_wp_content)
    if args.company_overlay:
        report['company_overlay'] = verify_company_overlay(args.live_wp_content, args.company_overlay)
    if args.company_ownership:
        report['company_source_ownership'] = verify_company_ownership(report, args.company_ownership)
    print(json.dumps(report, indent=2, ensure_ascii=False))
    if args.require_company_source and (not args.company_ownership or report['company_source_ownership']['status']!='exact_company_source_ownership_reconciled'):
        return 6
    if args.require_overlay_match and (not args.company_overlay or report['company_overlay']['status'] != 'exact_live_source_mirror'):
        return 5
    if args.require_parity and report['status'] != 'exact_git_runtime_parity':
        return 4
    return 0


if __name__ == '__main__':
    sys.exit(main())
